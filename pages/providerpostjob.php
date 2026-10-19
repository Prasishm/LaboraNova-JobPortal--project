<?php
session_start();
// Database connection
include '../database/conn.php';

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Check if job provider is logged in
if (!isset($_SESSION['jobprovider_id'])) {
    header("Location: logincompany.php");
    exit();
}

$jobprovider_id = (int)$_SESSION['jobprovider_id'];
$today = date('Y-m-d');

// Helper: check if this provider has already posted a job today
function hasPostedJobToday($conn, $jobprovider_id, $today)
{
    $jp_stmt = $conn->prepare("SELECT last_job_posted_date FROM jobprovider WHERE jobprovider_id = ?");
    if ($jp_stmt) {
        $jp_stmt->bind_param("i", $jobprovider_id);
        $jp_stmt->execute();
        $jp_res = $jp_stmt->get_result();
        $jp_row = $jp_res->fetch_assoc();
        $jp_stmt->close();

        if ($jp_row && $jp_row['last_job_posted_date'] === $today) {
            return true;
        }
    }

    $cnt_stmt = $conn->prepare("SELECT COUNT(*) AS cnt FROM job WHERE jobprovider_id = ? AND posted_date = ?");
    if ($cnt_stmt) {
        $cnt_stmt->bind_param("is", $jobprovider_id, $today);
        $cnt_stmt->execute();
        $cnt_res = $cnt_stmt->get_result();
        $cnt_row = $cnt_res->fetch_assoc();
        $cnt_stmt->close();

        if ($cnt_row && (int)$cnt_row['cnt'] >= 1) {
            return true;
        }
    }

    return false;
}

$daily_limit_reached = hasPostedJobToday($conn, $jobprovider_id, $today);

// Check if form is submitted
if ($_SERVER["REQUEST_METHOD"] == "POST") {

    $job_title       = trim($_POST['job_title'] ?? '');
    $job_description = trim($_POST['job_description'] ?? '');
    $no_of_opening   = intval($_POST['no_of_opening'] ?? 0);
    $skill_name      = trim($_POST['skill_name'] ?? '');
    $language        = trim($_POST['language'] ?? '');
    $job_location    = trim($_POST['job_location'] ?? '');
    $position        = trim($_POST['position'] ?? '');
    $salary          = trim($_POST['salary'] ?? '');
    $job_type        = trim($_POST['job_type'] ?? '');
    $qualification   = trim($_POST['qualification'] ?? '');
    $office_time     = trim($_POST['office_time'] ?? '');
    $due_date        = trim($_POST['due_date'] ?? '');
    $experience      = trim($_POST['experience'] ?? '');

    $parsedDueDate = DateTime::createFromFormat('Y-m-d', $due_date);

    // Validate number of openings
    if ($no_of_opening < 1) {
        $_SESSION['post_job_flash'] = ['type' => 'error', 'text' => 'Number of openings must be at least 1.'];
        header("Location: providerpostjob.php");
        exit();
    }

    // Validate deadline is valid and NOT in the past
    if (!$parsedDueDate || $parsedDueDate->format('Y-m-d') !== $due_date) {
        $_SESSION['post_job_flash'] = ['type' => 'error', 'text' => 'Please enter a valid application deadline date.'];
        header("Location: providerpostjob.php");
        exit();
    }

    if ($due_date < $today) {
        $_SESSION['post_job_flash'] = ['type' => 'error', 'text' => 'Job deadline cannot be set to a past date. Please select today or a future date.'];
        header("Location: providerpostjob.php");
        exit();
    }

    // Enforce 1 job per day limit atomically
    mysqli_begin_transaction($conn);
    try {
        $lock_stmt = $conn->prepare("SELECT last_job_posted_date FROM jobprovider WHERE jobprovider_id = ? FOR UPDATE");
        if (!$lock_stmt) {
            throw new RuntimeException('Prepare failed: ' . $conn->error);
        }
        $lock_stmt->bind_param("i", $jobprovider_id);
        $lock_stmt->execute();
        $lock_res = $lock_stmt->get_result();
        $provider_row = $lock_res->fetch_assoc();
        $lock_stmt->close();

        $already_posted = ($provider_row && $provider_row['last_job_posted_date'] === $today);

        if (!$already_posted) {
            $cnt_stmt = $conn->prepare("SELECT COUNT(*) AS cnt FROM job WHERE jobprovider_id = ? AND posted_date = ?");
            if (!$cnt_stmt) {
                throw new RuntimeException('Prepare failed: ' . $conn->error);
            }
            $cnt_stmt->bind_param("is", $jobprovider_id, $today);
            $cnt_stmt->execute();
            $cnt_res = $cnt_stmt->get_result();
            $cnt_row = $cnt_res->fetch_assoc();
            $cnt_stmt->close();
            $already_posted = ($cnt_row && (int)$cnt_row['cnt'] >= 1);
        }

        if ($already_posted) {
            mysqli_rollback($conn);
            $_SESSION['post_job_flash'] = ['type' => 'error', 'text' => 'Daily limit reached: You can only post 1 job per day. Please try again tomorrow.'];
            header("Location: providerpostjob.php");
            exit();
        }

        $sql = "INSERT INTO job (
            job_title,
            job_description,
            no_of_opening,
            jobprovider_id,
            skill_name,
            language,
            job_location,
            position,
            salary,
            job_type,
            qualification,
            office_time,
            due_date,
            posted_date,
            experience
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new RuntimeException('Prepare failed: ' . $conn->error);
        }

        $stmt->bind_param(
            "ssiisssssssssss",
            $job_title,
            $job_description,
            $no_of_opening,
            $jobprovider_id,
            $skill_name,
            $language,
            $job_location,
            $position,
            $salary,
            $job_type,
            $qualification,
            $office_time,
            $due_date,
            $today,
            $experience
        );

        if (!$stmt->execute()) {
            $err = $stmt->error;
            $stmt->close();
            throw new RuntimeException('Execute failed: ' . $err);
        }
        $stmt->close();

        $upd_stmt = $conn->prepare("UPDATE jobprovider SET last_job_posted_date = ? WHERE jobprovider_id = ?");
        if (!$upd_stmt) {
            throw new RuntimeException('Prepare failed: ' . $conn->error);
        }
        $upd_stmt->bind_param("si", $today, $jobprovider_id);
        if (!$upd_stmt->execute()) {
            $err = $upd_stmt->error;
            $upd_stmt->close();
            throw new RuntimeException('Execute failed: ' . $err);
        }
        $upd_stmt->close();

        mysqli_commit($conn);
        $_SESSION['post_job_flash'] = ['type' => 'success', 'text' => 'Job posted successfully! You can post another job tomorrow.'];
        header("Location: providerpostjob.php");
        exit();
    } catch (Throwable $e) {
        mysqli_rollback($conn);
        $_SESSION['post_job_flash'] = ['type' => 'error', 'text' => 'Failed to post job: ' . $e->getMessage()];
        header("Location: providerpostjob.php");
        exit();
    }
}

