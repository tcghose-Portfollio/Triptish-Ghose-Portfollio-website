<?php
// send_mail.php
// PHPMailer-capable mail handler for contact form.
// Instructions:
// 1) Preferred: install PHPMailer with Composer in project root:
//      composer require phpmailer/phpmailer
//    Then configure the $smtpConfig below.
// 2) If PHPMailer is not available, this script will fall back to PHP mail().

header('Content-Type: application/json');

// Recipient (change to your email)
$recipient = 'fyslsany@gmail.com';

// SMTP / PHPMailer configuration (edit if you want to use SMTP)
$smtpConfig = [
    'use_smtp' => true,             // set to true to use SMTP via PHPMailer
    'host' => 'smtp.example.com',   // SMTP server
    'username' => 'smtp-user@example.com', // SMTP username
    'password' => 'smtp-password',  // SMTP password
    'secure' => 'tls',              // 'tls' or 'ssl' or ''
    'port' => 587,                  // SMTP port (587 for tls, 465 for ssl)
    'from_email' => 'no-reply@example.com', // from address shown in email
    'from_name' => 'Website Contact'
];

// Optional: Google Sheets / Apps Script webhook URL to record messages
// If you prefer Google Sheets, create an Apps Script Web App that accepts POST and writes to a sheet.
// Paste the deployed Web App URL below (or leave empty to disable).
$googleSheetsWebhook = 'https://script.google.com/macros/s/AKfycbwvTvgFQZ4JVv2_Yy5I7zKZo2WGbzC4eLdgnB66SlPuQsdLI527wMBt8ELcuq978vcA/exec?key=u8kN3qY2xR7pL1sF4zT9bV0wE6hCq2mZ';
// IMPORTANT: In your Apps Script (Code.gs) set EXPECTED_KEY to the SAME key
// above (u8kN3qY2xR7pL1sF4zT9bV0wE6hCq2mZ) and re-deploy the web app.

// Only accept POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

// Read and sanitize input
$name = isset($_POST['contactName']) ? strip_tags(trim($_POST['contactName'])) : '';
$email = isset($_POST['contactEmail']) ? filter_var(trim($_POST['contactEmail']), FILTER_SANITIZE_EMAIL) : '';
$subject = isset($_POST['contactSubject']) ? strip_tags(trim($_POST['contactSubject'])) : 'Website Message';
$message = isset($_POST['contactMessage']) ? strip_tags(trim($_POST['contactMessage'])) : '';

// Basic validation
if (empty($name) || empty($email) || empty($message)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Please provide name, email, and message.']);
    exit;
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid email address.']);
    exit;
}

// Compose message
$mail_subject = "New contact message from website: " . $subject;
$mail_body = "You have received a new message from your website contact form:\n\n";
$mail_body .= "Name: " . $name . "\n";
$mail_body .= "Email: " . $email . "\n";
$mail_body .= "Subject: " . $subject . "\n\n";
$mail_body .= "Message:\n" . $message . "\n";

// Try PHPMailer if available and configured
$sent = false;
$phpmailer_used = false;

// Check for Composer autoload
$autoloadPaths = [__DIR__ . '/vendor/autoload.php', __DIR__ . '/../vendor/autoload.php'];
$autoloadFound = false;
foreach ($autoloadPaths as $p) {
    if (file_exists($p)) {
        require_once $p;
        $autoloadFound = true;
        break;
    }
}

if ($autoloadFound && class_exists('PHPMailer\\PHPMailer\\PHPMailer')) {
    // Use PHPMailer
    try {
        $mail = new PHPMailer\\PHPMailer\\PHPMailer(true);

        if ($smtpConfig['use_smtp']) {
            // SMTP configuration
            $mail->isSMTP();
            $mail->Host = $smtpConfig['host'];
            $mail->SMTPAuth = true;
            $mail->Username = $smtpConfig['username'];
            $mail->Password = $smtpConfig['password'];
            if (!empty($smtpConfig['secure'])) {
                $mail->SMTPSecure = $smtpConfig['secure'];
            }
            $mail->Port = $smtpConfig['port'];
        }

        // From / To
        $fromEmail = !empty($smtpConfig['from_email']) ? $smtpConfig['from_email'] : $email;
        $fromName = !empty($smtpConfig['from_name']) ? $smtpConfig['from_name'] : $name;

        $mail->setFrom($fromEmail, $fromName);
        $mail->addReplyTo($email, $name);
        $mail->addAddress($recipient);

        // Content
        $mail->isHTML(false);
        $mail->Subject = $mail_subject;
        $mail->Body = $mail_body;

        $mail->send();
        $sent = true;
        $phpmailer_used = true;
    } catch (Exception $e) {
        // Log the error if you have logging, fall back to mail()
        error_log('PHPMailer error: ' . $e->getMessage());
        $sent = false;
    }
}

