<?php
session_start();
include '../database/conn.php';

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Check if job provider is logged in
if (!isset($_SESSION['company_name']) && !isset($_SESSION['jobprovider_id'])) {
    header("Location: logincompany.php");
    exit();
}

$company_name = $_SESSION['company_name'] ?? 'Company';
$jobprovider_id = $_SESSION['jobprovider_id'] ?? null;

// Retrieve jobprovider_id if missing in session
if (!$jobprovider_id && !empty($company_name)) {
    $stmt = mysqli_prepare($conn, "SELECT jobprovider_id FROM jobprovider WHERE company_name = ?");
    mysqli_stmt_bind_param($stmt, "s", $company_name);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    if ($row = mysqli_fetch_assoc($res)) {
        $jobprovider_id = (int)$row['jobprovider_id'];
        $_SESSION['jobprovider_id'] = $jobprovider_id;
    }
    mysqli_stmt_close($stmt);
}

$job_id = intval($_GET['job_id'] ?? $_POST['job_id'] ?? 0);

if ($job_id <= 0 || !$jobprovider_id) {
    $_SESSION['provider_flash'] = ['type' => 'error', 'text' => 'Invalid job specified.'];
    header("Location: providerhome.php");
    exit();
}

// Fetch existing job and verify ownership
$fetch_sql = "SELECT * FROM job WHERE job_id = ? AND jobprovider_id = ?";
$fetch_stmt = $conn->prepare($fetch_sql);
$fetch_stmt->bind_param("ii", $job_id, $jobprovider_id);
$fetch_stmt->execute();
$job_result = $fetch_stmt->get_result();
$job = $job_result->fetch_assoc();
$fetch_stmt->close();

if (!$job) {
    $_SESSION['provider_flash'] = ['type' => 'error', 'text' => 'Job not found or access denied.'];
    header("Location: providerhome.php");
    exit();
}

$error_message = '';

