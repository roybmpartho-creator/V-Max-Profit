<?php
/**
 * V-Max Profit — Hostinger Website Configuration
 * Edit these settings after uploading to public_html/
 */

return [
    // Change this to a long random secret string before going live
    'JWT_SECRET' => 'change_this_to_a_long_random_vmax_secret_2026',

    // ------------------------------------------------------------------
    // EMAIL OTP CONFIGURATION (Required for User Registration)
    // Option A (Recommended): Gmail SMTP + 16-digit Google App Password
    //   Google Account -> Security -> 2-Step Verification -> App Passwords
    // Option B: Hostinger Business Email SMTP
    //   EMAIL_HOST => 'smtp.hostinger.com', EMAIL_PORT => 465
    // ------------------------------------------------------------------
    'EMAIL_HOST' => 'smtp.gmail.com',
    'EMAIL_PORT' => 465,
    'EMAIL_USER' => 'your_gmail_or_hostinger_email@gmail.com',
    'EMAIL_PASS' => 'your_16_char_gmail_app_password',

    // Option C (100% Free HTTPS Relay via Google Apps Script — zero SMTP issues)
    // Paste GOOGLE_SCRIPT_EMAIL.gs at script.google.com -> Deploy -> Web app
    'GOOGLE_SCRIPT_MAIL_URL' => '',

    // Option D (Optional HTTPS Transactional APIs)
    'BREVO_API_KEY' => '',
    'RESEND_API_KEY' => '',

    // Hostinger PHP mail() automatic fallback (also works alongside Gmail SMTP / Google Script)
    'USE_PHP_MAIL_FALLBACK' => true,

    // ------------------------------------------------------------------
    // BSC BEP20 AUTO-DEPOSIT VERIFICATION
    // Optional free BscScan API key (falls back to official BSC RPC nodes)
    // ------------------------------------------------------------------
    'BSCSCAN_API_KEY' => '',

    // ------------------------------------------------------------------
    // ADMIN LOGIN CREDENTIALS (Server-Side Only — Never Shown Publicly)
    // Set your own admin Gmail & strong password here
    // ------------------------------------------------------------------
    'ADMIN_EMAIL' => 'your_admin_email@gmail.com',
    'ADMIN_PASSWORD' => 'change_admin_password_here',
];
