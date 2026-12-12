<?php
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/patient_profile.php';
require_once __DIR__ . '/philippine_holidays.php';
require_once __DIR__ . '/calendar_closures.php';
require_once __DIR__ . '/calendar_scheduling.php';
require_once __DIR__ . '/dashboard_media.php';
require_once __DIR__ . '/wellness_program_colors.php';
require_once __DIR__ . '/wellness_email.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.gc_maxlifetime', (string) (30 * 24 * 60 * 60));
    session_set_cookie_params([
        'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Lax',
    ]);
    session_start();
}

if (!empty($_SESSION['remember_me'])) {
    $cookie = session_get_cookie_params();
    setcookie(session_name(), session_id(), [
        'expires' => time() + (30 * 24 * 60 * 60),
        'path' => $cookie['path'],
        'domain' => $cookie['domain'],
        'secure' => $cookie['secure'],
        'httponly' => $cookie['httponly'],
        'samesite' => $cookie['samesite'] ?? 'Lax',
    ]);
}

$roleTables = [
    'staff' => 'Staff',
    'administrator' => 'Administrator',
];
$roleLabels = [
    'staff' => 'Staff',
    'administrator' => 'Administrator',
];

$accountId = (int) ($_SESSION['accountId'] ?? 0);
$role = (string) ($_SESSION['role'] ?? '');
if ($accountId <= 0 || !isset($roleTables[$role])) {
    header('Location: login.php');
    exit;
}

$statement = $db->prepare(
    'SELECT ua.fullName
 FROM UserAccount ua
 INNER JOIN `' . $roleTables[$role] . '` role_record
     ON role_record.accountId = ua.accountId
 WHERE ua.accountId = ?
 LIMIT 1'
);
$statement->execute([$accountId]);
$account = $statement->fetch();

if (!$account) {
    $_SESSION = [];
    session_destroy();
    header('Location: login.php');
    exit;
}

if (empty($_SESSION['dashboard_csrf'])) {
    $_SESSION['dashboard_csrf'] = bin2hex(random_bytes(32));
}
$_SESSION['fullName'] = $account['fullName'];

$dashboardPages = [
    'dashboard' => 'Dashboard',
    'patients' => 'Patient Records',
];
$dashboardPages['assessments'] = 'ITR Assessment';
$dashboardPages += [
    'appointments' => 'Appointments',
    'programs' => 'Wellness Programs',
    'schedule' => 'Program Calendar',
    'calendar_management' => 'Calendar Management',
    'reports' => 'Reports',
    'notifications' => 'Notifications',
];
if ($role === 'administrator') {
    $dashboardPages['team'] = 'Staff Accounts';
}
$dashboardPageIcons = [
    'dashboard' => '<path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1V10Z" stroke-linecap="round" stroke-linejoin="round"></path>',
    'patients' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8ZM20 8v6M23 11h-6" stroke-linecap="round" stroke-linejoin="round"></path>',
    'appointments' => '<rect x="3" y="5" width="18" height="16" rx="2"></rect><path d="M16 3v4M8 3v4M3 10h18M8 14h.01M12 14h.01M16 14h.01" stroke-linecap="round"></path>',
    'programs' => '<path d="M12 21s-8-4.4-8-11a4.5 4.5 0 0 1 8-2.8A4.5 4.5 0 0 1 20 10c0 6.6-8 11-8 11Z" stroke-linecap="round" stroke-linejoin="round"></path><path d="M7 12h3l1.5-2.5L14 15l1.5-3H18" stroke-linecap="round" stroke-linejoin="round"></path>',
    'schedule' => '<rect x="3" y="5" width="18" height="16" rx="2"></rect><path d="M16 3v4M8 3v4M3 10h18M8 14h.01M12 14h.01M16 14h.01M8 17h.01M12 17h.01" stroke-linecap="round"></path>',
    'calendar_management' => '<rect x="3" y="5" width="18" height="16" rx="2"></rect><path d="M16 3v4M8 3v4M3 10h18M8 14h.01M12 14h.01M16 14h.01" stroke-linecap="round"></path>',
    'reports' => '<path d="M8 3h7l5 5v13H8a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Z" stroke-linejoin="round"></path><path d="M15 3v6h5M10 14h6M10 18h6" stroke-linecap="round" stroke-linejoin="round"></path>',
    'notifications' => '<path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9" stroke-linecap="round" stroke-linejoin="round"></path><path d="M10 21h4" stroke-linecap="round"></path>',
    'assessments' => '<rect x="5" y="4" width="14" height="17" rx="2"></rect><path d="M9 4.5V3h6v1.5M9 10h6M9 14h6M9 18h3" stroke-linecap="round"></path>',
    'team' => '<circle cx="9" cy="8" r="4"></circle><path d="M2 21a7 7 0 0 1 14 0M16 4.5a4 4 0 0 1 0 7.5M18 14a6 6 0 0 1 4 6" stroke-linecap="round"></path>',
];
$dashboardPage = is_string($_GET['page'] ?? null) ? $_GET['page'] : 'dashboard';
if (!isset($dashboardPages[$dashboardPage])) {
    http_response_code(404);
    exit('Page not found.');
}
if (in_array($dashboardPage, ['appointments', 'schedule', 'calendar_management'], true)) {
    ensureCalendarClosureStorage($db);
}
$calendarManagementError = '';
$calendarManagementSuccess = !empty($_SESSION['calendar_management_success']);
unset($_SESSION['calendar_management_success']);

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    (isset($_POST['save_calendar_closure']) || isset($_POST['delete_calendar_closure']))
) {
    $submittedToken = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';
    if (!hash_equals($_SESSION['dashboard_csrf'], $submittedToken)) {
        http_response_code(403);
        exit('Invalid form token. Please reload the page and try again.');
    }

    $isDeletingClosure = isset($_POST['delete_calendar_closure']);
    $closureDate = is_string($_POST['closure_date'] ?? null) ? trim($_POST['closure_date']) : '';
    try {
        if ($isDeletingClosure) {
            if (!deleteCalendarClosure($db, $closureDate)) {
                throw new RuntimeException('Calendar closure not found.');
            }
        } else {
            $closureName = is_string($_POST['closure_name'] ?? null) ? trim($_POST['closure_name']) : '';
            $originalDate = is_string($_POST['original_date'] ?? null) && $_POST['original_date'] !== ''
                ? trim($_POST['original_date'])
                : null;
            saveCalendarClosure($db, $closureDate, $closureName, $accountId, $originalDate);
        }

        $_SESSION['calendar_management_success'] = true;
        header('Location: admin_dashboard.php?page=calendar_management');
        exit;
    } catch (InvalidArgumentException $error) {
        $calendarManagementError = $error->getMessage();
    } catch (Throwable $error) {
        error_log('Calendar closure management failed: ' . $error->getMessage());
        $calendarManagementError = $isDeletingClosure
            ? 'Unable to remove the calendar closure. Please try again.'
            : 'Unable to save the calendar closure. The selected date may already be configured.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_notifications_read'])) {
    $submittedToken = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';
    if (!hash_equals($_SESSION['dashboard_csrf'], $submittedToken)) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'Your session expired. Refresh the page and try again.']);
        exit;
    }

    $markNotificationsRead = $db->prepare(
        'UPDATE Notification SET isRead = 1 WHERE accountId = ? AND isRead = 0'
    );
    $markNotificationsRead->execute([$accountId]);
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => true]);
        exit;
    }
    header('Location: admin_dashboard.php?page=' . rawurlencode($dashboardPage));
    exit;
}

function dashboardNotifyTeam(MysqliDatabase $db, string $message, int $excludeAccountId): void
{
    $recipients = $db->query(
        'SELECT accountId FROM Staff
         UNION
         SELECT accountId FROM Administrator'
    )->fetchAll(MysqliStatement::FETCH_COLUMN);
    $insertNotification = $db->prepare(
        'INSERT INTO Notification (accountId, message) VALUES (?, ?)'
    );
    foreach ($recipients as $recipientAccountId) {
        if ((int) $recipientAccountId !== $excludeAccountId) {
            $insertNotification->execute([(int) $recipientAccountId, $message]);
        }
    }
}

function dashboardNotifyAdministrators(MysqliDatabase $db, string $message, int $excludeAccountId): void
{
    $recipients = $db->query('SELECT accountId FROM Administrator')->fetchAll(MysqliStatement::FETCH_COLUMN);
    $insertNotification = $db->prepare(
        'INSERT INTO Notification (accountId, message) VALUES (?, ?)'
    );
    foreach ($recipients as $recipientAccountId) {
        if ((int) $recipientAccountId !== $excludeAccountId) {
            $insertNotification->execute([(int) $recipientAccountId, $message]);
        }
    }
}

$staffStatement = $db->prepare('SELECT staffId FROM Staff WHERE accountId = ? LIMIT 1');
$staffStatement->execute([$accountId]);
$staffId = $staffStatement->fetchColumn() ?: null;
if ($role === 'staff' && !$staffId) {
    http_response_code(403);
    exit('Staff account is not linked to a staff profile.');
}

