<?php

session_start();

include "../database/conn.php";
include "../database/cleanup_jobs.php";


/* CHECK JOB PROVIDER LOGIN*/

if (!isset($_SESSION['company_name']) && !isset($_SESSION['jobprovider_id'])) {
    header("Location: logincompany.php");
    exit();
}

if (!isset($_SESSION['company_name']) && isset($_SESSION['jobprovider_id'])) {
    $q = mysqli_query($conn, "SELECT company_name FROM jobprovider WHERE jobprovider_id = " . (int)$_SESSION['jobprovider_id']);
    if ($r = mysqli_fetch_assoc($q)) {
        $_SESSION['company_name'] = $r['company_name'];
    }
}

$company_name = $_SESSION['company_name'] ?? '';


/* APPROVE / DECLINE APPLICATION */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $application_id = intval($_POST['application_id'] ?? 0);
    $status = $_POST['status'] ?? '';

    if ($application_id > 0 && ($status === "Approved" || $status === "Declined")) {

        mysqli_begin_transaction($conn);

        try {
            // Verify this application belongs to the logged-in provider and lock the rows
            $check_sql = "
                SELECT a.Application_id, a.job_id, a.app_status, j.no_of_opening, j.job_title, j.due_date
                FROM application a
                INNER JOIN job j ON a.job_id = j.job_id
                INNER JOIN jobprovider jp ON j.jobprovider_id = jp.jobprovider_id
                WHERE a.Application_id = ? AND jp.company_name = ?
                FOR UPDATE
            ";
            $check_stmt = $conn->prepare($check_sql);
            $check_stmt->bind_param("is", $application_id, $company_name);
            $check_stmt->execute();
            $check_res = $check_stmt->get_result();
            $app_row = $check_res->fetch_assoc();
            $check_stmt->close();

            if (!$app_row) {
                mysqli_rollback($conn);
                $_SESSION['app_flash'] = ['type' => 'error', 'text' => 'Application not found or access denied.'];
            } elseif ($app_row['app_status'] !== 'Pending') {
                mysqli_rollback($conn);
                $_SESSION['app_flash'] = ['type' => 'error', 'text' => 'This application has already been processed.'];
            } elseif ($status === 'Approved') {
                $job_id = (int)$app_row['job_id'];
                $job_title = $app_row['job_title'];
                $job_due_date = $app_row['due_date'];
                $available = (int)$app_row['no_of_opening'];
                $today = date('Y-m-d');

                if ($job_due_date < $today || $available <= 0) {
                    // Job is expired or already filled: remove applications and job
                    $del_apps_stmt = $conn->prepare("DELETE FROM application WHERE job_id = ?");
                    $del_apps_stmt->bind_param("i", $job_id);
                    $del_apps_stmt->execute();
                    $del_apps_stmt->close();

                    $del_job_stmt = $conn->prepare("DELETE FROM job WHERE job_id = ?");
                    $del_job_stmt->bind_param("i", $job_id);
                    $del_job_stmt->execute();
                    $del_job_stmt->close();

                    mysqli_commit($conn);
                    $reason = ($job_due_date < $today)
                        ? "its deadline has passed"
                        : "no openings remained";
                    $_SESSION['app_flash'] = ['type' => 'error', 'text' => "Cannot approve: {$reason}. The job posting \"{$job_title}\" has been automatically deleted."];
                } else {
                    // 1. Reduce job availability by 1 (guarded with no_of_opening > 0)
                    $dec_sql = "UPDATE job SET no_of_opening = no_of_opening - 1 WHERE job_id = ? AND no_of_opening > 0";
                    $dec_stmt = $conn->prepare($dec_sql);
                    $dec_stmt->bind_param("i", $job_id);
                    $dec_stmt->execute();
                    $dec_affected = $dec_stmt->affected_rows;
                    $dec_stmt->close();

                    if ($dec_affected !== 1) {
                        mysqli_rollback($conn);
                        $_SESSION['app_flash'] = ['type' => 'error', 'text' => 'Cannot approve this application: no openings remaining for this job.'];
                    } else {
                        // 2. Mark application as Approved
                        $upd_sql = "UPDATE application SET app_status = 'Approved' WHERE Application_id = ? AND app_status = 'Pending'";
                        $upd_stmt = $conn->prepare($upd_sql);
                        $upd_stmt->bind_param("i", $application_id);
                        $upd_stmt->execute();
                        $upd_affected = $upd_stmt->affected_rows;
                        $upd_stmt->close();

                        if ($upd_affected !== 1) {
                            mysqli_rollback($conn);
                            $_SESSION['app_flash'] = ['type' => 'error', 'text' => 'Failed to update application status.'];
                        } else {
                            $remaining = $available - 1;

                            if ($remaining <= 0) {
                                // 3. No openings left: delete referencing applications and the job posting itself
                                $del_apps_stmt = $conn->prepare("DELETE FROM application WHERE job_id = ?");
                                $del_apps_stmt->bind_param("i", $job_id);
                                $del_apps_stmt->execute();
                                $del_apps_stmt->close();

                                $del_job_stmt = $conn->prepare("DELETE FROM job WHERE job_id = ?");
                                $del_job_stmt->bind_param("i", $job_id);
                                $del_job_stmt->execute();
                                $del_job_stmt->close();

                                mysqli_commit($conn);
                                $_SESSION['app_flash'] = ['type' => 'success', 'text' => "Application approved! All openings are now filled, so the job posting \"{$job_title}\" has been automatically deleted."];
                            } else {
                                mysqli_commit($conn);
                                $_SESSION['app_flash'] = ['type' => 'success', 'text' => "Application approved! Remaining openings for \"{$job_title}\": {$remaining}."];
                            }
                        }
                    }
                }
            } else {
                // Decline application (do not change job availability)
                $upd_sql = "UPDATE application SET app_status = 'Declined' WHERE Application_id = ? AND app_status = 'Pending'";
                $upd_stmt = $conn->prepare($upd_sql);
                $upd_stmt->bind_param("i", $application_id);
                $upd_stmt->execute();
                $upd_stmt->close();

                mysqli_commit($conn);
                $_SESSION['app_flash'] = ['type' => 'success', 'text' => 'Application declined.'];
            }
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            $_SESSION['app_flash'] = ['type' => 'error', 'text' => 'Error processing application: ' . $e->getMessage()];
        }

        header("Location: providerapplication.php");
        exit();
    }
}

