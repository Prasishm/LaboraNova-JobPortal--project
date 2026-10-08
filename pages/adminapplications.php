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

$allowedStatuses = ['Pending', 'Approved', 'Declined'];
$statusFilter = $_GET['status'] ?? 'All';
if ($statusFilter !== 'All' && !in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = 'All';
}

// Fetch status counts
$stats = [
    'All' => 0,
    'Pending' => 0,
    'Approved' => 0,
    'Declined' => 0,
];

$statsSql = "
    SELECT app_status, COUNT(*) AS cnt
    FROM application
    GROUP BY app_status
";
$statsRes = mysqli_query($conn, $statsSql);
if ($statsRes) {
    while ($srow = mysqli_fetch_assoc($statsRes)) {
        $st = $srow['app_status'] ?? '';
        $cnt = (int)$srow['cnt'];
        $stats['All'] += $cnt;
        if (isset($stats[$st])) {
            $stats[$st] = $cnt;
        }
    }
}

// Fetch single application details for modal
$selectedApplication = null;
if (isset($_GET['view_id'])) {
    $viewId = (int)$_GET['view_id'];

    $detailSql = "
        SELECT
            a.Application_id,
            a.application_date,
            a.app_status,
            a.company_name AS app_company_name,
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
            js.profile_image,
            s.skill_name,
            t.training_name,
            t.certificate,
            j.job_id,
            j.job_title,
            j.job_location,
            j.job_type,
            j.position,
            j.salary,
            j.due_date,
            jp.jobprovider_id,
            jp.company_name AS provider_company_name,
            jp.email AS provider_email,
            jp.phone AS provider_phone
        FROM application a
        INNER JOIN jobseeker js ON a.jobseeker_id = js.jobseeker_id
        INNER JOIN job j ON a.job_id = j.job_id
        INNER JOIN jobprovider jp ON j.jobprovider_id = jp.jobprovider_id
        LEFT JOIN skill s ON js.skill_id = s.skill_id
        LEFT JOIN training t ON js.training_id = t.training_id
        WHERE a.Application_id = ?
    ";

    $dstmt = mysqli_prepare($conn, $detailSql);
    if ($dstmt) {
        mysqli_stmt_bind_param($dstmt, "i", $viewId);
        mysqli_stmt_execute($dstmt);
        $dres = mysqli_stmt_get_result($dstmt);
        if ($dres && mysqli_num_rows($dres) > 0) {
            $selectedApplication = mysqli_fetch_assoc($dres);
        }
        mysqli_stmt_close($dstmt);
    }
}

// Fetch all applications (with optional status filter)
$sql = "
    SELECT
        a.Application_id,
        a.application_date,
        a.app_status,
        a.company_name AS app_company_name,
        js.jobseeker_id,
        js.Full_name,
        js.email,
        js.phone,
        j.job_id,
        j.job_title,
        j.job_location,
        j.job_type,
        jp.company_name AS provider_company_name
    FROM application a
    INNER JOIN jobseeker js ON a.jobseeker_id = js.jobseeker_id
    INNER JOIN job j ON a.job_id = j.job_id
    INNER JOIN jobprovider jp ON j.jobprovider_id = jp.jobprovider_id
";

if ($statusFilter !== 'All') {
    $sql .= " WHERE a.app_status = ? ";
}

$sql .= " ORDER BY a.Application_id DESC";

$stmt = mysqli_prepare($conn, $sql);
if (!$stmt) {
    die("Database query failed: " . mysqli_error($conn));
}

if ($statusFilter !== 'All') {
    mysqli_stmt_bind_param($stmt, "s", $statusFilter);
}

mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$totalDisplayed = mysqli_num_rows($result);