$programCategories = [
    'Health screening',
    'Mother & child',
    'Fitness',
    'Dental & eye',
    'Awareness',
    'Mental health',
    'General',
];
$programCreateError = (string) ($_SESSION['program_create_error'] ?? '');
unset($_SESSION['program_create_error']);
$programCreateSuccess = !empty($_SESSION['program_create_success']);
unset($_SESSION['program_create_success']);
$programManageError = (string) ($_SESSION['program_manage_error'] ?? '');
unset($_SESSION['program_manage_error']);
$programManageSuccess = (string) ($_SESSION['program_manage_success'] ?? '');
unset($_SESSION['program_manage_success']);
$scheduleError = (string) ($_SESSION['program_schedule_error'] ?? '');
unset($_SESSION['program_schedule_error']);
$scheduleSuccess = !empty($_SESSION['program_schedule_success']);
unset($_SESSION['program_schedule_success']);
$assessmentReviewError = (string) ($_SESSION['assessment_review_error'] ?? '');
unset($_SESSION['assessment_review_error']);
$assessmentReviewSuccess = (string) ($_SESSION['assessment_review_success'] ?? '');
unset($_SESSION['assessment_review_success']);
$staffAccountError = (string) ($_SESSION['staff_account_error'] ?? '');
unset($_SESSION['staff_account_error']);
$staffAccountSuccess = !empty($_SESSION['staff_account_success']);
unset($_SESSION['staff_account_success']);
$patientVerificationError = (string) ($_SESSION['patient_verification_error'] ?? '');
unset($_SESSION['patient_verification_error']);
$patientVerificationSuccess = !empty($_SESSION['patient_verification_success']);
unset($_SESSION['patient_verification_success']);
$patientProfileUpdateError = (string) ($_SESSION['patient_profile_update_error'] ?? '');
unset($_SESSION['patient_profile_update_error']);
$patientProfileUpdateSuccess = !empty($_SESSION['patient_profile_update_success']);
unset($_SESSION['patient_profile_update_success']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_patient_profile'])) {
    $submittedToken = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';
    $patientIdToUpdate = is_string($_POST['patient_id'] ?? null) ? trim($_POST['patient_id']) : '';
    if (!hash_equals($_SESSION['dashboard_csrf'], $submittedToken)) {
        http_response_code(403);
        exit('Invalid form token. Please reload the page and try again.');
    }
    if (!in_array($role, ['staff', 'administrator'], true)) {
        http_response_code(403);
        exit('Only staff and administrators can update patient profiles.');
    }

    $profileValues = [
        'first_name' => is_string($_POST['first_name'] ?? null) ? trim($_POST['first_name']) : '',
        'middle_initial' => is_string($_POST['middle_initial'] ?? null)
            ? trim($_POST['middle_initial'], " \t\n\r\0\x0B.")
            : '',
        'last_name' => is_string($_POST['last_name'] ?? null) ? trim($_POST['last_name']) : '',
        'birth_date' => is_string($_POST['birth_date'] ?? null) ? trim($_POST['birth_date']) : '',
        'contact_no' => is_string($_POST['contact_no'] ?? null) ? trim($_POST['contact_no']) : '',
        'address' => is_string($_POST['address'] ?? null) ? trim($_POST['address']) : '',
        'spouse_guardian' => is_string($_POST['spouse_guardian'] ?? null) ? trim($_POST['spouse_guardian']) : '',
        'family_serial_no' => is_string($_POST['family_serial_no'] ?? null) ? trim($_POST['family_serial_no']) : '',
        'philhealth_no' => is_string($_POST['philhealth_no'] ?? null) ? trim($_POST['philhealth_no']) : '',
        'occupation_education' => is_string($_POST['occupation_education'] ?? null) ? trim($_POST['occupation_education']) : '',
    ];
    $fullName = patientProfileFullName(
        $profileValues['first_name'],
        $profileValues['middle_initial'],
        $profileValues['last_name']
    );
    $parsedBirthDate = DateTimeImmutable::createFromFormat('!Y-m-d', $profileValues['birth_date']);
    $birthDateErrors = DateTimeImmutable::getLastErrors();
    $validBirthDate = $parsedBirthDate &&
        ($birthDateErrors === false || ($birthDateErrors['warning_count'] === 0 && $birthDateErrors['error_count'] === 0)) &&
        $parsedBirthDate->format('Y-m-d') === $profileValues['birth_date'] &&
        $parsedBirthDate <= new DateTimeImmutable('today');

    if ($patientIdToUpdate === '' || strlen($patientIdToUpdate) > 20) {
        $patientProfileUpdateError = 'Choose a valid patient record.';
    } elseif ($profileValues['first_name'] === '' || mb_strlen($profileValues['first_name']) > 40) {
        $patientProfileUpdateError = 'Enter a first name up to 40 characters long.';
    } elseif ($profileValues['middle_initial'] !== '' &&
        (mb_strlen($profileValues['middle_initial']) !== 1 || !preg_match('/\pL/u', $profileValues['middle_initial']))) {
        $patientProfileUpdateError = 'Middle initial must be a single letter.';
    } elseif ($profileValues['last_name'] === '' || mb_strlen($profileValues['last_name']) > 40) {
        $patientProfileUpdateError = 'Enter a surname up to 40 characters long.';
    } elseif (mb_strlen($fullName) > 100) {
        $patientProfileUpdateError = 'Full name must be 100 characters or fewer.';
    } elseif (!$validBirthDate) {
        $patientProfileUpdateError = 'Enter a valid date of birth that is not in the future.';
    } elseif (mb_strlen($profileValues['contact_no']) > 20) {
        $patientProfileUpdateError = 'Contact number must be 20 characters or fewer.';
    } elseif (
        mb_strlen($profileValues['address']) > 255 ||
        mb_strlen($profileValues['spouse_guardian']) > 150 ||
        mb_strlen($profileValues['family_serial_no']) > 100 ||
        mb_strlen($profileValues['philhealth_no']) > 100 ||
        mb_strlen($profileValues['occupation_education']) > 150
    ) {
        $patientProfileUpdateError = 'One or more patient profile fields exceed their allowed length.';
    }

    if ($patientProfileUpdateError !== '') {
        $_SESSION['patient_profile_update_error'] = $patientProfileUpdateError;
        header('Location: admin_dashboard.php?page=patients&patient_id=' . rawurlencode($patientIdToUpdate));
        exit;
    }

    try {
        $db->beginTransaction();
        $patientAccountStatement = $db->prepare(
            'SELECT accountId FROM Patient WHERE patientId = ? LIMIT 1 FOR UPDATE'
        );
        $patientAccountStatement->execute([$patientIdToUpdate]);
        $patientAccountId = $patientAccountStatement->fetchColumn();
        if (!$patientAccountId) {
            throw new RuntimeException('Patient record was not found.');
        }

        $updateAccountStatement = $db->prepare(
            'UPDATE UserAccount SET fullName = ? WHERE accountId = ?'
        );
        $updateAccountStatement->execute([$fullName, (int) $patientAccountId]);
        $updateProfileStatement = $db->prepare(
            'UPDATE Patient
             SET birthDate = ?, contactNo = ?, address = ?, spouseGuardian = ?,
                 familySerialNo = ?, philHealthNo = ?, occupationEducation = ?
             WHERE patientId = ?'
        );
        $updateProfileStatement->execute([
            $profileValues['birth_date'],
            $profileValues['contact_no'] !== '' ? $profileValues['contact_no'] : null,
            $profileValues['address'] !== '' ? $profileValues['address'] : null,
            $profileValues['spouse_guardian'] !== '' ? $profileValues['spouse_guardian'] : null,
            $profileValues['family_serial_no'] !== '' ? $profileValues['family_serial_no'] : null,
            $profileValues['philhealth_no'] !== '' ? $profileValues['philhealth_no'] : null,
            $profileValues['occupation_education'] !== '' ? $profileValues['occupation_education'] : null,
            $patientIdToUpdate,
        ]);
        $db->commit();
        $_SESSION['patient_profile_update_success'] = true;
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        error_log('Staff patient profile update failed: ' . $error->getMessage());
        $_SESSION['patient_profile_update_error'] = $error instanceof RuntimeException &&
            $error->getMessage() === 'Patient record was not found.'
                ? $error->getMessage()
                : 'Unable to update this patient profile. Please refresh and try again.';
    }
    header('Location: admin_dashboard.php?page=patients&patient_id=' . rawurlencode($patientIdToUpdate));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['verify_patient'])) {
    $submittedToken = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';
    $patientIdToVerify = is_string($_POST['patient_id'] ?? null) ? trim($_POST['patient_id']) : '';
    $verifiedFullName = is_string($_POST['patient_name'] ?? null) ? trim($_POST['patient_name']) : '';
    $verifiedEmail = is_string($_POST['patient_email'] ?? null) ? trim($_POST['patient_email']) : '';
    $verifiedBirthDate = is_string($_POST['patient_birth_date'] ?? null) ? trim($_POST['patient_birth_date']) : '';
    $verifiedContactNo = is_string($_POST['patient_contact_no'] ?? null) ? trim($_POST['patient_contact_no']) : '';
    $verifiedAddress = is_string($_POST['address'] ?? null) ? trim($_POST['address']) : '';
    $verifiedSpouseGuardian = is_string($_POST['spouse_guardian'] ?? null) ? trim($_POST['spouse_guardian']) : '';
    $verifiedFamilySerialNo = is_string($_POST['family_serial_no'] ?? null) ? trim($_POST['family_serial_no']) : '';
    $verifiedPhilHealthNo = is_string($_POST['philhealth_no'] ?? null) ? trim($_POST['philhealth_no']) : '';
    $verifiedOccupationEducation = is_string($_POST['occupation_education'] ?? null) ? trim($_POST['occupation_education']) : '';
    if (!hash_equals($_SESSION['dashboard_csrf'], $submittedToken)) {
        http_response_code(403);
        exit('Invalid form token. Please reload the page and try again.');
    }
    if (!in_array($role, ['staff', 'administrator'], true)) {
        http_response_code(403);
        exit('Only staff and administrators can verify patient registrations.');
    }
    $verifiedBirthDateValue = DateTimeImmutable::createFromFormat('!Y-m-d', $verifiedBirthDate);
    $verifiedBirthDateErrors = DateTimeImmutable::getLastErrors();
    if ($patientIdToVerify === '' || strlen($patientIdToVerify) > 20) {
        $_SESSION['patient_verification_error'] = 'Choose a valid patient record.';
    } elseif ($verifiedFullName === '' || mb_strlen($verifiedFullName) > 100) {
        $_SESSION['patient_verification_error'] = 'Enter a patient name up to 100 characters long.';
    } elseif (!filter_var($verifiedEmail, FILTER_VALIDATE_EMAIL) || mb_strlen($verifiedEmail) > 150) {
        $_SESSION['patient_verification_error'] = 'Enter a valid patient email address.';
    } elseif (
        !$verifiedBirthDateValue ||
        ($verifiedBirthDateErrors !== false && ($verifiedBirthDateErrors['warning_count'] > 0 || $verifiedBirthDateErrors['error_count'] > 0)) ||
        $verifiedBirthDateValue->format('Y-m-d') !== $verifiedBirthDate ||
        $verifiedBirthDateValue > new DateTimeImmutable('today')
    ) {
        $_SESSION['patient_verification_error'] = 'Enter a valid date of birth that is not in the future.';
    } elseif (mb_strlen($verifiedContactNo) > 20) {
        $_SESSION['patient_verification_error'] = 'Contact number must be 20 characters or fewer.';
    } elseif (
        mb_strlen($verifiedAddress) > 255 ||
        mb_strlen($verifiedSpouseGuardian) > 150 ||
        mb_strlen($verifiedFamilySerialNo) > 100 ||
        mb_strlen($verifiedPhilHealthNo) > 100 ||
        mb_strlen($verifiedOccupationEducation) > 150
    ) {
        $_SESSION['patient_verification_error'] = 'One or more patient profile fields exceed their allowed length.';
    }

    if (isset($_SESSION['patient_verification_error'])) {
        header('Location: admin_dashboard.php?page=patients&patient_id=' . rawurlencode($patientIdToVerify));
        exit;
    }

    try {
        $db->beginTransaction();
        $patientToVerifyStatement = $db->prepare(
            'SELECT accountId, verificationStatus
             FROM Patient
             WHERE patientId = ?
             LIMIT 1
             FOR UPDATE'
        );
        $patientToVerifyStatement->execute([$patientIdToVerify]);
        $patientToVerify = $patientToVerifyStatement->fetch();
        if (!$patientToVerify) {
            throw new RuntimeException('Patient record was not found.');
        }
        if ($patientToVerify['verificationStatus'] !== 'Pending') {
            throw new RuntimeException('This patient registration has already been verified.');
        }

        $duplicateEmailStatement = $db->prepare(
            'SELECT 1 FROM UserAccount WHERE email = ? AND accountId <> ? LIMIT 1'
        );
        $duplicateEmailStatement->execute([$verifiedEmail, (int) $patientToVerify['accountId']]);
        if ($duplicateEmailStatement->fetchColumn()) {
            throw new RuntimeException('Another account already uses this email address.');
        }

        $updatePatientAccountStatement = $db->prepare(
            'UPDATE UserAccount SET fullName = ?, email = ? WHERE accountId = ?'
        );
        $updatePatientAccountStatement->execute([
            $verifiedFullName,
            $verifiedEmail,
            (int) $patientToVerify['accountId'],
        ]);
        $verifyPatientStatement = $db->prepare(
            "UPDATE Patient
             SET birthDate = ?, contactNo = ?, address = ?, spouseGuardian = ?,
                 familySerialNo = ?, philHealthNo = ?, occupationEducation = ?,
                 verificationStatus = 'Verified',
                 verifiedAt = NOW(), verifiedByAccountId = ?
             WHERE patientId = ? AND verificationStatus = 'Pending'"
        );
        $verifyPatientStatement->execute([
            $verifiedBirthDate,
            $verifiedContactNo !== '' ? $verifiedContactNo : null,
            $verifiedAddress !== '' ? $verifiedAddress : null,
            $verifiedSpouseGuardian !== '' ? $verifiedSpouseGuardian : null,
            $verifiedFamilySerialNo !== '' ? $verifiedFamilySerialNo : null,
            $verifiedPhilHealthNo !== '' ? $verifiedPhilHealthNo : null,
            $verifiedOccupationEducation !== '' ? $verifiedOccupationEducation : null,
            $accountId,
            $patientIdToVerify,
        ]);
        if ($verifyPatientStatement->rowCount() !== 1) {
            throw new RuntimeException('Patient verification could not be completed.');
        }

        $patientNotificationStatement = $db->prepare(
            'INSERT INTO Notification (accountId, message) VALUES (?, ?)'
        );
        $patientNotificationStatement->execute([
            (int) $patientToVerify['accountId'],
            'Your patient registration was verified. You can now submit your ITR Assessment.',
        ]);
        $db->commit();
        $_SESSION['patient_verification_success'] = true;
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        error_log('Patient registration verification failed: ' . $error->getMessage());
        $_SESSION['patient_verification_error'] = $error instanceof RuntimeException &&
            $error->getMessage() === 'Another account already uses this email address.'
                ? $error->getMessage()
                : 'Unable to verify this patient record. Please refresh and try again.';
    }
    header('Location: admin_dashboard.php?page=patients&patient_id=' . rawurlencode($patientIdToVerify));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_staff_account'])) {
    $submittedToken = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';
    if (!hash_equals($_SESSION['dashboard_csrf'], $submittedToken)) {
        http_response_code(403);
        exit('Invalid form token. Please reload the page and try again.');
    }
    if ($role !== 'administrator') {
        http_response_code(403);
        exit('Only administrators can create staff accounts.');
    }

    $staffName = is_string($_POST['staff_name'] ?? null) ? trim($_POST['staff_name']) : '';
    $staffEmail = is_string($_POST['staff_email'] ?? null) ? trim($_POST['staff_email']) : '';
    $staffPassword = is_string($_POST['staff_password'] ?? null) ? $_POST['staff_password'] : '';
    $staffPosition = is_string($_POST['staff_position'] ?? null) ? trim($_POST['staff_position']) : '';

    if ($staffName === '' || strlen($staffName) > 100) {
        $staffAccountError = 'Enter a staff name up to 100 characters long.';
    } elseif (!filter_var($staffEmail, FILTER_VALIDATE_EMAIL) || strlen($staffEmail) > 150) {
        $staffAccountError = 'Enter a valid email address up to 150 characters long.';
    } elseif (strlen($staffPassword) < 8 || strlen($staffPassword) > 72) {
        $staffAccountError = 'Set a temporary password between 8 and 72 characters.';
    } elseif (preg_match('/[^a-zA-Z0-9\s]/', $staffPassword) !== 1) {
        $staffAccountError = 'Temporary password must include at least one special character.';
    } elseif ($staffPosition === '' || strlen($staffPosition) > 100) {
        $staffAccountError = 'Enter a staff position up to 100 characters long.';
    } else {
        try {
            $existingAccount = $db->prepare('SELECT 1 FROM UserAccount WHERE email = ? LIMIT 1');
            $existingAccount->execute([$staffEmail]);
            if ($existingAccount->fetchColumn()) {
                $staffAccountError = 'An account already uses that email address.';
            } else {
                $db->beginTransaction();
                $accountInsert = $db->prepare(
                    'INSERT INTO UserAccount (fullName, email, password) VALUES (?, ?, ?)'
                );
                $accountInsert->execute([
                    $staffName,
                    $staffEmail,
                    password_hash($staffPassword, PASSWORD_DEFAULT),
                ]);
                $newStaffAccountId = (int) $db->lastInsertId();

                do {
                    $newStaffId = 'STF-' . strtoupper(bin2hex(random_bytes(6)));
                    $staffIdCheck = $db->prepare('SELECT 1 FROM Staff WHERE staffId = ? LIMIT 1');
                    $staffIdCheck->execute([$newStaffId]);
                } while ($staffIdCheck->fetchColumn());

                $staffInsert = $db->prepare(
                    'INSERT INTO Staff (staffId, accountId, position) VALUES (?, ?, ?)'
                );
                $staffInsert->execute([$newStaffId, $newStaffAccountId, $staffPosition]);
                $db->commit();
                $_SESSION['staff_account_success'] = true;
                header('Location: admin_dashboard.php?page=team');
                exit;
            }
        } catch (Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('Staff account creation failed: ' . $error->getMessage());
            $staffAccountError = 'Unable to create the staff account right now. Please try again.';
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['record_patient_assessment'])) {
    $submittedToken = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';
    if (!hash_equals($_SESSION['dashboard_csrf'], $submittedToken)) {
        http_response_code(403);
        exit('Invalid form token. Please reload the page and try again.');
    }
    if ($role !== 'staff' || !$staffId) {
        http_response_code(403);
        exit('Only linked staff accounts can record patient assessments.');
    }

    $submissionId = filter_var($_POST['submission_id'] ?? null, FILTER_VALIDATE_INT);
    $physicalExam = is_string($_POST['physical_exam'] ?? null) ? trim($_POST['physical_exam']) : '';
    $treatmentPlan = is_string($_POST['treatment_plan'] ?? null) ? trim($_POST['treatment_plan']) : '';
    $bloodPressureSystolic = is_string($_POST['blood_pressure_systolic'] ?? null)
        ? trim($_POST['blood_pressure_systolic'])
        : '';
    $bloodPressureDiastolic = is_string($_POST['blood_pressure_diastolic'] ?? null)
        ? trim($_POST['blood_pressure_diastolic'])
        : '';
    $temperatureInput = is_string($_POST['temperature_celsius'] ?? null)
        ? trim($_POST['temperature_celsius'])
        : '';
    $heartRateInput = is_string($_POST['heart_rate'] ?? null) ? trim($_POST['heart_rate']) : '';
    $heightInput = is_string($_POST['height_cm'] ?? null) ? trim($_POST['height_cm']) : '';
    $weightInput = is_string($_POST['weight_kg'] ?? null) ? trim($_POST['weight_kg']) : '';
    $reviewConfirmed = ($_POST['confirm_review'] ?? '') === '1';
    $temperatureCelsius = is_numeric($temperatureInput) ? (float) $temperatureInput : null;
    $heightCm = is_numeric($heightInput) ? (float) $heightInput : null;
    $weightKg = is_numeric($weightInput) ? (float) $weightInput : null;
    $heartRate = filter_var($heartRateInput, FILTER_VALIDATE_INT);
    $systolic = filter_var($bloodPressureSystolic, FILTER_VALIDATE_INT);
    $diastolic = filter_var($bloodPressureDiastolic, FILTER_VALIDATE_INT);

    if (!$submissionId) {
        $assessmentReviewError = 'Choose a valid assessment to review.';
    } elseif (
        $systolic === false || $diastolic === false ||
        $temperatureCelsius === null || $heartRate === false ||
        $heightCm === null || $weightKg === null
    ) {
        $assessmentReviewError = 'Record all vital signs before completing the assessment.';
    } elseif (
        $systolic < 40 || $systolic > 300 ||
        $diastolic < 20 || $diastolic > 200 ||
        $temperatureCelsius < 20 || $temperatureCelsius > 50 ||
        $heartRate < 1 || $heartRate > 300 ||
        $heightCm < 20 || $heightCm > 300 ||
        $weightKg < 0.1 || $weightKg > 1000
    ) {
        $assessmentReviewError = 'Check that the vital signs are within the accepted entry ranges.';
    } elseif (!$reviewConfirmed) {
        $assessmentReviewError = 'Confirm that you reviewed the patient information before completing this record.';
    } elseif ($physicalExam === '' && $treatmentPlan === '') {
        $assessmentReviewError = 'Add examination findings or treatment notes before completing this record.';
    } elseif (strlen($physicalExam) > 5000 || strlen($treatmentPlan) > 5000) {
        $assessmentReviewError = 'Examination and treatment notes must be 5,000 characters or fewer each.';
    } else {
        try {
            $db->beginTransaction();
            $submissionStatement = $db->prepare(
                'SELECT pas.patientId, pas.chiefComplaints, pas.status, p.accountId, p.verificationStatus
                 FROM PatientAssessmentSubmission pas
                 INNER JOIN Patient p ON p.patientId = pas.patientId
                 WHERE pas.submissionId = ?
                 LIMIT 1
                 FOR UPDATE'
            );
            $submissionStatement->execute([$submissionId]);
            $submission = $submissionStatement->fetch();
            if (!$submission || $submission['status'] !== 'Pending') {
                $db->rollBack();
                $assessmentReviewError = 'This assessment is no longer pending review. Refresh the page and try again.';
            } elseif ($submission['verificationStatus'] !== 'Verified') {
                $db->rollBack();
                $assessmentReviewError = 'Verify the patient registration before completing their ITR Assessment.';
            } else {
                $notes = 'Patient complaint: ' . $submission['chiefComplaints'];
                if ($physicalExam !== '') {
                    $notes .= "\n\nPhysical examination:\n" . $physicalExam;
                }
                if ($treatmentPlan !== '') {
                    $notes .= "\n\nTreatment / plan:\n" . $treatmentPlan;
                }

                $healthRecordStatement = $db->prepare(
                    'INSERT INTO HealthAssessment (
                        submissionId,
                        patientId,
                        staffId,
                        assessmentType,
                        assessmentDate,
                        notes,
                        bloodPressureSystolic,
                        bloodPressureDiastolic,
                        temperatureCelsius,
                        heartRate,
                        heightCm,
                        weightKg
                     ) VALUES (?, ?, ?, ?, CURDATE(), ?, ?, ?, ?, ?, ?, ?)'
                );
                $healthRecordStatement->execute([
                    $submissionId,
                    $submission['patientId'],
                    $staffId,
                    'Patient consultation',
                    $notes,
                    $systolic,
                    $diastolic,
                    $temperatureCelsius,
                    $heartRate,
                    $heightCm,
                    $weightKg,
                ]);

                $markReviewedStatement = $db->prepare(
                    "UPDATE PatientAssessmentSubmission SET status = 'Reviewed'
                     WHERE submissionId = ? AND status = 'Pending'"
                );
                $markReviewedStatement->execute([$submissionId]);
                if ($markReviewedStatement->rowCount() !== 1) {
                    throw new RuntimeException('The patient submission status could not be updated.');
                }

                $notificationStatement = $db->prepare(
                    'INSERT INTO Notification (accountId, message) VALUES (?, ?)'
                );
                $notificationStatement->execute([
                    $submission['accountId'],
                    'Staff reviewed your ITR Assessment and added notes to your health record.',
                ]);
                $db->commit();
                $_SESSION['assessment_review_success'] = 'ITR Assessment reviewed and added to the patient health record.';
                header('Location: admin_dashboard.php?page=assessments');
                exit;
            }
        } catch (Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('Patient assessment review failed: ' . $error->getMessage());
            $assessmentReviewError = 'Unable to save the patient assessment right now. Please try again.';
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_assessment_submission'])) {
    $submittedToken = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';
    if (!hash_equals($_SESSION['dashboard_csrf'], $submittedToken)) {
        http_response_code(403);
        exit('Invalid form token. Please reload the page and try again.');
    }
    if (!in_array($role, ['staff', 'administrator'], true)) {
        http_response_code(403);
        exit('Only staff and administrators can update ITR Assessments.');
    }

    $submissionId = filter_var($_POST['submission_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $patientName = is_string($_POST['patient_name'] ?? null) ? trim($_POST['patient_name']) : '';
    $address = is_string($_POST['address'] ?? null) ? trim($_POST['address']) : '';
    $birthDate = is_string($_POST['birth_date'] ?? null) ? trim($_POST['birth_date']) : '';
    $spouseGuardian = is_string($_POST['spouse_guardian'] ?? null) ? trim($_POST['spouse_guardian']) : '';
    $familySerialNo = is_string($_POST['family_serial_no'] ?? null) ? trim($_POST['family_serial_no']) : '';
    $philHealthNo = is_string($_POST['philhealth_no'] ?? null) ? trim($_POST['philhealth_no']) : '';
    $occupationEducation = is_string($_POST['occupation_education'] ?? null) ? trim($_POST['occupation_education']) : '';
    $contactNo = is_string($_POST['contact_no'] ?? null) ? trim($_POST['contact_no']) : '';
    $chiefComplaints = is_string($_POST['chief_complaints'] ?? null) ? trim($_POST['chief_complaints']) : '';
    $parsedBirthDate = $birthDate === '' ? null : DateTimeImmutable::createFromFormat('!Y-m-d', $birthDate);
    $birthDateErrors = DateTimeImmutable::getLastErrors();
    $validBirthDate = $birthDate === '' || (
        $parsedBirthDate &&
        ($birthDateErrors === false || ($birthDateErrors['warning_count'] === 0 && $birthDateErrors['error_count'] === 0)) &&
        $parsedBirthDate->format('Y-m-d') === $birthDate &&
        $parsedBirthDate <= new DateTimeImmutable('today')
    );

    if ($submissionId === false) {
        $assessmentReviewError = 'Choose a valid ITR Assessment to update.';
    } elseif ($patientName === '' || mb_strlen($patientName) > 100) {
        $assessmentReviewError = 'Enter a patient name up to 100 characters long.';
    } elseif (mb_strlen($address) > 255 || mb_strlen($spouseGuardian) > 150 || mb_strlen($familySerialNo) > 100 ||
        mb_strlen($philHealthNo) > 100 || mb_strlen($occupationEducation) > 150 || mb_strlen($contactNo) > 20) {
        $assessmentReviewError = 'One or more assessment fields exceed their allowed length.';
    } elseif (!$validBirthDate) {
        $assessmentReviewError = 'Enter a valid date of birth that is not in the future.';
    } elseif ($chiefComplaints === '' || mb_strlen($chiefComplaints) > 10000) {
        $assessmentReviewError = 'Enter the chief complaints (up to 10,000 characters).';
    } else {
        $newAssessmentPhotoPath = null;
        $existingAssessmentPhotoPath = null;
        try {
            $db->beginTransaction();
            $currentAssessmentStatement = $db->prepare(
                'SELECT pas.photoPath, pas.chiefComplaints, pas.patientId, p.accountId
                 FROM PatientAssessmentSubmission pas
                 INNER JOIN Patient p ON p.patientId = pas.patientId
                 WHERE pas.submissionId = ?
                 LIMIT 1
                 FOR UPDATE'
            );
            $currentAssessmentStatement->execute([(int) $submissionId]);
            $currentAssessment = $currentAssessmentStatement->fetch();
            if (!$currentAssessment) {
                throw new RuntimeException('The ITR Assessment was not found.');
            }
            $existingAssessmentPhotoPath = $currentAssessment['photoPath'];
            $newAssessmentPhotoPath = storeDashboardImageUpload(
                is_array($_FILES['assessment_photo'] ?? null) ? $_FILES['assessment_photo'] : null,
                'assessment'
            );

            $updateAssessmentStatement = $db->prepare(
                'UPDATE PatientAssessmentSubmission
                 SET patientName = ?, address = ?, birthDate = ?, spouseGuardian = ?,
                     familySerialNo = ?, philHealthNo = ?, occupationEducation = ?,
                     contactNo = ?, chiefComplaints = ?, photoPath = ?
                 WHERE submissionId = ?'
            );
            $updateAssessmentStatement->execute([
                $patientName,
                $address !== '' ? $address : null,
                $birthDate !== '' ? $birthDate : null,
                $spouseGuardian !== '' ? $spouseGuardian : null,
                $familySerialNo !== '' ? $familySerialNo : null,
                $philHealthNo !== '' ? $philHealthNo : null,
                $occupationEducation !== '' ? $occupationEducation : null,
                $contactNo !== '' ? $contactNo : null,
                $chiefComplaints,
                $newAssessmentPhotoPath ?? $existingAssessmentPhotoPath,
                (int) $submissionId,
            ]);
            $updatePatientAccountStatement = $db->prepare(
                'UPDATE UserAccount SET fullName = ? WHERE accountId = ?'
            );
            $updatePatientAccountStatement->execute([
                $patientName,
                (int) $currentAssessment['accountId'],
            ]);
            $updatePatientProfileStatement = $db->prepare(
                'UPDATE Patient
                 SET birthDate = COALESCE(?, birthDate), contactNo = ?, address = ?,
                     spouseGuardian = ?, familySerialNo = ?, philHealthNo = ?,
                     occupationEducation = ?
                 WHERE patientId = ?'
            );
            $updatePatientProfileStatement->execute([
                $birthDate,
                $contactNo !== '' ? $contactNo : null,
                $address !== '' ? $address : null,
                $spouseGuardian !== '' ? $spouseGuardian : null,
                $familySerialNo !== '' ? $familySerialNo : null,
                $philHealthNo !== '' ? $philHealthNo : null,
                $occupationEducation !== '' ? $occupationEducation : null,
                $currentAssessment['patientId'],
            ]);
            $linkedHealthRecords = $db->prepare(
                'SELECT assessmentId, notes
                 FROM HealthAssessment
                 WHERE submissionId = ?
                 FOR UPDATE'
            );
            $linkedHealthRecords->execute([(int) $submissionId]);
            $updateHealthRecordNotes = $db->prepare(
                'UPDATE HealthAssessment SET notes = ? WHERE assessmentId = ?'
            );
            $oldComplaintPrefix = 'Patient complaint: ' . $currentAssessment['chiefComplaints'];
            foreach ($linkedHealthRecords->fetchAll() as $healthRecord) {
                $notes = (string) ($healthRecord['notes'] ?? '');
                $notesSuffix = str_starts_with($notes, $oldComplaintPrefix)
                    ? substr($notes, strlen($oldComplaintPrefix))
                    : ($notes === '' ? '' : "\n\n" . $notes);
                $updateHealthRecordNotes->execute([
                    'Patient complaint: ' . $chiefComplaints . $notesSuffix,
                    (int) $healthRecord['assessmentId'],
                ]);
            }
            $db->commit();

            if (
                $newAssessmentPhotoPath !== null &&
                $existingAssessmentPhotoPath !== null &&
                !deleteDashboardImage($existingAssessmentPhotoPath, 'assessment')
            ) {
                error_log('Unable to remove a replaced ITR Assessment photo.');
            }
            $_SESSION['assessment_review_success'] = 'ITR Assessment updated. Reports will show the saved information.';
            header('Location: admin_dashboard.php?page=assessments&assessment_id=' . (int) $submissionId);
            exit;
        } catch (InvalidArgumentException $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            if ($newAssessmentPhotoPath !== null && !deleteDashboardImage($newAssessmentPhotoPath, 'assessment')) {
                error_log('Unable to remove an unsaved ITR Assessment photo.');
            }
            $assessmentReviewError = $error->getMessage();
        } catch (Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            if ($newAssessmentPhotoPath !== null && !deleteDashboardImage($newAssessmentPhotoPath, 'assessment')) {
                error_log('Unable to remove an unsaved ITR Assessment photo.');
            }
            error_log('ITR Assessment update failed: ' . $error->getMessage());
            $assessmentReviewError = 'Unable to update the ITR Assessment right now. Please try again.';
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_program'])) {
    $programReturnPage = is_string($_POST['return_page'] ?? null) && $_POST['return_page'] === 'schedule'
        ? 'schedule'
        : 'programs';
    $programReturnMonth = is_string($_POST['return_month'] ?? null)
        && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $_POST['return_month']) === 1
        ? $_POST['return_month']
        : date('Y-m');
    $programReturnUrl = 'admin_dashboard.php?page=' . $programReturnPage
        . ($programReturnPage === 'schedule' ? '&month=' . $programReturnMonth . '#health-program-calendar' : '');
    $submittedToken = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';
    if (!hash_equals($_SESSION['dashboard_csrf'], $submittedToken)) {
        http_response_code(403);
        exit('Invalid form token. Please reload the page and try again.');
    }

    $programTitle = is_string($_POST['program_title'] ?? null) ? trim($_POST['program_title']) : '';
    $programDescription = is_string($_POST['program_description'] ?? null) ? trim($_POST['program_description']) : '';
    $programColorInputPresent = array_key_exists('program_color', $_POST);
    $submittedProgramColor = is_string($_POST['program_color'] ?? null) ? trim($_POST['program_color']) : '';
    $programColorIsValid = preg_match('/^#[0-9A-Fa-f]{6}$/', $submittedProgramColor) === 1;
    $programColor = $programColorIsValid
        ? strtoupper($submittedProgramColor)
        : wellnessProgramColorForTitle($programTitle);

    if ($programTitle === '' || strlen($programTitle) > 150) {
        $programCreateError = 'Enter a program title up to 150 characters long.';
    } elseif ($programColorInputPresent && !$programColorIsValid) {
        $programCreateError = 'Choose a valid program color.';
    } elseif (strlen($programDescription) > 10000) {
        $programCreateError = 'Program description must be 10,000 characters or fewer.';
    } else {
        if ($role === 'staff') {
            $staffStatement = $db->prepare('SELECT staffId FROM Staff WHERE accountId = ? LIMIT 1');
            $staffStatement->execute([$accountId]);
            $programStaffId = $staffStatement->fetchColumn();
        } else {
            $submittedStaffId = is_string($_POST['staff_id'] ?? null) ? trim($_POST['staff_id']) : '';
            $staffStatement = $db->prepare('SELECT staffId FROM Staff WHERE staffId = ? LIMIT 1');
            $staffStatement->execute([$submittedStaffId]);
            $programStaffId = $staffStatement->fetchColumn();
        }

        if (!$programStaffId) {
            $programCreateError = $role === 'staff'
                ? 'Your account is not linked to a staff profile.'
                : 'Select a valid staff member for this program.';
        } else {
            $programPhotoPath = null;
            try {
                $existingProgramTitles = $db->query('SELECT title FROM WellnessProgram')->fetchAll(PDO::FETCH_COLUMN);
                foreach ($existingProgramTitles as $existingProgramTitle) {
                    if (wellnessProgramTitlesMatch($programTitle, $existingProgramTitle)) {
                        throw new InvalidArgumentException(
                            'A wellness program with this title already exists. Edit the existing program instead.'
                        );
                    }
                }

                $programPhotoPath = storeDashboardImageUpload(
                    is_array($_FILES['program_photo'] ?? null) ? $_FILES['program_photo'] : null,
                    'program'
                );
                $db->beginTransaction();
                $insertProgram = $db->prepare(
                    'INSERT INTO WellnessProgram (staffId, title, description, photoPath, colorHex) VALUES (?, ?, ?, ?, ?)'
                );
                $insertProgram->execute([
                    $programStaffId,
                    $programTitle,
                    $programDescription !== '' ? $programDescription : null,
                    $programPhotoPath,
                    $programColor,
                ]);
                if ($role === 'staff') {
                    dashboardNotifyAdministrators(
                        $db,
                        'A staff member created the wellness program "' . $programTitle . '".',
                        $accountId
                    );
                }
                $db->commit();
                $_SESSION['program_create_success'] = true;
                header('Location: ' . $programReturnUrl);
                exit;
            } catch (InvalidArgumentException $error) {
                $programCreateError = $error->getMessage();
            } catch (Throwable $error) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                if ($programPhotoPath !== null && !deleteDashboardImage($programPhotoPath, 'program')) {
                    error_log('Unable to remove an unsaved wellness program photo.');
                }
                error_log('Wellness program creation failed: ' . $error->getMessage());
                $programCreateError = 'Unable to create the wellness program right now. Please try again.';
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['seed_standard_programs'])) {
    $seedReturnMonth = is_string($_POST['return_month'] ?? null)
        && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $_POST['return_month']) === 1
        ? $_POST['return_month']
        : date('Y-m');
    $seedReturnUrl = 'admin_dashboard.php?page=schedule&month=' . $seedReturnMonth . '#health-program-calendar';
    $submittedToken = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';
    if (!hash_equals($_SESSION['dashboard_csrf'], $submittedToken)) {
        http_response_code(403);
        exit('Invalid form token. Please reload the page and try again.');
    }

    if ($role === 'staff') {
        $staffStatement = $db->prepare('SELECT staffId FROM Staff WHERE accountId = ? LIMIT 1');
        $staffStatement->execute([$accountId]);
        $programStaffId = $staffStatement->fetchColumn();
    } else {
        $submittedStaffId = is_string($_POST['staff_id'] ?? null) ? trim($_POST['staff_id']) : '';
        $staffStatement = $db->prepare('SELECT staffId FROM Staff WHERE staffId = ? LIMIT 1');
        $staffStatement->execute([$submittedStaffId]);
        $programStaffId = $staffStatement->fetchColumn();
    }

    if (!$programStaffId) {
        $_SESSION['program_create_error'] = $role === 'staff'
            ? 'Your account is not linked to a staff profile.'
            : 'Select a valid staff member for these programs.';
        header('Location: ' . $seedReturnUrl);
        exit;
    }

    try {
        $db->beginTransaction();
        $existingProgramTitles = $db->query('SELECT title FROM WellnessProgram')->fetchAll(PDO::FETCH_COLUMN);
        $insertStandardProgram = $db->prepare(
            'INSERT INTO WellnessProgram (staffId, title, description, photoPath, colorHex) VALUES (?, ?, NULL, NULL, ?)'
        );
        $addedProgramCount = 0;
        foreach (wellnessProgramLegendTitles() as $standardProgramTitle) {
            $standardProgramExists = false;
            foreach ($existingProgramTitles as $existingProgramTitle) {
                if (wellnessProgramTitleMatchesStandard($existingProgramTitle, $standardProgramTitle)) {
                    $standardProgramExists = true;
                    break;
                }
            }
            if ($standardProgramExists) {
                continue;
            }

            $insertStandardProgram->execute([
                $programStaffId,
                $standardProgramTitle,
                wellnessProgramColorForTitle($standardProgramTitle),
            ]);
            $existingProgramTitles[] = $standardProgramTitle;
            $addedProgramCount++;
        }
        $db->commit();
        $_SESSION['program_manage_success'] = $addedProgramCount > 0
            ? $addedProgramCount . ' standard wellness programs added.'
            : 'The standard wellness programs already exist.';
        header('Location: ' . $seedReturnUrl);
        exit;
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        error_log('Standard wellness program setup failed: ' . $error->getMessage());
        $_SESSION['program_create_error'] = 'Unable to add the standard programs right now. Please try again.';
        header('Location: ' . $seedReturnUrl);
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_program'])) {
    $programReturnPage = is_string($_POST['return_page'] ?? null) && $_POST['return_page'] === 'schedule'
        ? 'schedule'
        : 'programs';
    $programReturnMonth = is_string($_POST['return_month'] ?? null)
        && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $_POST['return_month']) === 1
        ? $_POST['return_month']
        : date('Y-m');
    $programReturnUrl = 'admin_dashboard.php?page=' . $programReturnPage
        . ($programReturnPage === 'schedule' ? '&month=' . $programReturnMonth . '#health-program-calendar' : '');
    $submittedToken = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';
    if (!hash_equals($_SESSION['dashboard_csrf'], $submittedToken)) {
        http_response_code(403);
        exit('Invalid form token. Please reload the page and try again.');
    }

    $programId = filter_var($_POST['program_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $programTitle = is_string($_POST['program_title'] ?? null) ? trim($_POST['program_title']) : '';
    $programDescription = is_string($_POST['program_description'] ?? null) ? trim($_POST['program_description']) : '';
    $programColorInputPresent = array_key_exists('program_color', $_POST);
    $submittedProgramColor = is_string($_POST['program_color'] ?? null) ? trim($_POST['program_color']) : '';
    $programColorIsValid = preg_match('/^#[0-9A-Fa-f]{6}$/', $submittedProgramColor) === 1;
    $programColor = $programColorIsValid ? strtoupper($submittedProgramColor) : null;
    $programStaffId = $staffId;

    if ($programId === false) {
        $_SESSION['program_manage_error'] = 'Select a valid wellness program to update.';
    } elseif ($programTitle === '' || strlen($programTitle) > 150) {
        $_SESSION['program_manage_error'] = 'Enter a program title up to 150 characters long.';
    } elseif ($programColorInputPresent && !$programColorIsValid) {
        $_SESSION['program_manage_error'] = 'Choose a valid program color.';
    } elseif (strlen($programDescription) > 10000) {
        $_SESSION['program_manage_error'] = 'Program description must be 10,000 characters or fewer.';
    } else {
        if ($role === 'administrator') {
            $submittedStaffId = is_string($_POST['staff_id'] ?? null) ? trim($_POST['staff_id']) : '';
            $staffStatement = $db->prepare('SELECT staffId FROM Staff WHERE staffId = ? LIMIT 1');
            $staffStatement->execute([$submittedStaffId]);
            $programStaffId = $staffStatement->fetchColumn() ?: null;
        }

        if (!$programStaffId) {
            $_SESSION['program_manage_error'] = $role === 'staff'
                ? 'Your account is not linked to a staff profile.'
                : 'Select a valid staff member for this program.';
        } else {
            $newProgramPhotoPath = null;
            $existingProgramPhotoPath = null;
            try {
                $db->beginTransaction();
                $programOwnershipSql = 'SELECT programId, staffId, photoPath, colorHex FROM WellnessProgram WHERE programId = ? LIMIT 1 FOR UPDATE';
                $programOwnershipStatement = $db->prepare($programOwnershipSql);
                $programOwnershipStatement->execute([(int) $programId]);
                $ownedProgram = $programOwnershipStatement->fetch();
                if (!$ownedProgram) {
                    throw new RuntimeException('The wellness program was not found.');
                }
                $otherProgramTitlesStatement = $db->prepare(
                    'SELECT title FROM WellnessProgram WHERE programId <> ?'
                );
                $otherProgramTitlesStatement->execute([(int) $programId]);
                foreach ($otherProgramTitlesStatement->fetchAll(PDO::FETCH_COLUMN) as $otherProgramTitle) {
                    if (wellnessProgramTitlesMatch($programTitle, $otherProgramTitle)) {
                        throw new InvalidArgumentException(
                            'A wellness program with this title already exists. Choose a different title.'
                        );
                    }
                }
                $existingProgramPhotoPath = $ownedProgram['photoPath'];
                if ($role === 'staff') {
                    $programStaffId = $ownedProgram['staffId'];
                }
                $programColor = $programColor ?? wellnessProgramColorForTitle($programTitle, $ownedProgram['colorHex']);
                $newProgramPhotoPath = storeDashboardImageUpload(
                    is_array($_FILES['program_photo'] ?? null) ? $_FILES['program_photo'] : null,
                    'program'
                );

                $updateProgramStatement = $db->prepare(
                    'UPDATE WellnessProgram SET staffId = ?, title = ?, description = ?, photoPath = ?, colorHex = ? WHERE programId = ?'
                );
                $updateProgramStatement->execute([
                    $programStaffId,
                    $programTitle,
                    $programDescription !== '' ? $programDescription : null,
                    $newProgramPhotoPath ?? $existingProgramPhotoPath,
                    $programColor,
                    (int) $programId,
                ]);
                $db->commit();
                if (
                    $newProgramPhotoPath !== null &&
                    $existingProgramPhotoPath !== null &&
                    !deleteDashboardImage($existingProgramPhotoPath, 'program')
                ) {
                    error_log('Unable to remove a replaced wellness program photo.');
                }
                $_SESSION['program_manage_success'] = 'Wellness program updated.';
            } catch (InvalidArgumentException $error) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                if ($newProgramPhotoPath !== null && !deleteDashboardImage($newProgramPhotoPath, 'program')) {
                    error_log('Unable to remove an unsaved replacement wellness program photo.');
                }
                $_SESSION['program_manage_error'] = $error->getMessage();
            } catch (Throwable $error) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                if ($newProgramPhotoPath !== null && !deleteDashboardImage($newProgramPhotoPath, 'program')) {
                    error_log('Unable to remove an unsaved replacement wellness program photo.');
                }
                error_log('Wellness program update failed: ' . $error->getMessage());
                $_SESSION['program_manage_error'] = 'Unable to update the wellness program right now. Please try again.';
            }
        }
    }
    header('Location: ' . $programReturnUrl);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_program'])) {
    $programReturnPage = is_string($_POST['return_page'] ?? null) && $_POST['return_page'] === 'schedule'
        ? 'schedule'
        : 'programs';
    $programReturnMonth = is_string($_POST['return_month'] ?? null)
        && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $_POST['return_month']) === 1
        ? $_POST['return_month']
        : date('Y-m');
    $programReturnUrl = 'admin_dashboard.php?page=' . $programReturnPage
        . ($programReturnPage === 'schedule' ? '&month=' . $programReturnMonth . '#health-program-calendar' : '');
    $submittedToken = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';
    if (!hash_equals($_SESSION['dashboard_csrf'], $submittedToken)) {
        http_response_code(403);
        exit('Invalid form token. Please reload the page and try again.');
    }

    $programId = filter_var($_POST['program_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($programId === false) {
        $_SESSION['program_manage_error'] = 'Select a valid wellness program to delete.';
    } else {
        try {
            $db->beginTransaction();
            $programPhotoStatement = $db->prepare('SELECT photoPath FROM WellnessProgram WHERE programId = ? LIMIT 1 FOR UPDATE');
            $programPhotoStatement->execute([(int) $programId]);
            $programToDelete = $programPhotoStatement->fetch();
            if (!$programToDelete) {
                throw new RuntimeException('The wellness program was not found.');
            }

            $deleteProgramStatement = $db->prepare('DELETE FROM WellnessProgram WHERE programId = ?');
            $deleteProgramStatement->execute([(int) $programId]);
            if ($deleteProgramStatement->rowCount() !== 1) {
                throw new RuntimeException('The wellness program was not found or is not assigned to your account.');
            }
            $db->commit();
            if (!empty($programToDelete['photoPath']) && !deleteDashboardImage($programToDelete['photoPath'], 'program')) {
                error_log('Unable to remove a deleted wellness program photo.');
            }
            $_SESSION['program_manage_success'] = 'Wellness program and its scheduled dates deleted.';
        } catch (Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('Wellness program deletion failed: ' . $error->getMessage());
            $_SESSION['program_manage_error'] = 'Unable to delete the wellness program right now. Please try again.';
        }
    }
    header('Location: ' . $programReturnUrl);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['schedule_program'])) {
    $submittedToken = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';
    if (!hash_equals($_SESSION['dashboard_csrf'], $submittedToken)) {
        http_response_code(403);
        exit('Invalid form token. Please reload the page and try again.');
    }

    $programId = filter_var($_POST['program_id'] ?? null, FILTER_VALIDATE_INT);
    $eventDateValue = is_string($_POST['event_date'] ?? null) ? trim($_POST['event_date']) : '';
    $startTimeValue = is_string($_POST['start_time'] ?? null) ? trim($_POST['start_time']) : '';
    $endTimeValue = is_string($_POST['end_time'] ?? null) ? trim($_POST['end_time']) : '';
    $categoryValue = is_string($_POST['category'] ?? null) ? trim($_POST['category']) : '';
    $locationValue = is_string($_POST['location'] ?? null) ? trim($_POST['location']) : '';

    $parsedEventDate = DateTimeImmutable::createFromFormat('!Y-m-d', $eventDateValue);
    $dateErrors = DateTimeImmutable::getLastErrors();
    $validEventDate = $parsedEventDate &&
        ($dateErrors === false || ($dateErrors['warning_count'] === 0 && $dateErrors['error_count'] === 0)) &&
        $parsedEventDate->format('Y-m-d') === $eventDateValue;
    $validStartTime = preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $startTimeValue) === 1;
    $validEndTime = preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $endTimeValue) === 1;
    $eventStart = $validEventDate && $validStartTime
        ? DateTimeImmutable::createFromFormat('!Y-m-d H:i', $eventDateValue . ' ' . $startTimeValue)
        : false;
    $holidayName = $validEventDate ? philippineHolidayName($eventDateValue) : null;

    if (!$programId || !$validEventDate || !$validStartTime || !$validEndTime || $startTimeValue >= $endTimeValue) {
        $scheduleError = 'Choose a program, valid date and time, and an end time later than its start time.';
    } elseif ($holidayName !== null) {
        $scheduleError = 'This date is a holiday (' . $holidayName . ') and cannot be selected for a wellness program.';
    } elseif (!$eventStart || $eventStart <= new DateTimeImmutable('now')) {
        $scheduleError = 'Choose a future date and start time for this program.';
    } elseif (!in_array($categoryValue, $programCategories, true)) {
        $scheduleError = 'Choose a valid program category.';
    } elseif (strlen($locationValue) > 180) {
        $scheduleError = 'Location must be 180 characters or fewer.';
    } else {
        $programSql = 'SELECT programId, title FROM WellnessProgram WHERE programId = ?';
        $programParams = [$programId];

        $programStatement = $db->prepare($programSql . ' LIMIT 1');
        $programStatement->execute($programParams);
        $selectedProgram = $programStatement->fetch();
        if (!$selectedProgram) {
            $scheduleError = 'The selected program is not available for your account.';
        } else {
            try {
                $db->beginTransaction();
                $scheduleConflict = findWellnessProgramScheduleConflict(
                    $db,
                    $eventDateValue,
                    $startTimeValue,
                    $endTimeValue,
                    $locationValue !== '' ? $locationValue : null
                );
                if ($scheduleConflict !== null) {
                    $db->rollBack();
                    $scheduleError = 'This time overlaps with "' . $scheduleConflict['title'] . '" (' .
                        date('g:i A', strtotime($scheduleConflict['startTime'])) . '–' .
                        date('g:i A', strtotime($scheduleConflict['endTime'])) .
                        '). Choose a different time or location.';
                } else {
                    $insertSchedule = $db->prepare(
                        'INSERT INTO WellnessProgramSchedule (
                            programId,
                            eventDate,
                            startTime,
                            endTime,
                            category,
                            location,
                            createdByAccountId
                         ) VALUES (?, ?, ?, ?, ?, ?, ?)'
                    );
                    $insertSchedule->execute([
                        $programId,
                        $eventDateValue,
                        $startTimeValue,
                        $endTimeValue,
                        $categoryValue,
                        $locationValue !== '' ? $locationValue : null,
                        $accountId,
                    ]);
                    dashboardNotifyTeam(
                        $db,
                        'A wellness program was scheduled: "' . $selectedProgram['title'] . '" on ' .
                            $parsedEventDate->format('M j, Y') . '.',
                        $accountId
                    );
                    $db->commit();
                    $_SESSION['program_schedule_success'] = true;
                    header('Location: admin_dashboard.php?page=schedule');
                    exit;
                }
            } catch (Throwable $error) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                error_log('Wellness program scheduling failed: ' . $error->getMessage());
                $scheduleError = 'Unable to schedule the wellness program right now. Please try again.';
            }
        }
    }
}

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    (isset($_POST['update_program_schedule']) || isset($_POST['delete_program_schedule']))
) {
    $submittedToken = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';
    if (!hash_equals($_SESSION['dashboard_csrf'], $submittedToken)) {
        http_response_code(403);
        exit('Invalid form token. Please reload the page and try again.');
    }

    $programScheduleReturnPage = is_string($_POST['return_page'] ?? null) && $_POST['return_page'] === 'appointments'
        ? 'appointments'
        : 'schedule';
    $programScheduleReturnMonth = is_string($_POST['return_month'] ?? null) &&
        preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $_POST['return_month']) === 1
        ? $_POST['return_month']
        : '';
    $programScheduleReturnDate = is_string($_POST['return_date'] ?? null) &&
        preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['return_date']) === 1
        ? $_POST['return_date']
        : '';
    $programScheduleReturnUrl = 'admin_dashboard.php?page=' . $programScheduleReturnPage;
    if ($programScheduleReturnMonth !== '') {
        $programScheduleReturnUrl .= '&month=' . rawurlencode($programScheduleReturnMonth);
        if ($programScheduleReturnDate !== '') {
            $programScheduleReturnUrl .= '&date=' . rawurlencode($programScheduleReturnDate);
        }
        $programScheduleReturnUrl .= $programScheduleReturnPage === 'appointments'
            ? '#appointment-calendar'
            : '#health-program-calendar';
    }

    $scheduleId = filter_var($_POST['schedule_id'] ?? null, FILTER_VALIDATE_INT);
    $isDeleting = isset($_POST['delete_program_schedule']);
    $programId = filter_var($_POST['program_id'] ?? null, FILTER_VALIDATE_INT);
    $eventDateValue = is_string($_POST['event_date'] ?? null) ? trim($_POST['event_date']) : '';
    $startTimeValue = is_string($_POST['start_time'] ?? null) ? trim($_POST['start_time']) : '';
    $endTimeValue = is_string($_POST['end_time'] ?? null) ? trim($_POST['end_time']) : '';
    $categoryValue = is_string($_POST['category'] ?? null) ? trim($_POST['category']) : '';
    $locationValue = is_string($_POST['location'] ?? null) ? trim($_POST['location']) : '';
    $parsedEventDate = DateTimeImmutable::createFromFormat('!Y-m-d', $eventDateValue);
    $dateErrors = DateTimeImmutable::getLastErrors();
    $validEventDate = $parsedEventDate &&
        ($dateErrors === false || ($dateErrors['warning_count'] === 0 && $dateErrors['error_count'] === 0)) &&
        $parsedEventDate->format('Y-m-d') === $eventDateValue;
    $validStartTime = preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $startTimeValue) === 1;
    $validEndTime = preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $endTimeValue) === 1;
    $eventStart = $validEventDate && $validStartTime
        ? DateTimeImmutable::createFromFormat('!Y-m-d H:i', $eventDateValue . ' ' . $startTimeValue)
        : false;
    $holidayName = $validEventDate ? philippineHolidayName($eventDateValue) : null;

    if (!$scheduleId) {
        $scheduleError = 'Choose a valid scheduled program.';
    } elseif (!$isDeleting && (
        !$programId ||
        !$validEventDate ||
        !$validStartTime ||
        !$validEndTime ||
        $startTimeValue >= $endTimeValue ||
        $holidayName !== null ||
        !$eventStart ||
        $eventStart <= new DateTimeImmutable('now') ||
        !in_array($categoryValue, $programCategories, true) ||
        strlen($locationValue) > 180
    )) {
        $scheduleError = $holidayName !== null
            ? 'This date is a holiday (' . $holidayName . ') and cannot be selected for a wellness program.'
            : 'Enter a valid future program date, time, category, and location.';
    } else {
        try {
            $db->beginTransaction();
            $scheduleOwnerSql = '
                SELECT eventId
                FROM WellnessProgramSchedule
                WHERE eventId = ?
                LIMIT 1
                FOR UPDATE';
            $scheduleOwner = $db->prepare($scheduleOwnerSql);
            $scheduleOwner->execute([$scheduleId]);

            if (!$scheduleOwner->fetch()) {
                $db->rollBack();
                $scheduleError = 'Scheduled program not found.';
            } elseif ($isDeleting) {
                $deleteSchedule = $db->prepare('DELETE FROM WellnessProgramSchedule WHERE eventId = ?');
                $deleteSchedule->execute([$scheduleId]);
                $db->commit();
                $_SESSION['program_schedule_success'] = true;
                header('Location: ' . $programScheduleReturnUrl);
                exit;
            } else {
                $programOwner = $db->prepare('SELECT 1 FROM WellnessProgram WHERE programId = ? LIMIT 1');
                $programOwner->execute([$programId]);
                if (!$programOwner->fetchColumn()) {
                    $db->rollBack();
                    $scheduleError = 'The selected program is not available.';
                } else {
                    $scheduleConflict = findWellnessProgramScheduleConflict(
                        $db,
                        $eventDateValue,
                        $startTimeValue,
                        $endTimeValue,
                        $locationValue !== '' ? $locationValue : null,
                        $scheduleId
                    );
                    if ($scheduleConflict !== null) {
                        $db->rollBack();
                        $scheduleError = 'This time overlaps with "' . $scheduleConflict['title'] . '" (' .
                            date('g:i A', strtotime($scheduleConflict['startTime'])) . '–' .
                            date('g:i A', strtotime($scheduleConflict['endTime'])) .
                            '). Choose a different time or location.';
                    } else {
                        $updateSchedule = $db->prepare(
                            'UPDATE WellnessProgramSchedule
                             SET programId = ?, eventDate = ?, startTime = ?, endTime = ?, category = ?, location = ?
                             WHERE eventId = ?'
                        );
                        $updateSchedule->execute([
                            $programId,
                            $eventDateValue,
                            $startTimeValue,
                            $endTimeValue,
                            $categoryValue,
                            $locationValue !== '' ? $locationValue : null,
                            $scheduleId,
                        ]);
                        $db->commit();
                        $_SESSION['program_schedule_success'] = true;
                        header('Location: ' . $programScheduleReturnUrl);
                        exit;
                    }
                }
            }
        } catch (Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('Wellness program schedule update failed: ' . $error->getMessage());
            $scheduleError = 'Unable to update the scheduled program right now. Please try again.';
        }
    }
}