$app_flash = $_SESSION['app_flash'] ?? null;
unset($_SESSION['app_flash']);

// Auto-delete any jobs whose openings are 0 or deadline has passed
cleanupExpiredAndFilledJobs($conn);


/* VIEW JOB SEEKER INFORMATION */

$view_id = null;
$jobseeker = null;

if (isset($_GET['view'])) {

    $view_id = intval($_GET['view']);

    $sql = "
        SELECT
            a.Application_id,
            a.app_status,
            a.application_date,

            js.jobseeker_id,
            js.Full_name,
            js.email,
            js.phone,
            js.address,
            js.gender,
            js.Language,
            js.experience,
            js.education,
            js.Resume,
            js.Citizenship,

            s.skill_name,

            so.socialmedia_name,
            so.platform,

            t.training_name,
            t.certificate,

            j.job_title

        FROM application a

        INNER JOIN jobseeker js
            ON a.jobseeker_id = js.jobseeker_id

        INNER JOIN job j
            ON a.job_id = j.job_id

        INNER JOIN jobprovider jp
            ON j.jobprovider_id = jp.jobprovider_id

        LEFT JOIN skill s
            ON js.skill_id = s.skill_id

        LEFT JOIN social so
            ON js.social_id = so.social_id

        LEFT JOIN training t
            ON js.training_id = t.training_id

        WHERE a.Application_id = ?
        AND jp.company_name = ?
    ";

    $stmt = $conn->prepare($sql);

    $stmt->bind_param(
        "is",
        $view_id,
        $company_name
    );

    $stmt->execute();

    $view_result = $stmt->get_result();

    if ($view_result->num_rows > 0) {
        $jobseeker = $view_result->fetch_assoc();
    }

    $stmt->close();
}


