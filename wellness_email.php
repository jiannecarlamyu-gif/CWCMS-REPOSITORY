<?php
declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;

function getWellnessEmailConfiguration(): array
{
    $readSetting = static function (string $name): string {
        $environmentValue = getenv($name);
        if (is_string($environmentValue) && trim($environmentValue) !== '') {
            return trim($environmentValue);
        }

        foreach ([$_SERVER, $_ENV] as $environment) {
            $value = $environment[$name] ?? null;
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        static $localConfig = null;
        if ($localConfig === null) {
            $configPath = __DIR__ . '/email_config.local.php';
            $localConfig = is_file($configPath) ? require $configPath : [];
            if (!is_array($localConfig)) {
                throw new RuntimeException('The local email configuration must return an array.');
            }
        }

        $value = $localConfig[$name] ?? null;
        return is_string($value) ? trim($value) : '';
    };

    $gmailAddress = $readSetting('CWC_GMAIL_ADDRESS');
    $appPassword = preg_replace('/\s+/', '', $readSetting('CWC_GMAIL_APP_PASSWORD'));
    if (
        filter_var($gmailAddress, FILTER_VALIDATE_EMAIL) === false ||
        $appPassword === ''
    ) {
        throw new RuntimeException('Gmail credentials are missing or invalid.');
    }

    return [
        'address' => $gmailAddress,
        'appPassword' => $appPassword,
    ];
}

function createWellnessMailer(array $configuration, int $smtpPort = 587): PHPMailer
{
    $mailLibraryPath = __DIR__ . '/phpmailer/src/';
    foreach (['Exception.php', 'PHPMailer.php', 'SMTP.php'] as $mailFile) {
        $mailLibraryFile = $mailLibraryPath . $mailFile;
        if (!is_file($mailLibraryFile) || !is_readable($mailLibraryFile)) {
            throw new RuntimeException('Mail library is not installed or is unreadable.');
        }
        require_once $mailLibraryFile;
    }

    $mail = new PHPMailer(true);
    $mail->isSMTP();
    $mail->Host = 'smtp.gmail.com';
    $mail->SMTPAuth = true;
    $mail->Username = $configuration['address'];
    $mail->Password = $configuration['appPassword'];
    $mail->SMTPSecure = $smtpPort === 465
        ? PHPMailer::ENCRYPTION_SMTPS
        : PHPMailer::ENCRYPTION_STARTTLS;
    $mail->SMTPAutoTLS = true;
    $mail->Port = $smtpPort;
    $mail->Timeout = 20;
    $mail->SMTPKeepAlive = false;
    $mail->CharSet = PHPMailer::CHARSET_UTF8;
    $mail->setFrom($configuration['address'], 'Culianan Wellness Center');
    $mail->isHTML(true);

    return $mail;
}

function sendPasswordResetOtpEmail(
    string $recipientEmail,
    string $recipientName,
    string $otp,
    array $configuration
): void {
    $escapedName = htmlspecialchars($recipientName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $subject = 'Your Culianan Wellness Center password reset code';
    $body = '<p>Dear ' . $escapedName . ',</p>' .
        '<p>Use this verification code to reset your password:</p>' .
        '<p style="font-size:24px;font-weight:bold;letter-spacing:6px">' . $otp . '</p>' .
        '<p>This code expires in 5 minutes and can only be used once. Do not share it with anyone.</p>' .
        '<p>If you did not request a password reset, you can ignore this email.</p>' .
        '<p>Culianan Wellness Center</p>';
    $altBody = 'Dear ' . $recipientName . ",\n\n" .
        "Use this verification code to reset your password: " . $otp . "\n" .
        "This code expires in 5 minutes and can only be used once. Do not share it with anyone.\n\n" .
        "If you did not request a password reset, you can ignore this email.\n\n" .
        'Culianan Wellness Center';

    $lastError = null;
    foreach ([587, 465] as $smtpPort) {
        try {
            $mail = createWellnessMailer($configuration, $smtpPort);
            $mail->addAddress($recipientEmail, $recipientName);
            $mail->Subject = $subject;
            $mail->Body = $body;
            $mail->AltBody = $altBody;
            $mail->send();
            return;
        } catch (Throwable $mailError) {
            $lastError = $mailError;
            error_log('Password reset SMTP attempt failed on port ' . $smtpPort . ': ' . $mailError->getMessage());
        }
    }

    throw $lastError instanceof Throwable
        ? $lastError
        : new RuntimeException('Unable to send password reset email.');
}

function sendPatientAppointmentEmail(
    string $recipientEmail,
    string $patientName,
    DateTimeImmutable $appointmentDate,
    string $status,
    bool $isUpdate = false
): void {
    $mail = createWellnessMailer(getWellnessEmailConfiguration());
    $mail->addAddress($recipientEmail, $patientName);

    $dateText = $appointmentDate->format('l, F j, Y \a\t g:i A');
    $escapedName = htmlspecialchars($patientName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $escapedDate = htmlspecialchars($dateText, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $escapedStatus = htmlspecialchars($status, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $actionText = $isUpdate
        ? 'Your appointment has been updated.'
        : 'A new appointment has been scheduled for you.';

    $mail->Subject = $isUpdate
        ? 'Your appointment has been updated'
        : 'Your appointment has been scheduled';
    $mail->Body = '<p>Dear ' . $escapedName . ',</p>' .
        '<p>' . $actionText . '</p>' .
        '<p><strong>Date and time:</strong> ' . $escapedDate . '<br>' .
        '<strong>Status:</strong> ' . $escapedStatus . '</p>' .
        '<p>Culianan Wellness Center</p>';
    $mail->AltBody = 'Dear ' . $patientName . ",\n\n" .
        $actionText . "\n" .
        'Date and time: ' . $dateText . "\n" .
        'Status: ' . $status . "\n\n" .
        'Culianan Wellness Center';
    $mail->send();
}