$post_job_flash = $_SESSION['post_job_flash'] ?? null;
unset($_SESSION['post_job_flash']);

$conn->close();

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Post New Job</title>

    <link rel="stylesheet" href="../css/providerpostjob.css">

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

            <a href="providerpostjob.php" class="nav-item active">
                <span>Post Job</span>
            </a>

            <a href="providerapplication.php" class="nav-item">
                <span>Applications</span>
            </a>

            <a href="providereditprofile.php" class="nav-item">
                <span>Edit Profile</span>
            </a>
        </nav>

        <div class="sidebar-bottom">

            <div class="provider-small">


                <div>
                    <strong><?php echo htmlspecialchars($_SESSION['company_name'] ?? 'Company'); ?></strong>
                    <small>Job Provider</small>
                </div>

            </div>

            <div class="logout"><a href="../pages/logincompany.php">Log out</a>
                </div>

        </div>

    </aside>


        <!-- MAIN -->

        <main class="main-content">


            <div class="top-header">

                <div>

                    <h1>
                        Post a New Job
                    </h1>

                    <p>
                        Create a new job vacancy and find suitable candidates.
                    </p>

                </div>




            </div>


            <!-- FORM -->

            <div class="form-card">

                <?php if ($post_job_flash): ?>
                    <div class="flash-banner <?php echo ($post_job_flash['type'] === 'success') ? 'flash-success' : 'flash-error'; ?>">
                        <?php echo htmlspecialchars($post_job_flash['text']); ?>
                    </div>
                <?php endif; ?>

                <?php if ($daily_limit_reached && (!$post_job_flash || $post_job_flash['type'] !== 'success')): ?>
                    <div class="flash-banner flash-warning">
                        <strong>Daily posting limit reached:</strong> You have already posted 1 job today (<?php echo htmlspecialchars($today); ?>). You can post your next job tomorrow.
                    </div>
                <?php endif; ?>

                <div class="card-header">

                    <h2>
                        Job Information
                    </h2>

                    <p>
                        Fill in the details of your job vacancy. (Limit: 1 job per day)
                    </p>

                </div>


                <form action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>" method="POST">
                    <fieldset <?php echo $daily_limit_reached ? 'disabled' : ''; ?> style="border: none; padding: 0; margin: 0;">

                    <div class="form-grid">

                        <!-- JOB TITLE -->
                        <div class="form-group">
                            <label for="jobTitle">Job Title</label>
                            <input
                                type="text"
                                id="jobTitle"
                                name="job_title"
                                placeholder="e.g. Frontend Developer"
                                required>
                        </div>

                        <!-- NUMBER OF OPENINGS -->
                        <div class="form-group">
                            <label for="openings">Number of Openings</label>
                            <input
                                type="number"
                                id="openings"
                                name="no_of_opening"
                                placeholder="e.g. 2"
                                min="1"
                                required>
                        </div>

                        <!-- SKILL -->
                        <div class="form-group">
                            <label for="skill">Required Skill</label>
                            <input
                                type="text"
                                id="skill"
                                name="skill_name"
                                placeholder="e.g. HTML, CSS, JavaScript"
                                required>
                        </div>

                        <!-- LANGUAGE -->
                        <div class="form-group">
                            <label for="language">Language</label>
                            <input
                                type="text"
                                id="language"
                                name="language"
                                placeholder="e.g. English, Nepali"
                                required>
                        </div>

                        <!-- JOB LOCATION -->
                        <div class="form-group">
                            <label for="location">Job Location</label>
                            <input
                                type="text"
                                id="location"
                                name="job_location"
                                placeholder="e.g. Kathmandu, Nepal"
                                required>
                        </div>

                        <!-- POSITION -->
                        <div class="form-group">
                            <label for="position">Position</label>
                            <input
                                type="text"
                                id="position"
                                name="position"
                                placeholder="e.g. Junior Developer"
                                required>
                        </div>

                        <!-- SALARY -->
                        <div class="form-group">
                            <label for="salary">Salary</label>
                            <input
                                type="text"
                                id="salary"
                                name="salary"
                                placeholder="e.g. Rs. 30,000"
                                required>
                        </div>

                        <!-- JOB TYPE -->
                        <div class="form-group">
                            <label for="jobType">Job Type</label>
                            <select id="jobType" name="job_type" required>
                                <option value="">Select Job Type</option>
                                <option value="Full-time">Full-time</option>
                                <option value="Part-time">Part-time</option>
                                <option value="Contract">Contract</option>
                                <option value="Internship">Internship</option>
                            </select>
                        </div>

                        <!-- QUALIFICATION -->
                        <div class="form-group">
                            <label for="qualification">Qualification</label>
                            <input
                                type="text"
                                id="qualification"
                                name="qualification"
                                placeholder="e.g. Bachelor's in Computer Science"
                                required>
                        </div>

                        <!-- OFFICE TIME -->
                        <div class="form-group">
                            <label for="officeTime">Office Time</label>
                            <input
                                type="text"
                                id="officeTime"
                                name="office_time"
                                placeholder="e.g. 10:00 AM - 5:00 PM"
                                required>
                        </div>

                        <!-- DEADLINE -->
                        <div class="form-group">
                            <label for="dueDate">Application Deadline</label>
                            <input
                                type="date"
                                id="dueDate"
                                name="due_date"
                                min="<?php echo date('Y-m-d'); ?>"
                                required>
                        </div>

                        <!-- EXPERIENCE -->
                        <div class="form-group">
                            <label for="experience">Experience</label>
                            <input
                                type="text"
                                id="experience"
                                name="experience"
                                placeholder="e.g. 1-2 years"
                                required>
                        </div>

                        <!-- JOB DESCRIPTION -->
                        <div class="form-group full">
                            <label for="description">Job Description</label>
                            <textarea
                                id="description"
                                name="job_description"
                                placeholder="Describe the job responsibilities, requirements and other details..."
                                required></textarea>
                        </div>

                    </div>

                    <!-- HIDDEN SYSTEM FIELDS -->
                 

                    <div class="form-actions">

                        <button
                            type="reset"
                            class="cancel-btn">
                            Clear
                        </button>

                        <button
                            type="submit"
                            class="primary-btn">
                            Post Job
                        </button>

                    </div>

                    </fieldset>
                </form>

            </div>

        </main>

    </div>

</body>

</html>