// If PHPMailer not used or failed, try PHP mail() as fallback
if (!$sent) {
    $headers = "From: " . $name . " <" . $email . ">\r\n";
    $headers .= "Reply-To: " . $email . "\r\n";
    if (function_exists('mail')) {
        $sent = mail($recipient, $mail_subject, $mail_body, $headers);
    }
}

// Forward to Google Sheets webhook (Apps Script) if configured
$sheetPosted = false;
$sheetError = '';
if (!empty($googleSheetsWebhook)) {
    $payload = [
        'name' => $name,
        'email' => $email,
        'subject' => $subject,
        'message' => $message,
        'timestamp' => date('c')
    ];

    $ch = curl_init($googleSheetsWebhook);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($ch, CURLOPT_TIMEOUT, 5);

    $resp = curl_exec($ch);
    if ($resp === false) {
        $sheetError = curl_error($ch);
        error_log('GoogleSheet webhook error: ' . $sheetError);
    } else {
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($httpCode >= 200 && $httpCode < 300) {
            $sheetPosted = true;
        } else {
            $sheetError = "HTTP code: $httpCode; response: $resp";
            error_log('GoogleSheet webhook unexpected response: ' . $sheetError);
        }
    }
    curl_close($ch);
}

// Respond
if ($sent) {
    $msg = $phpmailer_used ? 'Message sent via SMTP (PHPMailer).' : 'Message sent successfully.';
    echo json_encode(['success' => true, 'message' => $msg]);
} else {
    http_response_code(500);
    $hint = $autoloadFound ? ' (PHPMailer attempted but failed)' : ' (PHPMailer not installed)';
    echo json_encode(['success' => false, 'message' => 'Failed to send message. Please configure SMTP/PHPMailer or server mail().' . $hint]);
}

exit;
?>

<!-- Apps Script Web App to accept POSTs and append to Google Sheet.
Secure this by setting 'EXPECTED_KEY' below and sending it from your server
as query param ?key=SECRET or as header 'X-Sheet-Key'. -->

<script>
const EXPECTED_KEY = 'replace-with-a-secret-key'; // change to a long random string

function doPost(e) {
  try {
    // Basic authentication: check query param or header
    const keyFromQuery = e.parameter && e.parameter.key ? e.parameter.key : null;
    const keyFromHeader = (e.postData && e.postData.type === 'application/json' && e.postData.contents) ? null : null;
    const headerKey = e && e.headers && (e.headers['x-sheet-key'] || e.headers['X-Sheet-Key']) ? (e.headers['x-sheet-key'] || e.headers['X-Sheet-Key']) : null;
    const providedKey = keyFromQuery || headerKey;

    if (EXPECTED_KEY && providedKey !== EXPECTED_KEY) {
      return ContentService
        .createTextOutput(JSON.stringify({ success: false, message: 'Invalid key' }))
        .setMimeType(ContentService.MimeType.JSON)
        .setResponseCode(401);
    }

    // Parse JSON payload if available
    let payload = {};
    if (e.postData && e.postData.type === 'application/json') {
      payload = JSON.parse(e.postData.contents || '{}');
    } else {
      // fallback to form-encoded fields
      payload = {
        name: e.parameter.contactName || e.parameter.name || '',
        email: e.parameter.contactEmail || e.parameter.email || '',
        subject: e.parameter.contactSubject || e.parameter.subject || '',
        message: e.parameter.contactMessage || e.parameter.message || ''
      };
    }

    const ss = SpreadsheetApp.getActiveSpreadsheet();
    const sheet = ss.getSheets()[0]; // first sheet
    // Ensure header exists (Timestamp, Name, Email, Subject, Message)
    if (sheet.getLastRow() === 0) {
      sheet.appendRow(['Timestamp', 'Name', 'Email', 'Subject', 'Message']);
    }

    const timestamp = new Date();
    sheet.appendRow([timestamp, payload.name || '', payload.email || '', payload.subject || '', payload.message || '']);

    return ContentService
      .createTextOutput(JSON.stringify({ success: true, message: 'Appended to sheet' }))
      .setMimeType(ContentService.MimeType.JSON);
  } catch (err) {
    return ContentService
      .createTextOutput(JSON.stringify({ success: false, message: err.message }))
      .setMimeType(ContentService.MimeType.JSON)
      .setResponseCode(500);
  }
}
</script>