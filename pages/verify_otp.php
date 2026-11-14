<?php
session_start();
include "../database/conn.php";
require_once "../config/mailer.php";

if (!isset($_SESSION['pending_signup']) || !is_array($_SESSION['pending_signup'])) {
    header("Location: loginseeker.php");
    exit();
}

$pending = &$_SESSION['pending_signup'];
$accountType = $pending['type'] ?? 'seeker';
$data = $pending['data'] ?? [];
$email = $data['email'] ?? '';
$displayName = ($accountType === 'company') ? ($data['company_name'] ?? 'Company') : ($data['fullname'] ?? 'User');
$signupPage = ($accountType === 'company') ? 'signupcompany.php' : 'signupworker.php';
$loginPage = ($accountType === 'company') ? 'logincompany.php' : 'loginseeker.php';
$roleLabel = ($accountType === 'company') ? 'Company' : 'Job Seeker';

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Cancel and return to signup form
    if (isset($_POST['cancel_signup'])) {
        unset($_SESSION['pending_signup']);
        header("Location: {$signupPage}");
        exit();
    }

    // Resend OTP
    if (isset($_POST['resend_otp'])) {
        $elapsed = time() - (int)($pending['last_sent'] ?? 0);
        if ($elapsed < OTP_RESEND_COOLDOWN) {
            $wait = OTP_RESEND_COOLDOWN - $elapsed;
            $error = "Please wait {$wait} seconds before requesting a new OTP.";
        } else {
            $newOtp = (string)random_int(100000, 999999);
            $mailResult = sendOtpEmail($email, $displayName, $newOtp, $accountType);

            if ($mailResult['success']) {
                $pending['otp'] = $newOtp;
                $pending['otp_expires'] = time() + OTP_EXPIRY_SECONDS;
                $pending['otp_attempts'] = 0;
                $pending['last_sent'] = time();
                $success = "A new OTP has been sent to your email address.";
            } else {
                $error = "Could not send OTP email: " . $mailResult['error'];
            }
        }
    }

    // Verify OTP and insert into database
    if (isset($_POST['verify_otp'])) {
        $enteredOtp = trim($_POST['otp'] ?? '');

        if (empty($enteredOtp)) {
            $error = "Please enter the 6-digit OTP sent to your email.";
        } elseif (!preg_match('/^[0-9]{6}$/', $enteredOtp)) {
            $error = "OTP must be exactly 6 digits.";
        } elseif (time() > (int)($pending['otp_expires'] ?? 0)) {
            $error = "Your OTP has expired. Please click 'Resend OTP' to get a new code.";
        } elseif ((int)($pending['otp_attempts'] ?? 0) >= OTP_MAX_ATTEMPTS) {
            $error = "Too many incorrect attempts. Please click 'Resend OTP' to get a new code.";
        } elseif (!hash_equals((string)($pending['otp'] ?? ''), $enteredOtp)) {
            $pending['otp_attempts'] = (int)($pending['otp_attempts'] ?? 0) + 1;
            $remaining = OTP_MAX_ATTEMPTS - $pending['otp_attempts'];
            if ($remaining > 0) {
                $error = "Invalid OTP code. You have {$remaining} attempt(s) remaining.";
            } else {
                $error = "Too many incorrect attempts. Please click 'Resend OTP' to get a new code.";
            }
        } else {
            // OTP verified — now save the session signup data into the database
            if ($accountType === 'company') {
                // Re-check duplicates before insert
                $dupStmt = mysqli_prepare($conn, "SELECT jobprovider_id FROM jobprovider WHERE email = ? OR phone = ?");
                mysqli_stmt_bind_param($dupStmt, "ss", $data['email'], $data['phone']);
                mysqli_stmt_execute($dupStmt);
                $dupResult = mysqli_stmt_get_result($dupStmt);

                if ($dupResult && mysqli_num_rows($dupResult) > 0) {
                    mysqli_stmt_close($dupStmt);
                    unset($_SESSION['pending_signup']);
                    echo "<script>
                            alert('An account with this email or phone number already exists.');
                            window.location.href = 'signupcompany.php';
                          </script>";
                    exit();
                }
                mysqli_stmt_close($dupStmt);

                $sql = "INSERT INTO jobprovider (company_name, email, phone, password) VALUES (?, ?, ?, ?)";
                $stmt = mysqli_prepare($conn, $sql);
                if (!$stmt) {
                    $error = "Database error: " . mysqli_error($conn);
                } else {
                    mysqli_stmt_bind_param(
                        $stmt,
                        "ssss",
                        $data['company_name'],
                        $data['email'],
                        $data['phone'],
                        $data['password']
                    );

                    if (mysqli_stmt_execute($stmt)) {
                        mysqli_stmt_close($stmt);
                        unset($_SESSION['pending_signup']);
                        echo "<script>
                                alert('Email verified! Company account created successfully.');
                                window.location.href = 'logincompany.php';
                              </script>";
                        exit();
                    } else {
                        $error = "Failed to create account: " . mysqli_stmt_error($stmt);
                        mysqli_stmt_close($stmt);
                    }
                }
            } else {
                // Re-check duplicates before insert
                $dupStmt = mysqli_prepare($conn, "SELECT jobseeker_id FROM jobseeker WHERE email = ? OR phone = ?");
                mysqli_stmt_bind_param($dupStmt, "ss", $data['email'], $data['phone']);
                mysqli_stmt_execute($dupStmt);
                $dupResult = mysqli_stmt_get_result($dupStmt);

                if ($dupResult && mysqli_num_rows($dupResult) > 0) {
                    mysqli_stmt_close($dupStmt);
                    unset($_SESSION['pending_signup']);
                    echo "<script>
                            alert('An account with this email or phone number already exists.');
                            window.location.href = 'signupworker.php';
                          </script>";
                    exit();
                }
                mysqli_stmt_close($dupStmt);

                $sql = "INSERT INTO jobseeker (Full_name, email, password, phone, address, gender, Resume, Citizenship) VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
                $stmt = mysqli_prepare($conn, $sql);
                if (!$stmt) {
                    $error = "Database error: " . mysqli_error($conn);
                } else {
                    $resume = $data['resume'] ?? '';
                    $citizenship = $data['citizenship'] ?? '';
                    mysqli_stmt_bind_param(
                        $stmt,
                        "ssssssss",
                        $data['fullname'],
                        $data['email'],
                        $data['password'],
                        $data['phone'],
                        $data['address'],
                        $data['gender'],
                        $resume,
                        $citizenship
                    );

                    if (mysqli_stmt_execute($stmt)) {
                        mysqli_stmt_close($stmt);
                        unset($_SESSION['pending_signup']);
                        echo "<script>
                                alert('Email verified! Account created successfully.');
                                window.location.href = 'loginseeker.php';
                              </script>";
                        exit();
                    } else {
                        $error = "Failed to create account: " . mysqli_stmt_error($stmt);
                        mysqli_stmt_close($stmt);
                    }
                }
            }
        }
    }
}

