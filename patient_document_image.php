<?php
error_reporting(E_ALL);
ini_set('display_errors', 0);

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/dashboard_media.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$accountId = filter_var(
    $_SESSION['accountId'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);
$role = is_string($_SESSION['role'] ?? null) ? $_SESSION['role'] : '';
if ($accountId === false || !in_array($role, ['patient', 'staff', 'administrator'], true)) {
    header('Location: login.php');
    exit;
}

$documentId = filter_var(
    $_GET['document_id'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);
if ($documentId === false) {
    http_response_code(404);
    exit('Document not found.');
}

$documentStatement = $db->prepare(
    'SELECT pd.storedPath, p.accountId
     FROM PatientDocument pd
     INNER JOIN Patient p ON p.patientId = pd.patientId
     WHERE pd.documentId = ?
     LIMIT 1'
);
$documentStatement->execute([(int) $documentId]);
$document = $documentStatement->fetch();
if (!$document || ($role === 'patient' && (int) $document['accountId'] !== $accountId)) {
    http_response_code(404);
    exit('Document not found.');
}

$storedPath = is_string($document['storedPath'] ?? null) ? $document['storedPath'] : '';
if (preg_match('/\A[a-f0-9]{32}\.(jpg|png|webp)\z/', $storedPath, $pathMatch) !== 1) {
    http_response_code(404);
    exit('Document not found.');
}

$filePath = privatePatientDocumentUploadDirectory() . DIRECTORY_SEPARATOR . $storedPath;
if (!is_file($filePath) || !is_readable($filePath)) {
    http_response_code(404);
    exit('Document not found.');
}

$mimeType = (new finfo(FILEINFO_MIME_TYPE))->file($filePath);
$allowedTypes = [
    'jpg' => 'image/jpeg',
    'png' => 'image/png',
    'webp' => 'image/webp',
];
$extension = $pathMatch[1];
if (!is_string($mimeType) || ($allowedTypes[$extension] ?? null) !== $mimeType) {
    error_log('Patient document image has an invalid stored file type.');
    http_response_code(404);
    exit('Document not found.');
}

header('Content-Type: ' . $mimeType);
header('Content-Length: ' . (string) filesize($filePath));
header('Content-Disposition: inline; filename="patient-document.' . $extension . '"');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
readfile($filePath);
