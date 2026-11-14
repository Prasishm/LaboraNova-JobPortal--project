<?php
session_start();
include "../database/conn.php";
require_once "../config/mailer.php";

if (isset($_POST['submit'])) {

    // Company Name
    $company_name = trim($_POST['company_name'] ?? '');

    // Email
    $email = trim($_POST['mail'] ?? '');

    // Raw Password
    $rawPassword = $_POST['password'] ?? '';

    // Phone Number
    $phone = trim($_POST['phone'] ?? '');

    // Validation
    if (empty($company_name)) {
        echo "<script>
                alert('Please enter your company name.');
                window.history.back();
            </script>";
        exit();
    } elseif (empty($email)) {
        echo "<script>
                alert('Please enter your company email.');
                window.history.back();
            </script>";
        exit();
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo "<script>
                alert('Please enter a valid email address.');
                window.history.back();
            </script>";
        exit();
    } elseif (empty($phone)) {
        echo "<script>
                alert('Please enter your phone number.');
                window.history.back();
            </script>";
        exit();
    } elseif (!preg_match("/^[0-9]{10}$/", $phone)) {
        echo "<script>
                alert('Phone number must contain exactly 10 digits.');
                window.history.back();
            </script>";
        exit();
    } elseif (empty($rawPassword)) {
        echo "<script>
                alert('Please enter your password.');
                window.history.back();
            </script>";
        exit();
    } elseif (strlen($rawPassword) < 6) {
        echo "<script>
                alert('Password must be at least 6 characters.');
                window.history.back();
            </script>";
        exit();
    }

    // Check duplicate email or phone before sending OTP
    $checkStmt = mysqli_prepare($conn, "SELECT email, phone FROM jobprovider WHERE email = ? OR phone = ?");
    mysqli_stmt_bind_param($checkStmt, "ss", $email, $phone);
    mysqli_stmt_execute($checkStmt);
    $checkResult = mysqli_stmt_get_result($checkStmt);

    if ($checkResult && $existing = mysqli_fetch_assoc($checkResult)) {
        mysqli_stmt_close($checkStmt);
        if (strcasecmp($existing['email'], $email) === 0) {
            echo "<script>alert('This email is already registered.'); window.history.back();</script>";
        } else {
            echo "<script>alert('This phone number is already registered.'); window.history.back();</script>";
        }
        exit();
    }
    mysqli_stmt_close($checkStmt);

    // Hash password
    $hashedPassword = password_hash($rawPassword, PASSWORD_DEFAULT);

    // Generate 6-digit OTP
    $otp = (string)random_int(100000, 999999);

    // Store all signup data and OTP in session (insert into DB only after OTP verification)
    $_SESSION['pending_signup'] = [
        'type' => 'company',
        'data' => [
            'company_name' => $company_name,
            'email' => $email,
            'phone' => $phone,
            'password' => $hashedPassword,
        ],
        'otp' => $otp,
        'otp_expires' => time() + OTP_EXPIRY_SECONDS,
        'otp_attempts' => 0,
        'last_sent' => time(),
    ];

    // Send OTP via PHPMailer
    $mailResult = sendOtpEmail($email, $company_name, $otp, 'company');

    if ($mailResult['success']) {
        header("Location: verify_otp.php");
        exit();
    } else {
        unset($_SESSION['pending_signup']);
        $safeError = json_encode("Failed to send OTP email. Please check your mail configuration (config/mail_config.php).\n\nError: " . $mailResult['error']);
        echo "<script>
                alert({$safeError});
                window.history.back();
            </script>";
        exit();
    }
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign up</title>
    <link rel="stylesheet" href="../css/signupcompany.css">
</head>
<body>
    <div class="main">
        <div class="left">
        <img src="../assets//samantha-borges-ax3lbQfdXP0-unsplash.jpg" alt="">
        </div>
        <div class="right">
            <img src="../assets/lavoranovaaa.png" alt="">
            <div class="right-input">
            <form action="<?php echo $_SERVER['PHP_SELF']; ?>" method="post">
                <label class="gap" for="abc">Comapny Name</label><input type="text" name="company_name" placeholder="company_name" id="name">
                <div class="same-line">
                    <div class="mail-phone"><label class="gap" for="Mail">Email</label><label class="gap"for="phone">Phone number</label></div>
                    <input type="email" name="mail" placeholder="Mail" id="Mail">
                    
                    <input type="tel" name="phone" placeholder="Enter your phone number" id="phone">
                </div>
                
                <label class="gap" for="Password">Password</label><input type="password" name="password" placeholder="Password" id="Password">
                <button type="submit" name="submit">Create account</button>
                <p>Already have an account? <a href="../pages/logincompany.php">Log in</a></p>
                </div>
        </form>
        </div>
        </div>
        
    </div>

</body>
</html>