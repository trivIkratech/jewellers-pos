<?php
/**
 * Secure Private File Download Endpoint
 * Serves expense receipts and private documents after authorization checks.
 * Jewellery ERP Management System
 */
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';

requireLogin();

$type = $_GET['type'] ?? '';
$requestedFile = basename((string)($_GET['file'] ?? ''));

if ($requestedFile === '' || preg_match('/[^a-zA-Z0-9._-]/', $requestedFile)) {
    http_response_code(400);
    exit('Invalid file request.');
}

$allowedTypes = [
    'receipt' => [
        'module' => 'finance',
        'dirs'   => [
            PRIVATE_UPLOAD_DIR . 'receipts/',
            UPLOAD_DIR // legacy fallback for older receipts
        ],
        'mimes'  => [
            'jpg'  => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png'  => 'image/png',
            'pdf'  => 'application/pdf',
        ],
    ],
];

if (!isset($allowedTypes[$type])) {
    http_response_code(404);
    exit('Resource not found.');
}

$cfg = $allowedTypes[$type];
requireModuleAccess($cfg['module']);

$ext = strtolower(pathinfo($requestedFile, PATHINFO_EXTENSION));
if (!isset($cfg['mimes'][$ext])) {
    http_response_code(403);
    exit('File type not permitted.');
}

$resolvedPath = null;
foreach ($cfg['dirs'] as $dir) {
    $realDir = realpath($dir);
    if ($realDir === false) {
        continue;
    }
    $candidate = realpath($realDir . DIRECTORY_SEPARATOR . $requestedFile);
    if ($candidate !== false && strpos($candidate, $realDir . DIRECTORY_SEPARATOR) === 0 && is_file($candidate)) {
        $resolvedPath = $candidate;
        break;
    }
}

if ($resolvedPath === null) {
    http_response_code(404);
    exit('File not found.');
}

$mime = $cfg['mimes'][$ext];
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($resolvedPath));
header('Content-Disposition: inline; filename="' . $requestedFile . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=3600');

readfile($resolvedPath);
exit;
