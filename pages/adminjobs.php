<?php
session_start();
include "../database/conn.php";
include "../database/cleanup_jobs.php";

if (!isset($_SESSION['admin_id'])) {
    header("Location: logincompany.php");
    exit();
}

// Auto-delete any jobs whose openings are 0 or deadline has passed
cleanupExpiredAndFilledJobs($conn);

// Handle Delete Job
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_job'])) {
    $deleteJobId = intval($_POST['job_id'] ?? 0);
    $returnProviderId = intval($_POST['return_provider_id'] ?? 0);
    $redirectUrl = ($returnProviderId > 0)
        ? "adminprovider.php?view_id=" . $returnProviderId
        : "adminjobs.php";

    if ($deleteJobId <= 0) {
        $_SESSION['admin_flash'] = ['type' => 'error', 'text' => 'Invalid job selected for deletion.'];
    } else {
        mysqli_begin_transaction($conn);
        try {
            $chk_stmt = mysqli_prepare($conn, "SELECT job_id, job_title FROM job WHERE job_id = ?");
            mysqli_stmt_bind_param($chk_stmt, "i", $deleteJobId);
            mysqli_stmt_execute($chk_stmt);
            $chk_res = mysqli_stmt_get_result($chk_stmt);
            $job_row = mysqli_fetch_assoc($chk_res);
            mysqli_stmt_close($chk_stmt);

            if (!$job_row) {
                mysqli_rollback($conn);
                $_SESSION['admin_flash'] = ['type' => 'error', 'text' => 'Job not found.'];
            } else {
                // Delete associated applications first
                $del_app_stmt = mysqli_prepare($conn, "DELETE FROM application WHERE job_id = ?");
                mysqli_stmt_bind_param($del_app_stmt, "i", $deleteJobId);
                mysqli_stmt_execute($del_app_stmt);
                mysqli_stmt_close($del_app_stmt);

                // Delete the job
                $del_job_stmt = mysqli_prepare($conn, "DELETE FROM job WHERE job_id = ?");
                mysqli_stmt_bind_param($del_job_stmt, "i", $deleteJobId);
                mysqli_stmt_execute($del_job_stmt);
                mysqli_stmt_close($del_job_stmt);

                mysqli_commit($conn);
                $_SESSION['admin_flash'] = ['type' => 'success', 'text' => "Job \"" . $job_row['job_title'] . "\" deleted successfully."];
            }
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            $_SESSION['admin_flash'] = ['type' => 'error', 'text' => 'Failed to delete job: ' . $e->getMessage()];
        }
    }

    header("Location: " . $redirectUrl);
    exit();
}

$admin_flash = $_SESSION['admin_flash'] ?? null;
unset($_SESSION['admin_flash']);

$today = date('Y-m-d');

// Fetch single job details for modal
$selectedJob = null;
if (isset($_GET['view_id'])) {
    $viewJobId = (int)$_GET['view_id'];

    $detailSql = "
        SELECT
            j.*,
            jp.company_name,
            jp.email AS provider_email,
            jp.phone AS provider_phone,
            (SELECT COUNT(*) FROM application WHERE job_id = j.job_id) AS total_applicants
        FROM job j
        INNER JOIN jobprovider jp ON j.jobprovider_id = jp.jobprovider_id
        WHERE j.job_id = ?
    ";

    $dstmt = mysqli_prepare($conn, $detailSql);
    if ($dstmt) {
        mysqli_stmt_bind_param($dstmt, "i", $viewJobId);
        mysqli_stmt_execute($dstmt);
        $dres = mysqli_stmt_get_result($dstmt);
        if ($dres && mysqli_num_rows($dres) > 0) {
            $selectedJob = mysqli_fetch_assoc($dres);
        }
        mysqli_stmt_close($dstmt);
    }
}

// Fetch all jobs
$sql = "
    SELECT
        j.*,
        jp.company_name,
        jp.email AS provider_email,
        (SELECT COUNT(*) FROM application WHERE job_id = j.job_id) AS total_applicants
    FROM job j
    INNER JOIN jobprovider jp ON j.jobprovider_id = jp.jobprovider_id
    ORDER BY j.job_id DESC