/* GET APPLICATIONS*/

$sql = "
    SELECT
        a.Application_id,
        a.application_date,
        a.app_status,
        js.Full_name,
        js.email,
        js.phone,
        j.job_title,
        jp.company_name

    FROM application a

    INNER JOIN jobseeker js
        ON a.jobseeker_id = js.jobseeker_id

    INNER JOIN job j
        ON a.job_id = j.job_id

    INNER JOIN jobprovider jp
        ON j.jobprovider_id = jp.jobprovider_id

    WHERE jp.company_name = ?

    ORDER BY a.Application_id DESC
";

$stmt = $conn->prepare($sql);

$stmt->bind_param(
    "s",
    $company_name
);

$stmt->execute();

$result = $stmt->get_result();


/* TOTAL PENDING APPLICATIONS */

$total_applications = 0;

while ($temp_row = $result->fetch_assoc()) {

    if ($temp_row['app_status'] == "Pending") {
        $total_applications++;
    }
}

$result->data_seek(0);

?>




<!DOCTYPE html>

<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
        content="width=device-width, initial-scale=1.0">

    <title>Applications</title>

    <link rel="stylesheet"
        href="../css/providerapplication.css">

</head>


<body>


    <div class="dashboard">


        <aside class="sidebar">

            <div class="logo">

                <span><img src="../assets/lavoranovaaa.png" alt=""></span>
            </div>

            <nav class="navigation">
                <a href="providerhome.php" class="nav-item">
                    <span>Home</span>
                </a>

                <a href="providerpostjob.php" class="nav-item">
                    <span>Post Job</span>
                </a>

                <a href="providerapplication.php" class="nav-item active">
                    <span>Applications</span>
                </a>

                <a href="providereditprofile.php" class="nav-item">
                    <span>Edit Profile</span>
                </a>
            </nav>

            <div class="sidebar-bottom">

                <div class="provider-small">


                    <div>
                        <strong><?php echo $_SESSION['company_name'] ?></strong>
                        <small>Job Provider</small>
                    </div>

                </div>

                <div class="logout"><a href="../pages/logincompany.php">Log out</a>
                </div>

            </div>

        </aside>




        <main class="main-content">


            <!-- APPLICATION CARD -->

            <div class="application-card">

                <?php if ($app_flash): ?>
                    <div style="margin: 0 0 16px 0; padding: 12px 16px; border-radius: 8px; font-size: 14px; font-weight: 500; <?php echo ($app_flash['type'] === 'success') ? 'background:#dcfce7; color:#166534; border:1px solid #bbf7d0;' : 'background:#fee2e2; color:#991b1b; border:1px solid #fecaca;'; ?>">
                        <?php echo htmlspecialchars($app_flash['text']); ?>
                    </div>
                <?php endif; ?>

                <!-- HEADER -->

                <div class="card-header">

                    <div>

                        <h1>

                            All Applications
                            (<?php echo $total_applications; ?>)

                        </h1>


                        <p>

                            View applications submitted
                            for your job postings.

                        </p>

                    </div>

                </div>



                <!-- TABLE -->

                <div class="table-container">


                    <table>


                        <thead>

                            <tr>

                                <th>
                                    APPLICANT
                                </th>

                                <th>
                                    EMAIL
                                </th>

                                <th>
                                    PHONE
                                </th>

                                <th>
                                    JOB TITLE
                                </th>

                                <th>
                                    APPLICATION DATE
                                </th>

                                <th>
                                    ACTIONS
                                </th>

                            </tr>

                        </thead>



                        <tbody>


                            <?php if ($result->num_rows > 0): ?>


                                <?php while ($row = $result->fetch_assoc()): 
                                        if($row['app_status']=="Pending"){

                                    ?>

                                    <tr>


                                        <!-- APPLICANT -->

                                        <td>

                                            <div class="applicant">


                                                <div class="applicant-avatar">

                                                    <?php

                                                    $name =
                                                        $row['Full_name'];

                                                    $initials =
                                                        strtoupper(
                                                            substr(
                                                                $name,
                                                                0,
                                                                2
                                                            )
                                                        );

                                                    echo htmlspecialchars(
                                                        $initials
                                                    );

                                                    ?>

                                                </div>


                                                <strong>

                                                    <?php

                                                    echo htmlspecialchars(
                                                        $row['Full_name']
                                                    );

                                                    ?>

                                                </strong>


                                            </div>

                                        </td>



                                        <!-- EMAIL -->

                                        <td>

                                            <?php

                                            echo htmlspecialchars(
                                                $row['email']
                                            );

                                            ?>

                                        </td>



                                        <!-- PHONE -->

                                        <td>

                                            <?php

                                            echo htmlspecialchars(
                                                $row['phone']
                                            );

                                            ?>

                                        </td>



                                        <!-- JOB TITLE -->

                                        <td class="job-title">

                                            <?php

                                            echo htmlspecialchars(
                                                $row['job_title']
                                            );

                                            ?>

                                        </td>



                                        <!-- APPLICATION DATE -->

                                        <td>

                                            <?php

                                            echo date(
                                                "M d, Y",
                                                strtotime(
                                                    $row['application_date']
                                                )
                                            );

                                            ?>

                                        </td>



                                        <!-- ACTION -->

                                        <td>

                                            <a
    href="providerapplication.php?view=<?php echo $row['Application_id']; ?>"
    class="view-btn">
    View
</a>
<?php if ($jobseeker): ?>

<dialog open class="jobseeker-dialog">

    <div class="dialog-header">

        <div>
            <h2>
                <?php echo htmlspecialchars($jobseeker['Full_name']); ?>
            </h2>

            <p>
                Application for:
                <strong>
                    <?php echo htmlspecialchars($jobseeker['job_title']); ?>
                </strong>
            </p>
        </div>

        <a
            href="providerapplication.php"
            class="close-btn">
            ×
        </a>

    </div>


    <div class="jobseeker-info">

        <!-- BASIC INFORMATION -->

        <div class="info-section">

            <h3>Personal Information</h3>

            <div class="info-grid">

                <div class="info-item">
                    <label>Full Name</label>
                    <p>
                        <?php
                        echo htmlspecialchars(
                            $jobseeker['Full_name']
                        );
                        ?>
                    </p>
                </div>


                <div class="info-item">
                    <label>Email</label>
                    <p>
                        <?php
                        echo htmlspecialchars(
                            $jobseeker['email']
                        );
                        ?>
                    </p>
                </div>


                <div class="info-item">
                    <label>Phone</label>
                    <p>
                        <?php
                        echo htmlspecialchars(
                            $jobseeker['phone']
                        );
                        ?>
                    </p>
                </div>


                <div class="info-item">
                    <label>Gender</label>
                    <p>
                        <?php
                        echo htmlspecialchars(
                            $jobseeker['gender']
                        );
                        ?>
                    </p>
                </div>


                <div class="info-item">
                    <label>Address</label>
                    <p>
                        <?php
                        echo htmlspecialchars(
                            $jobseeker['address']
                        );
                        ?>
                    </p>
                </div>


                <div class="info-item">
                    <label>Language</label>
                    <p>
                        <?php
                        echo htmlspecialchars(
                            $jobseeker['Language'] ?? 'Not provided'
                        );
                        ?>
                    </p>
                </div>

            </div>

        </div>


        <!-- EDUCATION & EXPERIENCE -->

        <div class="info-section">

            <h3>Education & Experience</h3>

            <div class="info-grid">

                <div class="info-item">
                    <label>Education</label>

                    <p>
                        <?php
                        echo htmlspecialchars(
                            $jobseeker['education'] ?? 'Not provided'
                        );
                        ?>
                    </p>
                </div>


                <div class="info-item">
                    <label>Experience</label>

                    <p>
                        <?php
                        echo htmlspecialchars(
                            $jobseeker['experience'] ?? 'Not provided'
                        );
                        ?>
                    </p>
                </div>

            </div>

        </div>


        <!-- SKILL -->

        <div class="info-section">

            <h3>Skill</h3>

            <div class="info-item">

                <p>
                    <?php
                    echo htmlspecialchars(
                        $jobseeker['skill_name'] ?? 'Not provided'
                    );
                    ?>
                </p>

            </div>

        </div>


        <!-- SOCIAL -->

        <div class="info-section">

            <h3>Social</h3>

            <div class="info-grid">

                <div class="info-item">

                    <label>Platform</label>

                    <p>
                        <?php
                        echo htmlspecialchars(
                            $jobseeker['platform'] ?? 'Not provided'
                        );
                        ?>
                    </p>

                </div>


                <div class="info-item">

                    <label>Social Media</label>

                    <p>
                        <?php
                        echo htmlspecialchars(
                            $jobseeker['socialmedia_name'] ?? 'Not provided'
                        );
                        ?>
                    </p>

                </div>

            </div>

        </div>


        <!-- TRAINING -->

        <div class="info-section">

            <h3>Training</h3>

            <div class="info-grid">

                <div class="info-item">

                    <label>Training</label>

                    <p>
                        <?php
                        echo htmlspecialchars(
                            $jobseeker['training_name'] ?? 'Not provided'
                        );
                        ?>
                    </p>

                </div>


                <div class="info-item">

                    <label>Certificate</label>

                    <p>
                        <a href="<?php echo htmlspecialchars($jobseeker['certificate'] ?? 'Not provided'); ?>" target="_blank" class="document-btn">
                            View Certificate
                        </a>
                    </p>

                </div>

            </div>

        </div>


        <!-- DOCUMENTS -->

        <div class="info-section">

            <h3>Documents</h3>

            <div class="documents">

                <div class="document-item">

                    <label>Resume</label>

                    <?php if (!empty($jobseeker['Resume'])): ?>

                        <a
                            href="<?php echo htmlspecialchars($jobseeker['Resume']); ?>"
                            target="_blank"
                            class="document-btn">
                            View Resume
                        </a>

                    <?php else: ?>

                        <p>Not provided</p>

                    <?php endif; ?>

                </div>


                <div class="document-item">

                    <label>Citizenship</label>

                    <?php if (!empty($jobseeker['Citizenship'])): ?>

                        <a
                            href="<?php echo htmlspecialchars($jobseeker['Citizenship']); ?>"
                            target="_blank"
                            class="document-btn">
                            View Citizenship
                        </a>

                    <?php else: ?>

                        <p>Not provided</p>

                    <?php endif; ?>

                </div>

            </div>

        </div>

    </div>


    <!-- ACTION BUTTONS -->

    <div class="dialog-actions">

        <form method="POST">

            <input
                type="hidden"
                name="application_id"
                value="<?php echo $jobseeker['Application_id']; ?>">

            <input
                type="hidden"
                name="status"
                value="Declined">

            <button
                type="submit"
                class="decline-btn">

                Decline

            </button>

        </form>


        <form method="POST">

            <input
                type="hidden"
                name="application_id"
                value="<?php echo $jobseeker['Application_id']; ?>">

            <input
                type="hidden"
                name="status"
                value="Approved">

            <button
                type="submit"
                class="approve-btn">

                Approve

            </button>

        </form>

    </div>

</dialog>

<?php endif; ?>

                                        </td>


                                    </tr>


                                <?php } endwhile; ?>


                            <?php else: ?>


                                <tr>

                                    <td
                                        colspan="6"
                                        class="no-data">

                                        No applications found.

                                    </td>

                                </tr>


                            <?php endif; ?>


                        </tbody>


                    </table>


                </div>


            </div>


        </main>


    </div>


</body>

</html>