$secondsLeft = max(0, (int)($pending['otp_expires'] ?? 0) - time());
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verify OTP - LaboraNova</title>
    <link rel="stylesheet" href="../css/verify_otp.css">
</head>
<body>
    <div class="main">
        <div class="left">
            <img src="../assets/samantha-borges-ax3lbQfdXP0-unsplash.jpg" alt="LaboraNova">
        </div>
        <div class="right">
            <div class="otp-card">
                <img class="logo" src="../assets/lavoranovaaa.png" alt="LaboraNova">
                <h1>Verify Your Email</h1>
                <p class="subtitle">
                    We sent a 6-digit verification code to<br>
                    <strong><?php echo htmlspecialchars($email, ENT_QUOTES, 'UTF-8'); ?></strong><br>
                    to complete your <?php echo htmlspecialchars($roleLabel, ENT_QUOTES, 'UTF-8'); ?> registration.
                </p>

                <?php if (!empty($error)): ?>
                    <div class="alert alert-error"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
                <?php endif; ?>

                <?php if (!empty($success)): ?>
                    <div class="alert alert-success"><?php echo htmlspecialchars($success, ENT_QUOTES, 'UTF-8'); ?></div>
                <?php endif; ?>

                <form action="" method="POST" autocomplete="off">
                    <label for="otp">Enter 6-Digit OTP</label>
                    <input
                        type="text"
                        id="otp"
                        name="otp"
                        class="otp-input"
                        inputmode="numeric"
                        maxlength="6"
                        pattern="[0-9]{6}"
                        placeholder="000000"
                        required
                        autofocus
                    >
                    <div class="hint" id="timerHint">
                        <?php if ($secondsLeft > 0): ?>
                            Code expires in <span id="countdown"></span>
                        <?php else: ?>
                            Code has expired. Please resend a new OTP.
                        <?php endif; ?>
                    </div>
                    <button type="submit" name="verify_otp" class="btn-primary">Verify & Create Account</button>
                </form>

                <div class="secondary-actions">
                    <form action="" method="POST">
                        <button type="submit" name="resend_otp" class="btn-link">Resend OTP</button>
                    </form>
                    <form action="" method="POST">
                        <button type="submit" name="cancel_signup" class="btn-link muted">Change Email / Cancel</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script>
        let remaining = <?php echo (int)$secondsLeft; ?>;
        const countdownEl = document.getElementById('countdown');
        const timerHint = document.getElementById('timerHint');

        function updateTimer() {
            if (!countdownEl) return;
            if (remaining <= 0) {
                timerHint.textContent = 'Code has expired. Please resend a new OTP.';
                return;
            }
            const mins = Math.floor(remaining / 60);
            const secs = remaining % 60;
            countdownEl.textContent = mins + ':' + String(secs).padStart(2, '0');
            remaining--;
            setTimeout(updateTimer, 1000);
        }

        if (remaining > 0) {
            updateTimer();
        }
    </script>
</body>
</html>
