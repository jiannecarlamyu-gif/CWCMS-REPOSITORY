<?php
declare(strict_types=1);

require_once __DIR__ . '/wellness_email.php';

try {
    $config = getWellnessEmailConfiguration();
    $mail = createWellnessMailer($config);

    $mail->SMTPDebug = 2;
    $mail->Debugoutput = 'error_log';

    $mail->addAddress($config['address']);
    $mail->Subject = 'SMTP Connection Test';
    $mail->Body = 'SMTP test successful.';
    $mail->isHTML(false);

    $mail->send();

    echo 'SUCCESS: Email sent.';
} catch (Throwable $e) {
    error_log('SMTP TEST ERROR: ' . $e->getMessage());

    echo 'FAILED: Check the PHP error log.';
}