$appointmentError = (string) ($_SESSION['appointment_error'] ?? '');
unset($_SESSION['appointment_error']);
$appointmentSuccess = (string) ($_SESSION['appointment_success'] ?? '');
unset($_SESSION['appointment_success']);
$appointmentStatuses = ['Pending', 'Confirmed', 'Cancelled', 'Canceled', 'Completed'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_appointment'])) {
    $submittedToken = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';
    if (!hash_equals($_SESSION['dashboard_csrf'], $submittedToken)) {
        http_response_code(403);
        exit('Invalid form token. Please reload the page and try again.');
    }

    $patientIdValue = is_string($_POST['patient_id'] ?? null) ? trim($_POST['patient_id']) : '';
    $appointmentDateValue = is_string($_POST['appointment_datetime'] ?? null)
        ? trim($_POST['appointment_datetime'])
        : '';
    $appointmentDate = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $appointmentDateValue);
    $appointmentDateErrors = DateTimeImmutable::getLastErrors();
    $validAppointmentDate = $appointmentDate &&
        ($appointmentDateErrors === false || (
            $appointmentDateErrors['warning_count'] === 0 &&
            $appointmentDateErrors['error_count'] === 0
        )) &&
        $appointmentDate->format('Y-m-d\TH:i') === $appointmentDateValue;

    if ($patientIdValue === '' || !$validAppointmentDate) {
        $appointmentError = 'Choose a patient and a valid appointment date and time.';
    } elseif ($appointmentDate <= new DateTimeImmutable('now')) {
        $appointmentError = 'Choose a future appointment date and time.';
    } elseif (($dateRestriction = calendarAppointmentDateRestriction($db, $appointmentDate->format('Y-m-d'))) !== null) {
        $appointmentError = 'Appointments cannot be scheduled on ' . $dateRestriction . '. Choose another date.';
    } else {
        try {
            $db->beginTransaction();
            $patientStatement = $db->prepare(
                'SELECT p.patientId, ua.accountId, ua.email, ua.fullName
                 FROM Patient p
                 INNER JOIN UserAccount ua ON ua.accountId = p.accountId
                 WHERE p.patientId = ?
                 LIMIT 1
                 FOR UPDATE'
            );
            $patientStatement->execute([$patientIdValue]);
            $selectedPatient = $patientStatement->fetch();
            if (!$selectedPatient) {
                $db->rollBack();
                $appointmentError = 'The selected patient account could not be found.';
            } else {
                $appointmentDateTime = $appointmentDate->format('Y-m-d H:i:s');
                if (appointmentSlotHasConflict($db, $appointmentDateTime)) {
                    $db->rollBack();
                    $appointmentError = 'That appointment time is already booked. Choose another time.';
                } else {
                    $appointmentStatement = $db->prepare(
                        'INSERT INTO Schedule (patientId, dateTime, status) VALUES (?, ?, ?)'
                    );
                    $appointmentStatement->execute([
                        $patientIdValue,
                        $appointmentDateTime,
                        'Pending',
                    ]);
                    $notificationStatement = $db->prepare(
                        'INSERT INTO Notification (accountId, message) VALUES (?, ?)'
                    );
                    $notificationStatement->execute([
                        $selectedPatient['accountId'],
                        'A new appointment was scheduled for ' . $appointmentDate->format('M j, Y \a\t g:i A') . '.',
                    ]);
                    dashboardNotifyTeam(
                        $db,
                        'A new patient appointment was scheduled for ' . $appointmentDate->format('M j, Y \a\t g:i A') . '.',
                        $accountId
                    );
                    $db->commit();
                    $emailSent = true;
                    try {
                        sendPatientAppointmentEmail(
                            $selectedPatient['email'],
                            $selectedPatient['fullName'],
                            $appointmentDate,
                            'Pending'
                        );
                    } catch (Throwable $mailError) {
                        $emailSent = false;
                        error_log('Appointment email delivery failed: ' . $mailError->getMessage());
                    }
                    $_SESSION['appointment_success'] = $emailSent
                        ? 'Appointment was scheduled and an email was sent to the patient.'
                        : 'Appointment was scheduled and the in-system notification was saved, but the patient email could not be sent.';
                    header('Location: admin_dashboard.php?page=appointments');
                    exit;
                }
            }
        } catch (Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('Appointment creation failed: ' . $error->getMessage());
            $appointmentError = 'Unable to schedule the appointment right now. Please try again.';
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_appointment'])) {
    $submittedToken = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';
    if (!hash_equals($_SESSION['dashboard_csrf'], $submittedToken)) {
        http_response_code(403);
        exit('Invalid form token. Please reload the page and try again.');
    }

    $scheduleId = filter_var($_POST['schedule_id'] ?? null, FILTER_VALIDATE_INT);
    $status = is_string($_POST['status'] ?? null) ? trim($_POST['status']) : '';
    $appointmentDateValue = is_string($_POST['appointment_datetime'] ?? null)
        ? trim($_POST['appointment_datetime'])
        : '';
    $appointmentDate = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $appointmentDateValue);
    $appointmentDateErrors = DateTimeImmutable::getLastErrors();
    $validAppointmentDate = $appointmentDate &&
        ($appointmentDateErrors === false || (
            $appointmentDateErrors['warning_count'] === 0 &&
            $appointmentDateErrors['error_count'] === 0
        )) &&
        $appointmentDate->format('Y-m-d\TH:i') === $appointmentDateValue;

    if (!$scheduleId || !in_array($status, $appointmentStatuses, true) || !$validAppointmentDate) {
        $appointmentError = 'Enter a valid appointment date, time, and status.';
    } else {
        try {
            $db->beginTransaction();
            $appointmentOwnerStatement = $db->prepare(
                'SELECT s.patientId, s.dateTime AS currentDateTime, p.accountId, ua.email, ua.fullName
                 FROM Schedule s
                 INNER JOIN Patient p ON p.patientId = s.patientId
                 INNER JOIN UserAccount ua ON ua.accountId = p.accountId
                 WHERE s.scheduleId = ?
                 LIMIT 1
                 FOR UPDATE'
            );
            $appointmentOwnerStatement->execute([$scheduleId]);
            $appointmentOwner = $appointmentOwnerStatement->fetch();
            if (!$appointmentOwner) {
                $db->rollBack();
                $appointmentError = 'Appointment not found.';
            } else {
                $appointmentDateTime = $appointmentDate->format('Y-m-d H:i:s');
                $dateRestriction = calendarAppointmentDateRestriction($db, $appointmentDate->format('Y-m-d'));
                if ($dateRestriction !== null && $appointmentDateTime !== $appointmentOwner['currentDateTime']) {
                    $db->rollBack();
                    $appointmentError = 'Appointments cannot be moved to ' . $dateRestriction . '. Choose another date.';
                } else {
                    $hasActiveStatus = !in_array($status, ['Cancelled', 'Canceled', 'Completed'], true);
                    if (
                        $hasActiveStatus &&
                        appointmentSlotHasConflict($db, $appointmentDateTime, $scheduleId)
                    ) {
                        $db->rollBack();
                        $appointmentError = 'That appointment time is already booked. Choose another time.';
                    } else {
                        $updateAppointment = $db->prepare(
                            'UPDATE Schedule SET dateTime = ?, status = ? WHERE scheduleId = ?'
                        );
                        $updateAppointment->execute([
                            $appointmentDateTime,
                            $status,
                            $scheduleId,
                        ]);
                        $notificationStatement = $db->prepare(
                            'INSERT INTO Notification (accountId, message) VALUES (?, ?)'
                        );
                        $notificationStatement->execute([
                            $appointmentOwner['accountId'],
                            'Your appointment was updated: ' . $appointmentDate->format('M j, Y \a\t g:i A') . ' (' . $status . ').',
                        ]);
                        dashboardNotifyTeam(
                            $db,
                            'A patient appointment was updated to ' . $status . ' for ' . $appointmentDate->format('M j, Y \a\t g:i A') . '.',
                            $accountId
                        );
                        $db->commit();
                        $emailSent = true;
                        try {
                            sendPatientAppointmentEmail(
                                $appointmentOwner['email'],
                                $appointmentOwner['fullName'],
                                $appointmentDate,
                                $status,
                                true
                            );
                        } catch (Throwable $mailError) {
                            $emailSent = false;
                            error_log('Appointment update email delivery failed: ' . $mailError->getMessage());
                        }
                        $_SESSION['appointment_success'] = $emailSent
                            ? 'Appointment was updated and an email was sent to the patient.'
                            : 'Appointment was updated and the in-system notification was saved, but the patient email could not be sent.';
                        header('Location: admin_dashboard.php?page=appointments');
                        exit;
                    }
                }
            }
        } catch (Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('Appointment update failed: ' . $error->getMessage());
            $appointmentError = 'Unable to update the appointment right now. Please try again.';
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_appointment'])) {
    $submittedToken = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';
    if (!hash_equals($_SESSION['dashboard_csrf'], $submittedToken)) {
        http_response_code(403);
        exit('Invalid form token. Please reload the page and try again.');
    }

    $scheduleId = filter_var($_POST['schedule_id'] ?? null, FILTER_VALIDATE_INT);
    if (!$scheduleId) {
        $appointmentError = 'Appointment not found.';
    } else {
        try {
            $db->beginTransaction();
            $ownerStatement = $db->prepare(
                'SELECT s.patientId, s.dateTime, p.accountId, ua.fullName
                 FROM Schedule s
                 INNER JOIN Patient p ON p.patientId = s.patientId
                 INNER JOIN UserAccount ua ON ua.accountId = p.accountId
                 WHERE s.scheduleId = ?
                 LIMIT 1
                 FOR UPDATE'
            );
            $ownerStatement->execute([$scheduleId]);
            $owner = $ownerStatement->fetch();
            if (!$owner) {
                $db->rollBack();
                $appointmentError = 'Appointment not found.';
            } else {
                $deleteStatement = $db->prepare('DELETE FROM Schedule WHERE scheduleId = ?');
                $deleteStatement->execute([$scheduleId]);
                $notificationStatement = $db->prepare(
                    'INSERT INTO Notification (accountId, message) VALUES (?, ?)'
                );
                $appointmentDate = new DateTimeImmutable($owner['dateTime']);
                $notificationStatement->execute([
                    $owner['accountId'],
                    'Your appointment for ' . $appointmentDate->format('M j, Y \a\t g:i A') . ' was cancelled.',
                ]);
                dashboardNotifyTeam(
                    $db,
                    'An appointment for ' . $owner['fullName'] . ' was deleted.',
                    $accountId
                );
                $db->commit();
                $_SESSION['appointment_success'] = 'Appointment was deleted.';
                header('Location: admin_dashboard.php?page=appointments');
                exit;
            }
        } catch (Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('Appointment deletion failed: ' . $error->getMessage());
            $appointmentError = 'Unable to delete the appointment right now. Please try again.';
        }
    }
}

$programSql = 'SELECT programId, title FROM WellnessProgram';
$programParams = [];
$programSql .= ' ORDER BY title ASC';
$programStatement = $db->prepare($programSql);
$programStatement->execute($programParams);
$availablePrograms = $programStatement->fetchAll();

$staffStatement = $db->query(
    'SELECT s.staffId, s.position, ua.fullName, ua.email
     FROM Staff s
     INNER JOIN UserAccount ua ON ua.accountId = s.accountId
     ORDER BY ua.fullName ASC'
);
$availableStaff = $staffStatement->fetchAll();
$staffCount = count($availableStaff);
$accountDirectory = [];
$pendingAccountRequests = [];
$accountFilter = is_string($_GET['account_role'] ?? null) ? $_GET['account_role'] : 'all';
if (!in_array($accountFilter, ['all', 'administrator', 'staff', 'patient'], true)) {
    $accountFilter = 'all';
}
if ($dashboardPage === 'team' && $role === 'administrator') {
    $accountDirectoryStatement = $db->query(
        "SELECT ua.accountId, ua.fullName, ua.email, 'administrator' AS role, 'Administrator' AS position
         FROM Administrator a
         INNER JOIN UserAccount ua ON ua.accountId = a.accountId
         UNION ALL
         SELECT ua.accountId, ua.fullName, ua.email, 'staff' AS role, s.position
         FROM Staff s
         INNER JOIN UserAccount ua ON ua.accountId = s.accountId
         UNION ALL
         SELECT ua.accountId, ua.fullName, ua.email, 'patient' AS role, '—' AS position
         FROM Patient p
         INNER JOIN UserAccount ua ON ua.accountId = p.accountId
         ORDER BY fullName ASC"
    );
    $accountDirectory = $accountDirectoryStatement->fetchAll();

    $pendingAccountRequestsStatement = $db->query(
        "SELECT p.patientId, ua.fullName, ua.email
         FROM Patient p
         INNER JOIN UserAccount ua ON ua.accountId = p.accountId
         WHERE p.verificationStatus = 'Pending'
         ORDER BY p.patientId ASC
         LIMIT 100"
    );
    $pendingAccountRequests = $pendingAccountRequestsStatement->fetchAll();
}

$upcomingSchedulesSql = '
    SELECT wps.eventDate, wps.startTime, wps.endTime, wps.category, wps.location, wp.title
    FROM WellnessProgramSchedule wps
    INNER JOIN WellnessProgram wp ON wp.programId = wps.programId
    WHERE (wps.eventDate > CURRENT_DATE
       OR (wps.eventDate = CURRENT_DATE AND wps.endTime >= CURRENT_TIME))';
$upcomingScheduleParams = [];
$upcomingSchedulesSql .= ' ORDER BY wps.eventDate ASC, wps.startTime ASC LIMIT 10';
$upcomingSchedulesStatement = $db->prepare($upcomingSchedulesSql);
$upcomingSchedulesStatement->execute($upcomingScheduleParams);
$upcomingProgramSchedules = $upcomingSchedulesStatement->fetchAll();
$calendarSchedulesSql = '
    SELECT wps.eventId, wps.programId, wps.eventDate, wps.startTime, wps.endTime, wps.category, wps.location, wp.title
    FROM WellnessProgramSchedule wps
    INNER JOIN WellnessProgram wp ON wp.programId = wps.programId
    WHERE (wps.eventDate > CURRENT_DATE
       OR (wps.eventDate = CURRENT_DATE AND wps.endTime >= CURRENT_TIME))
      ';
$calendarScheduleParams = [];
$calendarSchedulesSql .= ' ORDER BY wps.eventDate ASC, wps.startTime ASC';
$calendarSchedulesStatement = $db->prepare($calendarSchedulesSql);
$calendarSchedulesStatement->execute($calendarScheduleParams);
$calendarProgramSchedules = $calendarSchedulesStatement->fetchAll();

$programListSql = '
    SELECT wp.programId, wp.staffId, wp.title, wp.description, wp.photoPath, wp.colorHex, ua.fullName AS staffName
    FROM WellnessProgram wp
    INNER JOIN Staff s ON s.staffId = wp.staffId
    INNER JOIN UserAccount ua ON ua.accountId = s.accountId';
$programListParams = [];
$programListSql .= ' ORDER BY wp.title ASC';
$programListStatement = $db->prepare($programListSql);
$programListStatement->execute($programListParams);
$programList = $programListStatement->fetchAll();

$patientsStatement = $db->query(
    'SELECT p.patientId, ua.fullName, p.contactNo
     FROM Patient p
     INNER JOIN UserAccount ua ON ua.accountId = p.accountId
     ORDER BY ua.fullName ASC'
);
$patients = $patientsStatement->fetchAll();

$upcomingAppointmentsStatement = $db->query(
    "SELECT
        s.scheduleId,
        s.patientId,
        s.dateTime,
        s.status,
        ua.fullName AS patientName,
        p.contactNo
     FROM Schedule s
     INNER JOIN Patient p ON p.patientId = s.patientId
     INNER JOIN UserAccount ua ON ua.accountId = p.accountId
     WHERE s.dateTime >= NOW()
       AND s.status NOT IN ('Cancelled', 'Canceled', 'Completed')
     ORDER BY s.dateTime ASC
     LIMIT 6"
);
$upcomingAppointments = $upcomingAppointmentsStatement->fetchAll();

$pendingAssessmentSubmissions = [];
$selectedAssessmentSubmissionId = filter_var(
    $_GET['assessment_id'] ?? $_POST['submission_id'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);
$selectedAssessmentSubmission = null;
if (in_array($role, ['staff', 'administrator'], true)) {
    $pendingAssessmentStatement = $db->query(
        "SELECT
            pas.submissionId,
            pas.submittedAt,
            pas.patientName,
            pas.status
         FROM PatientAssessmentSubmission pas
         ORDER BY (pas.status = 'Pending') DESC, pas.submittedAt DESC, pas.submissionId DESC
         LIMIT 100"
    );
    $pendingAssessmentSubmissions = $pendingAssessmentStatement->fetchAll();
    if ($selectedAssessmentSubmissionId !== false && $selectedAssessmentSubmissionId !== null) {
        $selectedAssessmentStatement = $db->prepare(
            "SELECT
                pas.submissionId,
                pas.patientId,
                pas.submittedAt,
                pas.patientName,
                pas.address,
                pas.birthDate,
                pas.spouseGuardian,
                pas.familySerialNo,
                pas.philHealthNo,
                pas.occupationEducation,
                pas.contactNo,
                pas.chiefComplaints,
                pas.photoPath,
                pas.status,
                p.verificationStatus,
                (SELECT ha.bloodPressureSystolic
                 FROM HealthAssessment ha
                 WHERE ha.patientId = pas.patientId AND ha.bloodPressureSystolic IS NOT NULL
                 ORDER BY ha.assessmentDate DESC, ha.assessmentId DESC
                 LIMIT 1) AS previousBloodPressureSystolic,
                (SELECT ha.bloodPressureDiastolic
                 FROM HealthAssessment ha
                 WHERE ha.patientId = pas.patientId AND ha.bloodPressureDiastolic IS NOT NULL
                 ORDER BY ha.assessmentDate DESC, ha.assessmentId DESC
                 LIMIT 1) AS previousBloodPressureDiastolic,
                (SELECT ha.temperatureCelsius
                 FROM HealthAssessment ha
                 WHERE ha.patientId = pas.patientId AND ha.temperatureCelsius IS NOT NULL
                 ORDER BY ha.assessmentDate DESC, ha.assessmentId DESC
                 LIMIT 1) AS previousTemperatureCelsius,
                (SELECT ha.heartRate
                 FROM HealthAssessment ha
                 WHERE ha.patientId = pas.patientId AND ha.heartRate IS NOT NULL
                 ORDER BY ha.assessmentDate DESC, ha.assessmentId DESC
                 LIMIT 1) AS previousHeartRate,
                (SELECT ha.heightCm
                 FROM HealthAssessment ha
                 WHERE ha.patientId = pas.patientId AND ha.heightCm IS NOT NULL
                 ORDER BY ha.assessmentDate DESC, ha.assessmentId DESC
                 LIMIT 1) AS previousHeightCm,
                (SELECT ha.weightKg
                 FROM HealthAssessment ha
                 WHERE ha.patientId = pas.patientId AND ha.weightKg IS NOT NULL
                 ORDER BY ha.assessmentDate DESC, ha.assessmentId DESC
                 LIMIT 1) AS previousWeightKg
             FROM PatientAssessmentSubmission pas
             INNER JOIN Patient p ON p.patientId = pas.patientId
             WHERE pas.submissionId = ?
             LIMIT 1"
        );
        $selectedAssessmentStatement->execute([(int) $selectedAssessmentSubmissionId]);
        $selectedAssessmentSubmission = $selectedAssessmentStatement->fetch() ?: null;
    }
}

$appointmentListStatement = $db->query(
    'SELECT
        s.scheduleId,
        s.patientId,
        s.dateTime,
        s.status,
        ua.fullName AS patientName,
        p.contactNo
     FROM Schedule s
     INNER JOIN Patient p ON p.patientId = s.patientId
     INNER JOIN UserAccount ua ON ua.accountId = p.accountId
     ORDER BY s.dateTime DESC
     LIMIT 200'
);
$appointments = $appointmentListStatement->fetchAll();

$pendingPatientVerifications = (int) $db->query(
    "SELECT COUNT(*) FROM Patient WHERE verificationStatus = 'Pending'"
)->fetchColumn();
$patientRecords = [];
$selectedPatientRecord = null;
$selectedPatientHealthRecords = [];
$selectedPatientDocuments = [];
$selectedPatientId = is_string($_GET['patient_id'] ?? null) ? trim($_GET['patient_id']) : '';
if ($dashboardPage === 'patients') {
    $patientRecordsStatement = $db->query(
        'SELECT p.patientId, p.accountId, p.birthDate, p.contactNo, p.verificationStatus,
                p.verifiedAt, ua.fullName, ua.email
         FROM Patient p
         INNER JOIN UserAccount ua ON ua.accountId = p.accountId
         ORDER BY (p.verificationStatus = "Pending") DESC, ua.fullName ASC
         LIMIT 200'
    );
    $patientRecords = $patientRecordsStatement->fetchAll();
    if ($selectedPatientId !== '' && strlen($selectedPatientId) <= 20) {
        $selectedPatientStatement = $db->prepare(
            'SELECT p.patientId, p.accountId, p.birthDate, p.contactNo, p.address,
                    p.spouseGuardian, p.familySerialNo, p.philHealthNo, p.occupationEducation,
                    p.verificationStatus,
                    p.verifiedAt, verifiedAccount.fullName AS verifiedByName, ua.fullName, ua.email
             FROM Patient p
             INNER JOIN UserAccount ua ON ua.accountId = p.accountId
             LEFT JOIN UserAccount verifiedAccount ON verifiedAccount.accountId = p.verifiedByAccountId
             WHERE p.patientId = ?
             LIMIT 1'
        );
        $selectedPatientStatement->execute([$selectedPatientId]);
        $selectedPatientRecord = $selectedPatientStatement->fetch() ?: null;
        if ($selectedPatientRecord) {
            $selectedHealthRecordsStatement = $db->prepare(
                'SELECT ha.assessmentDate, ha.assessmentType, ha.notes,
                        ha.bloodPressureSystolic, ha.bloodPressureDiastolic,
                        ha.temperatureCelsius, ha.heartRate, ha.heightCm, ha.weightKg,
                        ua.fullName AS staffName
                 FROM HealthAssessment ha
                 LEFT JOIN Staff s ON s.staffId = ha.staffId
                 LEFT JOIN UserAccount ua ON ua.accountId = s.accountId
                 WHERE ha.patientId = ?
                 ORDER BY ha.assessmentDate DESC, ha.assessmentId DESC
                 LIMIT 100'
            );
            $selectedHealthRecordsStatement->execute([$selectedPatientId]);
            $selectedPatientHealthRecords = $selectedHealthRecordsStatement->fetchAll();

            $selectedPatientDocumentsStatement = $db->prepare(
                'SELECT documentId, documentType, documentLabel, uploadedAt
                 FROM PatientDocument
                 WHERE patientId = ?
                 ORDER BY uploadedAt DESC, documentId DESC
                 LIMIT 100'
            );
            $selectedPatientDocumentsStatement->execute([$selectedPatientId]);
            $selectedPatientDocuments = $selectedPatientDocumentsStatement->fetchAll();
        }
    }
}

$reportStartInput = is_string($_GET['start_date'] ?? null) ? $_GET['start_date'] : date('Y-m-01');
$reportEndInput = is_string($_GET['end_date'] ?? null) ? $_GET['end_date'] : date('Y-m-d');
$parseReportDate = static function (string $value): ?DateTimeImmutable {
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
        return null;
    }

    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    $errors = DateTimeImmutable::getLastErrors();
    if (
        !$date ||
        ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) ||
        $date->format('Y-m-d') !== $value
    ) {
        return null;
    }

    return $date;
};
$reportStart = $parseReportDate($reportStartInput);
$reportEnd = $parseReportDate($reportEndInput);
$reportError = '';
$reportAppointments = [];
$reportProgramSchedules = [];
$reportAssessments = [];
$reportHealthRecords = [];
$patientReportId = is_string($_GET['patient_report_id'] ?? null) ? trim($_GET['patient_report_id']) : '';
$patientReportError = '';
$patientReportPatient = null;
$patientReportAppointments = [];
$patientReportHealthRecords = [];
if ($dashboardPage === 'reports' && $patientReportId !== '') {
    if (strlen($patientReportId) > 20) {
        $patientReportError = 'Select a valid patient to generate a report.';
    } else {
        $patientReportStatement = $db->prepare(
            'SELECT p.patientId, ua.fullName
             FROM Patient p
             INNER JOIN UserAccount ua ON ua.accountId = p.accountId
             WHERE p.patientId = ?
             LIMIT 1'
        );
        $patientReportStatement->execute([$patientReportId]);
        $patientReportPatient = $patientReportStatement->fetch() ?: null;
        if (!$patientReportPatient) {
            $patientReportError = 'Select a valid patient to generate a report.';
        } else {
            $patientReportAppointmentStatement = $db->prepare(
                'SELECT dateTime, status
                 FROM Schedule
                 WHERE patientId = ?
                 ORDER BY dateTime DESC
                 LIMIT 500'
            );
            $patientReportAppointmentStatement->execute([$patientReportId]);
            $patientReportAppointments = $patientReportAppointmentStatement->fetchAll();

            $patientReportHealthStatement = $db->prepare(
                'SELECT ha.assessmentDate, ha.assessmentType, ha.notes,
                        ha.bloodPressureSystolic, ha.bloodPressureDiastolic,
                        ha.temperatureCelsius, ha.heartRate, ha.heightCm, ha.weightKg,
                        staffAccount.fullName AS staffName
                 FROM HealthAssessment ha
                 LEFT JOIN Staff s ON s.staffId = ha.staffId
                 LEFT JOIN UserAccount staffAccount ON staffAccount.accountId = s.accountId
                 WHERE ha.patientId = ?
                 ORDER BY ha.assessmentDate DESC, ha.assessmentId DESC
                 LIMIT 500'
            );
            $patientReportHealthStatement->execute([$patientReportId]);
            $patientReportHealthRecords = $patientReportHealthStatement->fetchAll();
        }
    }
}
if (!$reportStart || !$reportEnd || $reportStart > $reportEnd) {
    $reportError = 'Choose a valid date range. The start date must be on or before the end date.';
} elseif ($dashboardPage === 'reports') {
    $reportAppointmentStatement = $db->prepare(
        'SELECT s.dateTime, s.patientId, s.status, ua.fullName AS patientName
         FROM Schedule s
         INNER JOIN Patient p ON p.patientId = s.patientId
         INNER JOIN UserAccount ua ON ua.accountId = p.accountId
         WHERE s.dateTime >= ? AND s.dateTime < DATE_ADD(?, INTERVAL 1 DAY)
         ORDER BY s.dateTime ASC'
    );
    $reportAppointmentStatement->execute([$reportStart->format('Y-m-d'), $reportEnd->format('Y-m-d')]);
    $reportAppointments = $reportAppointmentStatement->fetchAll();

    $reportProgramSql = '
        SELECT wps.eventDate, wps.startTime, wps.endTime, wps.category, wps.location, wp.title
        FROM WellnessProgramSchedule wps
        INNER JOIN WellnessProgram wp ON wp.programId = wps.programId
        WHERE wps.eventDate BETWEEN ? AND ?';
    $reportProgramParameters = [$reportStart->format('Y-m-d'), $reportEnd->format('Y-m-d')];
    if ($role === 'staff') {
        $reportProgramSql .= ' AND wp.staffId = ?';
        $reportProgramParameters[] = $staffId;
    }
    $reportProgramSql .= ' ORDER BY wps.eventDate ASC, wps.startTime ASC';
    $reportProgramStatement = $db->prepare($reportProgramSql);
    $reportProgramStatement->execute($reportProgramParameters);
    $reportProgramSchedules = $reportProgramStatement->fetchAll();

    $reportAssessmentStatement = $db->prepare(
        'SELECT submissionId, patientName, patientId, address, birthDate, spouseGuardian,
                familySerialNo, philHealthNo, occupationEducation, contactNo,
                chiefComplaints, status, submittedAt, photoPath
         FROM PatientAssessmentSubmission
         WHERE submittedAt >= ? AND submittedAt < DATE_ADD(?, INTERVAL 1 DAY)
         ORDER BY submittedAt ASC'
    );
    $reportAssessmentStatement->execute([$reportStart->format('Y-m-d'), $reportEnd->format('Y-m-d')]);
    $reportAssessments = $reportAssessmentStatement->fetchAll();

    $reportHealthRecordStatement = $db->prepare(
        'SELECT ha.assessmentDate, ha.assessmentType, ha.notes,
                ha.bloodPressureSystolic, ha.bloodPressureDiastolic,
                ha.temperatureCelsius, ha.heartRate, ha.heightCm, ha.weightKg,
                p.patientId, COALESCE(pas.patientName, patientAccount.fullName) AS patientName,
                staffAccount.fullName AS staffName
         FROM HealthAssessment ha
         INNER JOIN Patient p ON p.patientId = ha.patientId
         INNER JOIN UserAccount patientAccount ON patientAccount.accountId = p.accountId
         LEFT JOIN PatientAssessmentSubmission pas ON pas.submissionId = ha.submissionId
         LEFT JOIN Staff s ON s.staffId = ha.staffId
         LEFT JOIN UserAccount staffAccount ON staffAccount.accountId = s.accountId
         WHERE ha.assessmentDate BETWEEN ? AND ?
         ORDER BY ha.assessmentDate ASC, ha.assessmentId ASC'
    );
    $reportHealthRecordStatement->execute([$reportStart->format('Y-m-d'), $reportEnd->format('Y-m-d')]);
    $reportHealthRecords = $reportHealthRecordStatement->fetchAll();

    if (($_GET['report_format'] ?? '') === 'csv') {
        header('Content-Type: text/csv; charset=utf-8');
        header(
            'Content-Disposition: attachment; filename="wellness-report-' .
            $reportStart->format('Ymd') . '-to-' . $reportEnd->format('Ymd') . '.csv"'
        );
        $output = fopen('php://output', 'wb');
        if ($output === false) {
            throw new RuntimeException('Unable to open the report output stream.');
        }

        $writeCsvRow = static function (array $values) use ($output): void {
            $safeValues = array_map(static function ($value): string {
                $value = (string) $value;
                return preg_match('/^[\t\r ]*[=+\-@]/', $value) === 1 ? "'" . $value : $value;
            }, $values);
            fputcsv($output, $safeValues);
        };
        $writeCsvRow(['Report type', 'Date', 'Patient', 'Details', 'Status']);
        foreach ($reportAppointments as $row) {
            $writeCsvRow([
                'Appointment',
                (new DateTimeImmutable($row['dateTime']))->format('Y-m-d H:i'),
                $row['patientName'] . ' (' . $row['patientId'] . ')',
                'Patient appointment',
                $row['status'],
            ]);
        }
        foreach ($reportProgramSchedules as $row) {
            $writeCsvRow([
                'Wellness program',
                $row['eventDate'] . ' ' . date('H:i', strtotime($row['startTime'])),
                '',
                $row['title'] . ' | ' . $row['category'] . ' | ' . ($row['location'] ?: 'No location'),
                '',
            ]);
        }
        foreach ($reportAssessments as $row) {
            $writeCsvRow([
                'ITR Assessment',
                (new DateTimeImmutable($row['submittedAt']))->format('Y-m-d H:i'),
                $row['patientName'] . ' (' . $row['patientId'] . ')',
                implode(' | ', array_filter([
                    'DOB: ' . ($row['birthDate'] ?: 'Not provided'),
                    'Address: ' . ($row['address'] ?: 'Not provided'),
                    'Contact: ' . ($row['contactNo'] ?: 'Not provided'),
                    'Spouse/guardian: ' . ($row['spouseGuardian'] ?: 'Not provided'),
                    'Family serial no.: ' . ($row['familySerialNo'] ?: 'Not provided'),
                    'PhilHealth no.: ' . ($row['philHealthNo'] ?: 'Not provided'),
                    'Occupation/education: ' . ($row['occupationEducation'] ?: 'Not provided'),
                    'Chief complaints: ' . $row['chiefComplaints'],
                ])),
                $row['status'],
            ]);
        }
        foreach ($reportHealthRecords as $row) {
            $vitalSigns = [
                'BP ' . ($row['bloodPressureSystolic'] !== null
                    ? (int) $row['bloodPressureSystolic'] . '/' . (int) $row['bloodPressureDiastolic'] . ' mmHg'
                    : 'not recorded'),
                'Temperature ' . ($row['temperatureCelsius'] !== null ? $row['temperatureCelsius'] . ' °C' : 'not recorded'),
                'Heart rate ' . ($row['heartRate'] !== null ? (int) $row['heartRate'] . ' bpm' : 'not recorded'),
                'Height ' . ($row['heightCm'] !== null ? $row['heightCm'] . ' cm' : 'not recorded'),
                'Weight ' . ($row['weightKg'] !== null ? $row['weightKg'] . ' kg' : 'not recorded'),
            ];
            $writeCsvRow([
                'Recorded ITR Assessment',
                (new DateTimeImmutable($row['assessmentDate']))->format('Y-m-d'),
                $row['patientName'] . ' (' . $row['patientId'] . ')',
                ($row['assessmentType'] ?: 'ITR Assessment') . ' | ' . implode(' | ', $vitalSigns) . ' | ' . ($row['notes'] ?: 'No examination notes'),
                'Recorded by ' . ($row['staffName'] ?: 'Wellness center staff'),
            ]);
        }
        fclose($output);
        exit;
    }
}

$dashboardCounts = [
    'patients' => (int) $db->query('SELECT COUNT(*) FROM Patient')->fetchColumn(),
    'appointments' => (int) $db->query('SELECT COUNT(*) FROM Schedule')->fetchColumn(),
    'pendingAppointments' => (int) $db->query("SELECT COUNT(*) FROM Schedule WHERE status = 'Pending'")->fetchColumn(),
    'programs' => count($programList),
    'pendingPatientVerifications' => $pendingPatientVerifications,
    'pendingAssessments' => $role === 'staff'
        ? (int) $db->query("SELECT COUNT(*) FROM PatientAssessmentSubmission WHERE status = 'Pending'")->fetchColumn()
        : 0,
];
$toolbarNotificationStatement = $db->prepare(
    'SELECT notificationId, message, dateSent, isRead
     FROM Notification
     WHERE accountId = ?
     ORDER BY dateSent DESC
     LIMIT 50'
);
$toolbarNotificationStatement->execute([$accountId]);
$dashboardNotifications = $toolbarNotificationStatement->fetchAll();
$toolbarNotifications = array_slice($dashboardNotifications, 0, 5);
$toolbarUnreadStatement = $db->prepare(
    'SELECT COUNT(*) FROM Notification WHERE accountId = ? AND isRead = 0'
);
$toolbarUnreadStatement->execute([$accountId]);
$toolbarUnreadCount = (int) $toolbarUnreadStatement->fetchColumn();

function dashboardEscape($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}
$accountInitials = '';
foreach (array_slice(preg_split('/\s+/', trim((string) $account['fullName'])) ?: [], 0, 2) as $namePart) {
    if ($namePart !== '') {
        $accountInitials .= mb_strtoupper(mb_substr($namePart, 0, 1));
    }
}
$accountInitials = $accountInitials !== '' ? $accountInitials : 'A';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= dashboardEscape($dashboardPages[$dashboardPage]) ?> | Culianan Wellness Center</title>
    <script>
        try {
            if (localStorage.getItem('cwc-dashboard-sidebar-collapsed') === 'true') {
                document.documentElement.classList.add('sidebar-collapsed');
            }
        } catch (error) {
            console.warn('Could not load dashboard sidebar preference.', error);
        }
    </script>
    <link rel="stylesheet" href="dashboard-transitions.css?v=<?= (int) filemtime(__DIR__ . '/dashboard-transitions.css') ?>">
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-[#f5faf7] text-slate-800 <?= $dashboardPage === 'reports' ? 'dashboard-report-page' : '' ?>">
    <div class="min-h-screen md:flex">
        <aside id="dashboard-sidebar" data-dashboard-sidebar class="dashboard-sidebar flex w-full shrink-0 flex-col border-r border-slate-200 bg-white md:sticky md:top-0 md:h-screen md:w-[280px]">
            <div class="dashboard-sidebar-header flex items-center justify-between border-b border-slate-100 px-5 py-5">
                <a href="admin_dashboard.php" class="dashboard-sidebar-brand flex min-w-0 items-center gap-3">
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center overflow-hidden rounded-full bg-white" aria-hidden="true">
                        <img src="zamboanga-city-seal.png" alt="" class="h-full w-full object-contain">
                    </span>
                    <span class="sidebar-label">
                        <span class="block font-bold text-emerald-900">Culianan Wellness</span>
                        <span class="block text-xs text-slate-500"><?= dashboardEscape($roleLabels[$role]) ?> Portal</span>
                    </span>
                </a>
                <button type="button" data-sidebar-toggle aria-controls="dashboard-sidebar" aria-expanded="true"
                        aria-label="Collapse sidebar" title="Collapse sidebar"
                        class="dashboard-sidebar-toggle h-9 w-9 shrink-0 items-center justify-center rounded-lg text-slate-500 transition hover:bg-slate-100 hover:text-emerald-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-emerald-600">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path d="m15 18-6-6 6-6" stroke-linecap="round" stroke-linejoin="round"></path>
                    </svg>
                </button>
            </div>

            <nav class="flex flex-1 flex-col p-4" aria-label="Staff and administrator navigation">
                <div class="space-y-1">
                    <?php foreach ($dashboardPages as $key => $label): ?>
                        <?php if ($key === 'notifications') { continue; } ?>
                        <a href="admin_dashboard.php?page=<?= dashboardEscape($key) ?>"
                           data-sidebar-link title="<?= dashboardEscape($label) ?>" aria-label="<?= dashboardEscape($label) ?>"
                           class="group flex items-center gap-3 rounded-xl border-l-4 px-3 py-3 text-sm transition <?= $dashboardPage === $key ? 'border-emerald-600 bg-emerald-50 font-semibold text-emerald-800' : 'border-transparent text-slate-600 hover:bg-slate-50 hover:text-emerald-800' ?>"
                           <?= $dashboardPage === $key ? 'aria-current="page"' : '' ?>>
                            <svg class="h-5 w-5 shrink-0 <?= $dashboardPage === $key ? 'text-emerald-700' : 'text-slate-400 group-hover:text-emerald-700' ?>" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                <?= $dashboardPageIcons[$key] ?>
                            </svg>
                            <span class="sidebar-label"><?= dashboardEscape($label) ?></span>
                            <?php if ($key === 'appointments' && $dashboardCounts['pendingAppointments'] > 0): ?>
                                <span class="sidebar-badge ml-auto rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800">
                                    <?= $dashboardCounts['pendingAppointments'] ?>
                                </span>
                            <?php elseif ($key === 'patients' && $pendingPatientVerifications > 0): ?>
                                <span class="sidebar-badge ml-auto rounded-full bg-amber-100 px-2 py-1 text-xs font-semibold text-amber-800">
                                    <?= $pendingPatientVerifications > 99 ? '99+' : $pendingPatientVerifications ?>
                                </span>
                            <?php elseif ($key === 'assessments' && $dashboardCounts['pendingAssessments'] > 0): ?>
                                <span class="sidebar-badge ml-auto rounded-full bg-rose-100 px-2 py-0.5 text-xs font-semibold text-rose-800">
                                    <?= $dashboardCounts['pendingAssessments'] ?>
                                </span>
                            <?php endif; ?>
                        </a>
                    <?php endforeach; ?>
                </div>

                <div class="mt-auto border-t border-slate-200 pt-4">
                    <a href="admin_dashboard.php?page=notifications"
                       class="group flex items-center gap-3 rounded-xl border-l-4 px-3 py-3 text-sm transition <?= $dashboardPage === 'notifications' ? 'border-emerald-600 bg-emerald-50 font-semibold text-emerald-800' : 'border-transparent text-slate-600 hover:bg-slate-50 hover:text-emerald-800' ?>"
                       <?= $dashboardPage === 'notifications' ? 'aria-current="page"' : '' ?> data-sidebar-link title="Notifications" aria-label="Notifications">
                        <svg class="h-5 w-5 shrink-0 <?= $dashboardPage === 'notifications' ? 'text-emerald-700' : 'text-slate-400 group-hover:text-emerald-700' ?>" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                            <?= $dashboardPageIcons['notifications'] ?>
                        </svg>
                        <span class="sidebar-label">Notifications</span>
                        <?php if ($toolbarUnreadCount > 0): ?>
                            <span class="sidebar-badge ml-auto rounded-full bg-red-100 px-2 py-1 text-xs font-semibold text-red-700" data-unread-indicator>
                                <?= $toolbarUnreadCount > 99 ? '99+' : $toolbarUnreadCount ?>
                            </span>
                        <?php endif; ?>
                    </a>
                </div>

                <div class="dashboard-sidebar-profile mt-4 rounded-2xl bg-emerald-50 p-3">
                    <div class="flex items-center gap-3">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-emerald-800 text-sm font-bold text-white" aria-hidden="true">
                            <?= dashboardEscape($accountInitials) ?>
                        </span>
                        <div class="sidebar-label min-w-0 flex-1">
                            <p class="truncate text-sm font-semibold text-slate-800"><?= dashboardEscape($account['fullName']) ?></p>
                            <p class="text-xs text-slate-500"><?= dashboardEscape($roleLabels[$role]) ?></p>
                        </div>
                        <details class="group relative" data-profile-menu>
                            <summary class="flex h-10 w-10 cursor-pointer list-none items-center justify-center rounded-xl border border-emerald-100 bg-white text-slate-600 transition hover:bg-emerald-50 group-open:bg-rose-50 group-open:text-rose-600 [&::-webkit-details-marker]:hidden" aria-label="Open sign-out menu">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                    <path d="M14 4h6v6M20 4l-9 9M18 13v6a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h6" stroke-linecap="round" stroke-linejoin="round"></path>
                                </svg>
                            </summary>
                            <div class="absolute bottom-full right-0 z-30 mb-2 w-44 rounded-xl border border-slate-200 bg-white p-2 shadow-lg">
                                <form action="logout.php" method="post">
                                    <input type="hidden" name="csrf_token" value="<?= dashboardEscape($_SESSION['dashboard_csrf']) ?>">
                                    <button type="submit" class="flex w-full items-center gap-3 rounded-lg px-3 py-2.5 text-left text-sm font-medium text-rose-600 transition hover:bg-rose-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-rose-500">
                                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                            <path d="M10 17l5-5-5-5M15 12H3m9-8h7a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-7" stroke-linecap="round" stroke-linejoin="round"></path>
                                        </svg>
                                        Sign out
                                    </button>
                                </form>
                            </div>
                        </details>
                    </div>
                </div>
            </nav>
        </aside>

        <main class="min-w-0 flex-1 p-5 md:p-8">
            <?php
                $toolbarRoleLabel = $roleLabels[$role];
                $toolbarPageLabel = $dashboardPages[$dashboardPage];
                $toolbarFullName = $account['fullName'];
                $toolbarActionUrl = 'admin_dashboard.php?page=' . rawurlencode($dashboardPage);
                $toolbarNotificationsUrl = 'admin_dashboard.php?page=notifications';
                require __DIR__ . '/dashboard_toolbar.php';
            ?>

            <?php if ($dashboardPage === 'dashboard'): ?>
                <?php
                    $dashboardStats = [
                        ['Patients', $dashboardCounts['patients'], 'Registered patient accounts'],
                        ['Appointments', $dashboardCounts['appointments'], 'All recorded appointments'],
                        ['Pending', $dashboardCounts['pendingAppointments'], 'Need an appointment update'],
                        ['Programs', $dashboardCounts['programs'], $role === 'staff' ? 'Your assigned programs' : 'All wellness programs'],
                    ];
                    if ($role === 'staff') {
                        $dashboardStats[] = ['Assessments', $dashboardCounts['pendingAssessments'], 'Patient forms to review'];
                    } else {
                        $dashboardStats[] = ['Staff', $staffCount, 'Staff accounts'];
                    }
                ?>
                <section class="mb-6 rounded-2xl bg-emerald-950 bg-cover bg-center p-6 text-white"
                         style="background-image: linear-gradient(90deg, rgba(2, 44, 34, 0.82) 0%, rgba(2, 44, 34, 0.58) 55%, rgba(2, 44, 34, 0.3) 100%), url('Image2.png');">
                    <p class="text-sm font-semibold text-emerald-100">STAFF AND ADMINISTRATION</p>
                    <h2 class="mt-2 text-2xl font-bold">Care for every community member.</h2>
                    <p class="mt-2 max-w-2xl text-sm leading-6 text-emerald-50">
                        Keep wellness programs and patient appointments up to date from one place.
                    </p>
                    <div class="mt-5 flex flex-wrap gap-3">
                        <a href="admin_dashboard.php?page=appointments" class="rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-emerald-900 hover:bg-emerald-50">Manage appointments</a>
                        <a href="admin_dashboard.php?page=schedule" class="rounded-lg border border-white/40 px-4 py-2.5 text-sm font-semibold text-white hover:bg-white/10">Schedule programs</a>
                        <?php if ($role === 'staff'): ?>
                            <a href="admin_dashboard.php?page=assessments" class="rounded-lg border border-white/40 px-4 py-2.5 text-sm font-semibold text-white hover:bg-white/10">
                                Review assessments<?= $dashboardCounts['pendingAssessments'] > 0 ? ' (' . $dashboardCounts['pendingAssessments'] . ')' : '' ?>
                            </a>
                        <?php endif; ?>
                    </div>
                </section>

                <section class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-5">
                    <?php foreach ($dashboardStats as [$label, $count, $hint]): ?>
                        <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                            <p class="text-sm text-slate-500"><?= dashboardEscape($label) ?></p>
                            <p class="mt-3 text-3xl font-bold text-slate-900"><?= (int) $count ?></p>
                            <p class="mt-1 text-xs text-slate-500"><?= dashboardEscape($hint) ?></p>
                        </article>
                    <?php endforeach; ?>
                </section>

                <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h2 class="text-lg font-bold">Upcoming appointments</h2>
                            <p class="mt-1 text-sm text-slate-500">The next scheduled patient visits.</p>
                        </div>
                        <a href="admin_dashboard.php?page=appointments" class="text-sm font-semibold text-emerald-800 hover:underline">View all</a>
                    </div>
                    <?php if (empty($upcomingAppointments)): ?>
                        <p class="rounded-xl bg-slate-50 px-4 py-6 text-center text-sm text-slate-500">No upcoming appointments.</p>
                    <?php else: ?>
                        <div class="overflow-x-auto">
                            <table class="w-full min-w-[600px] text-left text-sm">
                                <thead class="text-xs uppercase tracking-wide text-slate-500">
                                    <tr class="border-b border-slate-200">
                                        <th class="px-3 py-3 font-semibold">Patient</th>
                                        <th class="px-3 py-3 font-semibold">Date</th>
                                        <th class="px-3 py-3 font-semibold">Time</th>
                                        <th class="px-3 py-3 font-semibold">Status</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <?php foreach (array_slice($upcomingAppointments, 0, 6) as $appointment): ?>
                                        <tr>
                                            <td class="px-3 py-3 font-medium"><?= dashboardEscape($appointment['patientName']) ?></td>
                                            <td class="whitespace-nowrap px-3 py-3"><?= dashboardEscape(date('M d, Y', strtotime($appointment['dateTime']))) ?></td>
                                            <td class="whitespace-nowrap px-3 py-3"><?= dashboardEscape(date('h:i A', strtotime($appointment['dateTime']))) ?></td>
                                            <?php
                                                $statusStyle = match (strtolower($appointment['status'])) {
                                                    'confirmed' => 'bg-emerald-50 text-emerald-700',
                                                    'completed' => 'bg-blue-50 text-blue-700',
                                                    'cancelled', 'canceled' => 'bg-rose-50 text-rose-700',
                                                    default => 'bg-amber-50 text-amber-700',
                                                };
                                            ?>
                                            <td class="px-3 py-3">
                                                <span class="rounded-full px-2.5 py-1 text-xs font-semibold <?= dashboardEscape($statusStyle) ?>">
                                                    <?= dashboardEscape($appointment['status']) ?>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>

                <section class="mt-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                    <div class="mb-4 flex items-center justify-between gap-3">
                        <div>
                            <h2 class="text-lg font-bold">Upcoming wellness programs</h2>
                            <p class="mt-1 text-sm text-slate-500">Programs visible on the patient calendar.</p>
                        </div>
                        <a href="admin_dashboard.php?page=schedule" class="text-sm font-semibold text-emerald-800 hover:underline">Manage calendar</a>
                    </div>
                    <?php if (empty($upcomingProgramSchedules)): ?>
                        <p class="rounded-xl bg-slate-50 px-4 py-6 text-center text-sm text-slate-500">No wellness programs have been scheduled.</p>
                    <?php else: ?>
                        <div class="space-y-3">
                            <?php foreach (array_slice($upcomingProgramSchedules, 0, 5) as $programSchedule): ?>
                                <article class="rounded-xl border border-emerald-100 bg-emerald-50/60 p-4">
                                    <p class="text-xs font-semibold text-emerald-800">
                                        <?= dashboardEscape(date('M d, Y', strtotime($programSchedule['eventDate']))) ?>
                                        · <?= dashboardEscape(date('h:i A', strtotime($programSchedule['startTime']))) ?>–<?= dashboardEscape(date('h:i A', strtotime($programSchedule['endTime']))) ?>
                                    </p>
                                    <h3 class="mt-1 font-bold"><?= dashboardEscape($programSchedule['title']) ?></h3>
                                    <p class="mt-1 text-sm text-slate-600"><?= dashboardEscape($programSchedule['location'] ?: 'Location not specified') ?></p>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>
            <?php endif; ?>

            <?php if ($dashboardPage === 'reports'): ?>
                <section class="report-controls mb-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                    <div class="mb-5">
                        <h1 class="text-xl font-bold text-slate-900">Generate report</h1>
                        <p class="mt-1 text-sm text-slate-500">Review appointments, scheduled wellness programs, and ITR Assessment submissions within a date range.</p>
                    </div>
                    <form method="get" action="admin_dashboard.php" class="flex flex-wrap items-end gap-4">
                        <input type="hidden" name="page" value="reports">
                        <label class="text-sm font-medium text-slate-700">Start date
                            <input type="date" name="start_date" value="<?= dashboardEscape($reportStartInput) ?>" required class="mt-1 block rounded-lg border border-slate-300 px-3 py-2">
                        </label>
                        <label class="text-sm font-medium text-slate-700">End date
                            <input type="date" name="end_date" value="<?= dashboardEscape($reportEndInput) ?>" required class="mt-1 block rounded-lg border border-slate-300 px-3 py-2">
                        </label>
                        <button type="submit" class="rounded-lg bg-emerald-800 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-900">Generate report</button>
                        <button type="submit" name="report_format" value="csv" class="rounded-lg border border-emerald-800 px-4 py-2.5 text-sm font-semibold text-emerald-800 hover:bg-emerald-50">Download CSV</button>
                        <button type="button" onclick="window.print()" class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Print / Save PDF</button>
                    </form>
                    <?php if ($reportError !== ''): ?>
                        <p class="mt-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800" role="alert">
                            <?= dashboardEscape($reportError) ?>
                        </p>
                    <?php endif; ?>
                </section>

                <section class="mb-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                    <h2 class="text-lg font-bold">Printable patient report</h2>
                    <p class="mt-1 text-sm text-slate-500">Choose a patient to print their appointments and health records only.</p>
                    <form method="get" action="admin_dashboard.php" class="mt-4 flex flex-wrap items-end gap-3">
                        <input type="hidden" name="page" value="reports">
                        <label class="text-sm font-medium text-slate-700">Search patients
                            <span data-patient-autocomplete data-patient-autocomplete-source="patient-report-source" class="relative mt-1 block min-w-64">
                                <input type="search" data-patient-autocomplete-input required autocomplete="off" aria-autocomplete="list" aria-controls="patient-report-results" aria-expanded="false" placeholder="Type a name or patient ID" value="<?= $patientReportPatient ? dashboardEscape($patientReportPatient['fullName'] . ' · ' . $patientReportPatient['patientId']) : '' ?>" class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5">
                                <input type="hidden" name="patient_report_id" data-patient-autocomplete-value value="<?= dashboardEscape($patientReportId) ?>">
                                <span id="patient-report-results" data-patient-autocomplete-results role="listbox" hidden class="absolute left-0 right-0 top-full z-30 mt-1 max-h-56 overflow-y-auto rounded-lg border border-slate-200 bg-white p-1 shadow-lg"></span>
                            </span>
                        </label>
                        <select id="patient-report-source" data-patient-autocomplete-options hidden tabindex="-1" aria-hidden="true">
                            <option value="">Select patient</option>
                            <?php foreach ($patients as $patient): ?>
                                <option value="<?= dashboardEscape($patient['patientId']) ?>"><?= dashboardEscape($patient['fullName']) ?> · <?= dashboardEscape($patient['patientId']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="rounded-lg bg-emerald-800 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-900">Generate patient report</button>
                    </form>
                    <?php if ($patientReportError !== ''): ?>
                        <p class="mt-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800" role="alert"><?= dashboardEscape($patientReportError) ?></p>
                    <?php endif; ?>
                </section>

                <?php if ($patientReportPatient): ?>
                    <section id="patient-print-report" class="patient-print-report mb-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                        <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
                            <div>
                                <p class="text-xs font-semibold uppercase tracking-wide text-emerald-800">Culianan Wellness Center</p>
                                <h1 class="mt-1 text-2xl font-bold text-slate-900">Patient Health and Appointment Report</h1>
                                <p class="mt-3 text-sm text-slate-700"><strong>Patient:</strong> <?= dashboardEscape($patientReportPatient['fullName']) ?></p>
                                <p class="text-sm text-slate-700"><strong>Patient ID:</strong> <?= dashboardEscape($patientReportPatient['patientId']) ?></p>
                            </div>
                            <button type="button" onclick="window.print()" class="patient-report-print-button rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Print / Save PDF</button>
                        </div>
                        <section class="mb-6">
                            <h2 class="mb-3 text-lg font-bold">Appointments</h2>
                            <?php if (!$patientReportAppointments): ?>
                                <p class="text-sm text-slate-500">No appointments recorded.</p>
                            <?php else: ?>
                                <div class="patient-print-report-table overflow-x-auto">
                                    <table class="w-full min-w-[560px] text-left text-sm">
                                        <thead class="text-xs uppercase tracking-wide text-slate-500"><tr class="border-b border-slate-200"><th class="px-3 py-2">Date and time</th><th class="px-3 py-2">Status</th></tr></thead>
                                        <tbody class="divide-y divide-slate-100">
                                            <?php foreach ($patientReportAppointments as $row): ?>
                                                <tr><td class="px-3 py-2"><?= dashboardEscape((new DateTimeImmutable($row['dateTime']))->format('M j, Y g:i A')) ?></td><td class="px-3 py-2"><?= dashboardEscape($row['status']) ?></td></tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                                <?php if (count($patientReportAppointments) === 500): ?><p class="mt-2 text-xs text-slate-500">Showing the latest 500 appointments.</p><?php endif; ?>
                            <?php endif; ?>
                        </section>
                        <section>
                            <h2 class="mb-3 text-lg font-bold">Health records</h2>
                            <?php if (!$patientReportHealthRecords): ?>
                                <p class="text-sm text-slate-500">No health records recorded.</p>
                            <?php else: ?>
                                <div class="patient-print-report-table overflow-x-auto">
                                    <table class="w-full min-w-[900px] text-left text-sm">
                                        <thead class="text-xs uppercase tracking-wide text-slate-500"><tr class="border-b border-slate-200"><th class="px-3 py-2">Date</th><th class="px-3 py-2">Assessment</th><th class="px-3 py-2">Blood pressure</th><th class="px-3 py-2">Temp.</th><th class="px-3 py-2">Heart rate</th><th class="px-3 py-2">Height</th><th class="px-3 py-2">Weight</th><th class="px-3 py-2">Recorded by</th></tr></thead>
                                        <tbody class="divide-y divide-slate-100">
                                            <?php foreach ($patientReportHealthRecords as $row): ?>
                                                <tr>
                                                    <td class="whitespace-nowrap px-3 py-2"><?= dashboardEscape((new DateTimeImmutable($row['assessmentDate']))->format('M j, Y')) ?></td>
                                                    <td class="px-3 py-2"><?= dashboardEscape($row['assessmentType'] ?: 'Health assessment') ?></td>
                                                    <td class="px-3 py-2"><?= $row['bloodPressureSystolic'] !== null ? (int) $row['bloodPressureSystolic'] . '/' . (int) $row['bloodPressureDiastolic'] . ' mmHg' : '—' ?></td>
                                                    <td class="px-3 py-2"><?= $row['temperatureCelsius'] !== null ? dashboardEscape($row['temperatureCelsius']) . ' °C' : '—' ?></td>
                                                    <td class="px-3 py-2"><?= $row['heartRate'] !== null ? (int) $row['heartRate'] . ' bpm' : '—' ?></td>
                                                    <td class="px-3 py-2"><?= $row['heightCm'] !== null ? dashboardEscape($row['heightCm']) . ' cm' : '—' ?></td>
                                                    <td class="px-3 py-2"><?= $row['weightKg'] !== null ? dashboardEscape($row['weightKg']) . ' kg' : '—' ?></td>
                                                    <td class="px-3 py-2"><?= dashboardEscape($row['staffName'] ?: 'Wellness center staff') ?></td>
                                                </tr>
                                                <?php if ($row['notes']): ?><tr><td colspan="8" class="whitespace-pre-line px-3 py-2 text-xs text-slate-600"><strong>Notes:</strong> <?= dashboardEscape($row['notes']) ?></td></tr><?php endif; ?>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                                <?php if (count($patientReportHealthRecords) === 500): ?><p class="mt-2 text-xs text-slate-500">Showing the latest 500 health records.</p><?php endif; ?>
                            <?php endif; ?>
                        </section>
                    </section>
                    <style>
                        @media print {
                            body * { visibility: hidden !important; }
                            #patient-print-report, #patient-print-report * { visibility: visible !important; }
                            #patient-print-report { position: absolute !important; left: 0; top: 0; width: 100%; margin: 0 !important; border: 0 !important; box-shadow: none !important; }
                            #patient-print-report .patient-report-print-button { display: none !important; }
                            #patient-print-report .patient-print-report-table { overflow: visible !important; }
                        }
                    </style>
                <?php endif; ?>

                <?php if ($reportError === ''): ?>
                    <section class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                        <?php foreach ([
                            ['Appointments', count($reportAppointments)],
                            ['Scheduled programs', count($reportProgramSchedules)],
                            ['ITR Assessment submissions', count($reportAssessments)],
                            ['Completed health records', count($reportHealthRecords)],
                        ] as [$reportLabel, $reportCount]): ?>
                            <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                                <p class="text-sm text-slate-500"><?= dashboardEscape($reportLabel) ?></p>
                                <p class="mt-2 text-3xl font-bold text-slate-900"><?= (int) $reportCount ?></p>
                            </article>
                        <?php endforeach; ?>
                    </section>

                    <section class="mb-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                        <h2 class="mb-4 text-lg font-bold">Completed health records and vital signs</h2>
                        <?php if (empty($reportHealthRecords)): ?>
                            <p class="text-sm text-slate-500">No completed health records in this date range.</p>
                        <?php else: ?>
                            <div class="overflow-x-auto">
                                <table class="w-full min-w-[980px] text-left text-sm">
                                    <thead class="text-xs uppercase tracking-wide text-slate-500"><tr class="border-b border-slate-200"><th class="px-3 py-3">Date</th><th class="px-3 py-3">Patient</th><th class="px-3 py-3">Assessment</th><th class="px-3 py-3">Blood pressure</th><th class="px-3 py-3">Temp.</th><th class="px-3 py-3">Heart rate</th><th class="px-3 py-3">Height</th><th class="px-3 py-3">Weight</th><th class="px-3 py-3">Recorded by</th></tr></thead>
                                    <tbody class="divide-y divide-slate-100">
                                        <?php foreach ($reportHealthRecords as $row): ?>
                                            <tr>
                                                <td class="whitespace-nowrap px-3 py-3"><?= dashboardEscape((new DateTimeImmutable($row['assessmentDate']))->format('M j, Y')) ?></td>
                                                <td class="px-3 py-3"><?= dashboardEscape($row['patientName']) ?><span class="block text-xs text-slate-500"><?= dashboardEscape($row['patientId']) ?></span></td>
                                                <td class="px-3 py-3"><?= dashboardEscape($row['assessmentType'] ?: 'ITR Assessment') ?></td>
                                                <td class="whitespace-nowrap px-3 py-3"><?= $row['bloodPressureSystolic'] !== null ? (int) $row['bloodPressureSystolic'] . '/' . (int) $row['bloodPressureDiastolic'] . ' mmHg' : '—' ?></td>
                                                <td class="whitespace-nowrap px-3 py-3"><?= $row['temperatureCelsius'] !== null ? dashboardEscape($row['temperatureCelsius']) . ' °C' : '—' ?></td>
                                                <td class="whitespace-nowrap px-3 py-3"><?= $row['heartRate'] !== null ? (int) $row['heartRate'] . ' bpm' : '—' ?></td>
                                                <td class="whitespace-nowrap px-3 py-3"><?= $row['heightCm'] !== null ? dashboardEscape($row['heightCm']) . ' cm' : '—' ?></td>
                                                <td class="whitespace-nowrap px-3 py-3"><?= $row['weightKg'] !== null ? dashboardEscape($row['weightKg']) . ' kg' : '—' ?></td>
                                                <td class="px-3 py-3"><?= dashboardEscape($row['staffName'] ?: 'Wellness center staff') ?></td>
                                            </tr>
                                            <?php if ($row['notes']): ?>
                                                <tr class="bg-slate-50"><td></td><td colspan="8" class="whitespace-pre-line px-3 py-2 text-xs text-slate-600"><?= dashboardEscape($row['notes']) ?></td></tr>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </section>

                    <section class="mb-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                        <h2 class="mb-4 text-lg font-bold">Appointments</h2>
                        <?php if (empty($reportAppointments)): ?>
                            <p class="text-sm text-slate-500">No appointments in this date range.</p>
                        <?php else: ?>
                            <div class="overflow-x-auto">
                                <table class="w-full min-w-[560px] text-left text-sm">
                                    <thead class="text-xs uppercase tracking-wide text-slate-500"><tr class="border-b border-slate-200"><th class="px-3 py-3">Date</th><th class="px-3 py-3">Patient</th><th class="px-3 py-3">Patient ID</th><th class="px-3 py-3">Status</th></tr></thead>
                                    <tbody class="divide-y divide-slate-100">
                                        <?php foreach ($reportAppointments as $row): ?>
                                            <tr><td class="whitespace-nowrap px-3 py-3"><?= dashboardEscape((new DateTimeImmutable($row['dateTime']))->format('M j, Y g:i A')) ?></td><td class="px-3 py-3"><?= dashboardEscape($row['patientName']) ?></td><td class="px-3 py-3"><?= dashboardEscape($row['patientId']) ?></td><td class="px-3 py-3"><?= dashboardEscape($row['status']) ?></td></tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </section>

                    <section class="mb-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                        <h2 class="mb-4 text-lg font-bold">Scheduled wellness programs</h2>
                        <?php if (empty($reportProgramSchedules)): ?>
                            <p class="text-sm text-slate-500">No programs scheduled in this date range.</p>
                        <?php else: ?>
                            <div class="overflow-x-auto">
                                <table class="w-full min-w-[600px] text-left text-sm">
                                    <thead class="text-xs uppercase tracking-wide text-slate-500"><tr class="border-b border-slate-200"><th class="px-3 py-3">Date</th><th class="px-3 py-3">Time</th><th class="px-3 py-3">Program</th><th class="px-3 py-3">Category</th><th class="px-3 py-3">Location</th></tr></thead>
                                    <tbody class="divide-y divide-slate-100">
                                        <?php foreach ($reportProgramSchedules as $row): ?>
                                            <tr><td class="whitespace-nowrap px-3 py-3"><?= dashboardEscape(date('M j, Y', strtotime($row['eventDate']))) ?></td><td class="whitespace-nowrap px-3 py-3"><?= dashboardEscape(date('g:i A', strtotime($row['startTime'])) . '–' . date('g:i A', strtotime($row['endTime']))) ?></td><td class="px-3 py-3"><?= dashboardEscape($row['title']) ?></td><td class="px-3 py-3"><?= dashboardEscape($row['category']) ?></td><td class="px-3 py-3"><?= dashboardEscape($row['location'] ?: 'Not specified') ?></td></tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </section>

                    <section class="mb-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                        <h2 class="mb-4 text-lg font-bold">ITR Assessment submissions</h2>
                        <?php if (empty($reportAssessments)): ?>
                            <p class="text-sm text-slate-500">No ITR Assessments submitted in this date range.</p>
                        <?php else: ?>
                            <div class="overflow-x-auto">
                                <table class="w-full min-w-[1100px] text-left text-sm">
                                    <thead class="text-xs uppercase tracking-wide text-slate-500">
                                        <tr class="border-b border-slate-200">
                                            <th class="px-3 py-3">Submitted</th>
                                            <th class="px-3 py-3">Patient</th>
                                            <th class="px-3 py-3">Patient ID</th>
                                            <th class="px-3 py-3">Assessment details</th>
                                            <th class="px-3 py-3">Chief complaints</th>
                                            <th class="px-3 py-3">Photo</th>
                                            <th class="px-3 py-3">Status</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100">
                                        <?php foreach ($reportAssessments as $row): ?>
                                            <tr>
                                                <td class="whitespace-nowrap px-3 py-3"><?= dashboardEscape((new DateTimeImmutable($row['submittedAt']))->format('M j, Y g:i A')) ?></td>
                                                <td class="px-3 py-3"><?= dashboardEscape($row['patientName']) ?></td>
                                                <td class="px-3 py-3"><?= dashboardEscape($row['patientId']) ?></td>
                                                <td class="px-3 py-3 text-xs leading-5">
                                                    <div>DOB: <?= dashboardEscape($row['birthDate'] ?: 'Not provided') ?></div>
                                                    <div>Address: <?= dashboardEscape($row['address'] ?: 'Not provided') ?></div>
                                                    <div>Contact: <?= dashboardEscape($row['contactNo'] ?: 'Not provided') ?></div>
                                                    <div>Spouse/guardian: <?= dashboardEscape($row['spouseGuardian'] ?: 'Not provided') ?></div>
                                                    <div>Family serial no.: <?= dashboardEscape($row['familySerialNo'] ?: 'Not provided') ?></div>
                                                    <div>PhilHealth no.: <?= dashboardEscape($row['philHealthNo'] ?: 'Not provided') ?></div>
                                                    <div>Occupation/education: <?= dashboardEscape($row['occupationEducation'] ?: 'Not provided') ?></div>
                                                </td>
                                                <td class="whitespace-pre-line px-3 py-3"><?= dashboardEscape($row['chiefComplaints']) ?></td>
                                                <td class="px-3 py-3"><?php if (!empty($row['photoPath'])): ?><a href="assessment_photo.php?submission_id=<?= (int) $row['submissionId'] ?>" class="font-semibold text-emerald-800 underline">View photo</a><?php else: ?>—<?php endif; ?></td>
                                                <td class="px-3 py-3"><?= dashboardEscape($row['status']) ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>
            <?php endif; ?>

            <?php if ($dashboardPage === 'notifications'): ?>
                <section class="mb-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                    <div class="mb-5">
                        <h1 class="text-xl font-bold text-slate-900">Notifications</h1>
                        <p class="mt-1 text-sm text-slate-500">Updates for your account, appointments, and wellness programs.</p>
                    </div>
                    <?php if (empty($dashboardNotifications)): ?>
                        <p class="rounded-xl bg-slate-50 px-4 py-8 text-center text-sm text-slate-500">
                            You’re all caught up. New updates will appear here.
                        </p>
                    <?php else: ?>
                        <ul class="divide-y divide-slate-200">
                            <?php foreach ($dashboardNotifications as $notification): ?>
                                <li class="flex gap-3 py-4 first:pt-0 last:pb-0 <?= empty($notification['isRead']) ? 'bg-red-50/50' : 'bg-white' ?>"
                                    data-notification-item>
                                    <?php if (empty($notification['isRead'])): ?>
                                        <span class="mt-2 h-2 w-2 shrink-0 rounded-full bg-rose-600" aria-label="Unread" data-unread-indicator></span>
                                    <?php else: ?>
                                        <span class="mt-2 h-2 w-2 shrink-0 rounded-full bg-slate-200" aria-hidden="true"></span>
                                    <?php endif; ?>
                                    <div class="min-w-0 flex-1">
                                        <p class="break-words text-sm <?= empty($notification['isRead']) ? 'font-semibold text-slate-900' : 'text-slate-700' ?>"
                                           data-notification-message>
                                            <?= dashboardEscape($notification['message']) ?>
                                        </p>
                                        <time class="mt-1 block text-xs text-slate-500"
                                              datetime="<?= dashboardEscape((new DateTimeImmutable($notification['dateSent']))->format(DateTimeInterface::ATOM)) ?>">
                                            <?= dashboardEscape((new DateTimeImmutable($notification['dateSent']))->format('M j, Y \a\t g:i A')) ?>
                                        </time>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </section>
            <?php endif; ?>

            <?php if ($dashboardPage === 'patients'): ?>
                <section class="mb-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                    <div class="mb-5 flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h1 class="text-xl font-bold text-slate-900">Patient registration and records</h1>
                            <p class="mt-1 text-sm text-slate-500">Verify new registrations, correct details with the patient, and review their health history.</p>
                        </div>
                        <span class="rounded-full bg-amber-50 px-3 py-1 text-sm font-semibold text-amber-800">
                            <?= $pendingPatientVerifications ?> awaiting verification
                        </span>
                    </div>
                    <?php if ($patientVerificationSuccess): ?>
                        <p class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">
                            Patient details saved and registration verified. The patient can now submit an ITR Assessment.
                        </p>
                    <?php endif; ?>
                    <?php if ($patientVerificationError !== ''): ?>
                        <p class="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800" role="alert">
                            <?= dashboardEscape($patientVerificationError) ?>
                        </p>
                    <?php endif; ?>
                    <?php if ($patientProfileUpdateSuccess): ?>
                        <p class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">
                            Patient profile updated.
                        </p>
                    <?php endif; ?>
                    <?php if ($patientProfileUpdateError !== ''): ?>
                        <p class="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800" role="alert">
                            <?= dashboardEscape($patientProfileUpdateError) ?>
                        </p>
                    <?php endif; ?>
                    <?php if ($selectedPatientRecord): ?>
                        <div class="mb-4 flex justify-end">
                            <a href="admin_dashboard.php?page=patients" class="inline-flex items-center rounded-lg border border-slate-200 bg-white px-4 py-2 text-sm font-semibold text-emerald-800 transition hover:bg-emerald-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-emerald-600">Back</a>
                        </div>
                        <section class="rounded-xl border border-slate-200 p-4 sm:p-5">
                            <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                                <div>
                                    <h2 class="text-lg font-bold text-slate-900"><?= dashboardEscape($selectedPatientRecord['fullName']) ?></h2>
                                    <p class="mt-1 text-sm text-slate-500">Patient ID: <?= dashboardEscape($selectedPatientRecord['patientId']) ?></p>
                                </div>
                                <span class="rounded-full px-3 py-1 text-xs font-semibold <?= $selectedPatientRecord['verificationStatus'] === 'Verified' ? 'bg-emerald-50 text-emerald-800' : 'bg-amber-50 text-amber-800' ?>">
                                    <?= dashboardEscape($selectedPatientRecord['verificationStatus']) ?>
                                </span>
                            </div>

                            <?php if ($selectedPatientRecord['verificationStatus'] === 'Pending'): ?>
                                <form method="post" action="admin_dashboard.php?page=patients" class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                    <input type="hidden" name="csrf_token" value="<?= dashboardEscape($_SESSION['dashboard_csrf']) ?>">
                                    <input type="hidden" name="verify_patient" value="1">
                                    <input type="hidden" name="patient_id" value="<?= dashboardEscape($selectedPatientRecord['patientId']) ?>">
                                    <label class="text-sm font-medium text-slate-700">Full name
                                        <input name="patient_name" type="text" maxlength="100" required value="<?= dashboardEscape($selectedPatientRecord['fullName']) ?>" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5">
                                    </label>
                                    <label class="text-sm font-medium text-slate-700">Email
                                        <input name="patient_email" type="email" maxlength="150" required value="<?= dashboardEscape($selectedPatientRecord['email']) ?>" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5">
                                    </label>
                                    <label class="text-sm font-medium text-slate-700">Date of birth
                                        <input name="patient_birth_date" type="date" max="<?= dashboardEscape(date('Y-m-d')) ?>" required value="<?= dashboardEscape($selectedPatientRecord['birthDate']) ?>" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5">
                                    </label>
                                    <label class="text-sm font-medium text-slate-700">Contact number
                                        <input name="patient_contact_no" type="text" maxlength="20" value="<?= dashboardEscape($selectedPatientRecord['contactNo']) ?>" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5">
                                    </label>
                                    <label class="text-sm font-medium text-slate-700 sm:col-span-2">Address
                                        <input name="address" type="text" maxlength="255" value="<?= dashboardEscape($selectedPatientRecord['address'] ?? '') ?>" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5">
                                    </label>
                                    <label class="text-sm font-medium text-slate-700">Spouse / guardian
                                        <input name="spouse_guardian" type="text" maxlength="150" value="<?= dashboardEscape($selectedPatientRecord['spouseGuardian'] ?? '') ?>" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5">
                                    </label>
                                    <label class="text-sm font-medium text-slate-700">Family serial no.
                                        <input name="family_serial_no" type="text" maxlength="100" value="<?= dashboardEscape($selectedPatientRecord['familySerialNo'] ?? '') ?>" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5">
                                    </label>
                                    <label class="text-sm font-medium text-slate-700">PhilHealth no.
                                        <input name="philhealth_no" type="text" maxlength="100" value="<?= dashboardEscape($selectedPatientRecord['philHealthNo'] ?? '') ?>" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5">
                                    </label>
                                    <label class="text-sm font-medium text-slate-700">Occupation / education
                                        <input name="occupation_education" type="text" maxlength="150" value="<?= dashboardEscape($selectedPatientRecord['occupationEducation'] ?? '') ?>" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5">
                                    </label>
                                    <div class="sm:col-span-2">
                                        <button type="submit" class="rounded-lg bg-emerald-800 px-5 py-2.5 text-sm font-semibold text-white hover:bg-emerald-900">
                                            Save details and verify registration
                                        </button>
                                    </div>
                                </form>
                            <?php else: ?>
                                <?php $patientProfileNameParts = patientProfileNameParts((string) $selectedPatientRecord['fullName']); ?>
                                <form method="post" action="admin_dashboard.php?page=patients" class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                    <input type="hidden" name="csrf_token" value="<?= dashboardEscape($_SESSION['dashboard_csrf']) ?>">
                                    <input type="hidden" name="update_patient_profile" value="1">
                                    <input type="hidden" name="patient_id" value="<?= dashboardEscape($selectedPatientRecord['patientId']) ?>">
                                    <label class="text-sm font-medium text-slate-700">First name
                                        <input name="first_name" type="text" maxlength="40" required value="<?= dashboardEscape($patientProfileNameParts['first_name']) ?>" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5">
                                    </label>
                                    <label class="text-sm font-medium text-slate-700">M.I. <span class="font-normal">(optional)</span>
                                        <input name="middle_initial" type="text" maxlength="1" value="<?= dashboardEscape(rtrim($patientProfileNameParts['middle_initial'], '.')) ?>" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5">
                                    </label>
                                    <label class="text-sm font-medium text-slate-700">Surname
                                        <input name="last_name" type="text" maxlength="40" required value="<?= dashboardEscape($patientProfileNameParts['last_name']) ?>" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5">
                                    </label>
                                    <label class="text-sm font-medium text-slate-700">Date of birth
                                        <input name="birth_date" type="date" required max="<?= dashboardEscape(date('Y-m-d')) ?>" value="<?= dashboardEscape($selectedPatientRecord['birthDate'] ?? '') ?>" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5">
                                    </label>
                                    <label class="text-sm font-medium text-slate-700">Contact number
                                        <input name="contact_no" type="text" maxlength="20" value="<?= dashboardEscape($selectedPatientRecord['contactNo'] ?? '') ?>" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5">
                                    </label>
                                    <label class="text-sm font-medium text-slate-700">Email
                                        <input type="email" readonly value="<?= dashboardEscape($selectedPatientRecord['email']) ?>" class="mt-1 block w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-slate-500">
                                    </label>
                                    <label class="text-sm font-medium text-slate-700 sm:col-span-2">Address
                                        <input name="address" type="text" maxlength="255" value="<?= dashboardEscape($selectedPatientRecord['address'] ?? '') ?>" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5">
                                    </label>
                                    <label class="text-sm font-medium text-slate-700">Spouse / guardian
                                        <input name="spouse_guardian" type="text" maxlength="150" value="<?= dashboardEscape($selectedPatientRecord['spouseGuardian'] ?? '') ?>" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5">
                                    </label>
                                    <label class="text-sm font-medium text-slate-700">Family serial no.
                                        <input name="family_serial_no" type="text" maxlength="100" value="<?= dashboardEscape($selectedPatientRecord['familySerialNo'] ?? '') ?>" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5">
                                    </label>
                                    <label class="text-sm font-medium text-slate-700">PhilHealth no.
                                        <input name="philhealth_no" type="text" maxlength="100" value="<?= dashboardEscape($selectedPatientRecord['philHealthNo'] ?? '') ?>" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5">
                                    </label>
                                    <label class="text-sm font-medium text-slate-700">Occupation / education
                                        <input name="occupation_education" type="text" maxlength="150" value="<?= dashboardEscape($selectedPatientRecord['occupationEducation'] ?? '') ?>" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5">
                                    </label>
                                    <div class="sm:col-span-2">
                                        <p class="text-xs text-slate-500">Verified <?= $selectedPatientRecord['verifiedAt'] ? dashboardEscape((new DateTimeImmutable($selectedPatientRecord['verifiedAt']))->format('M j, Y g:i A')) : 'previously' ?><?= $selectedPatientRecord['verifiedByName'] ? ' by ' . dashboardEscape($selectedPatientRecord['verifiedByName']) : '' ?></p>
                                        <button type="submit" class="mt-3 rounded-lg bg-emerald-800 px-5 py-2.5 text-sm font-semibold text-white hover:bg-emerald-900">Save patient profile</button>
                                    </div>
                                </form>
                            <?php endif; ?>
                        </section>

                        <section class="mt-6">
                            <h2 class="mb-3 text-lg font-bold text-slate-900">Uploaded ID and supporting documents</h2>
                            <?php if (empty($selectedPatientDocuments)): ?>
                                <p class="rounded-xl bg-slate-50 px-4 py-6 text-sm text-slate-500">No documents uploaded yet.</p>
                            <?php else: ?>
                                <?php
                                    $patientDocumentLabels = [
                                        'senior_id' => 'Senior Citizen ID',
                                        'other_id' => 'Other valid ID',
                                        'supporting_requirement' => 'Supporting requirement',
                                    ];
                                ?>
                                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                                    <?php foreach ($selectedPatientDocuments as $patientDocument): ?>
                                        <?php
                                            $patientDocumentLabel = $patientDocumentLabels[$patientDocument['documentType']] ?? 'Supporting document';
                                            $patientDocumentUrl = 'patient_document_image.php?document_id=' . (int) $patientDocument['documentId'];
                                        ?>
                                        <article class="rounded-xl border border-slate-200 p-3">
                                            <a href="<?= dashboardEscape($patientDocumentUrl) ?>" target="_blank" rel="noopener">
                                                <img src="<?= dashboardEscape($patientDocumentUrl) ?>" alt="<?= dashboardEscape($patientDocumentLabel . ' image') ?>" class="h-40 w-full rounded-lg bg-slate-50 object-contain">
                                            </a>
                                            <p class="mt-3 text-sm font-semibold text-slate-900"><?= dashboardEscape($patientDocumentLabel) ?></p>
                                            <?php if (!empty($patientDocument['documentLabel'])): ?>
                                                <p class="mt-1 text-sm text-slate-600"><?= dashboardEscape($patientDocument['documentLabel']) ?></p>
                                            <?php endif; ?>
                                            <p class="mt-1 text-xs text-slate-500">
                                                Uploaded <?= dashboardEscape((new DateTimeImmutable($patientDocument['uploadedAt']))->format('M j, Y')) ?>
                                            </p>
                                        </article>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </section>

                        <section class="mt-6">
                            <h2 class="mb-3 text-lg font-bold text-slate-900">Previous health records</h2>
                            <?php if (empty($selectedPatientHealthRecords)): ?>
                                <p class="rounded-xl bg-slate-50 px-4 py-6 text-sm text-slate-500">No completed health records yet.</p>
                            <?php else: ?>
                                <div class="space-y-3">
                                    <?php foreach ($selectedPatientHealthRecords as $record): ?>
                                        <article class="rounded-xl border border-slate-200 p-4">
                                            <div class="flex flex-wrap justify-between gap-2">
                                                <h3 class="font-semibold text-slate-900"><?= dashboardEscape($record['assessmentType'] ?: 'ITR Assessment') ?></h3>
                                                <time class="text-xs text-slate-500"><?= dashboardEscape((new DateTimeImmutable($record['assessmentDate']))->format('M j, Y')) ?></time>
                                            </div>
                                            <dl class="mt-3 grid grid-cols-2 gap-3 text-sm sm:grid-cols-3 lg:grid-cols-6">
                                                <div><dt class="text-xs text-slate-500">Blood pressure</dt><dd class="font-medium"><?= $record['bloodPressureSystolic'] !== null ? (int) $record['bloodPressureSystolic'] . '/' . (int) $record['bloodPressureDiastolic'] . ' mmHg' : '—' ?></dd></div>
                                                <div><dt class="text-xs text-slate-500">Temperature</dt><dd class="font-medium"><?= $record['temperatureCelsius'] !== null ? dashboardEscape($record['temperatureCelsius']) . ' °C' : '—' ?></dd></div>
                                                <div><dt class="text-xs text-slate-500">Heart rate</dt><dd class="font-medium"><?= $record['heartRate'] !== null ? (int) $record['heartRate'] . ' bpm' : '—' ?></dd></div>
                                                <div><dt class="text-xs text-slate-500">Height</dt><dd class="font-medium"><?= $record['heightCm'] !== null ? dashboardEscape($record['heightCm']) . ' cm' : '—' ?></dd></div>
                                                <div><dt class="text-xs text-slate-500">Weight</dt><dd class="font-medium"><?= $record['weightKg'] !== null ? dashboardEscape($record['weightKg']) . ' kg' : '—' ?></dd></div>
                                                <div><dt class="text-xs text-slate-500">Recorded by</dt><dd class="font-medium"><?= dashboardEscape($record['staffName'] ?: 'Wellness center staff') ?></dd></div>
                                            </dl>
                                            <p class="mt-3 whitespace-pre-line text-sm leading-6 text-slate-700"><?= dashboardEscape($record['notes'] ?: 'No examination notes recorded.') ?></p>
                                        </article>
                                    <?php endforeach; ?>
                                </div>
                                <?php if (count($selectedPatientHealthRecords) === 100): ?>
                                    <p class="mt-3 text-xs text-slate-500">Showing the latest 100 health records.</p>
                                <?php endif; ?>
                            <?php endif; ?>
                        </section>
                    <?php else: ?>
                        <?php if (empty($patientRecords)): ?>
                            <p class="rounded-xl bg-slate-50 px-4 py-8 text-center text-sm text-slate-500">No patient records found.</p>
                        <?php else: ?>
                            <div class="overflow-x-auto">
                                <table class="w-full min-w-[700px] text-left text-sm">
                                    <thead class="text-xs uppercase tracking-wide text-slate-500"><tr class="border-b border-slate-200"><th class="px-3 py-3">Patient</th><th class="px-3 py-3">Patient ID</th><th class="px-3 py-3">Contact</th><th class="px-3 py-3">Registration</th><th class="px-3 py-3">Next step</th></tr></thead>
                                    <tbody class="divide-y divide-slate-100">
                                        <?php foreach ($patientRecords as $record): ?>
                                            <tr>
                                                <td class="px-3 py-3"><span class="font-semibold text-slate-900"><?= dashboardEscape($record['fullName']) ?></span><span class="block text-xs text-slate-500"><?= dashboardEscape($record['email']) ?></span></td>
                                                <td class="px-3 py-3"><?= dashboardEscape($record['patientId']) ?></td>
                                                <td class="px-3 py-3"><?= dashboardEscape($record['contactNo'] ?: '—') ?></td>
                                                <td class="px-3 py-3"><span class="rounded-full px-2.5 py-1 text-xs font-semibold <?= $record['verificationStatus'] === 'Verified' ? 'bg-emerald-50 text-emerald-800' : 'bg-amber-50 text-amber-800' ?>"><?= dashboardEscape($record['verificationStatus']) ?></span></td>
                                                <td class="px-3 py-3"><a href="admin_dashboard.php?page=patients&amp;patient_id=<?= rawurlencode($record['patientId']) ?>" class="font-semibold text-emerald-800 hover:underline"><?= $record['verificationStatus'] === 'Pending' ? 'Review and verify' : 'View health records' ?></a></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <?php if (count($patientRecords) === 200): ?>
                                <p class="mt-3 text-xs text-slate-500">Showing the first 200 patient records.</p>
                            <?php endif; ?>
                        <?php endif; ?>
                    <?php endif; ?>
                </section>
            <?php endif; ?>

            <?php if ($dashboardPage === 'assessments' && in_array($role, ['staff', 'administrator'], true)): ?>
                <section class="mb-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                    <div class="mb-5">
                        <h2 class="text-xl font-bold">Patient ITR Assessment review</h2>
                        <p class="mt-1 text-sm text-slate-500">
                            Confirm the patient registration, record vital signs and examination findings, then verify the completed health record.
                        </p>
                    </div>
                    <?php if ($assessmentReviewSuccess): ?>
                        <p class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">
                            <?= dashboardEscape($assessmentReviewSuccess) ?>
                            <?php if (str_starts_with($assessmentReviewSuccess, 'ITR Assessment updated.')): ?>
                                <a href="admin_dashboard.php?page=reports" class="ml-1 font-semibold underline">View Reports</a>
                            <?php endif; ?>
                        </p>
                    <?php endif; ?>
                    <?php if ($assessmentReviewError !== ''): ?>
                        <p class="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800" role="alert">
                            <?= dashboardEscape($assessmentReviewError) ?>
                        </p>
                    <?php endif; ?>

                    <?php if (empty($pendingAssessmentSubmissions)): ?>
                        <div class="rounded-xl bg-slate-50 px-4 py-8 text-center">
                            <p class="font-semibold text-slate-700">No ITR Assessments waiting for review</p>
                            <p class="mt-1 text-sm text-slate-500">New patient submissions will appear here.</p>
                        </div>
                    <?php elseif (!$selectedAssessmentSubmission): ?>
                        <div class="divide-y divide-slate-100">
                            <?php foreach ($pendingAssessmentSubmissions as $submission): ?>
                                <a href="admin_dashboard.php?page=assessments&amp;assessment_id=<?= (int) $submission['submissionId'] ?>"
                                   class="flex flex-wrap items-center justify-between gap-3 rounded-lg px-3 py-4 transition hover:bg-slate-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-emerald-600">
                                    <span class="min-w-0">
                                        <span class="block truncate text-sm font-semibold text-slate-900"><?= dashboardEscape($submission['patientName']) ?></span>
                                        <time class="mt-1 block text-xs text-slate-500" datetime="<?= dashboardEscape((new DateTimeImmutable($submission['submittedAt']))->format(DateTimeInterface::ATOM)) ?>">
                                            <?= dashboardEscape((new DateTimeImmutable($submission['submittedAt']))->format('l, F j, Y')) ?>
                                        </time>
                                    </span>
                                    <span class="flex shrink-0 items-center gap-3">
                                        <span class="rounded-full px-3 py-1 text-xs font-semibold <?= $submission['status'] === 'Pending' ? 'bg-amber-50 text-amber-800' : 'bg-emerald-50 text-emerald-800' ?>"><?= dashboardEscape($submission['status']) ?></span>
                                        <span class="text-xs font-semibold text-emerald-800">View</span>
                                    </span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                        <?php if ($dashboardCounts['pendingAssessments'] > count($pendingAssessmentSubmissions)): ?>
                            <p class="mt-4 text-xs text-slate-500">Showing the first 100 pending submissions.</p>
                        <?php endif; ?>
                    <?php else: ?>
                        <?php $submission = $selectedAssessmentSubmission; ?>
                        <div class="mb-4 flex justify-end">
                            <a href="admin_dashboard.php?page=assessments" class="inline-flex items-center rounded-lg border border-slate-200 bg-white px-4 py-2 text-sm font-semibold text-emerald-800 transition hover:bg-emerald-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-emerald-600">Back</a>
                        </div>
                        <div>
                                <?php
                                    $submissionAge = !empty($submission['birthDate'])
                                        ? (new DateTimeImmutable($submission['birthDate']))->diff(new DateTimeImmutable('today'))->y
                                        : null;
                                ?>
                                <article class="rounded-2xl border border-slate-200 p-4 sm:p-5">
                                    <div class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-100 pb-4">
                                        <div>
                                            <h3 class="font-bold text-slate-900"><?= dashboardEscape($submission['patientName']) ?></h3>
                                            <p class="mt-1 text-xs text-slate-500">
                                                Patient ID: <?= dashboardEscape($submission['patientId']) ?>
                                                · Submitted <?= dashboardEscape(date('M j, Y \a\t g:i A', strtotime($submission['submittedAt']))) ?>
                                            </p>
                                        </div>
                                        <span class="rounded-full px-3 py-1 text-xs font-semibold <?= $submission['status'] === 'Pending' ? 'bg-amber-50 text-amber-800' : 'bg-emerald-50 text-emerald-800' ?>"><?= dashboardEscape($submission['status']) === 'Pending' ? 'Pending review' : dashboardEscape($submission['status']) ?></span>
                                    </div>

                                    <dl class="mt-4 grid grid-cols-1 gap-3 text-sm sm:grid-cols-2 lg:grid-cols-3">
                                        <div>
                                            <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Date of birth / age</dt>
                                            <dd class="mt-1 text-slate-800">
                                                <?= $submission['birthDate'] ? dashboardEscape(date('M j, Y', strtotime($submission['birthDate']))) : 'Not provided' ?>
                                                <?= $submissionAge !== null ? ' · ' . $submissionAge . ' years old' : '' ?>
                                            </dd>
                                        </div>
                                        <div>
                                            <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Contact</dt>
                                            <dd class="mt-1 text-slate-800"><?= dashboardEscape($submission['contactNo'] ?: 'Not provided') ?></dd>
                                        </div>
                                        <div>
                                            <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Address</dt>
                                            <dd class="mt-1 text-slate-800"><?= dashboardEscape($submission['address'] ?: 'Not provided') ?></dd>
                                        </div>
                                        <div>
                                            <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Spouse / guardian</dt>
                                            <dd class="mt-1 text-slate-800"><?= dashboardEscape($submission['spouseGuardian'] ?: 'Not provided') ?></dd>
                                        </div>
                                        <div>
                                            <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Family serial no.</dt>
                                            <dd class="mt-1 text-slate-800"><?= dashboardEscape($submission['familySerialNo'] ?: 'Not provided') ?></dd>
                                        </div>
                                        <div>
                                            <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">PhilHealth no.</dt>
                                            <dd class="mt-1 text-slate-800"><?= dashboardEscape($submission['philHealthNo'] ?: 'Not provided') ?></dd>
                                        </div>
                                        <div class="sm:col-span-2 lg:col-span-3">
                                            <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Occupation / education</dt>
                                            <dd class="mt-1 text-slate-800"><?= dashboardEscape($submission['occupationEducation'] ?: 'Not provided') ?></dd>
                                        </div>
                                    </dl>

                                    <div class="mt-4 rounded-xl bg-emerald-50/70 p-4">
                                        <p class="text-xs font-semibold uppercase tracking-wide text-emerald-900">Chief complaints</p>
                                        <p class="mt-2 whitespace-pre-line text-sm leading-6 text-slate-700"><?= dashboardEscape($submission['chiefComplaints']) ?></p>
                                    </div>

                                    <?php if (!empty($submission['photoPath'])): ?>
                                        <a href="assessment_photo.php?submission_id=<?= (int) $submission['submissionId'] ?>" class="mt-4 inline-block">
                                            <img src="assessment_photo.php?submission_id=<?= (int) $submission['submissionId'] ?>" alt="Uploaded ITR Assessment photo" class="max-h-72 rounded-xl border border-slate-200 object-contain">
                                        </a>
                                    <?php endif; ?>

                                    <form method="post" enctype="multipart/form-data" action="admin_dashboard.php?page=assessments&amp;assessment_id=<?= (int) $submission['submissionId'] ?>" class="mt-5 grid grid-cols-1 gap-4 rounded-xl border border-slate-200 bg-slate-50 p-4 sm:grid-cols-2">
                                        <input type="hidden" name="csrf_token" value="<?= dashboardEscape($_SESSION['dashboard_csrf']) ?>">
                                        <input type="hidden" name="update_assessment_submission" value="1">
                                        <input type="hidden" name="submission_id" value="<?= (int) $submission['submissionId'] ?>">
                                        <label class="text-sm font-medium text-slate-700">Patient name
                                            <input name="patient_name" maxlength="100" required value="<?= dashboardEscape($submission['patientName']) ?>" class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2">
                                        </label>
                                        <label class="text-sm font-medium text-slate-700">Date of birth
                                            <input name="birth_date" type="date" max="<?= dashboardEscape(date('Y-m-d')) ?>" value="<?= dashboardEscape($submission['birthDate'] ?? '') ?>" class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2">
                                        </label>
                                        <label class="text-sm font-medium text-slate-700 sm:col-span-2">Address
                                            <input name="address" maxlength="255" value="<?= dashboardEscape($submission['address'] ?? '') ?>" class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2">
                                        </label>
                                        <label class="text-sm font-medium text-slate-700">Spouse / guardian
                                            <input name="spouse_guardian" maxlength="150" value="<?= dashboardEscape($submission['spouseGuardian'] ?? '') ?>" class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2">
                                        </label>
                                        <label class="text-sm font-medium text-slate-700">Family serial no.
                                            <input name="family_serial_no" maxlength="100" value="<?= dashboardEscape($submission['familySerialNo'] ?? '') ?>" class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2">
                                        </label>
                                        <label class="text-sm font-medium text-slate-700">PhilHealth no.
                                            <input name="philhealth_no" maxlength="100" value="<?= dashboardEscape($submission['philHealthNo'] ?? '') ?>" class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2">
                                        </label>
                                        <label class="text-sm font-medium text-slate-700">Occupation / education
                                            <input name="occupation_education" maxlength="150" value="<?= dashboardEscape($submission['occupationEducation'] ?? '') ?>" class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2">
                                        </label>
                                        <label class="text-sm font-medium text-slate-700">Contact number
                                            <input name="contact_no" maxlength="20" value="<?= dashboardEscape($submission['contactNo'] ?? '') ?>" class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2">
                                        </label>
                                        <label class="text-sm font-medium text-slate-700 sm:col-span-2">Chief complaints
                                            <textarea name="chief_complaints" rows="4" maxlength="10000" required class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2"><?= dashboardEscape($submission['chiefComplaints']) ?></textarea>
                                        </label>
                                        <label class="text-sm font-medium text-slate-700 sm:col-span-2">Upload or replace photo (optional)
                                            <input type="file" name="assessment_photo" accept="image/jpeg,image/png,image/webp" class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                                            <span class="mt-1 block text-xs text-slate-500">JPG, PNG, or WebP; maximum 5 MB. Only authorized staff and administrators can view it.</span>
                                        </label>
                                        <div class="sm:col-span-2">
                                            <button type="submit" class="rounded-lg bg-emerald-800 px-5 py-2.5 text-sm font-semibold text-white hover:bg-emerald-900">Save ITR Assessment changes</button>
                                        </div>
                                    </form>

                                    <?php if ($submission['verificationStatus'] !== 'Verified'): ?>
                                        <div class="mt-4 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                                            <p class="font-semibold">Verify this patient's registration first.</p>
                                            <a href="admin_dashboard.php?page=patients&amp;patient_id=<?= rawurlencode($submission['patientId']) ?>" class="mt-2 inline-block font-semibold underline">
                                                Review patient details
                                            </a>
                                        </div>
                                    <?php elseif ($role === 'staff' && $submission['status'] === 'Pending'): ?>
                                    <form method="post" action="admin_dashboard.php?page=assessments&amp;assessment_id=<?= (int) $submission['submissionId'] ?>" class="mt-4 grid grid-cols-1 gap-4 md:grid-cols-2">
                                        <input type="hidden" name="csrf_token" value="<?= dashboardEscape($_SESSION['dashboard_csrf']) ?>">
                                        <input type="hidden" name="record_patient_assessment" value="1">
                                        <input type="hidden" name="submission_id" value="<?= (int) $submission['submissionId'] ?>">
                                        <fieldset class="rounded-xl border border-slate-200 p-4 md:col-span-2">
                                            <legend class="px-1 text-sm font-semibold text-slate-800">Vital signs</legend>
                                            <p class="mb-4 text-xs text-slate-500">Available values are prefilled from the latest previous records. Verify or update them using measurements taken for this visit; fields without a previous value stay blank.</p>
                                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                                                <div>
                                                    <span class="text-sm font-medium text-slate-700">Blood pressure</span>
                                                    <div class="mt-1 flex items-center gap-2">
                                                        <label class="sr-only" for="bp-systolic-<?= (int) $submission['submissionId'] ?>">Systolic blood pressure</label>
                                                        <input id="bp-systolic-<?= (int) $submission['submissionId'] ?>" name="blood_pressure_systolic" type="number" min="40" max="300" step="1" required placeholder="Systolic" value="<?= dashboardEscape($submission['previousBloodPressureSystolic'] ?? '') ?>" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                                                        <span aria-hidden="true">/</span>
                                                        <label class="sr-only" for="bp-diastolic-<?= (int) $submission['submissionId'] ?>">Diastolic blood pressure</label>
                                                        <input id="bp-diastolic-<?= (int) $submission['submissionId'] ?>" name="blood_pressure_diastolic" type="number" min="20" max="200" step="1" required placeholder="Diastolic" value="<?= dashboardEscape($submission['previousBloodPressureDiastolic'] ?? '') ?>" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                                                        <span class="text-xs text-slate-500">mmHg</span>
                                                    </div>
                                                </div>
                                                <label class="text-sm font-medium text-slate-700">Temperature (°C)
                                                    <input name="temperature_celsius" type="number" min="20" max="50" step="0.1" required value="<?= dashboardEscape($submission['previousTemperatureCelsius'] ?? '') ?>" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2">
                                                </label>
                                                <label class="text-sm font-medium text-slate-700">Heart rate (bpm)
                                                    <input name="heart_rate" type="number" min="1" max="300" step="1" required value="<?= dashboardEscape($submission['previousHeartRate'] ?? '') ?>" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2">
                                                </label>
                                                <label class="text-sm font-medium text-slate-700">Height (cm)
                                                    <input name="height_cm" type="number" min="20" max="300" step="0.1" required value="<?= dashboardEscape($submission['previousHeightCm'] ?? '') ?>" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2">
                                                </label>
                                                <label class="text-sm font-medium text-slate-700">Weight (kg)
                                                    <input name="weight_kg" type="number" min="0.1" max="1000" step="0.1" required value="<?= dashboardEscape($submission['previousWeightKg'] ?? '') ?>" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2">
                                                </label>
                                            </div>
                                        </fieldset>
                                        <label class="text-sm font-medium text-slate-700">
                                            Physical examination findings
                                            <textarea name="physical_exam" rows="3" maxlength="5000" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5" placeholder="Enter findings from the visit"></textarea>
                                        </label>
                                        <label class="text-sm font-medium text-slate-700">
                                            Treatment / plan
                                            <textarea name="treatment_plan" rows="3" maxlength="5000" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5" placeholder="Enter treatment or follow-up plan"></textarea>
                                        </label>
                                        <label class="flex items-start gap-3 text-sm text-slate-700 md:col-span-2">
                                            <input type="checkbox" name="confirm_review" value="1" required class="mt-1 h-4 w-4 rounded border-slate-300 text-emerald-700">
                                            <span>I reviewed the patient information and confirm this assessment is complete and accurate.</span>
                                        </label>
                                        <div class="md:col-span-2">
                                            <button type="submit" class="rounded-lg bg-emerald-800 px-5 py-2.5 text-sm font-semibold text-white hover:bg-emerald-900">
                                                Verify and save health record
                                            </button>
                                        </div>
                                    </form>
                                    <?php elseif ($submission['status'] === 'Reviewed'): ?>
                                        <p class="mt-4 rounded-xl bg-emerald-50 p-4 text-sm text-emerald-800">This ITR Assessment has been reviewed. Saved corrections are reflected in Reports.</p>
                                    <?php else: ?>
                                        <p class="mt-4 rounded-xl bg-slate-50 p-4 text-sm text-slate-600">Assessment details can be corrected above. A linked staff member can complete the clinical review.</p>
                                    <?php endif; ?>
                        </article>
                        </div>
                    <?php endif; ?>
                </section>
            <?php endif; ?>

            <?php if ($dashboardPage === 'team' && $role === 'administrator'): ?>
                <?php
                    $accountRoleCounts = array_count_values(array_column($accountDirectory, 'role'));
                    $accountFilterCounts = [
                        'all' => count($accountDirectory),
                        'administrator' => $accountRoleCounts['administrator'] ?? 0,
                        'staff' => $accountRoleCounts['staff'] ?? 0,
                        'patient' => $accountRoleCounts['patient'] ?? 0,
                    ];
                ?>
                <section class="mb-4 flex flex-col gap-4 rounded-2xl bg-emerald-950 px-5 py-5 text-white sm:flex-row sm:items-center sm:justify-between sm:px-6">
                    <div class="min-w-0">
                        <p class="text-[10px] font-semibold uppercase tracking-[0.12em] text-emerald-200">Culianan Wellness Center</p>
                        <h1 class="mt-1 text-2xl font-bold tracking-tight sm:text-[28px]">Manage Accounts</h1>
                        <p class="mt-1 text-xs text-emerald-100">Create staff accounts and review patient registrations.</p>
                    </div>
                    <dl class="grid grid-cols-3 gap-2 sm:min-w-[280px]">
                        <div class="rounded-xl bg-white/10 px-3 py-2">
                            <dd class="text-lg font-bold leading-5"><?= count($accountDirectory) ?></dd>
                            <dt class="mt-1 text-[10px] text-emerald-100">Total accounts</dt>
                        </div>
                        <div class="rounded-xl bg-amber-400 px-3 py-2 text-emerald-950">
                            <dd class="text-lg font-bold leading-5"><?= (int) $pendingPatientVerifications ?></dd>
                            <dt class="mt-1 text-[10px]">Awaiting review</dt>
                        </div>
                        <div class="rounded-xl bg-white/10 px-3 py-2">
                            <dd class="text-lg font-bold leading-5"><?= $staffCount ?></dd>
                            <dt class="mt-1 text-[10px] text-emerald-100">Staff accounts</dt>
                        </div>
                    </dl>
                </section>

                <section class="mb-4 rounded-2xl border border-slate-200 border-l-[3px] border-l-emerald-700 bg-white p-3 shadow-sm sm:p-4">
                    <div class="mb-3 flex flex-wrap items-center gap-2">
                        <h2 class="text-base font-bold text-slate-900">Sign-up requests</h2>
                        <span class="rounded-full bg-amber-50 px-2.5 py-1 text-[10px] font-semibold text-amber-800">
                            <?= $pendingPatientVerifications ?> waiting
                        </span>
                    </div>
                    <?php if (empty($pendingAccountRequests)): ?>
                        <p class="rounded-lg bg-slate-50 px-3 py-4 text-center text-xs text-slate-500">There are no patient registrations waiting for review.</p>
                    <?php else: ?>
                        <div class="overflow-x-auto">
                            <table class="w-full min-w-[660px] text-left text-xs">
                                <thead class="bg-slate-50 text-[10px] font-semibold uppercase tracking-wide text-slate-500">
                                    <tr>
                                        <th class="rounded-l-lg px-2 py-2">Name</th>
                                        <th class="px-2 py-2">Role</th>
                                        <th class="px-2 py-2">Position</th>
                                        <th class="px-2 py-2">Email</th>
                                        <th class="px-2 py-2">Status</th>
                                        <th class="rounded-r-lg px-2 py-2"><span class="sr-only">Action</span></th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <?php foreach ($pendingAccountRequests as $request): ?>
                                        <tr>
                                            <td class="whitespace-nowrap px-2 py-2.5 font-semibold text-slate-900"><?= dashboardEscape($request['fullName']) ?></td>
                                            <td class="px-2 py-2.5 text-slate-600">Patient</td>
                                            <td class="px-2 py-2.5 text-slate-500">—</td>
                                            <td class="px-2 py-2.5 text-slate-600"><?= dashboardEscape($request['email']) ?></td>
                                            <td class="px-2 py-2.5">
                                                <span class="rounded-full bg-amber-50 px-2 py-1 text-[10px] font-semibold text-amber-800">Pending review</span>
                                            </td>
                                            <td class="whitespace-nowrap px-2 py-2 text-right">
                                                <a href="admin_dashboard.php?page=patients&amp;patient_id=<?= rawurlencode($request['patientId']) ?>" class="inline-flex rounded-lg bg-emerald-700 px-2.5 py-1.5 text-[10px] font-semibold text-white transition hover:bg-emerald-800">
                                                    Review
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php if ($pendingPatientVerifications > count($pendingAccountRequests)): ?>
                            <p class="mt-2 text-[10px] text-slate-500">Showing the first 100 pending registrations.</p>
                        <?php endif; ?>
                    <?php endif; ?>
                </section>

                <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
                    <?php if ($staffAccountSuccess): ?>
                        <p class="mb-3 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2.5 text-xs text-emerald-800" role="status">
                            Staff account created. Share the email and temporary password with the staff member securely.
                        </p>
                    <?php endif; ?>
                    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                        <nav class="flex flex-wrap gap-1.5" aria-label="Filter accounts by role">
                            <?php foreach (['all' => 'All', 'administrator' => 'Admin', 'staff' => 'Staff', 'patient' => 'Patient'] as $filterKey => $filterLabel): ?>
                                <a href="admin_dashboard.php?page=team&amp;account_role=<?= dashboardEscape($filterKey) ?>"
                                   class="inline-flex items-center gap-1.5 rounded-full border px-3 py-1.5 text-xs font-medium transition <?= $accountFilter === $filterKey ? 'border-emerald-900 bg-emerald-950 text-white' : 'border-slate-200 bg-white text-slate-700 hover:border-emerald-300 hover:bg-emerald-50' ?>"
                                   <?= $accountFilter === $filterKey ? 'aria-current="page"' : '' ?>>
                                    <?= dashboardEscape($filterLabel) ?>
                                    <span class="rounded-full px-1.5 text-[10px] leading-4 <?= $accountFilter === $filterKey ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-600' ?>"><?= (int) $accountFilterCounts[$filterKey] ?></span>
                                </a>
                            <?php endforeach; ?>
                        </nav>
                        <button type="button" onclick="document.getElementById('create-account-dialog').showModal()"
                                class="cursor-pointer rounded-lg bg-emerald-700 px-4 py-2.5 text-xs font-semibold text-white transition hover:bg-emerald-800 focus-visible:outline focus-visible:outline-2 focus-visible:outline-emerald-600">
                            + Add account
                        </button>
                    </div>

                    <dialog id="create-account-dialog"
                            class="dashboard-account-dialog max-h-[90vh] w-[min(92vw,37rem)] max-w-none overflow-y-auto rounded-2xl border-0 border-l-4 border-l-emerald-700 bg-white p-0 text-slate-800 shadow-2xl"
                            <?= $staffAccountError !== '' ? 'data-open-on-load' : '' ?>
                            aria-labelledby="create-account-title">
                        <div class="p-5 sm:p-6">
                            <h2 id="create-account-title" class="text-lg font-bold text-slate-900">Create account</h2>
                            <p class="mt-1 text-xs leading-5 text-slate-500">Create a staff account from the administrator portal.</p>
                            <?php if ($staffAccountError !== ''): ?>
                                <p class="mt-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800" role="alert">
                                    <?= dashboardEscape($staffAccountError) ?>
                                </p>
                            <?php endif; ?>
                            <form method="post" action="admin_dashboard.php?page=team" class="mt-5 grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <input type="hidden" name="csrf_token" value="<?= dashboardEscape($_SESSION['dashboard_csrf']) ?>">
                                <input type="hidden" name="create_staff_account" value="1">
                                <label class="text-xs font-semibold text-slate-700">
                                    Full name
                                    <input type="text" name="staff_name" maxlength="100" autocomplete="name" required class="mt-1 block w-full rounded-xl border border-emerald-100 bg-[#f4faf6] px-3 py-2.5 text-sm font-normal">
                                </label>
                                <label class="text-xs font-semibold text-slate-700">
                                    Staff position
                                    <input type="text" name="staff_position" maxlength="100" required class="mt-1 block w-full rounded-xl border border-emerald-100 bg-[#f4faf6] px-3 py-2.5 text-sm font-normal" placeholder="e.g. Nurse">
                                </label>
                                <label class="text-xs font-semibold text-slate-700">
                                    Sign-in email
                                    <input type="email" name="staff_email" maxlength="150" autocomplete="email" required class="mt-1 block w-full rounded-xl border border-emerald-100 bg-[#f4faf6] px-3 py-2.5 text-sm font-normal">
                                </label>
                                <label class="text-xs font-semibold text-slate-700">
                                    Password
                                    <input type="password" name="staff_password" minlength="8" maxlength="72" autocomplete="new-password" required class="mt-1 block w-full rounded-xl border border-emerald-100 bg-[#f4faf6] px-3 py-2.5 text-sm font-normal">
                                    <span class="mt-1 block text-xs font-normal leading-5 text-slate-500">Use at least 8 characters and include a special character. Passwords are stored as secure hashes.</span>
                                </label>
                                <div class="flex flex-wrap gap-2 sm:col-span-2">
                                    <button type="submit" class="rounded-lg bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-emerald-800">
                                        Create account
                                    </button>
                                    <button type="button" onclick="document.getElementById('create-account-dialog').close()" class="rounded-lg border border-slate-200 px-4 py-2.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-50">
                                        Cancel
                                    </button>
                                </div>
                            </form>
                        </div>
                    </dialog>

                    <?php
                        $filteredAccounts = $accountFilter === 'all'
                            ? $accountDirectory
                            : array_values(array_filter(
                                $accountDirectory,
                                static fn (array $directoryAccount): bool => $directoryAccount['role'] === $accountFilter
                            ));
                    ?>
                    <?php if (empty($filteredAccounts)): ?>
                        <p class="rounded-xl bg-slate-50 px-3 py-8 text-center text-sm text-slate-500">
                            No <?= dashboardEscape($accountFilter === 'all' ? '' : $accountFilter . ' ') ?>accounts found.
                        </p>
                    <?php else: ?>
                        <div class="overflow-x-auto">
                            <table class="w-full min-w-[680px] text-left text-xs">
                                <thead class="bg-slate-50 text-[10px] font-semibold uppercase tracking-[0.08em] text-slate-500">
                                    <tr>
                                        <th class="rounded-l-xl px-3 py-2.5">Name</th>
                                        <th class="px-3 py-2.5">Role</th>
                                        <th class="px-3 py-2.5">Position</th>
                                        <th class="px-3 py-2.5">Email</th>
                                        <th class="rounded-r-xl px-3 py-2.5">Status</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <?php foreach ($filteredAccounts as $directoryAccount): ?>
                                        <tr>
                                            <?php
                                                $accountNameParts = preg_split('/\s+/', trim((string) $directoryAccount['fullName'])) ?: [];
                                                $directoryAccountInitials = '';
                                                foreach (array_slice($accountNameParts, 0, 2) as $namePart) {
                                                    if ($namePart !== '') {
                                                        $directoryAccountInitials .= mb_strtoupper(mb_substr($namePart, 0, 1));
                                                    }
                                                }
                                                $directoryAccountInitials = $directoryAccountInitials !== '' ? $directoryAccountInitials : 'A';
                                                $accountAvatarColor = $directoryAccount['role'] === 'patient'
                                                    ? 'bg-sky-600'
                                                    : ($directoryAccount['role'] === 'administrator' ? 'bg-violet-600' : 'bg-emerald-800');
                                                $accountRoleColor = $directoryAccount['role'] === 'patient'
                                                    ? 'bg-sky-50 text-sky-800'
                                                    : ($directoryAccount['role'] === 'administrator' ? 'bg-violet-50 text-violet-800' : 'bg-emerald-50 text-emerald-800');
                                            ?>
                                            <td class="whitespace-nowrap px-3 py-2.5">
                                                <div class="flex items-center gap-2.5">
                                                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg <?= $accountAvatarColor ?> text-[10px] font-bold text-white" aria-hidden="true"><?= dashboardEscape($directoryAccountInitials) ?></span>
                                                    <span class="font-semibold text-slate-900"><?= dashboardEscape($directoryAccount['fullName']) ?></span>
                                                </div>
                                            </td>
                                            <td class="whitespace-nowrap px-3 py-2.5">
                                                <span class="rounded-full px-2 py-1 text-[10px] font-semibold <?= $accountRoleColor ?>"><?= dashboardEscape(ucfirst($directoryAccount['role'])) ?></span>
                                            </td>
                                            <td class="whitespace-nowrap px-3 py-2.5 text-slate-600"><?= dashboardEscape($directoryAccount['position']) ?></td>
                                            <td class="whitespace-nowrap px-3 py-2.5 text-slate-600"><?= dashboardEscape($directoryAccount['email']) ?></td>
                                            <td class="whitespace-nowrap px-3 py-2.5">
                                                <span class="rounded-full bg-emerald-50 px-2 py-1 text-[10px] font-semibold text-emerald-800">Active</span>
                                            </td>
                                        </tr>
                            <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>
            <?php endif; ?>

            <?php if ($dashboardPage === 'programs'): ?>
                <section class="mb-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                    <div class="mb-5">
                        <h2 class="text-xl font-bold">Create wellness program</h2>
                        <p class="mt-1 text-sm text-slate-500">Create a program before adding it to the patient calendar.</p>
                    </div>
                    <?php if ($programCreateSuccess): ?>
                        <p class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">Wellness program was created.</p>
                    <?php endif; ?>
                    <?php if ($programCreateError !== ''): ?>
                        <p class="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800" role="alert"><?= dashboardEscape($programCreateError) ?></p>
                    <?php endif; ?>
                    <?php if ($role === 'administrator' && empty($availableStaff)): ?>
                        <p class="rounded-xl bg-slate-50 px-4 py-5 text-sm text-slate-600">No staff accounts are available to assign programs.</p>
                    <?php else: ?>
                        <form method="post" action="admin_dashboard.php?page=programs" enctype="multipart/form-data" class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <input type="hidden" name="csrf_token" value="<?= dashboardEscape($_SESSION['dashboard_csrf']) ?>">
                            <input type="hidden" name="create_program" value="1">
                            <?php if ($role === 'administrator'): ?>
                                <label class="text-sm font-medium text-slate-700">Assigned staff
                                    <select name="staff_id" required class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5">
                                        <option value="">Select staff</option>
                                        <?php foreach ($availableStaff as $staffMember): ?>
                                            <option value="<?= dashboardEscape($staffMember['staffId']) ?>"><?= dashboardEscape($staffMember['fullName']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>
                            <?php endif; ?>
                            <label class="text-sm font-medium text-slate-700">Program title
                                <input type="text" name="program_title" maxlength="150" required class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5">
                            </label>
                            <label class="text-sm font-medium text-slate-700 sm:col-span-2">Description
                                <textarea name="program_description" rows="3" maxlength="10000" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5"></textarea>
                            </label>
                            <label class="text-sm font-medium text-slate-700 sm:col-span-2">Program photo (optional)
                                <input type="file" name="program_photo" accept="image/jpeg,image/png,image/webp" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                                <span class="mt-1 block text-xs text-slate-500">JPG, PNG, or WebP; maximum 5 MB.</span>
                            </label>
                            <div class="sm:col-span-2">
                                <button type="submit" class="rounded-lg bg-emerald-800 px-5 py-2.5 text-sm font-semibold text-white hover:bg-emerald-900">Create program</button>
                            </div>
                        </form>
                    <?php endif; ?>
                </section>

                <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                    <h2 class="text-lg font-bold">Your wellness programs</h2>
                    <?php if ($programManageSuccess !== ''): ?>
                        <p class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status"><?= dashboardEscape($programManageSuccess) ?></p>
                    <?php endif; ?>
                    <?php if ($programManageError !== ''): ?>
                        <p class="mt-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800" role="alert"><?= dashboardEscape($programManageError) ?></p>
                    <?php endif; ?>
                    <?php if (empty($programList)): ?>
                        <p class="mt-4 rounded-xl bg-slate-50 px-4 py-6 text-center text-sm text-slate-500">No wellness programs yet.</p>
                    <?php else: ?>
                        <div class="mt-4 grid grid-cols-1 gap-4 lg:grid-cols-2">
                            <?php foreach ($programList as $program): ?>
                                <?php $editProgramDialogId = 'edit-program-' . (int) $program['programId']; ?>
                                <article class="rounded-xl border border-emerald-100 bg-emerald-50/50 p-5">
                                <?php if (!empty($program['photoPath'])): ?>
                                    <img src="<?= dashboardEscape($program['photoPath']) ?>" alt="<?= dashboardEscape($program['title']) ?>" class="mb-4 h-40 w-full rounded-lg object-cover">
                                <?php endif; ?>
                                    <div class="flex items-start justify-between gap-3">
                                        <h3 class="flex min-w-0 items-center gap-2 font-bold"><?= dashboardEscape($program['title']) ?></h3>
                                        <div class="flex shrink-0 items-center gap-1">
                                            <button type="button" onclick="document.getElementById('<?= $editProgramDialogId ?>').showModal()"
                                                    class="rounded-lg p-2 text-emerald-800 transition hover:bg-emerald-100 focus-visible:outline focus-visible:outline-2 focus-visible:outline-emerald-700"
                                                    aria-label="Edit <?= dashboardEscape($program['title']) ?>" title="Edit program">
                                                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                                    <path d="m14 5 5 5M4 20l4.2-.8L19 8.4a2.1 2.1 0 0 0-3-3L5.2 16.2 4 20Z" stroke-linecap="round" stroke-linejoin="round"></path>
                                                </svg>
                                            </button>
                                            <form method="post" action="admin_dashboard.php?page=programs"
                                                  onsubmit="return confirm('Delete this wellness program? Its scheduled calendar dates will also be deleted.');">
                                                <input type="hidden" name="csrf_token" value="<?= dashboardEscape($_SESSION['dashboard_csrf']) ?>">
                                                <input type="hidden" name="delete_program" value="1">
                                                <input type="hidden" name="program_id" value="<?= (int) $program['programId'] ?>">
                                                <button type="submit"
                                                        class="rounded-lg p-2 text-rose-700 transition hover:bg-rose-100 focus-visible:outline focus-visible:outline-2 focus-visible:outline-rose-700"
                                                        aria-label="Delete <?= dashboardEscape($program['title']) ?>" title="Delete program">
                                                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                                        <path d="M4 7h16M10 11v6M14 11v6M5 7l1 14h12l1-14M9 7V4h6v3" stroke-linecap="round" stroke-linejoin="round"></path>
                                                    </svg>
                                                </button>
                                            </form>
                                        </div>
                                    </div>
                                    <p class="mt-2 whitespace-pre-line text-sm leading-6 text-slate-600"><?= dashboardEscape($program['description'] ?: 'No description provided.') ?></p>
                                    <?php if ($role === 'administrator'): ?>
                                        <p class="mt-3 text-xs font-medium text-emerald-800">Assigned to <?= dashboardEscape($program['staffName']) ?></p>
                                    <?php endif; ?>
                                    <dialog id="<?= $editProgramDialogId ?>" class="m-auto max-h-[90vh] w-[min(92vw,34rem)] max-w-none overflow-y-auto rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-slate-950/40">
                                        <div class="p-5 sm:p-6">
                                            <h3 class="text-lg font-bold text-slate-900">Edit wellness program</h3>
                                            <form method="post" action="admin_dashboard.php?page=programs" enctype="multipart/form-data" class="mt-4 grid grid-cols-1 gap-4">
                                                <input type="hidden" name="csrf_token" value="<?= dashboardEscape($_SESSION['dashboard_csrf']) ?>">
                                                <input type="hidden" name="update_program" value="1">
                                                <input type="hidden" name="program_id" value="<?= (int) $program['programId'] ?>">
                                                <?php if ($role === 'administrator'): ?>
                                                    <label class="text-sm font-medium text-slate-700">Assigned staff
                                                        <select name="staff_id" required class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5">
                                                            <?php foreach ($availableStaff as $staffMember): ?>
                                                                <option value="<?= dashboardEscape($staffMember['staffId']) ?>" <?= (string) $staffMember['staffId'] === (string) $program['staffId'] ? 'selected' : '' ?>><?= dashboardEscape($staffMember['fullName']) ?></option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                    </label>
                                                <?php endif; ?>
                                                <label class="text-sm font-medium text-slate-700">Program title
                                                    <input type="text" name="program_title" maxlength="150" required value="<?= dashboardEscape($program['title']) ?>" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5">
                                                </label>
                                                <label class="text-sm font-medium text-slate-700">Description
                                                    <textarea name="program_description" rows="4" maxlength="10000" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5"><?= dashboardEscape($program['description'] ?? '') ?></textarea>
                                                </label>
                                                <?php if (!empty($program['photoPath'])): ?>
                                                    <img src="<?= dashboardEscape($program['photoPath']) ?>" alt="" class="h-40 w-full rounded-lg object-cover">
                                                <?php endif; ?>
                                                <label class="text-sm font-medium text-slate-700">Replace program photo (optional)
                                                    <input type="file" name="program_photo" accept="image/jpeg,image/png,image/webp" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                                                    <span class="mt-1 block text-xs text-slate-500">JPG, PNG, or WebP; maximum 5 MB.</span>
                                                </label>
                                                <div class="flex flex-wrap gap-2">
                                                    <button type="submit" class="inline-flex items-center gap-2 rounded-lg bg-emerald-800 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-emerald-900">
                                                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                            <path d="m5 12 4 4L19 6" stroke-linecap="round" stroke-linejoin="round"></path>
                                                        </svg>
                                                        Update
                                                    </button>
                                                    <button type="button" onclick="this.closest('dialog').close()" class="rounded-lg border border-slate-200 px-4 py-2.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-50">Cancel</button>
                                                </div>
                                            </form>
                                        </div>
                                    </dialog>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>
            <?php endif; ?>

            <?php if ($dashboardPage === 'calendar_management'): ?>
                <?php require __DIR__ . '/calendar_management_view.php'; ?>
            <?php endif; ?>

            <?php if ($dashboardPage === 'schedule'): ?>
                <?php
                try {
                    require __DIR__ . '/dashboard_appointment_calendar.php';
                } catch (mysqli_sql_exception $error) {
                    error_log('Program calendar database query failed: ' . $error->getMessage());
                    ?>
                    <section class="mb-6 rounded-xl border border-rose-200 bg-rose-50 p-5 text-rose-900" role="alert">
                        <h2 class="font-semibold">Unable to load the Program Calendar.</h2>
                        <p class="mt-1 text-sm">Confirm the program-color migration was applied to the database used by this site, then refresh.</p>
                    </section>
                    <?php
                } catch (Error $error) {
                    error_log('Program calendar rendering failed: ' . $error->getMessage());
                    ?>
                    <section class="mb-6 rounded-xl border border-rose-200 bg-rose-50 p-5 text-rose-900" role="alert">
                        <h2 class="font-semibold">Unable to display the Program Calendar.</h2>
                        <p class="mt-1 text-sm">Confirm all updated calendar PHP files are in the same hosting folder, then refresh.</p>
                    </section>
                    <?php
                }
                ?>

                <section class="mb-4 rounded-xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
                    <div class="mb-4 flex items-center gap-3">
                        <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-emerald-50 text-emerald-800">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"></rect><path d="M16 3v4M8 3v4M3 10h18" stroke-linecap="round"></path></svg>
                        </span>
                        <div>
                            <h2 class="text-sm font-semibold text-slate-900">Schedule a wellness program</h2>
                            <p class="mt-0.5 text-[10px] text-slate-500">Scheduled programs appear on the patient calendar.</p>
                        </div>
                    </div>
                    <?php if (empty($availablePrograms)): ?>
                        <div class="mb-3 flex items-start gap-2 rounded-lg border border-slate-200 bg-slate-50 px-3 py-3">
                            <span class="flex h-4 w-4 shrink-0 items-center justify-center rounded-full bg-emerald-100 text-[9px] font-bold text-emerald-800" aria-hidden="true">i</span>
                            <div><p class="text-[10px] font-medium text-slate-800">No program available to schedule</p><p class="mt-0.5 text-[10px] text-slate-500">Create or assign a wellness program before scheduling a date.</p></div>
                        </div>
                    <?php else: ?>
                        <form method="post" action="admin_dashboard.php?page=schedule" class="mb-3 grid grid-cols-1 gap-3 rounded-lg border border-slate-200 bg-slate-50/60 p-3 sm:grid-cols-2 lg:grid-cols-3">
                            <input type="hidden" name="csrf_token" value="<?= dashboardEscape($_SESSION['dashboard_csrf']) ?>">
                            <input type="hidden" name="schedule_program" value="1">
                            <label class="text-xs font-medium text-slate-700">Program
                                <select name="program_id" required class="mt-1 block w-full rounded-lg border border-slate-200 bg-white px-3 py-2">
                                    <option value="">Select a program</option>
                                    <?php foreach ($availablePrograms as $program): ?>
                                        <option value="<?= (int) $program['programId'] ?>"><?= dashboardEscape($program['title']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <label class="text-xs font-medium text-slate-700">Date
                                <input type="date" name="event_date" min="<?= dashboardEscape(date('Y-m-d')) ?>" required
                                       data-holiday-picker
                                       class="mt-1 block w-full rounded-lg border border-slate-200 bg-white px-3 py-2">
                            </label>
                            <label class="text-xs font-medium text-slate-700">Category
                                <select name="category" required class="mt-1 block w-full rounded-lg border border-slate-200 bg-white px-3 py-2">
                                    <?php foreach ($programCategories as $category): ?>
                                        <option value="<?= dashboardEscape($category) ?>"><?= dashboardEscape($category) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <label class="text-xs font-medium text-slate-700">Start time
                                <input type="time" name="start_time" required class="mt-1 block w-full rounded-lg border border-slate-200 bg-white px-3 py-2">
                            </label>
                            <label class="text-xs font-medium text-slate-700">End time
                                <input type="time" name="end_time" required class="mt-1 block w-full rounded-lg border border-slate-200 bg-white px-3 py-2">
                            </label>
                            <label class="text-xs font-medium text-slate-700">Location
                                <input type="text" name="location" maxlength="180" placeholder="e.g. Barangay Health Center" class="mt-1 block w-full rounded-lg border border-slate-200 bg-white px-3 py-2">
                            </label>
                            <div class="sm:col-span-2 lg:col-span-3">
                                <button type="submit" class="rounded-lg bg-emerald-800 px-4 py-2 text-xs font-semibold text-white transition hover:bg-emerald-900">Add to calendar</button>
                            </div>
                        </form>
                    <?php endif; ?>
                    <ol class="grid grid-cols-1 gap-2 sm:grid-cols-3">
                        <li class="flex items-center gap-2 rounded-lg border border-slate-200 px-3 py-2.5"><span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-md bg-slate-100 text-[8px] font-semibold text-slate-500">01</span><span><strong class="block text-[8px] font-medium uppercase tracking-wide text-slate-500">Program</strong><small class="block text-[9px] text-slate-700">Create or choose a wellness program</small></span></li>
                        <li class="flex items-center gap-2 rounded-lg border border-slate-200 px-3 py-2.5"><span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-md bg-slate-100 text-[8px] font-semibold text-slate-500">02</span><span><strong class="block text-[8px] font-medium uppercase tracking-wide text-slate-500">Schedule</strong><small class="block text-[9px] text-slate-700">Choose a date and time</small></span></li>
                        <li class="flex items-center gap-2 rounded-lg border border-slate-200 px-3 py-2.5"><span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-md bg-slate-100 text-[8px] font-semibold text-slate-500">03</span><span><strong class="block text-[8px] font-medium uppercase tracking-wide text-slate-500">Patient calendar</strong><small class="block text-[9px] text-slate-700">The program appears for patients</small></span></li>
                    </ol>
                </section>

                <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                    <div class="flex items-center justify-between gap-3 p-4 sm:px-5">
                        <div class="flex items-center gap-3">
                            <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-emerald-50 text-emerald-800"><svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"></rect><path d="M16 3v4M8 3v4M3 10h18" stroke-linecap="round"></path></svg></span>
                            <div><h2 class="text-sm font-semibold text-slate-900">Upcoming program dates</h2><p class="mt-0.5 text-[10px] text-slate-500">Edit or remove dates shown on the patient calendar.</p></div>
                        </div>
                        <span class="rounded-full bg-slate-100 px-2.5 py-1 text-[9px] font-medium text-slate-600"><?= count($calendarProgramSchedules) ?> scheduled</span>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[620px] text-left">
                            <thead class="border-y border-slate-100 bg-slate-50/70 text-[8px] uppercase tracking-[0.12em] text-slate-500">
                                <tr><th class="px-4 py-3 font-medium">Program</th><th class="px-4 py-3 font-medium">Category</th><th class="px-4 py-3 font-medium">Date &amp; time</th><th class="px-4 py-3 font-medium">Location</th><th class="px-4 py-3 font-medium">Manage</th></tr>
                            </thead>
                            <?php if (empty($calendarProgramSchedules)): ?>
                                <tbody><tr><td colspan="5" class="h-36 text-center">
                                    <span class="mx-auto flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-slate-50 text-slate-500"><svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"></rect><path d="M16 3v4M8 3v4M3 10h18" stroke-linecap="round"></path></svg></span>
                                    <p class="mt-2 text-[10px] font-medium text-slate-800">No scheduled programs</p><p class="mt-1 text-[9px] text-slate-500">Upcoming program dates will appear here.</p>
                                </td></tr></tbody>
                            <?php else: ?>
                                <tbody class="divide-y divide-slate-100 text-xs text-slate-700">
                                    <?php foreach ($calendarProgramSchedules as $programSchedule): ?>
                                        <tr>
                                            <td class="px-4 py-3 font-medium"><?= dashboardEscape($programSchedule['title']) ?></td>
                                            <td class="px-4 py-3"><?= dashboardEscape($programSchedule['category']) ?></td>
                                            <td class="whitespace-nowrap px-4 py-3"><?= dashboardEscape(date('M d, Y', strtotime($programSchedule['eventDate'])) . ' · ' . date('h:i A', strtotime($programSchedule['startTime'])) . '–' . date('h:i A', strtotime($programSchedule['endTime']))) ?></td>
                                            <td class="px-4 py-3"><?= dashboardEscape($programSchedule['location'] ?: 'Not specified') ?></td>
                                            <td class="px-4 py-3">
                                                <details class="relative">
                                                    <summary class="cursor-pointer rounded-lg border border-emerald-200 px-3 py-1.5 text-center text-xs font-semibold text-emerald-800 hover:bg-emerald-50">Edit</summary>
                                                    <div class="absolute right-0 z-20 mt-2 w-72 rounded-xl border border-slate-200 bg-white p-3 shadow-xl">
                                                        <form method="post" action="admin_dashboard.php?page=schedule" class="space-y-2">
                                                            <input type="hidden" name="csrf_token" value="<?= dashboardEscape($_SESSION['dashboard_csrf']) ?>">
                                                            <input type="hidden" name="update_program_schedule" value="1">
                                                            <input type="hidden" name="schedule_id" value="<?= (int) $programSchedule['eventId'] ?>">
                                                            <label class="block text-[10px] font-medium text-slate-600">Program
                                                                <select name="program_id" required class="mt-1 w-full rounded-md border border-slate-200 px-2 py-1.5 text-xs">
                                                                    <?php foreach ($availablePrograms as $availableProgram): ?><option value="<?= (int) $availableProgram['programId'] ?>" <?= (int) $availableProgram['programId'] === (int) $programSchedule['programId'] ? 'selected' : '' ?>><?= dashboardEscape($availableProgram['title']) ?></option><?php endforeach; ?>
                                                                </select>
                                                            </label>
                                                            <label class="block text-[10px] font-medium text-slate-600">Date<input type="date" name="event_date" min="<?= dashboardEscape(date('Y-m-d')) ?>" value="<?= dashboardEscape($programSchedule['eventDate']) ?>" required data-holiday-picker class="mt-1 w-full rounded-md border border-slate-200 px-2 py-1.5 text-xs"></label>
                                                            <div class="grid grid-cols-2 gap-2">
                                                                <label class="text-[10px] font-medium text-slate-600">Start<input type="time" name="start_time" value="<?= dashboardEscape(substr($programSchedule['startTime'], 0, 5)) ?>" required class="mt-1 w-full rounded-md border border-slate-200 px-2 py-1.5 text-xs"></label>
                                                                <label class="text-[10px] font-medium text-slate-600">End<input type="time" name="end_time" value="<?= dashboardEscape(substr($programSchedule['endTime'], 0, 5)) ?>" required class="mt-1 w-full rounded-md border border-slate-200 px-2 py-1.5 text-xs"></label>
                                                            </div>
                                                            <label class="block text-[10px] font-medium text-slate-600">Category
                                                                <select name="category" required class="mt-1 w-full rounded-md border border-slate-200 px-2 py-1.5 text-xs">
                                                                    <?php foreach ($programCategories as $category): ?><option value="<?= dashboardEscape($category) ?>" <?= $category === $programSchedule['category'] ? 'selected' : '' ?>><?= dashboardEscape($category) ?></option><?php endforeach; ?>
                                                                </select>
                                                            </label>
                                                            <label class="block text-[10px] font-medium text-slate-600">Location<input type="text" name="location" maxlength="180" value="<?= dashboardEscape($programSchedule['location'] ?? '') ?>" class="mt-1 w-full rounded-md border border-slate-200 px-2 py-1.5 text-xs"></label>
                                                            <button type="submit" class="w-full rounded-md bg-emerald-800 px-3 py-2 text-xs font-semibold text-white">Save changes</button>
                                                        </form>
                                                        <form method="post" action="admin_dashboard.php?page=schedule" class="mt-2" onsubmit="return confirm('Delete this scheduled program date?');">
                                                            <input type="hidden" name="csrf_token" value="<?= dashboardEscape($_SESSION['dashboard_csrf']) ?>">
                                                            <input type="hidden" name="delete_program_schedule" value="1">
                                                            <input type="hidden" name="schedule_id" value="<?= (int) $programSchedule['eventId'] ?>">
                                                            <button type="submit" class="w-full rounded-md border border-rose-200 px-3 py-2 text-xs font-semibold text-rose-700">Delete date</button>
                                                        </form>
                                                    </div>
                                                </details>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            <?php endif; ?>
                        </table>
                    </div>
                </section>
            <?php endif; ?>

            <?php if ($dashboardPage === 'appointments'): ?>
                <section class="mb-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                    <div class="mb-5">
                        <h2 class="text-xl font-bold">Schedule patient appointment</h2>
                        <p class="mt-1 text-sm text-slate-500">Appointments are added as Pending until staff confirms them.</p>
                    </div>
                    <?php if ($appointmentSuccess !== ''): ?>
                        <p class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status"><?= dashboardEscape($appointmentSuccess) ?></p>
                    <?php endif; ?>
                    <?php if ($appointmentError !== ''): ?>
                        <p class="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800" role="alert"><?= dashboardEscape($appointmentError) ?></p>
                    <?php endif; ?>
                    <?php if (empty($patients)): ?>
                        <p class="rounded-xl bg-slate-50 px-4 py-5 text-sm text-slate-600">There are no patient accounts to schedule yet.</p>
                    <?php else: ?>
                        <form method="post" action="admin_dashboard.php?page=appointments" class="grid grid-cols-1 gap-4 sm:grid-cols-[1fr_1fr_auto] sm:items-start">
                            <input type="hidden" name="csrf_token" value="<?= dashboardEscape($_SESSION['dashboard_csrf']) ?>">
                            <input type="hidden" name="create_appointment" value="1">
                            <label class="text-sm font-medium text-slate-700">Patient
                                <span data-patient-autocomplete data-patient-autocomplete-source="appointment-patient-source" class="relative mt-1 block">
                                    <input type="search" data-patient-autocomplete-input required autocomplete="off" aria-autocomplete="list" aria-controls="appointment-patient-results" aria-expanded="false" placeholder="Type a name, patient ID, or contact" class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5">
                                    <input type="hidden" name="patient_id" data-patient-autocomplete-value>
                                    <span id="appointment-patient-results" data-patient-autocomplete-results role="listbox" hidden class="absolute left-0 right-0 top-full z-30 mt-1 max-h-56 overflow-y-auto rounded-lg border border-slate-200 bg-white p-1 shadow-lg"></span>
                                </span>
                            </label>
                            <select id="appointment-patient-source" data-patient-autocomplete-options hidden tabindex="-1" aria-hidden="true">
                                <option value="">Select patient</option>
                                <?php foreach ($patients as $patient): ?>
                                    <option value="<?= dashboardEscape($patient['patientId']) ?>"><?= dashboardEscape($patient['fullName']) ?><?= $patient['contactNo'] ? ' · ' . dashboardEscape($patient['contactNo']) : '' ?></option>
                                <?php endforeach; ?>
                            </select>
                            <label class="text-sm font-medium text-slate-700">Appointment date and time
                                <input type="datetime-local" name="appointment_datetime" min="<?= dashboardEscape(date('Y-m-d\TH:i')) ?>" required data-appointment-date class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5">
                                    <span class="mt-1 block text-xs font-normal text-slate-500">Each appointment time can be booked once. Sundays, Philippine holidays, and managed special closures are unavailable.</span>
                            </label>
                            <button type="submit" class="rounded-lg bg-emerald-800 px-5 py-2.5 text-sm font-semibold text-white hover:bg-emerald-900 sm:self-end">Schedule</button>
                        </form>
                    <?php endif; ?>
                </section>

                <?php require __DIR__ . '/appointments_management_view.php'; ?>
            <?php endif; ?>

            <footer class="mt-8 pb-4 text-center text-sm text-slate-500">
                © <?= date('Y') ?> Culianan Wellness Center. Community wellness services for everyone.
            </footer>
        </main>
    </div>
<?php
    $holidayPickerMap = [];
    $currentCalendarYear = (int) date('Y');
    for ($holidayYear = $currentCalendarYear; $holidayYear <= $currentCalendarYear + 10; $holidayYear++) {
        $holidayPickerMap += philippineHolidays($holidayYear);
    }
    $appointmentClosureMap = [];
    if (in_array($dashboardPage, ['appointments', 'schedule'], true)) {
        $appointmentClosureMap = calendarClosureMap(
            $db,
            sprintf('%04d-01-01', $currentCalendarYear),
            sprintf('%04d-12-31', $currentCalendarYear + 10)
        );
    }
?>
<script>
(() => {
    const holidays = <?= json_encode($holidayPickerMap, JSON_UNESCAPED_SLASHES) ?>;
    const closures = <?= json_encode($appointmentClosureMap, JSON_UNESCAPED_SLASHES) ?>;
    document.querySelectorAll('[data-holiday-picker]').forEach((input) => {
        const validateHoliday = () => {
            const name = input.value ? holidays[input.value] : null;
            input.setCustomValidity(name ? `${name} is a holiday and cannot be selected.` : '');
            input.setAttribute('aria-invalid', name ? 'true' : 'false');
            input.classList.toggle('border-red-500', Boolean(name));
            input.classList.toggle('text-red-700', Boolean(name));
            input.title = name ? `${name} — Holiday` : '';
        };
        input.addEventListener('change', validateHoliday);
        input.addEventListener('input', validateHoliday);
        validateHoliday();
    });

    document.querySelectorAll('[data-appointment-date]').forEach((input) => {
        const validateAppointmentDate = () => {
            const date = input.value.slice(0, 10);
            const existingValue = input.dataset.originalValue || '';
            const unchangedExistingAppointment = existingValue !== '' && input.value === existingValue;
            let reason = closures[date] || holidays[date] || '';
            if (!reason && date) {
                const weekday = new Date(`${date}T12:00:00`).getDay();
                if (weekday === 0) {
                    reason = 'Sunday';
                }
            }
            const message = reason && !unchangedExistingAppointment
                ? `Appointments cannot be scheduled on ${reason}. Choose another date.`
                : '';
            input.setCustomValidity(message);
            input.setAttribute('aria-invalid', message ? 'true' : 'false');
            input.classList.toggle('border-red-500', Boolean(message));
            input.title = message;
        };
        input.addEventListener('input', validateAppointmentDate);
        input.addEventListener('change', validateAppointmentDate);
        validateAppointmentDate();
    });

    const appointmentCards = document.querySelector('[data-appointment-cards]');
    const appointmentTable = document.querySelector('[data-appointment-table]');
    const appointmentViewButtons = document.querySelectorAll('[data-appointment-view]');
    appointmentViewButtons.forEach((button) => {
        button.addEventListener('click', () => {
            const showTable = button.dataset.appointmentView === 'table';
            if (appointmentCards) appointmentCards.hidden = showTable;
            if (appointmentTable) appointmentTable.hidden = !showTable;
            appointmentViewButtons.forEach((viewButton) => {
                const isSelected = viewButton === button;
                viewButton.setAttribute('aria-pressed', isSelected ? 'true' : 'false');
                viewButton.classList.toggle('bg-emerald-800', isSelected);
                viewButton.classList.toggle('text-white', isSelected);
                viewButton.classList.toggle('text-slate-600', !isSelected);
            });
        });
    });
})();
</script>
</body>
</html>