";

$result = mysqli_query($conn, $sql);
if (!$result) {
    die("Database query failed: " . mysqli_error($conn));
}

$jobs = [];
$stats = [
    'total' => 0,
    'live' => 0,
    'closing' => 0,
    'applicants' => 0,
];

while ($row = mysqli_fetch_assoc($result)) {
    $jobs[] = $row;
    $stats['total']++;
    $stats['applicants'] += (int)$row['total_applicants'];

    $dueDate = $row['due_date'];
    if ($dueDate >= $today) {
        $diffDays = (strtotime($dueDate) - strtotime($today)) / (60 * 60 * 24);
        if ($diffDays <= 3) {
            $stats['closing']++;
        } else {
            $stats['live']++;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Posted Jobs - LaboraNova Admin</title>
    <link rel="stylesheet" href="../css/admin.css">
</head>

<body>

<div class="main">

    <!-- ================= LEFT SIDEBAR ================= -->
    <div class="left">
        <nav>
            <div class="top">
                <img class="img-top" src="../assets/lavoranovaaa.png" alt="LABORANOVA">
            </div>

            <div class="center">
                <a href="admin.php">
                    Jobseeker
                </a>

                <a href="adminprovider.php">
                    Job Provider
                </a>

                <a href="adminjobs.php" class="active">
                    Jobs
                </a>

                <a href="adminapplications.php">
                    Applications
                </a>
            </div>

            <a href="../pages/landing.php" class="logout">
                Log out
            </a>
        </nav>
    </div>

    <!-- ================= RIGHT CONTENT ================= -->
    <div class="right">

        <!-- SUMMARY STATS -->
        <div class="admin-stats-grid">
            <div class="admin-stat-card">
                <span class="admin-stat-label">Total Jobs Posted</span>
                <strong class="admin-stat-value"><?php echo $stats['total']; ?></strong>
            </div>
            <div class="admin-stat-card stat-approved">
                <span class="admin-stat-label">Live Jobs</span>
                <strong class="admin-stat-value"><?php echo $stats['live']; ?></strong>
            </div>
            <div class="admin-stat-card stat-pending">
                <span class="admin-stat-label">Closing Soon</span>
                <strong class="admin-stat-value"><?php echo $stats['closing']; ?></strong>
            </div>
            <div class="admin-stat-card">
                <span class="admin-stat-label">Total Applicants</span>
                <strong class="admin-stat-value"><?php echo $stats['applicants']; ?></strong>
            </div>
        </div>

        <div class="content-card">
            <?php if ($admin_flash): ?>
                <div class="alert-banner <?php echo ($admin_flash['type'] === 'success') ? 'alert-success' : 'alert-error'; ?>">
                    <?php echo htmlspecialchars($admin_flash['text']); ?>
                </div>
            <?php endif; ?>

            <h2 class="card-title-standard">
                All Posted Jobs (<?php echo $stats['total']; ?>)
            </h2>

            <div class="table-responsive">
                <table class="simple-table">
                    <thead>
                        <tr>
                            <th>JOB TITLE</th>
                            <th>COMPANY</th>
                            <th>TYPE &amp; LOCATION</th>
                            <th>SALARY</th>
                            <th>APPLICANTS</th>
                            <th>DEADLINE</th>
                            <th>STATUS</th>
                            <th>ACTIONS</th>
                        </tr>
                    </thead>

                    <tbody>
                    <?php
                    if ($stats['total'] > 0) {
                        foreach ($jobs as $row) {
                            $jobId = (int)$row['job_id'];
                            $dueDate = $row['due_date'];
                            if ($dueDate < $today) {
                                $statusClass = 'status-declined';
                                $statusLabel = 'Expired';
                            } else {
                                $diffDays = (strtotime($dueDate) - strtotime($today)) / (60 * 60 * 24);
                                if ($diffDays <= 3) {
                                    $statusClass = 'status-pending';
                                    $statusLabel = 'Closing Soon';
                                } else {
                                    $statusClass = 'status-approved';
                                    $statusLabel = 'Live';
                                }
                            }
                            $companyInitial = strtoupper(substr($row['company_name'] ?? 'C', 0, 1));
                    ?>
                            <tr>
                                <!-- JOB TITLE -->
                                <td>
                                    <strong><?php echo htmlspecialchars($row['job_title']); ?></strong>
                                    <small style="display: block; color: #64748b; font-size: 12px; margin-top: 2px;">
                                        <?php echo htmlspecialchars($row['position']); ?> &bull; <?php echo (int)$row['no_of_opening']; ?> opening(s)
                                    </small>
                                </td>

                                <!-- COMPANY -->
                                <td>
                                    <div class="table-user-cell">
                                        <div class="user-avatar-circle" style="width: 36px; height: 36px; min-width: 36px; font-size: 12px;">
                                            <?php echo $companyInitial; ?>
                                        </div>
                                        <div>
                                            <strong><?php echo htmlspecialchars($row['company_name']); ?></strong>
                                            <small style="display: block; color: #64748b; font-size: 12px; margin-top: 2px;">
                                                <?php echo htmlspecialchars($row['provider_email']); ?>
                                            </small>
                                        </div>
                                    </div>
                                </td>

                                <!-- TYPE & LOCATION -->
                                <td>
                                    <strong><?php echo htmlspecialchars($row['job_type']); ?></strong>
                                    <small style="display: block; color: #64748b; font-size: 12px; margin-top: 2px;">
                                        <?php echo htmlspecialchars($row['job_location']); ?>
                                    </small>
                                </td>

                                <!-- SALARY -->
                                <td>
                                    Rs. <?php echo number_format((float)$row['salary'], 2); ?>
                                </td>

                                <!-- APPLICANTS -->
                                <td>
                                    <?php echo (int)$row['total_applicants']; ?> applicant(s)
                                </td>

                                <!-- DEADLINE -->
                                <td>
                                    <?php echo htmlspecialchars($dueDate); ?>
                                    <?php if (!empty($row['posted_date'])): ?>
                                        <small style="display: block; color: #64748b; font-size: 11px; margin-top: 2px;">
                                            Posted: <?php echo htmlspecialchars($row['posted_date']); ?>
                                        </small>
                                    <?php endif; ?>
                                </td>

                                <!-- STATUS -->
                                <td>
                                    <span class="status-badge <?php echo $statusClass; ?>">
                                        <?php echo $statusLabel; ?>
                                    </span>
                                </td>

                                <!-- ACTIONS -->
                                <td>
                                    <div class="action-buttons">
                                        <a href="adminjobs.php?view_id=<?php echo $jobId; ?>" class="btn-table-view">
                                            View
                                        </a>
                                        <form method="POST" style="display: inline;" onsubmit="return confirm('Are you sure you want to delete this job? All applications for this job will also be deleted.');">
                                            <input type="hidden" name="job_id" value="<?php echo $jobId; ?>">
                                            <button type="submit" name="delete_job" class="btn-table-delete">
                                                Delete
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                    <?php
                        }
                    } else {
                    ?>
                        <tr>
                            <td colspan="8" style="text-align:center; padding: 30px; color: #64748b;">
                                No jobs have been posted yet.
                            </td>
                        </tr>
                    <?php
                    }
                    ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- ================= JOB DETAILS MODAL ================= -->
<?php if ($selectedJob != null):
    $companyInitial = strtoupper(substr($selectedJob['company_name'] ?? 'C', 0, 1));
    $dueDate = $selectedJob['due_date'];
    if ($dueDate < $today) {
        $statusClass = 'status-declined';
        $statusLabel = 'Expired';
    } else {
        $diffDays = (strtotime($dueDate) - strtotime($today)) / (60 * 60 * 24);
        if ($diffDays <= 3) {
            $statusClass = 'status-pending';
            $statusLabel = 'Closing Soon';
        } else {
            $statusClass = 'status-approved';
            $statusLabel = 'Live';
        }
    }
?>
<div class="modal-overlay" style="display: flex;">
    <div class="modal-box" style="width: 720px;">
        <div class="modal-header">
            <h2>Job Posting Details</h2>
            <a href="adminjobs.php" class="modal-close">&times;</a>
        </div>

        <div class="profile-section" style="justify-content: space-between; flex-wrap: wrap;">
            <div style="display: flex; align-items: center; gap: 15px;">
                <div class="profile-placeholder">
                    <?php echo $companyInitial; ?>
                </div>
                <div>
                    <h3><?php echo htmlspecialchars($selectedJob['job_title']); ?></h3>
                    <p>
                        Posted by <strong><?php echo htmlspecialchars($selectedJob['company_name']); ?></strong>
                        &bull; <?php echo (int)$selectedJob['total_applicants']; ?> applicant(s)
                    </p>
                </div>
            </div>
            <span class="status-badge <?php echo $statusClass; ?>" style="font-size: 13px; padding: 6px 14px;">
                <?php echo $statusLabel; ?>
            </span>
        </div>

        <div class="details-container">
            <div class="detail-item">
                <span>Company Name</span>
                <strong><?php echo htmlspecialchars($selectedJob['company_name']); ?></strong>
            </div>

            <div class="detail-item">
                <span>Provider Contact</span>
                <strong><?php echo htmlspecialchars($selectedJob['provider_email']); ?> &bull; <?php echo htmlspecialchars($selectedJob['provider_phone']); ?></strong>
            </div>

            <div class="detail-item">
                <span>Position</span>
                <strong><?php echo htmlspecialchars($selectedJob['position']); ?></strong>
            </div>

            <div class="detail-item">
                <span>Job Type</span>
                <strong><?php echo htmlspecialchars($selectedJob['job_type']); ?></strong>
            </div>

            <div class="detail-item">
                <span>Location</span>
                <strong><?php echo htmlspecialchars($selectedJob['job_location']); ?></strong>
            </div>

            <div class="detail-item">
                <span>Salary</span>
                <strong>Rs. <?php echo number_format((float)$selectedJob['salary'], 2); ?></strong>
            </div>

            <div class="detail-item">
                <span>Number of Openings</span>
                <strong><?php echo (int)$selectedJob['no_of_opening']; ?></strong>
            </div>

            <div class="detail-item">
                <span>Experience</span>
                <strong><?php echo htmlspecialchars($selectedJob['experience']); ?></strong>
            </div>

            <div class="detail-item">
                <span>Qualification</span>
                <strong><?php echo htmlspecialchars($selectedJob['qualification']); ?></strong>
            </div>

            <div class="detail-item">
                <span>Required Skill</span>
                <strong><?php echo htmlspecialchars(!empty($selectedJob['skill_name']) ? $selectedJob['skill_name'] : 'N/A'); ?></strong>
            </div>

            <div class="detail-item">
                <span>Language</span>
                <strong><?php echo htmlspecialchars($selectedJob['language']); ?></strong>
            </div>

            <div class="detail-item">
                <span>Office Time</span>
                <strong><?php echo htmlspecialchars($selectedJob['office_time']); ?></strong>
            </div>

            <div class="detail-item">
                <span>Posted Date</span>
                <strong><?php echo !empty($selectedJob['posted_date']) ? htmlspecialchars($selectedJob['posted_date']) : 'N/A'; ?></strong>
            </div>

            <div class="detail-item">
                <span>Application Deadline</span>
                <strong><?php echo htmlspecialchars($selectedJob['due_date']); ?></strong>
            </div>

            <div class="detail-item" style="grid-column: 1 / -1;">
                <span>Job Description</span>
                <p style="font-size: 14px; color: #334155; line-height: 1.6; margin-top: 4px;">
                    <?php echo nl2br(htmlspecialchars($selectedJob['job_description'])); ?>
                </p>
            </div>
        </div>

        <div class="modal-footer" style="gap: 10px;">
            <form method="POST" style="display: inline;" onsubmit="return confirm('Are you sure you want to delete this job? All applications for this job will also be deleted.');">
                <input type="hidden" name="job_id" value="<?php echo (int)$selectedJob['job_id']; ?>">
                <button type="submit" name="delete_job" class="btn-table-delete" style="padding: 9px 18px; font-size: 14px;">
                    Delete Job
                </button>
            </form>
            <a href="adminjobs.php" class="close-button">
                Close
            </a>
        </div>
    </div>
</div>
<?php endif; ?>

</body>
</html>
