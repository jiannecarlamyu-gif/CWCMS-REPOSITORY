<?php
declare(strict_types=1);

function privateDashboardUploadRoot(): string
{
    $configuredRoot = getenv('CWC_PRIVATE_UPLOAD_DIR');
    return is_string($configuredRoot) && $configuredRoot !== ''
        ? $configuredRoot
        : dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'wellness-center-private';
}

function privateAssessmentUploadDirectory(): string
{
    return rtrim(privateDashboardUploadRoot(), '\\/') . DIRECTORY_SEPARATOR . 'assessments';
}

function privatePatientDocumentUploadDirectory(): string
{
    $configuredRoot = getenv('CWC_PRIVATE_UPLOAD_DIR');
    $root = is_string($configuredRoot) && $configuredRoot !== ''
        ? $configuredRoot
        : __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'private';

    return rtrim($root, '\\/') . DIRECTORY_SEPARATOR . 'patient-documents';
}

function storeDashboardImageUpload(?array $upload, string $kind): ?string
{
    if ($upload === null || ($upload['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if (($upload['error'] ?? null) !== UPLOAD_ERR_OK) {
        if (in_array($upload['error'] ?? null, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            throw new InvalidArgumentException('Choose an image no larger than 5 MB.');
        }
        throw new InvalidArgumentException('The image could not be uploaded. Choose it again and retry.');
    }

    $temporaryPath = $upload['tmp_name'] ?? null;
    $fileSize = $upload['size'] ?? null;
    if (
        !is_string($temporaryPath) ||
        !is_uploaded_file($temporaryPath) ||
        !is_int($fileSize) ||
        $fileSize <= 0 ||
        $fileSize > 5 * 1024 * 1024
    ) {
        throw new InvalidArgumentException('Choose an image no larger than 5 MB.');
    }

    $fileInfo = new finfo(FILEINFO_MIME_TYPE);
    $mimeType = $fileInfo->file($temporaryPath);
    $imageInfo = getimagesize($temporaryPath);
    $extensions = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    if (
        !is_string($mimeType) ||
        !isset($extensions[$mimeType]) ||
        !is_array($imageInfo) ||
        ($imageInfo['mime'] ?? null) !== $mimeType ||
        $imageInfo[0] > 8000 ||
        $imageInfo[1] > 8000
    ) {
        throw new InvalidArgumentException('Use a valid JPG, PNG, or WebP image up to 8000 × 8000 pixels.');
    }

    $destinations = [
        'program' => [
            'directory' => __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'programs',
            'storedPath' => 'uploads/programs',
        ],
        'assessment' => [
            'directory' => privateAssessmentUploadDirectory(),
            'storedPath' => null,
        ],
        'patient-document' => [
            'directory' => privatePatientDocumentUploadDirectory(),
            'storedPath' => null,
        ],
    ];
    if (!isset($destinations[$kind])) {
        throw new InvalidArgumentException('Invalid image upload type.');
    }

    $destination = $destinations[$kind];
    if (!is_dir($destination['directory']) && !mkdir($destination['directory'], 0750, true) && !is_dir($destination['directory'])) {
        throw new RuntimeException('Unable to prepare image storage.');
    }

    $fileName = bin2hex(random_bytes(16)) . '.' . $extensions[$mimeType];
    $destinationPath = $destination['directory'] . DIRECTORY_SEPARATOR . $fileName;
    if (!move_uploaded_file($temporaryPath, $destinationPath)) {
        throw new RuntimeException('Unable to save the uploaded image.');
    }

    return $destination['storedPath'] === null
        ? $fileName
        : $destination['storedPath'] . '/' . $fileName;
}

function deleteDashboardImage(?string $storedPath, string $kind): bool
{
    if ($storedPath === null || $storedPath === '') {
        return true;
    }

    if ($kind === 'program' && preg_match('~\Auploads/programs/[a-f0-9]{32}\.(?:jpg|png|webp)\z~', $storedPath) === 1) {
        $filePath = __DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $storedPath);
    } elseif ($kind === 'assessment' && preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/', $storedPath) === 1) {
        $filePath = privateAssessmentUploadDirectory() . DIRECTORY_SEPARATOR . $storedPath;
    } elseif ($kind === 'patient-document' && preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/', $storedPath) === 1) {
        $filePath = privatePatientDocumentUploadDirectory() . DIRECTORY_SEPARATOR . $storedPath;
    } else {
        return false;
    }

    return !is_file($filePath) || unlink($filePath);
}
