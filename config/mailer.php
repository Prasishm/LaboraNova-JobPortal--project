<?php
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/mail_config.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

/**
 * Send a 6-digit OTP verification email using PHPMailer.
 *
 * @param string $toEmail     Recipient email address
 * @param string $toName      Recipient full name or company name
 * @param string $otp         6-digit OTP code
 * @param string $accountType 'seeker' or 'company'
 * @return array ['success' => bool, 'error' => string]
 */
function sendOtpEmail(string $toEmail, string $toName, string $otp, string $accountType = 'seeker'): array
{
    $mail = new PHPMailer(true);

    $roleLabel = ($accountType === 'company') ? 'Job Provider (Company)' : 'Job Seeker';
    $safeName = htmlspecialchars($toName, ENT_QUOTES, 'UTF-8');
    $safeOtp = htmlspecialchars($otp, ENT_QUOTES, 'UTF-8');
    $expiryMinutes = (int) round(OTP_EXPIRY_SECONDS / 60);

    try {
        // SMTP configuration
        $mail->isSMTP();
        $mail->Host       = MAIL_HOST;
        $mail->SMTPAuth   = true;
        $mail->Username   = MAIL_USERNAME;
        $mail->Password   = MAIL_APP_PASSWORD;
        $mail->Port       = MAIL_PORT;

        if (strtolower(MAIL_ENCRYPTION) === 'ssl') {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        } else {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        }

        // Sender and recipient
        $mail->setFrom(MAIL_FROM_EMAIL, MAIL_FROM_NAME);
        $mail->addAddress($toEmail, $toName);

        // Email content
        $mail->isHTML(true);
        $mail->Subject = 'Your LaboraNova Verification Code (OTP)';
        $mail->Body = "
            <div style='font-family: Arial, sans-serif; max-width: 520px; margin: 0 auto; padding: 24px; border: 1px solid #e5e7eb; border-radius: 10px;'>
                <h2 style='color: #eb5935; margin-top: 0;'>Verify Your Email Address</h2>
                <p>Hello <strong>{$safeName}</strong>,</p>
                <p>Thank you for signing up for a <strong>{$roleLabel}</strong> account on LaboraNova.</p>
                <p>Please use the following One-Time Password (OTP) to complete your registration:</p>
                <div style='margin: 24px 0; padding: 16px; background: #fff4f1; border: 1px dashed #eb5935; border-radius: 8px; text-align: center;'>
                    <span style='font-size: 32px; font-weight: bold; letter-spacing: 8px; color: #111827;'>{$safeOtp}</span>
                </div>
                <p style='color: #4b5563; font-size: 14px;'>This code will expire in <strong>{$expiryMinutes} minutes</strong>.</p>
                <p style='color: #6b7280; font-size: 13px;'>If you did not request this account, you can safely ignore this email.</p>
            </div>
        ";
        $mail->AltBody = "Hello {$toName},\n\n"
            . "Your LaboraNova {$roleLabel} verification OTP is: {$otp}\n"
            . "This code expires in {$expiryMinutes} minutes.\n\n"
            . "If you did not request this, please ignore this email.";

        $mail->send();
        return ['success' => true, 'error' => ''];
    } catch (Exception $e) {
        return ['success' => false, 'error' => $mail->ErrorInfo ?: $e->getMessage()];
    }
}