// Handle form submission
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['update_job'])) {

    $job_title       = trim($_POST['job_title'] ?? '');
    $job_description = trim($_POST['job_description'] ?? '');
    $no_of_opening   = intval($_POST['no_of_opening'] ?? -1);
    $skill_name      = trim($_POST['skill_name'] ?? '');
    $language        = trim($_POST['language'] ?? '');
    $job_location    = trim($_POST['job_location'] ?? '');
    $position        = trim($_POST['position'] ?? '');
    $salary          = trim($_POST['salary'] ?? '');
    $job_type        = trim($_POST['job_type'] ?? '');
    $qualification   = trim($_POST['qualification'] ?? '');
    $office_time     = trim($_POST['office_time'] ?? '');
    $experience      = trim($_POST['experience'] ?? '');

    // Keep submitted values in $job if validation fails (deadline date cannot be edited)
    $job = array_merge($job, [
        'job_title' => $job_title,
        'job_description' => $job_description,
        'no_of_opening' => $no_of_opening,
        'skill_name' => $skill_name,
        'language' => $language,
        'job_location' => $job_location,
        'position' => $position,
        'salary' => $salary,
        'job_type' => $job_type,
        'qualification' => $qualification,
        'office_time' => $office_time,
        'experience' => $experience,
    ]);

    if ($job_title === '' || $job_description === '' || $job_location === '' || $job_type === '') {
        $error_message = 'Please fill in all required fields.';
    } elseif ($no_of_opening < 1) {
        $error_message = 'Number of openings must be at least 1 (jobs with 0 openings are automatically deleted).';
    } else {
        $update_sql = "
            UPDATE job SET
                job_title = ?,
                job_description = ?,
                no_of_opening = ?,
                skill_name = ?,
                language = ?,
                job_location = ?,
                position = ?,
                salary = ?,
                job_type = ?,
                qualification = ?,
                office_time = ?,
                experience = ?
            WHERE job_id = ? AND jobprovider_id = ?
        ";

        $update_stmt = $conn->prepare($update_sql);

        if (!$update_stmt) {
            $error_message = 'Failed to prepare update query: ' . $conn->error;
        } else {
            $update_stmt->bind_param(
                "ssisssssssssii",
                $job_title,
                $job_description,
                $no_of_opening,
                $skill_name,
                $language,
                $job_location,
                $position,
                $salary,
                $job_type,
                $qualification,
                $office_time,
                $experience,
                $job_id,
                $jobprovider_id
            );

            if ($update_stmt->execute()) {
                $update_stmt->close();
                $_SESSION['provider_flash'] = ['type' => 'success', 'text' => 'Job updated successfully!'];
                header("Location: providerhome.php");
                exit();
            } else {
                $error_message = 'Failed to update job: ' . $update_stmt->error;
                $update_stmt->close();
            }
        }
    }
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Job - LaboraNova</title>
    <link rel="stylesheet" href="../css/providerpostjob.css">
</head>

<body>

    <div class="dashboard">

        <aside class="sidebar">
            <div class="logo">
                <span><img src="../assets/lavoranovaaa.png" alt="LaboraNova"></span>
            </div>

            <nav class="navigation">
                <a href="providerhome.php" class="nav-item active">
                    <span>Home</span>
                </a>

                <a href="providerpostjob.php" class="nav-item">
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
                        <strong><?php echo htmlspecialchars($company_name); ?></strong>
                        <small>Job Provider</small>
                    </div>
                </div>

                <div class="logout"><a href="../pages/logincompany.php">Log out</a></div>
            </div>
        </aside>

        <!-- MAIN -->
        <main class="main-content">

            <div class="top-header">
                <div>
                    <h1>Edit Job Posting</h1>
                    <p>Update the details for <strong><?php echo htmlspecialchars($job['job_title']); ?></strong>.</p>
                </div>
            </div>

            <!-- FORM -->
            <div class="form-card">

                <?php if (!empty($error_message)): ?>
                    <div style="margin-bottom: 18px; padding: 12px 16px; border-radius: 8px; font-size: 14px; font-weight: 500; background: #fee2e2; color: #991b1b; border: 1px solid #fecaca;">
                        <?php echo htmlspecialchars($error_message); ?>
                    </div>
                <?php endif; ?>

                <div class="card-header">
                    <h2>Job Information</h2>
                    <p>Modify the job details below and save your changes.</p>
                </div>

                <form action="providereditjob.php?job_id=<?php echo (int)$job_id; ?>" method="POST">
                    <input type="hidden" name="job_id" value="<?php echo (int)$job_id; ?>">

                    <div class="form-grid">

                        <!-- JOB TITLE -->
                        <div class="form-group">
                            <label for="jobTitle">Job Title</label>
                            <input
                                type="text"
                                id="jobTitle"
                                name="job_title"
                                value="<?php echo htmlspecialchars($job['job_title'] ?? ''); ?>"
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
                                value="<?php echo htmlspecialchars($job['no_of_opening'] ?? ''); ?>"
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
                                value="<?php echo htmlspecialchars($job['skill_name'] ?? ''); ?>"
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
                                value="<?php echo htmlspecialchars($job['language'] ?? ''); ?>"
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
                                value="<?php echo htmlspecialchars($job['job_location'] ?? ''); ?>"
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
                                value="<?php echo htmlspecialchars($job['position'] ?? ''); ?>"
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
                                value="<?php echo htmlspecialchars($job['salary'] ?? ''); ?>"
                                placeholder="e.g. 30000"
                                required>
                        </div>

                        <!-- JOB TYPE -->
                        <div class="form-group">
                            <label for="jobType">Job Type</label>
                            <?php $currentType = $job['job_type'] ?? ''; ?>
                            <select id="jobType" name="job_type" required>
                                <option value="">Select Job Type</option>
                                <option value="Full-time" <?php echo ($currentType === 'Full-time') ? 'selected' : ''; ?>>Full-time</option>
                                <option value="Part-time" <?php echo ($currentType === 'Part-time') ? 'selected' : ''; ?>>Part-time</option>
                                <option value="Contract" <?php echo ($currentType === 'Contract') ? 'selected' : ''; ?>>Contract</option>
                                <option value="Internship" <?php echo ($currentType === 'Internship') ? 'selected' : ''; ?>>Internship</option>
                            </select>
                        </div>

                        <!-- QUALIFICATION -->
                        <div class="form-group">
                            <label for="qualification">Qualification</label>
                            <input
                                type="text"
                                id="qualification"
                                name="qualification"
                                value="<?php echo htmlspecialchars($job['qualification'] ?? ''); ?>"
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
                                value="<?php echo htmlspecialchars($job['office_time'] ?? ''); ?>"
                                placeholder="e.g. 10:00 AM - 5:00 PM"
                                required>
                        </div>

                        <!-- DEADLINE (READ-ONLY) -->
                        <div class="form-group">
                            <label for="dueDate">Application Deadline</label>
                            <input
                                type="date"
                                id="dueDate"
                                value="<?php echo htmlspecialchars($job['due_date'] ?? ''); ?>"
                                disabled>
                            <small class="field-hint">
                                Deadline date cannot be edited after posting<?php echo !empty($job['posted_date']) ? ' (Posted: ' . htmlspecialchars($job['posted_date']) . ')' : ''; ?>.
                            </small>
                        </div>

                        <!-- EXPERIENCE -->
                        <div class="form-group">
                            <label for="experience">Experience</label>
                            <input
                                type="text"
                                id="experience"
                                name="experience"
                                value="<?php echo htmlspecialchars($job['experience'] ?? ''); ?>"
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
                                required><?php echo htmlspecialchars($job['job_description'] ?? ''); ?></textarea>
                        </div>

                    </div>

                    <div class="form-actions">
                        <a href="providerhome.php" class="cancel-btn" style="display: inline-flex; align-items: center;">
                            Cancel
                        </a>

                        <button
                            type="submit"
                            name="update_job"
                            class="primary-btn">
                            Update Job
                        </button>
                    </div>

                </form>

            </div>

        </main>

    </div>

</body>

</html>
