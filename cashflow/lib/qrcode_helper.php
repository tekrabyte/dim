<?php
/**
 * Simple QR Code Generator using Google Charts API
 * Fallback for environments without QR libraries
 */

function generateQRCode($data, $size = 200) {
    // Use Google Charts API as fallback
    $url = 'https://chart.googleapis.com/chart?chs=' . $size . 'x' . $size . '&cht=qr&chl=' . urlencode($data);
    return $url;
}

function generateAndSaveQRCode($data, $filename, $size = 300) {
    $qrDir = __DIR__ . '/../uploads/qr_codes/';
    if (!is_dir($qrDir)) mkdir($qrDir, 0755, true);
    
    // Generate QR using Google Charts API
    $qrUrl = generateQRCode($data, $size);
    $imageData = @file_get_contents($qrUrl);
    
    if ($imageData) {
        $filepath = $qrDir . $filename;
        file_put_contents($filepath, $imageData);
        return '/uploads/qr_codes/' . $filename;
    }
    return null;
}

function generateTableQRToken() {
    return bin2hex(random_bytes(16)); // 32 char unique token
}
