<?php
/**
 * Email / SMTP Configuration Constants
 *
 * For Gmail SMTP:
 * 1. Enable 2-Step Verification on your Google Account.
 * 2. Go to Google Account -> Security -> App passwords.
 * 3. Generate a 16-character App Password for "Mail".
 * 4. Replace the placeholder values below with your Gmail address and App Password.
 */

// SMTP server settings
define('MAIL_HOST', 'smtp.gmail.com');
define('MAIL_PORT', 587);
define('MAIL_ENCRYPTION', 'tls'); // 'tls' for port 587, 'ssl' for port 465

// Your email credentials (add your real email and App Password here)
define('MAIL_USERNAME', 'maharjanprasish5@gmail.com');
define('MAIL_APP_PASSWORD', 'offobwbotywdfxmq');

// Sender details shown in the email
define('MAIL_FROM_EMAIL', MAIL_USERNAME);
define('MAIL_FROM_NAME', 'LaboraNova');

// OTP settings
define('OTP_EXPIRY_SECONDS', 300);      // 5 minutes
define('OTP_RESEND_COOLDOWN', 30);      // 30 seconds between resends
define('OTP_MAX_ATTEMPTS', 5);          // Max wrong OTP tries before forcing resend