function statusBadgeClass($status) {
    switch ($status) {
        case 'Approved':
            return 'status-approved';
        case 'Declined':
            return 'status-declined';
        default:
            return 'status-pending';
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>All Applications - LaboraNova Admin</title>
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

                <a href="adminjobs.php">
                    Jobs
                </a>

                <a href="adminapplications.php" class="active">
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
                <span class="admin-stat-label">Total Applications</span>
                <strong class="admin-stat-value"><?php echo $stats['All']; ?></strong>
            </div>
            <div class="admin-stat-card stat-pending">
                <span class="admin-stat-label">Pending</span>
                <strong class="admin-stat-value"><?php echo $stats['Pending']; ?></strong>
            </div>
            <div class="admin-stat-card stat-approved">
                <span class="admin-stat-label">Approved</span>
                <strong class="admin-stat-value"><?php echo $stats['Approved']; ?></strong>
            </div>
            <div class="admin-stat-card stat-declined">
                <span class="admin-stat-label">Declined</span>
                <strong class="admin-stat-value"><?php echo $stats['Declined']; ?></strong>
            </div>
        </div>

        <div class="content-card">
            <div class="card-header-flex">
                <h2 class="card-title-standard" style="margin-bottom: 0;">
                    All Applications (<?php echo $totalDisplayed; ?>)
                </h2>

                <div class="filter-tabs">
                    <?php foreach (['All', 'Pending', 'Approved', 'Declined'] as $tab): ?>
                        <a
                            href="adminapplications.php<?php echo $tab === 'All' ? '' : '?status=' . urlencode($tab); ?>"
                            class="filter-tab <?php echo ($statusFilter === $tab) ? 'active' : ''; ?>"
                        >
                            <?php echo htmlspecialchars($tab); ?> (<?php echo $stats[$tab]; ?>)
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="table-responsive">
                <table class="simple-table">
                    <thead>
                        <tr>
                            <th>APPLICANT</th>
                            <th>JOB TITLE</th>
                            <th>COMPANY</th>
                            <th>APPLIED DATE</th>
                            <th>STATUS</th>
                            <th>ACTIONS</th>
                        </tr>
                    </thead>

                    <tbody>
                    <?php
                    if ($totalDisplayed > 0) {
                        while ($row = mysqli_fetch_assoc($result)) {
                            $appId = (int)$row['Application_id'];
                            $name = $row['Full_name'];
                            $email = $row['email'];
                            $initial = strtoupper(substr($name, 0, 1));
                            $company = !empty($row['provider_company_name']) ? $row['provider_company_name'] : $row['app_company_name'];
                            $status = !empty($row['app_status']) ? $row['app_status'] : 'Pending';
                            $badgeClass = statusBadgeClass($status);
                            $viewUrl = "adminapplications.php?view_id={$appId}" . ($statusFilter !== 'All' ? "&status=" . urlencode($statusFilter) : "");
                    ?>
                            <tr>
                                <!-- APPLICANT -->
                                <td>
                                    <div class="table-user-cell">
                                        <div class="user-avatar-circle">
                                            <?php echo $initial; ?>
                                        </div>
                                        <div>
                                            <strong><?php echo htmlspecialchars($name); ?></strong>
                                            <small style="display: block; color: #64748b; font-size: 12px; margin-top: 2px;">
                                                <?php echo htmlspecialchars($email); ?>
                                            </small>
                                        </div>
                                    </div>
                                </td>

                                <!-- JOB TITLE -->
                                <td>
                                    <strong><?php echo htmlspecialchars($row['job_title']); ?></strong>
                                    <small style="display: block; color: #64748b; font-size: 12px; margin-top: 2px;">
                                        <?php echo htmlspecialchars($row['job_location']); ?> &bull; <?php echo htmlspecialchars($row['job_type']); ?>
                                    </small>
                                </td>

                                <!-- COMPANY -->
                                <td>
                                    <?php echo htmlspecialchars($company); ?>
                                </td>

                                <!-- APPLIED DATE -->
                                <td>
                                    <?php echo date("M d, Y", strtotime($row['application_date'])); ?>
                                </td>

                                <!-- STATUS -->
                                <td>
                                    <span class="status-badge <?php echo $badgeClass; ?>">
                                        <?php echo htmlspecialchars($status); ?>
                                    </span>
                                </td>

                                <!-- ACTION -->
                                <td>
                                    <a href="<?php echo htmlspecialchars($viewUrl); ?>" class="btn-table-view">
                                        View
                                    </a>
                                </td>
                            </tr>
                    <?php
                        }
                    } else {
                    ?>
                        <tr>
                            <td colspan="6" style="text-align:center; padding: 30px; color: #64748b;">
                                No applications found<?php echo ($statusFilter !== 'All') ? ' with status "' . htmlspecialchars($statusFilter) . '"' : ''; ?>.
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

<!-- ================= APPLICATION DETAILS MODAL ================= -->
<?php if ($selectedApplication != null) {
    $pImg = $selectedApplication['profile_image'] ?? '';
    $pImgSrc = !empty($pImg) ? (strpos($pImg, '../') === 0 ? $pImg : '../' . $pImg) : '';
    $initial = strtoupper(substr($selectedApplication['Full_name'] ?? 'A', 0, 1));
    $status = !empty($selectedApplication['app_status']) ? $selectedApplication['app_status'] : 'Pending';
    $badgeClass = statusBadgeClass($status);
    $closeUrl = "adminapplications.php" . ($statusFilter !== 'All' ? "?status=" . urlencode($statusFilter) : "");
?>
<div class="modal-overlay" style="display: flex;">
    <div class="modal-box" style="width: 720px;">
        <div class="modal-header">
            <h2>Application Details (#<?php echo (int)$selectedApplication['Application_id']; ?>)</h2>
            <a href="<?php echo htmlspecialchars($closeUrl); ?>" class="modal-close">&times;</a>
        </div>

        <!-- APPLICANT HEADER -->
        <div class="profile-section" style="justify-content: space-between; flex-wrap: wrap;">
            <div style="display: flex; align-items: center; gap: 15px;">
                <?php if (!empty($pImgSrc)) { ?>
                    <img src="<?php echo htmlspecialchars($pImgSrc); ?>" class="profile-image" alt="Profile Image">
                <?php } else { ?>
                    <div class="profile-placeholder">
                        <?php echo $initial; ?>
                    </div>
                <?php } ?>

                <div>
                    <h3><?php echo htmlspecialchars($selectedApplication['Full_name']); ?></h3>
                    <p>Applied for <strong><?php echo htmlspecialchars($selectedApplication['job_title']); ?></strong> at <strong><?php echo htmlspecialchars($selectedApplication['provider_company_name']); ?></strong></p>
                </div>
            </div>

            <span class="status-badge <?php echo $badgeClass; ?>" style="font-size: 13px; padding: 6px 14px;">
                <?php echo htmlspecialchars($status); ?>
            </span>
        </div>

        <!-- JOB & APPLICATION INFO -->
        <div class="documents-section" style="margin-top: 0; margin-bottom: 20px;">
            <h3>Job &amp; Company Information</h3>
            <div class="details-container">
                <div class="detail-item">
                    <span>Job Title</span>
                    <strong><?php echo htmlspecialchars($selectedApplication['job_title']); ?></strong>
                </div>

                <div class="detail-item">
                    <span>Company</span>
                    <strong><?php echo htmlspecialchars($selectedApplication['provider_company_name']); ?></strong>
                </div>

                <div class="detail-item">
                    <span>Location</span>
                    <strong><?php echo htmlspecialchars($selectedApplication['job_location']); ?></strong>
                </div>

                <div class="detail-item">
                    <span>Job Type / Position</span>
                    <strong><?php echo htmlspecialchars($selectedApplication['job_type'] . ' — ' . $selectedApplication['position']); ?></strong>
                </div>

                <div class="detail-item">
                    <span>Salary</span>
                    <strong>Rs. <?php echo number_format((float)$selectedApplication['salary'], 2); ?></strong>
                </div>

                <div class="detail-item">
                    <span>Applied Date</span>
                    <strong><?php echo date("M d, Y", strtotime($selectedApplication['application_date'])); ?></strong>
                </div>

                <div class="detail-item">
                    <span>Provider Email</span>
                    <strong><?php echo htmlspecialchars($selectedApplication['provider_email']); ?></strong>
                </div>

                <div class="detail-item">
                    <span>Provider Phone</span>
                    <strong><?php echo htmlspecialchars($selectedApplication['provider_phone']); ?></strong>
                </div>
            </div>
        </div>

        <!-- APPLICANT DETAILS -->
        <div class="documents-section" style="margin-top: 0;">
            <h3>Applicant Information</h3>
            <div class="details-container">
                <div class="detail-item">
                    <span>Full Name</span>
                    <strong><?php echo htmlspecialchars($selectedApplication['Full_name']); ?></strong>
                </div>

                <div class="detail-item">
                    <span>Email</span>
                    <strong><?php echo htmlspecialchars($selectedApplication['email']); ?></strong>
                </div>

                <div class="detail-item">
                    <span>Phone</span>
                    <strong><?php echo htmlspecialchars($selectedApplication['phone']); ?></strong>
                </div>

                <div class="detail-item">
                    <span>Address</span>
                    <strong><?php echo htmlspecialchars(!empty($selectedApplication['address']) ? $selectedApplication['address'] : 'N/A'); ?></strong>
                </div>

                <div class="detail-item">
                    <span>Education</span>
                    <strong><?php echo htmlspecialchars(!empty($selectedApplication['education']) ? $selectedApplication['education'] : 'N/A'); ?></strong>
                </div>

                <div class="detail-item">
                    <span>Experience</span>
                    <strong><?php echo htmlspecialchars(!empty($selectedApplication['experience']) ? $selectedApplication['experience'] : 'N/A'); ?></strong>
                </div>

                <div class="detail-item" style="grid-column: 1 / -1;">
                    <span>Skills</span>
                    <strong><?php echo htmlspecialchars(!empty($selectedApplication['skill_name']) ? $selectedApplication['skill_name'] : 'N/A'); ?></strong>
                </div>

                <?php if (!empty($selectedApplication['training_name'])) { ?>
                <div class="detail-item" style="grid-column: 1 / -1;">
                    <span>Training</span>
                    <strong><?php echo htmlspecialchars($selectedApplication['training_name']); ?></strong>
                </div>
                <?php } ?>
            </div>
        </div>

        <!-- DOCUMENTS -->
        <div class="documents-section">
            <h3>Applicant Documents</h3>

            <div class="document-item">
                <span>Resume</span>
                <?php
                $resPath = $selectedApplication['Resume'] ?? '';
                $resHref = !empty($resPath) ? (strpos($resPath, '../') === 0 ? $resPath : '../' . $resPath) : '';
                if (!empty($resHref)) {
                ?>
                    <a href="<?php echo htmlspecialchars($resHref); ?>" target="_blank" class="doc-btn">View Resume</a>
                <?php } else { ?>
                    <strong>N/A</strong>
                <?php } ?>
            </div>

            <div class="document-item">
                <span>Citizenship</span>
                <?php
                $citPath = $selectedApplication['Citizenship'] ?? '';
                $citHref = !empty($citPath) ? (strpos($citPath, '../') === 0 ? $citPath : '../' . $citPath) : '';
                if (!empty($citHref)) {
                ?>
                    <a href="<?php echo htmlspecialchars($citHref); ?>" target="_blank" class="doc-btn">View Citizenship</a>
                <?php } else { ?>
                    <strong>N/A</strong>
                <?php } ?>
            </div>

            <?php if (!empty($selectedApplication['certificate'])) {
                $certPath = $selectedApplication['certificate'];
                $certHref = (strpos($certPath, '../') === 0 ? $certPath : '../' . $certPath);
            ?>
            <div class="document-item">
                <span>Training Certificate</span>
                <a href="<?php echo htmlspecialchars($certHref); ?>" target="_blank" class="doc-btn">View Certificate</a>
            </div>
            <?php } ?>
        </div>

        <div class="modal-footer">
            <a href="<?php echo htmlspecialchars($closeUrl); ?>" class="close-button">
                Close
            </a>
        </div>
    </div>
</div>
<?php } ?>

</body>
</html>
