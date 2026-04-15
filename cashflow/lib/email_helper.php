<?php
/**
 * Email Helper using Resend API
 * Requires: Resend API Key configured in settings
 */

function sendEmail($to, $subject, $htmlBody, $textBody = '') {
    $db = getDB();
    
    // Get Resend settings
    $apiKey = $db->query("SELECT sval FROM settings WHERE skey='resend_api_key'")->fetchColumn();
    $fromEmail = $db->query("SELECT sval FROM settings WHERE skey='resend_from_email'")->fetchColumn() ?: 'noreply@qyudimsum.com';
    $fromName = $db->query("SELECT sval FROM settings WHERE skey='resend_from_name'")->fetchColumn() ?: 'Qyudimsum';
    
    if (!$apiKey) {
        error_log('Resend API key not configured');
        return false;
    }
    
    $data = [
        'from' => "$fromName <$fromEmail>",
        'to' => [$to],
        'subject' => $subject,
        'html' => $htmlBody,
    ];
    
    if ($textBody) {
        $data['text'] = $textBody;
    }
    
    $ch = curl_init('https://api.resend.com/emails');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: Bearer ' . $apiKey,
        'Content-Type: application/json'
    ]);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($httpCode === 200) {
        return true;
    } else {
        error_log('Resend email failed: ' . $response);
        return false;
    }
}

function sendPasswordResetEmail($customerEmail, $resetToken) {
    $resetLink = (isset($_SERVER['HTTPS']) ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'localhost:3000') . '/?p=reset_password&token=' . $resetToken;
    
    $subject = 'Reset Password - Qyudimsum';
    $htmlBody = "
    <div style='font-family: sans-serif; max-width: 600px; margin: 0 auto;'>
        <h2 style='color: #B91C1C;'>Reset Password</h2>
        <p>Halo,</p>
        <p>Kami menerima permintaan untuk reset password akun Anda. Klik tombol di bawah untuk reset password:</p>
        <p style='margin: 2rem 0;'>
            <a href='$resetLink' style='background: #B91C1C; color: #fff; padding: 12px 24px; text-decoration: none; border-radius: 8px; display: inline-block;'>Reset Password</a>
        </p>
        <p style='color: #666; font-size: 0.9rem;'>Jika Anda tidak meminta reset password, abaikan email ini.</p>
        <p style='color: #666; font-size: 0.9rem;'>Link ini akan kadaluarsa dalam 1 jam.</p>
    </div>
    ";
    
    $textBody = "Reset Password\n\nKlik link berikut untuk reset password Anda:\n$resetLink\n\nJika Anda tidak meminta reset password, abaikan email ini.";
    
    return sendEmail($customerEmail, $subject, $htmlBody, $textBody);
}

function sendOrderStatusEmail($customerEmail, $orderNumber, $newStatus) {
    $statusMessages = [
        'processing' => 'Pesanan Anda sedang diproses',
        'ready' => 'Pesanan Anda sudah siap!',
        'completed' => 'Pesanan Anda telah selesai',
        'canceled' => 'Pesanan Anda dibatalkan'
    ];
    
    $message = $statusMessages[$newStatus] ?? 'Status pesanan diupdate';
    
    $subject = "Update Pesanan #$orderNumber - Qyudimsum";
    $htmlBody = "
    <div style='font-family: sans-serif; max-width: 600px; margin: 0 auto;'>
        <h2 style='color: #B91C1C;'>Update Pesanan</h2>
        <p>Pesanan Anda <strong>#$orderNumber</strong> telah diupdate.</p>
        <div style='background: #f0f0f0; padding: 1rem; border-radius: 8px; margin: 1rem 0;'>
            <p style='margin: 0; font-size: 1.1rem; font-weight: bold;'>$message</p>
        </div>
        <p style='color: #666; font-size: 0.9rem;'>Terima kasih telah memesan di Qyudimsum!</p>
    </div>
    ";
    
    $textBody = "Update Pesanan #$orderNumber\n\n$message\n\nTerima kasih telah memesan di Qyudimsum!";
    
    return sendEmail($customerEmail, $subject, $htmlBody, $textBody);
}
