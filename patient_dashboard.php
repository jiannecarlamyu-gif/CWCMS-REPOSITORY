<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/philippine_holidays.php';
require_once __DIR__ . '/calendar_closures.php';
require_once __DIR__ . '/wellness_program_colors.php';
require_once __DIR__ . '/patient_profile.php';
require_once __DIR__ . '/dashboard_media.php';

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

// Patient accounts only
if (
    !isset($_SESSION['accountId']) ||
    !isset($_SESSION['role']) ||
    $_SESSION['role'] !== 'patient'
) {
    header('Location: login.php');
    exit;
}

$accountId = (int) $_SESSION['accountId'];
$pages = [
    'dashboard' => [
        'title' => 'Dashboard',
        'description' => 'Your wellness information at a glance.',
    ],
    'schedule' => [
        'title' => 'Health Programs Calendar',
        'description' => 'See wellness programs by date and check your upcoming appointments.',
    ],
    'programs' => [
        'title' => 'Wellness Programs',
        'description' => 'Explore the wellness programs available at the center.',
    ],
    'assessment' => [
        'title' => 'ITR Assessment',
        'description' => 'Review information about your pre-medical assessment.',
    ],
    'records' => [
        'title' => 'My Health Records',
        'description' => 'View information about your personal health records.',
    ],
    'notifications' => [
        'title' => 'Notifications',
        'description' => 'Updates about appointments, schedule changes, and announcements.',
    ],
    'profile' => [
        'title' => 'My Profile',
        'description' => 'Your account information.',
    ],
];
$page = (string) ($_GET['page'] ?? 'dashboard');
if (!isset($pages[$page])) {
    http_response_code(404);
    exit('Page not found.');
}
if ($page === 'schedule') {
    ensureCalendarClosureStorage($db);
}

$today = new DateTimeImmutable('today');
$requestedMonth = is_string($_GET['month'] ?? null) ? $_GET['month'] : '';
$monthFormatIsValid = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $requestedMonth) === 1;
$parsedMonth = $monthFormatIsValid
    ? DateTimeImmutable::createFromFormat('!Y-m-d', $requestedMonth . '-01')
    : false;
$monthErrors = DateTimeImmutable::getLastErrors();
$validMonth = $monthFormatIsValid &&
    $parsedMonth &&
    ($monthErrors === false || ($monthErrors['warning_count'] === 0 && $monthErrors['error_count'] === 0)) &&
    $parsedMonth->format('Y-m') === $requestedMonth;
$calendarMonth = $validMonth ? $parsedMonth : $today->modify('first day of this month');
$calendarMonth = $calendarMonth->modify('first day of this month');

$requestedDate = is_string($_GET['date'] ?? null) ? $_GET['date'] : '';
$dateFormatIsValid = preg_match('/^\d{4}-\d{2}-\d{2}$/', $requestedDate) === 1;
$parsedDate = $dateFormatIsValid
    ? DateTimeImmutable::createFromFormat('!Y-m-d', $requestedDate)
    : false;
$dateErrors = DateTimeImmutable::getLastErrors();
$requestedDateUnavailableReason = $page === 'schedule' && $dateFormatIsValid
    ? calendarAppointmentDateRestriction($db, $requestedDate)
    : null;
$validDate = $parsedDate &&
    ($dateErrors === false || ($dateErrors['warning_count'] === 0 && $dateErrors['error_count'] === 0)) &&
    $parsedDate->format('Y-m-d') === $requestedDate &&
    $parsedDate->format('Y-m') === $calendarMonth->format('Y-m') &&
    $requestedDateUnavailableReason === null;
$selectedDate = $validDate
    ? $parsedDate
    : ($calendarMonth->format('Y-m') === $today->format('Y-m')
        ? $today
        : $calendarMonth);
$calendarGridStart = $calendarMonth->modify('-' . (int) $calendarMonth->format('w') . ' days');
$calendarDayCount = (int) $calendarMonth->format('t');
$calendarCellCount = (int) (ceil(((int) $calendarMonth->format('w') + $calendarDayCount) / 7) * 7);
$calendarGridEnd = $calendarGridStart->modify('+' . ($calendarCellCount - 1) . ' days');
$calendarClosuresByDate = $page === 'schedule'
    ? calendarClosureMap($db, $calendarGridStart->format('Y-m-d'), $calendarGridEnd->format('Y-m-d'))
    : [];

try {
    // Get the logged-in patient's account and patient ID
    $stmt = $db->prepare(
        'SELECT
            ua.accountId,
            ua.fullName,
            ua.email,
            p.patientId,
            p.birthDate,
            p.contactNo,
            p.address,
            p.spouseGuardian,
            p.familySerialNo,
            p.philHealthNo,
            p.occupationEducation,
            p.verificationStatus
         FROM UserAccount ua
         INNER JOIN Patient p ON p.accountId = ua.accountId
         WHERE ua.accountId = ?
         LIMIT 1'
    );

    $stmt->execute([$accountId]);
    $patient = $stmt->fetch();

    if (!$patient) {
        session_unset();
        session_destroy();

        header('Location: login.php');
        exit;
    }

    $patientId = $patient['patientId'];
    $patientDocuments = [];
    if ($page === 'profile') {
        $patientDocumentsStatement = $db->prepare(
            'SELECT documentId, documentType, documentLabel, storedPath, uploadedAt
             FROM PatientDocument
             WHERE patientId = ?
             ORDER BY uploadedAt DESC, documentId DESC'
        );
        $patientDocumentsStatement->execute([$patientId]);
        $patientDocuments = $patientDocumentsStatement->fetchAll();
    }

    $assessmentSubmissionsStmt = $db->prepare(
        'SELECT
            submissionId,
            submittedAt,
            chiefComplaints,
            status
         FROM PatientAssessmentSubmission
         WHERE patientId = ?
         ORDER BY submittedAt DESC, submissionId DESC'
    );
    $assessmentSubmissionsStmt->execute([$patientId]);
    $assessmentSubmissions = $assessmentSubmissionsStmt->fetchAll();
    $isFirstAssessment = empty($assessmentSubmissions);

    $stmt = $db->prepare(
        'SELECT
            ha.assessmentDate,
            ha.assessmentType,
            ha.notes,
            ha.bloodPressureSystolic,
            ha.bloodPressureDiastolic,
            ha.temperatureCelsius,
            ha.heartRate,
            ha.heightCm,
            ha.weightKg,
            ua.fullName AS staffName
         FROM HealthAssessment ha
         LEFT JOIN Staff s ON s.staffId = ha.staffId
         LEFT JOIN UserAccount ua ON ua.accountId = s.accountId
         WHERE ha.patientId = ?
         ORDER BY ha.assessmentDate DESC, ha.assessmentId DESC'
    );
    $stmt->execute([$patientId]);
    $healthRecords = $stmt->fetchAll();

    if (empty($_SESSION['dashboard_csrf'])) {
        $_SESSION['dashboard_csrf'] = bin2hex(random_bytes(32));
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_patient_document'])) {
        $submittedToken = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';
        if (!hash_equals($_SESSION['dashboard_csrf'], $submittedToken)) {
            http_response_code(403);
            exit('Invalid form token. Please reload the page and try again.');
        }

        $documentIdInput = is_string($_POST['document_id'] ?? null) ? trim($_POST['document_id']) : '';
        $documentId = $documentIdInput === ''
            ? null
            : filter_var($documentIdInput, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $documentType = is_string($_POST['document_type'] ?? null) ? trim($_POST['document_type']) : '';
        $documentLabel = is_string($_POST['document_label'] ?? null) ? trim($_POST['document_label']) : '';
        $allowedDocumentTypes = ['senior_id', 'other_id', 'supporting_requirement'];
        $documentError = '';

        if ($documentId === false) {
            $documentError = 'Choose a valid document to update.';
        } elseif (!in_array($documentType, $allowedDocumentTypes, true)) {
            $documentError = 'Choose a valid document type.';
        } elseif (mb_strlen($documentLabel) > 100) {
            $documentError = 'Document name must be 100 characters or fewer.';
        } elseif ($documentType === 'supporting_requirement' && $documentLabel === '') {
            $documentError = 'Enter the name of the supporting requirement.';
        }

        if ($documentError !== '') {
            $_SESSION['document_error'] = $documentError;
            $_SESSION['document_form_values'] = [
                'document_type' => $documentType,
                'document_label' => $documentLabel,
            ];
            header('Location: patient_dashboard.php?page=profile');
            exit;
        }

        $newStoredPath = null;
        $existingStoredPath = null;
        try {
            $db->beginTransaction();
            if ($documentId !== null) {
                $existingDocumentStatement = $db->prepare(
                    'SELECT storedPath
                     FROM PatientDocument
                     WHERE documentId = ? AND patientId = ?
                     LIMIT 1
                     FOR UPDATE'
                );
                $existingDocumentStatement->execute([(int) $documentId, $patientId]);
                $existingStoredPath = $existingDocumentStatement->fetchColumn();
                if (!is_string($existingStoredPath) || $existingStoredPath === '') {
                    throw new RuntimeException('Document not found.');
                }
            }

            $newStoredPath = storeDashboardImageUpload(
                is_array($_FILES['patient_document'] ?? null) ? $_FILES['patient_document'] : null,
                'patient-document'
            );
            if ($documentId === null && $newStoredPath === null) {
                throw new InvalidArgumentException('Choose an image file to upload.');
            }

            $storedPath = $newStoredPath ?? $existingStoredPath;
            if ($documentId === null) {
                $insertDocumentStatement = $db->prepare(
                    'INSERT INTO PatientDocument (patientId, documentType, documentLabel, storedPath)
                     VALUES (?, ?, ?, ?)'
                );
                $insertDocumentStatement->execute([
                    $patientId,
                    $documentType,
                    $documentLabel !== '' ? $documentLabel : null,
                    $storedPath,
                ]);
            } else {
                $updateDocumentStatement = $db->prepare(
                    'UPDATE PatientDocument
                     SET documentType = ?, documentLabel = ?, storedPath = ?, uploadedAt = CURRENT_TIMESTAMP
                     WHERE documentId = ? AND patientId = ?'
                );
                $updateDocumentStatement->execute([
                    $documentType,
                    $documentLabel !== '' ? $documentLabel : null,
                    $storedPath,
                    (int) $documentId,
                    $patientId,
                ]);
            }
            $db->commit();

            $_SESSION['document_success'] = true;
            unset($_SESSION['document_form_values']);
            if (
                $newStoredPath !== null &&
                $existingStoredPath !== null &&
                !deleteDashboardImage($existingStoredPath, 'patient-document')
            ) {
                error_log('Unable to remove a replaced patient document image.');
                $_SESSION['document_warning'] = 'The document was updated, but its previous image could not be removed.';
            }
        } catch (InvalidArgumentException $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            if ($newStoredPath !== null && !deleteDashboardImage($newStoredPath, 'patient-document')) {
                error_log('Unable to remove an unsaved patient document image.');
            }
            $_SESSION['document_error'] = $error->getMessage();
            $_SESSION['document_form_values'] = [
                'document_type' => $documentType,
                'document_label' => $documentLabel,
            ];
        } catch (Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            if ($newStoredPath !== null && !deleteDashboardImage($newStoredPath, 'patient-document')) {
                error_log('Unable to remove an unsaved patient document image.');
            }
            error_log('Patient document upload failed: ' . $error->getMessage());
            $_SESSION['document_error'] = $error instanceof RuntimeException &&
                $error->getMessage() === 'Document not found.'
                    ? $error->getMessage()
                    : 'Unable to save the document right now. Please try again.';
        }

        header('Location: patient_dashboard.php?page=profile');
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_patient_document'])) {
        $submittedToken = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';
        if (!hash_equals($_SESSION['dashboard_csrf'], $submittedToken)) {
            http_response_code(403);
            exit('Invalid form token. Please reload the page and try again.');
        }

        $documentId = filter_var(
            $_POST['document_id'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        if ($documentId === false) {
            $_SESSION['document_error'] = 'Choose a valid document to delete.';
            header('Location: patient_dashboard.php?page=profile');
            exit;
        }

        try {
            $db->beginTransaction();
            $documentStatement = $db->prepare(
                'SELECT storedPath
                 FROM PatientDocument
                 WHERE documentId = ? AND patientId = ?
                 LIMIT 1
                 FOR UPDATE'
            );
            $documentStatement->execute([(int) $documentId, $patientId]);
            $storedPath = $documentStatement->fetchColumn();
            if (!is_string($storedPath) || $storedPath === '') {
                throw new RuntimeException('Document not found.');
            }

            $deleteDocumentStatement = $db->prepare(
                'DELETE FROM PatientDocument WHERE documentId = ? AND patientId = ?'
            );
            $deleteDocumentStatement->execute([(int) $documentId, $patientId]);
            if ($deleteDocumentStatement->rowCount() !== 1) {
                throw new RuntimeException('Document could not be deleted.');
            }
            $db->commit();

            if (!deleteDashboardImage($storedPath, 'patient-document')) {
                error_log('Unable to remove a deleted patient document image.');
                $_SESSION['document_warning'] = 'The document record was removed, but its image could not be deleted from storage.';
            } else {
                $_SESSION['document_success'] = true;
            }
        } catch (Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('Patient document deletion failed: ' . $error->getMessage());
            $_SESSION['document_error'] = $error instanceof RuntimeException &&
                in_array($error->getMessage(), ['Document not found.', 'Document could not be deleted.'], true)
                    ? $error->getMessage()
                    : 'Unable to delete the document right now. Please try again.';
        }

        header('Location: patient_dashboard.php?page=profile');
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_my_profile'])) {
        $submittedToken = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';
        if (!hash_equals($_SESSION['dashboard_csrf'], $submittedToken)) {
            http_response_code(403);
            exit('Invalid form token. Please reload the page and try again.');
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
        $birthDate = DateTimeImmutable::createFromFormat('!Y-m-d', $profileValues['birth_date']);
        $birthDateErrors = DateTimeImmutable::getLastErrors();
        $validBirthDate = $birthDate &&
            ($birthDateErrors === false || ($birthDateErrors['warning_count'] === 0 && $birthDateErrors['error_count'] === 0)) &&
            $birthDate->format('Y-m-d') === $profileValues['birth_date'] &&
            $birthDate <= new DateTimeImmutable('today');

        $profileError = '';
        if ($profileValues['first_name'] === '' || mb_strlen($profileValues['first_name']) > 40) {
            $profileError = 'Enter a first name up to 40 characters long.';
        } elseif ($profileValues['middle_initial'] !== '' &&
            (mb_strlen($profileValues['middle_initial']) !== 1 || !preg_match('/\pL/u', $profileValues['middle_initial']))) {
            $profileError = 'Middle initial must be a single letter.';
        } elseif ($profileValues['last_name'] === '' || mb_strlen($profileValues['last_name']) > 40) {
            $profileError = 'Enter a surname up to 40 characters long.';
        } elseif (mb_strlen($fullName) > 100) {
            $profileError = 'Full name must be 100 characters or fewer.';
        } elseif (!$validBirthDate) {
            $profileError = 'Enter a valid date of birth that is not in the future.';
        } elseif (mb_strlen($profileValues['contact_no']) > 20) {
            $profileError = 'Contact number must be 20 characters or fewer.';
        } elseif (
            mb_strlen($profileValues['address']) > 255 ||
            mb_strlen($profileValues['spouse_guardian']) > 150 ||
            mb_strlen($profileValues['family_serial_no']) > 100 ||
            mb_strlen($profileValues['philhealth_no']) > 100 ||
            mb_strlen($profileValues['occupation_education']) > 150
        ) {
            $profileError = 'One or more profile fields exceed their allowed length.';
        }

        if ($profileError !== '') {
            $_SESSION['profile_error'] = $profileError;
            $_SESSION['profile_form_values'] = $profileValues;
            header('Location: patient_dashboard.php?page=profile');
            exit;
        }

        try {
            $db->beginTransaction();
            $updatePatientAccount = $db->prepare(
                'UPDATE UserAccount SET fullName = ? WHERE accountId = ?'
            );
            $updatePatientAccount->execute([$fullName, $accountId]);
            $updatePatientProfile = $db->prepare(
                'UPDATE Patient
                 SET birthDate = ?, contactNo = ?, address = ?, spouseGuardian = ?,
                     familySerialNo = ?, philHealthNo = ?, occupationEducation = ?
                 WHERE patientId = ? AND accountId = ?'
            );
            $updatePatientProfile->execute([
                $profileValues['birth_date'],
                $profileValues['contact_no'] !== '' ? $profileValues['contact_no'] : null,
                $profileValues['address'] !== '' ? $profileValues['address'] : null,
                $profileValues['spouse_guardian'] !== '' ? $profileValues['spouse_guardian'] : null,
                $profileValues['family_serial_no'] !== '' ? $profileValues['family_serial_no'] : null,
                $profileValues['philhealth_no'] !== '' ? $profileValues['philhealth_no'] : null,
                $profileValues['occupation_education'] !== '' ? $profileValues['occupation_education'] : null,
                $patientId,
                $accountId,
            ]);
            $db->commit();
            $_SESSION['profile_success'] = true;
            unset($_SESSION['assessment_form_values']);
        } catch (Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('Patient profile update failed: ' . $error->getMessage());
            $_SESSION['profile_error'] = 'Unable to update your profile right now. Please try again.';
            $_SESSION['profile_form_values'] = $profileValues;
        }

        header('Location: patient_dashboard.php?page=profile');
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_notifications_read'])) {
        $submittedToken = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';
        if (!hash_equals($_SESSION['dashboard_csrf'], $submittedToken)) {
            http_response_code(403);
            exit('Invalid form token. Please reload the page and try again.');
        }

        $markNotificationsRead = $db->prepare(
            'UPDATE Notification SET isRead = 1 WHERE accountId = ? AND isRead = 0'
        );
        $markNotificationsRead->execute([$accountId]);
        $_SESSION['notifications_read_success'] = true;
        if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
            header('Content-Type: application/json');
            echo json_encode(['success' => true]);
            exit;
        }
        header('Location: ' . ($_SERVER['REQUEST_URI'] ?? 'patient_dashboard.php?page=notifications'));
        exit;
    }

    $notificationsReadSuccess = !empty($_SESSION['notifications_read_success']);
    unset($_SESSION['notifications_read_success']);

    $assessmentSuccess = !empty($_SESSION['assessment_success']);
    unset($_SESSION['assessment_success']);
    $assessmentError = (string) ($_SESSION['assessment_error'] ?? '');
    unset($_SESSION['assessment_error']);
    $assessmentFormValues = $_SESSION['assessment_form_values'] ?? [];
    unset($_SESSION['assessment_form_values']);
    $profileSuccess = !empty($_SESSION['profile_success']);
    unset($_SESSION['profile_success']);
    $profileError = (string) ($_SESSION['profile_error'] ?? '');
    unset($_SESSION['profile_error']);
    $profileFormValues = $_SESSION['profile_form_values'] ?? [];
    unset($_SESSION['profile_form_values']);
    $documentSuccess = !empty($_SESSION['document_success']);
    unset($_SESSION['document_success']);
    $documentError = (string) ($_SESSION['document_error'] ?? '');
    unset($_SESSION['document_error']);
    $documentWarning = (string) ($_SESSION['document_warning'] ?? '');
    unset($_SESSION['document_warning']);
    $documentFormValues = $_SESSION['document_form_values'] ?? [];
    unset($_SESSION['document_form_values']);

    $accountNameParts = patientProfileNameParts((string) ($patient['fullName'] ?? ''));
    $assessmentFields = [
        'first_name' => $accountNameParts['first_name'],
        'middle_initial' => $accountNameParts['middle_initial'],
        'last_name' => $accountNameParts['last_name'],
        'address' => (string) ($patient['address'] ?? ''),
        'birth_date' => (string) ($patient['birthDate'] ?? ''),
        'spouse_guardian' => (string) ($patient['spouseGuardian'] ?? ''),
        'family_serial_no' => (string) ($patient['familySerialNo'] ?? ''),
        'philhealth_no' => (string) ($patient['philHealthNo'] ?? ''),
        'occupation_education' => (string) ($patient['occupationEducation'] ?? ''),
        'contact_no' => (string) ($patient['contactNo'] ?? ''),
    ];
    $chiefComplaintOptions = [
        'Fever',
        'Headache',
        'Cough',
        'Colds / nasal congestion',
        'Sore throat',
        'Body pain',
        'Abdominal pain',
        'Diarrhea',
        'Vomiting',
        'Dizziness',
        'Skin concern',
        'General check-up',
    ];
    $assessmentFormValues = array_merge(
        $assessmentFields,
        ['chief_complaint_choices' => [], 'chief_complaints_other' => '', 'chief_complaints' => ''],
        $assessmentFormValues
    );
    $assessmentFormValues['chief_complaint_choices'] = array_values(array_filter(
        is_array($assessmentFormValues['chief_complaint_choices'])
            ? $assessmentFormValues['chief_complaint_choices']
            : [],
        static fn ($choice): bool => is_string($choice) && in_array($choice, $chiefComplaintOptions, true)
    ));
    $assessmentFormValues['chief_complaints_other'] = is_string($assessmentFormValues['chief_complaints_other'])
        ? $assessmentFormValues['chief_complaints_other']
        : '';
    $assessmentFormValues['chief_complaints'] = implode(
        '; ',
        array_merge(
            $assessmentFormValues['chief_complaint_choices'],
            $assessmentFormValues['chief_complaints_other'] !== ''
                ? ['Other: ' . $assessmentFormValues['chief_complaints_other']]
                : []
        )
    );

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_assessment'])) {
        $submittedToken = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';
        if (!hash_equals($_SESSION['dashboard_csrf'], $submittedToken)) {
            http_response_code(403);
            exit('Invalid form token. Please reload the page and try again.');
        }
        if ($patient['verificationStatus'] !== 'Verified') {
            $_SESSION['assessment_error'] = 'Your registration is awaiting staff verification. You will be able to submit this assessment after it is verified.';
            header('Location: patient_dashboard.php?page=assessment');
            exit;
        }

        if ($isFirstAssessment) {
            foreach ($assessmentFields as $field => $defaultValue) {
                $submittedValue = $_POST[$field] ?? $defaultValue;
                $assessmentFormValues[$field] = is_string($submittedValue)
                    ? trim($submittedValue)
                    : $defaultValue;
            }
        } else {
            foreach ($assessmentFields as $field => $defaultValue) {
                $assessmentFormValues[$field] = $defaultValue;
            }
        }

        $validationErrors = [];
        $submittedComplaintChoices = $_POST['chief_complaint_choices'] ?? [];
        if (!is_array($submittedComplaintChoices)) {
            $submittedComplaintChoices = [];
        }
        $assessmentFormValues['chief_complaint_choices'] = array_values(array_unique(array_filter(
            $submittedComplaintChoices,
            static fn ($choice): bool => is_string($choice) && in_array($choice, $chiefComplaintOptions, true)
        )));
        $assessmentFormValues['chief_complaints_other'] = is_string($_POST['chief_complaints_other'] ?? null)
            ? trim($_POST['chief_complaints_other'])
            : '';
        $assessmentFormValues['chief_complaints'] = implode(
            '; ',
            array_merge(
                $assessmentFormValues['chief_complaint_choices'],
                $assessmentFormValues['chief_complaints_other'] !== ''
                    ? ['Other: ' . $assessmentFormValues['chief_complaints_other']]
                    : []
            )
        );
        $assessmentFormValues['patient_name'] = $isFirstAssessment
            ? patientProfileFullName(
                $assessmentFormValues['first_name'],
                $assessmentFormValues['middle_initial'],
                $assessmentFormValues['last_name']
            )
            : (string) $patient['fullName'];

        if ($isFirstAssessment && (
            $assessmentFormValues['first_name'] === '' ||
            mb_strlen($assessmentFormValues['first_name']) > 40
        )) {
            $validationErrors[] = 'Enter your first name before submitting.';
        }
        if ($isFirstAssessment && (
            $assessmentFormValues['last_name'] === '' ||
            mb_strlen($assessmentFormValues['last_name']) > 40
        )) {
            $validationErrors[] = 'Enter your surname before submitting.';
        }
        if (
            $assessmentFormValues['chief_complaint_choices'] === [] &&
            $assessmentFormValues['chief_complaints_other'] === ''
        ) {
            $validationErrors[] = 'Choose at least one chief complaint or describe it in Other.';
        }
        if ($isFirstAssessment && $assessmentFormValues['middle_initial'] !== '' &&
            (mb_strlen($assessmentFormValues['middle_initial']) !== 1 || !preg_match('/\pL/u', $assessmentFormValues['middle_initial']))) {
            $validationErrors[] = 'Middle initial must be a single letter.';
        }
        if (mb_strlen($assessmentFormValues['patient_name']) > 100) {
            $validationErrors[] = 'Name must be 100 characters or fewer.';
        }
        if ($isFirstAssessment && strlen($assessmentFormValues['address']) > 255) {
            $validationErrors[] = 'Address must be 255 characters or fewer.';
        }
        if ($isFirstAssessment && strlen($assessmentFormValues['spouse_guardian']) > 150) {
            $validationErrors[] = 'Spouse / guardian must be 150 characters or fewer.';
        }
        if ($isFirstAssessment && strlen($assessmentFormValues['family_serial_no']) > 100) {
            $validationErrors[] = 'Family serial number must be 100 characters or fewer.';
        }
        if ($isFirstAssessment && strlen($assessmentFormValues['philhealth_no']) > 100) {
            $validationErrors[] = 'PhilHealth number must be 100 characters or fewer.';
        }
        if ($isFirstAssessment && strlen($assessmentFormValues['occupation_education']) > 150) {
            $validationErrors[] = 'Occupation / education must be 150 characters or fewer.';
        }
        if (strlen($assessmentFormValues['contact_no']) > 20) {
            $validationErrors[] = 'Contact number must be 20 characters or fewer.';
        }
        if (strlen($assessmentFormValues['chief_complaints_other']) > 10000) {
            $validationErrors[] = 'Other chief complaint must be 10,000 characters or fewer.';
        }
        if (strlen($assessmentFormValues['chief_complaints']) > 10000) {
            $validationErrors[] = 'Chief complaints must be 10,000 characters or fewer.';
        }

        $birthDate = null;
        if ($assessmentFormValues['birth_date'] !== '') {
            $parsedBirthDate = DateTimeImmutable::createFromFormat('!Y-m-d', $assessmentFormValues['birth_date']);
            $dateErrors = DateTimeImmutable::getLastErrors();
            if (
                !$parsedBirthDate ||
                ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0)) ||
                $parsedBirthDate->format('Y-m-d') !== $assessmentFormValues['birth_date'] ||
                $parsedBirthDate > new DateTimeImmutable('today')
            ) {
                $validationErrors[] = 'Enter a valid date of birth that is not in the future.';
            } else {
                $birthDate = $parsedBirthDate->format('Y-m-d');
            }
        } elseif ($isFirstAssessment) {
            $validationErrors[] = 'Enter your date of birth.';
        } else {
            $birthDate = $patient['birthDate'];
        }

        if ($validationErrors) {
            $_SESSION['assessment_error'] = implode(' ', $validationErrors);
            $_SESSION['assessment_form_values'] = $assessmentFormValues;
            header('Location: patient_dashboard.php?page=assessment');
            exit;
        }

        $db->beginTransaction();
        try {
            if ($isFirstAssessment) {
                $updateAccountName = $db->prepare(
                    'UPDATE UserAccount SET fullName = ? WHERE accountId = ?'
                );
                $updateAccountName->execute([$assessmentFormValues['patient_name'], $accountId]);
                $updatePatientProfile = $db->prepare(
                    'UPDATE Patient
                     SET birthDate = ?, contactNo = ?, address = ?, spouseGuardian = ?,
                         familySerialNo = ?, philHealthNo = ?, occupationEducation = ?
                     WHERE patientId = ? AND accountId = ?'
                );
                $updatePatientProfile->execute([
                    $birthDate,
                    $assessmentFormValues['contact_no'] !== '' ? $assessmentFormValues['contact_no'] : null,
                    $assessmentFormValues['address'] !== '' ? $assessmentFormValues['address'] : null,
                    $assessmentFormValues['spouse_guardian'] !== '' ? $assessmentFormValues['spouse_guardian'] : null,
                    $assessmentFormValues['family_serial_no'] !== '' ? $assessmentFormValues['family_serial_no'] : null,
                    $assessmentFormValues['philhealth_no'] !== '' ? $assessmentFormValues['philhealth_no'] : null,
                    $assessmentFormValues['occupation_education'] !== '' ? $assessmentFormValues['occupation_education'] : null,
                    $patientId,
                    $accountId,
                ]);
            }
            $insertSubmission = $db->prepare(
                'INSERT INTO PatientAssessmentSubmission (
                    patientId,
                    patientName,
                    address,
                    birthDate,
                    spouseGuardian,
                    familySerialNo,
                    philHealthNo,
                    occupationEducation,
                    contactNo,
                    chiefComplaints
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $insertSubmission->execute([
                $patientId,
                $assessmentFormValues['patient_name'],
                $assessmentFormValues['address'] !== '' ? $assessmentFormValues['address'] : null,
                $birthDate,
                $assessmentFormValues['spouse_guardian'] !== '' ? $assessmentFormValues['spouse_guardian'] : null,
                $assessmentFormValues['family_serial_no'] !== '' ? $assessmentFormValues['family_serial_no'] : null,
                $assessmentFormValues['philhealth_no'] !== '' ? $assessmentFormValues['philhealth_no'] : null,
                $assessmentFormValues['occupation_education'] !== '' ? $assessmentFormValues['occupation_education'] : null,
                $assessmentFormValues['contact_no'] !== '' ? $assessmentFormValues['contact_no'] : null,
                $assessmentFormValues['chief_complaints'],
            ]);

            $notifyStaff = $db->prepare(
                'INSERT INTO Notification (accountId, message)
                 SELECT accountId, ?
                 FROM Staff'
            );
            $notifyStaff->execute([
                'A patient submitted an ITR Assessment for staff review.',
            ]);
            $db->commit();
        } catch (Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $error;
        }

        $_SESSION['assessment_success'] = true;
        header('Location: patient_dashboard.php?page=records');
        exit;
    }

    // Count the patient's appointments
    $stmt = $db->prepare(
        'SELECT COUNT(*)
         FROM Schedule
         WHERE patientId = ?'
    );
    $stmt->execute([$patientId]);
    $totalAppointments = (int) $stmt->fetchColumn();

    // Count pending appointments
    $stmt = $db->prepare(
        "SELECT COUNT(*)
         FROM Schedule
         WHERE patientId = ?
           AND status = 'Pending'"
    );
    $stmt->execute([$patientId]);
    $pendingAppointments = (int) $stmt->fetchColumn();

    $programEvents = [];
    $calendarAppointments = [];
    if ($page === 'schedule') {
        $calendarStart = $calendarGridStart->format('Y-m-d');
        $calendarEnd = $calendarGridEnd->format('Y-m-d');
        $stmt = $db->prepare(
            'SELECT
                wps.eventId,
                wps.eventDate,
                wps.startTime,
                wps.endTime,
                wps.category,
                wps.location,
                wps.programId,
                wp.title,
                wp.description,
                wp.colorHex
             FROM WellnessProgramSchedule wps
             INNER JOIN WellnessProgram wp ON wp.programId = wps.programId
             WHERE wps.eventDate BETWEEN ? AND ?
             ORDER BY wps.eventDate ASC, wps.startTime ASC, wp.title ASC'
        );
        $stmt->execute([$calendarStart, $calendarEnd]);
        $programEvents = $stmt->fetchAll();

        $programLegendStatement = $db->query(
            'SELECT programId, title, colorHex
             FROM WellnessProgram
             ORDER BY title ASC'
        );
        $programLegend = $programLegendStatement->fetchAll();

        $appointmentStatement = $db->prepare(
            "SELECT scheduleId, dateTime, status
             FROM Schedule
             WHERE patientId = ?
               AND dateTime >= NOW()
               AND status NOT IN ('Cancelled', 'Canceled', 'Completed')
             ORDER BY dateTime ASC"
        );
        $appointmentStatement->execute([$patientId]);
        $calendarAppointments = $appointmentStatement->fetchAll();
    }

    // Count the patient's completed ITR Assessments
    $stmt = $db->prepare(
        'SELECT COUNT(*)
         FROM HealthAssessment
         WHERE patientId = ?'
    );
    $stmt->execute([$patientId]);
    $totalAssessments = (int) $stmt->fetchColumn();

    // Get wellness programs
    $stmt = $db->query(
        'SELECT title, description, photoPath
         FROM WellnessProgram
         ORDER BY programId DESC
         LIMIT 6'
    );
    $programs = $stmt->fetchAll();

    // Get notifications for this account only
    $stmt = $db->prepare(
        'SELECT notificationId, message, dateSent, isRead
         FROM Notification
         WHERE accountId = ?
         ORDER BY dateSent DESC
         LIMIT 50'
    );
    $stmt->execute([$accountId]);
    $notifications = $stmt->fetchAll();

    // Count unread notifications
    $stmt = $db->prepare(
        'SELECT COUNT(*)
         FROM Notification
         WHERE accountId = ?
           AND isRead = 0'
    );
    $stmt->execute([$accountId]);
    $unreadNotifications = (int) $stmt->fetchColumn();

} catch (mysqli_sql_exception $e) {
    error_log($e->getMessage());
    http_response_code(500);
    exit('Unable to load the patient dashboard. Please try again later.');
}

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function formatDate($date): string
{
    return date('M d, Y', strtotime($date));
}

function formatTime($date): string
{
    return date('h:i A', strtotime($date));
}

$patientInitials = '';
foreach (array_slice(preg_split('/\s+/', trim((string) $patient['fullName'])) ?: [], 0, 2) as $namePart) {
    if ($namePart !== '') {
        $patientInitials .= mb_strtoupper(mb_substr($namePart, 0, 1));
    }
}
$patientInitials = $patientInitials !== '' ? $patientInitials : 'P';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= e($pages[$page]['title']) ?> | Culianan Wellness Center</title>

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

<body class="min-h-screen bg-[#f5faf7] text-slate-800">

<div class="min-h-screen md:flex">

    <!-- Sidebar -->
    <aside id="dashboard-sidebar" data-dashboard-sidebar class="dashboard-sidebar flex w-full shrink-0 flex-col border-r border-slate-200 bg-white md:sticky md:top-0 md:h-screen md:w-[280px]">

        <div class="dashboard-sidebar-header flex items-center justify-between border-b border-slate-100 px-5 py-5">
            <div class="dashboard-sidebar-brand flex min-w-0 flex-1 items-center gap-3">
                <div class="flex h-11 w-11 shrink-0 items-center justify-center overflow-hidden rounded-full bg-white" aria-hidden="true">
                    <img src="zamboanga-city-seal.png" alt="" class="h-full w-full object-contain">
                </div>
                <div class="sidebar-label min-w-0 flex-1">
                    <h1 class="text-[15px] font-bold leading-5 text-emerald-800">Culianan Wellness</h1>
                    <p class="mt-0.5 text-xs leading-4 text-slate-600">Patient Portal</p>
                </div>
            </div>
            <button type="button" data-sidebar-toggle aria-controls="dashboard-sidebar" aria-expanded="true"
                    aria-label="Collapse sidebar" title="Collapse sidebar"
                    class="dashboard-sidebar-toggle h-9 w-9 shrink-0 items-center justify-center rounded-lg text-slate-500 transition hover:bg-slate-100 hover:text-emerald-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-emerald-600">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                    <path d="m15 18-6-6 6-6" stroke-linecap="round" stroke-linejoin="round"></path>
                </svg>
            </button>
        </div>

        <nav class="flex flex-1 flex-col p-4" aria-label="Patient navigation">
            <div class="space-y-1">
                <a href="patient_dashboard.php?page=dashboard"
                   class="group flex items-center gap-3 rounded-xl border-l-4 px-3 py-3 text-sm transition <?= $page === 'dashboard' ? 'border-emerald-600 bg-emerald-50 font-semibold text-emerald-800' : 'border-transparent text-slate-600 hover:bg-slate-50 hover:text-emerald-800' ?>"
                   <?= $page === 'dashboard' ? 'aria-current="page"' : '' ?> data-sidebar-link title="Dashboard" aria-label="Dashboard">
                    <svg class="h-5 w-5 shrink-0 <?= $page === 'dashboard' ? 'text-emerald-700' : 'text-slate-400 group-hover:text-emerald-700' ?>" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1V10Z" stroke-linecap="round" stroke-linejoin="round"></path>
                    </svg>
                    <span class="sidebar-label">Dashboard</span>
                </a>

                <a href="patient_dashboard.php?page=profile"
                   class="group flex items-center gap-3 rounded-xl border-l-4 px-3 py-3 text-sm transition <?= $page === 'profile' ? 'border-emerald-600 bg-emerald-50 font-semibold text-emerald-800' : 'border-transparent text-slate-600 hover:bg-slate-50 hover:text-emerald-800' ?>"
                   <?= $page === 'profile' ? 'aria-current="page"' : '' ?> data-sidebar-link title="My Profile" aria-label="My Profile">
                    <svg class="h-5 w-5 shrink-0 <?= $page === 'profile' ? 'text-emerald-700' : 'text-slate-400 group-hover:text-emerald-700' ?>" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <circle cx="12" cy="8" r="4"></circle>
                        <path d="M4 21a8 8 0 0 1 16 0" stroke-linecap="round"></path>
                    </svg>
                    <span class="sidebar-label">My Profile</span>
                </a>

                <a href="patient_dashboard.php?page=assessment"
                   class="group flex items-center gap-3 rounded-xl border-l-4 px-3 py-3 text-sm transition <?= $page === 'assessment' ? 'border-emerald-600 bg-emerald-50 font-semibold text-emerald-800' : 'border-transparent text-slate-600 hover:bg-slate-50 hover:text-emerald-800' ?>"
                   <?= $page === 'assessment' ? 'aria-current="page"' : '' ?> data-sidebar-link title="ITR Assessment" aria-label="ITR Assessment">
                    <svg class="h-5 w-5 shrink-0 <?= $page === 'assessment' ? 'text-emerald-700' : 'text-slate-400 group-hover:text-emerald-700' ?>" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <rect x="5" y="4" width="14" height="17" rx="2"></rect>
                        <path d="M9 4.5V3h6v1.5M9 10h6M9 14h6M9 18h3" stroke-linecap="round"></path>
                    </svg>
                    <span class="sidebar-label">ITR Assessment</span>
                </a>

                <a href="patient_dashboard.php?page=schedule"
                   class="group flex items-center gap-3 rounded-xl border-l-4 px-3 py-3 text-sm transition <?= $page === 'schedule' ? 'border-emerald-600 bg-emerald-50 font-semibold text-emerald-800' : 'border-transparent text-slate-600 hover:bg-slate-50 hover:text-emerald-800' ?>"
                   <?= $page === 'schedule' ? 'aria-current="page"' : '' ?> data-sidebar-link title="Health Programs Calendar" aria-label="Health Programs Calendar">
                    <svg class="h-5 w-5 shrink-0 <?= $page === 'schedule' ? 'text-emerald-700' : 'text-slate-400 group-hover:text-emerald-700' ?>" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <rect x="3" y="5" width="18" height="16" rx="2"></rect>
                        <path d="M16 3v4M8 3v4M3 10h18M8 14h.01M12 14h.01M16 14h.01M8 17h.01M12 17h.01" stroke-linecap="round"></path>
                    </svg>
                    <span class="sidebar-label">Health Programs Calendar</span>
                </a>

                <a href="patient_dashboard.php?page=programs"
                   class="group flex items-center gap-3 rounded-xl border-l-4 px-3 py-3 text-sm transition <?= $page === 'programs' ? 'border-emerald-600 bg-emerald-50 font-semibold text-emerald-800' : 'border-transparent text-slate-600 hover:bg-slate-50 hover:text-emerald-800' ?>"
                   <?= $page === 'programs' ? 'aria-current="page"' : '' ?> data-sidebar-link title="Wellness Programs" aria-label="Wellness Programs">
                    <svg class="h-5 w-5 shrink-0 <?= $page === 'programs' ? 'text-emerald-700' : 'text-slate-400 group-hover:text-emerald-700' ?>" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path d="M12 21s-8-4.4-8-11a4.5 4.5 0 0 1 8-2.8A4.5 4.5 0 0 1 20 10c0 6.6-8 11-8 11Z" stroke-linecap="round" stroke-linejoin="round"></path>
                        <path d="M7 12h3l1.5-2.5L14 15l1.5-3H18" stroke-linecap="round" stroke-linejoin="round"></path>
                    </svg>
                    <span class="sidebar-label">Wellness Programs</span>
                </a>

                <a href="patient_dashboard.php?page=records"
                   class="group flex items-center gap-3 rounded-xl border-l-4 px-3 py-3 text-sm transition <?= $page === 'records' ? 'border-emerald-600 bg-emerald-50 font-semibold text-emerald-800' : 'border-transparent text-slate-600 hover:bg-slate-50 hover:text-emerald-800' ?>"
                   <?= $page === 'records' ? 'aria-current="page"' : '' ?> data-sidebar-link title="My Health Records" aria-label="My Health Records">
                    <svg class="h-5 w-5 shrink-0 <?= $page === 'records' ? 'text-emerald-700' : 'text-slate-400 group-hover:text-emerald-700' ?>" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path d="M4 5.5A2.5 2.5 0 0 1 6.5 3H20v17H6.5A2.5 2.5 0 0 1 4 17.5v-12Z" stroke-linejoin="round"></path>
                        <path d="M4 17.5A2.5 2.5 0 0 1 6.5 15H20M8 7h8M8 10h6" stroke-linecap="round"></path>
                    </svg>
                    <span class="sidebar-label">My Health Records</span>
                </a>
            </div>

            <div class="mt-auto border-t border-slate-200 pt-4">
                <a href="patient_dashboard.php?page=notifications"
                   class="group flex items-center gap-3 rounded-xl border-l-4 px-3 py-3 text-sm transition <?= $page === 'notifications' ? 'border-emerald-600 bg-emerald-50 font-semibold text-emerald-800' : 'border-transparent text-slate-600 hover:bg-slate-50 hover:text-emerald-800' ?>"
                   <?= $page === 'notifications' ? 'aria-current="page"' : '' ?> data-sidebar-link title="Notifications" aria-label="Notifications">
                    <svg class="h-5 w-5 shrink-0 <?= $page === 'notifications' ? 'text-emerald-700' : 'text-slate-400 group-hover:text-emerald-700' ?>" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4" stroke-linecap="round" stroke-linejoin="round"></path>
                    </svg>
                    <span class="sidebar-label">Notifications</span>
                    <?php if ($unreadNotifications > 0): ?>
                        <span class="sidebar-badge ml-auto rounded-full bg-red-100 px-2 py-1 text-xs font-semibold text-red-700" data-unread-indicator>
                            <?= $unreadNotifications > 99 ? '99+' : $unreadNotifications ?>
                        </span>
                    <?php endif; ?>
                </a>
            </div>

            <div class="dashboard-sidebar-profile mt-4 rounded-2xl bg-emerald-50 p-3">
                <div class="flex items-center gap-3">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-emerald-800 text-sm font-bold text-white" aria-hidden="true">
                        <?= e($patientInitials) ?>
                    </span>
                    <div class="sidebar-label min-w-0 flex-1">
                        <p class="truncate text-sm font-semibold text-slate-800"><?= e($patient['fullName']) ?></p>
                        <p class="text-xs text-slate-500">Patient</p>
                    </div>
                    <details class="group relative" data-profile-menu>
                        <summary class="flex h-10 w-10 cursor-pointer list-none items-center justify-center rounded-xl border border-emerald-100 bg-white text-slate-600 transition hover:bg-emerald-50 group-open:bg-rose-50 group-open:text-rose-600 [&::-webkit-details-marker]:hidden"
                                 aria-label="Open sign-out menu">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                <path d="M14 4h6v6M20 4l-9 9M18 13v6a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h6" stroke-linecap="round" stroke-linejoin="round"></path>
                            </svg>
                        </summary>
                        <div class="absolute bottom-full right-0 z-30 mb-2 w-44 rounded-xl border border-slate-200 bg-white p-2 shadow-lg">
                            <form action="logout.php" method="post">
                                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['dashboard_csrf']) ?>">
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

    <!-- Main content -->
    <main class="min-w-0 flex-1 p-5 md:p-8 <?= $page === 'assessment' ? 'assessment-main' : '' ?>">

        <?php
            $toolbarRoleLabel = 'Patient';
            $toolbarPageLabel = $page === 'dashboard' ? 'Dashboard' : $pages[$page]['title'];
            $toolbarFullName = $patient['fullName'];
            $toolbarActionUrl = 'patient_dashboard.php?page=' . rawurlencode($page);
            $toolbarNotificationsUrl = 'patient_dashboard.php?page=notifications';
            $toolbarNotifications = array_slice($notifications, 0, 5);
            $toolbarUnreadCount = $unreadNotifications;
            require __DIR__ . '/dashboard_toolbar.php';
        ?>

        <?php if ($page === 'dashboard'): ?>
        <section class="mb-6">
            <h1 class="text-2xl font-bold text-slate-900 md:text-3xl">
                Welcome, <?= e($patient['fullName']) ?>!
            </h1>
            <p class="mt-2 text-slate-500"><?= e($pages[$page]['description']) ?></p>
        </section>

        <!-- Free Services Banner -->
        <section class="mb-8 rounded-2xl bg-emerald-950 bg-cover bg-center p-6 text-white shadow-sm"
                 style="background-image: linear-gradient(90deg, rgba(2, 44, 34, 0.82) 0%, rgba(2, 44, 34, 0.58) 55%, rgba(2, 44, 34, 0.3) 100%), url('Image2.png');">

            <p class="text-sm font-medium text-emerald-100">
                YOUR COMMUNITY WELLNESS CENTER
            </p>

            <h3 class="mt-2 text-2xl font-bold">
                Your health matters. 
            </h3>

            <p class="mt-2 max-w-2xl text-sm leading-6 text-emerald-50">
                Wellness services at Culianan Wellness Center are free.
                Check the health programs calendar and your notifications for
                available services and appointment updates.
            </p>

            <a href="patient_dashboard.php?page=schedule"
               class="mt-5 inline-block rounded-lg bg-white px-5 py-3 font-semibold text-emerald-800 hover:bg-emerald-50">
                View Schedule
            </a>

        </section>
        <section class="mb-8 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6" aria-label="Your wellness journey">
            <h2 class="text-lg font-bold text-slate-900">Your wellness journey</h2>
            <p class="mt-1 text-sm text-slate-500">Follow these steps to keep your care information up to date.</p>
            <ol class="mt-5 grid grid-cols-1 gap-3 md:grid-cols-4">
                <li class="rounded-xl border px-4 py-4 <?= $patient['verificationStatus'] === 'Verified' ? 'border-emerald-200 bg-emerald-50' : 'border-amber-200 bg-amber-50' ?>">
                    <span class="text-xs font-semibold uppercase tracking-wide text-slate-500">1 · Registration</span>
                    <p class="mt-1 font-semibold text-slate-900"><?= $patient['verificationStatus'] === 'Verified' ? 'Verified' : 'Waiting for staff verification' ?></p>
                </li>
                <li class="rounded-xl border px-4 py-4 <?= $patient['verificationStatus'] === 'Verified' ? 'border-emerald-200 bg-emerald-50' : 'border-slate-200 bg-slate-50' ?>">
                    <span class="text-xs font-semibold uppercase tracking-wide text-slate-500">2 · Assessment</span>
                    <?php if ($patient['verificationStatus'] === 'Verified'): ?>
                        <a href="patient_dashboard.php?page=assessment" class="mt-1 block font-semibold text-emerald-800 underline-offset-2 hover:underline">Submit health details</a>
                    <?php else: ?>
                        <p class="mt-1 font-semibold text-slate-700">Available after verification</p>
                    <?php endif; ?>
                </li>
                <li class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-4">
                    <span class="text-xs font-semibold uppercase tracking-wide text-slate-500">3 · Appointment</span>
                    <a href="patient_dashboard.php?page=schedule" class="mt-1 block font-semibold text-emerald-800 underline-offset-2 hover:underline">View schedule</a>
                </li>
                <li class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-4">
                    <span class="text-xs font-semibold uppercase tracking-wide text-slate-500">4 · Health records</span>
                    <a href="patient_dashboard.php?page=records" class="mt-1 block font-semibold text-emerald-800 underline-offset-2 hover:underline">Review records</a>
                </li>
            </ol>
        </section>
        <?php endif; ?>

        <!-- Summary Cards -->
        <?php if ($page === 'dashboard'): ?>
        <section class="mb-8 grid grid-cols-1 gap-5 sm:grid-cols-2 xl:grid-cols-3">

            <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <div class="flex items-center justify-between">
                    <p class="text-sm text-slate-500">My Appointments</p>
                    <span class="text-2xl"></span>
                </div>

                <p class="mt-4 text-3xl font-bold">
                    <?= $totalAppointments ?>
                </p>

                <p class="mt-2 text-sm text-slate-500">
                    Total recorded appointments
                </p>
            </div>

            <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <div class="flex items-center justify-between">
                    <p class="text-sm text-slate-500">Pending Appointments</p>
                    <span class="text-2xl"></span>
                </div>

                <p class="mt-4 text-3xl font-bold">
                    <?= $pendingAppointments ?>
                </p>

                <p class="mt-2 text-sm text-slate-500">
                    Waiting for an update
                </p>
            </div>

            <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <div class="flex items-center justify-between">
                    <p class="text-sm text-slate-500">ITR Assessments</p>
                    <span class="text-2xl"></span>
                </div>

                <p class="mt-4 text-3xl font-bold">
                    <?= $totalAssessments ?>
                </p>

                <p class="mt-2 text-sm text-slate-500">
                    Assessments recorded by staff
                </p>
            </div>

        </section>
        <?php endif; ?>

        <!-- Health Programs Calendar / Appointments -->
        <?php if ($page === 'schedule'): ?>
        <?php
            $calendarEventsByDate = [];
            $programsByTitle = [];
            foreach ($programLegend as $program) {
                $programsByTitle[wellnessProgramTitleKey($program['title'])] ??= $program;
            }

            $programTitleColors = [];
            $programTitles = array_column($programLegend, 'title');
            $suppressedStandardTitles = [];
            foreach (wellnessProgramLegendTitles() as $title) {
                foreach ($programTitles as $programTitle) {
                    if ($programTitle !== $title && wellnessProgramTitleMatchesStandard($programTitle, $title)) {
                        $suppressedStandardTitles[wellnessProgramTitleKey($title)] = true;
                        break;
                    }
                }
                $titleKey = wellnessProgramTitleKey($title);
                if (!isset($programsByTitle[$titleKey]) || isset($suppressedStandardTitles[$titleKey])) {
                    continue;
                }

                $programTitleColors[$titleKey] = [
                    'title' => $title,
                    'color' => wellnessProgramColorForTitle(
                        $title,
                        $programsByTitle[$titleKey]['colorHex'] ?? null
                    ),
                ];
            }
            foreach ($programLegend as $program) {
                $programTitleKey = wellnessProgramTitleKey($program['title']);
                if (isset($suppressedStandardTitles[$programTitleKey])) {
                    continue;
                }
                if (isset($programTitleColors[$programTitleKey])) {
                    continue;
                }

                $programTitleColors[$programTitleKey] = [
                    'title' => $program['title'],
                    'color' => wellnessProgramColorForTitle($program['title'], $program['colorHex'] ?? null),
                ];
            }
            $programTitleColors = array_values($programTitleColors);
            $weekdayColors = [
                1 => [
                    'text' => 'text-green-700',
                    'dot' => 'bg-green-600',
                    'card' => 'border-green-200 bg-green-50',
                    'selected' => 'border-green-600 bg-green-50 text-green-900 ring-1 ring-green-600',
                    'today' => 'border-green-200',
                ],
                2 => [
                    'text' => 'text-pink-700',
                    'dot' => 'bg-pink-500',
                    'card' => 'border-pink-200 bg-pink-50',
                    'selected' => 'border-pink-600 bg-pink-50 text-pink-900 ring-1 ring-pink-600',
                    'today' => 'border-pink-200',
                ],
                3 => [
                    'text' => 'text-blue-700',
                    'dot' => 'bg-blue-500',
                    'card' => 'border-blue-200 bg-blue-50',
                    'selected' => 'border-blue-600 bg-blue-50 text-blue-900 ring-1 ring-blue-600',
                    'today' => 'border-blue-200',
                ],
                4 => [
                    'text' => 'text-amber-700',
                    'dot' => 'bg-amber-500',
                    'card' => 'border-amber-200 bg-amber-50',
                    'selected' => 'border-amber-600 bg-amber-50 text-amber-900 ring-1 ring-amber-600',
                    'today' => 'border-amber-200',
                ],
                5 => [
                    'text' => 'text-violet-700',
                    'dot' => 'bg-violet-500',
                    'card' => 'border-violet-200 bg-violet-50',
                    'selected' => 'border-violet-600 bg-violet-50 text-violet-900 ring-1 ring-violet-600',
                    'today' => 'border-violet-200',
                ],
                6 => [
                    'text' => 'text-orange-700',
                    'dot' => 'bg-orange-500',
                    'card' => 'border-orange-200 bg-orange-50',
                    'selected' => 'border-orange-600 bg-orange-50 text-orange-900 ring-1 ring-orange-600',
                    'today' => 'border-orange-200',
                ],
            ];
            $weekendColors = [
                'text' => 'text-slate-500',
                'dot' => 'bg-slate-500',
                'card' => 'border-slate-200 bg-slate-50',
                'selected' => 'border-slate-500 bg-slate-50 text-slate-900 ring-1 ring-slate-500',
                'today' => 'border-slate-200',
            ];
            foreach ($programEvents as $event) {
                $event['displayStart'] = formatTime($event['startTime']);
                $event['displayEnd'] = formatTime($event['endTime']);
                $calendarEventsByDate[$event['eventDate']][] = $event;
            }
            $calendarAppointmentsByDate = [];
            foreach ($calendarAppointments as $appointment) {
                $appointmentDate = (new DateTimeImmutable($appointment['dateTime']))->format('Y-m-d');
                $calendarAppointmentsByDate[$appointmentDate][] = $appointment;
            }
            $previousMonth = $calendarMonth->modify('-1 month')->format('Y-m');
            $nextMonth = $calendarMonth->modify('+1 month')->format('Y-m');
            $todayDate = $today->format('Y-m-d');
            $selectedDateValue = $selectedDate->format('Y-m-d');
            $selectedDateEvents = $calendarEventsByDate[$selectedDateValue] ?? [];
            $monthUrl = 'patient_dashboard.php?page=schedule&month=';
        ?>
        <div class="mb-8 space-y-5">
            <section id="schedule" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                <div class="mb-5">
                    <div>
                        <h3 class="text-xl font-bold">Health programs calendar</h3>
                        <p class="mt-1 text-sm text-slate-500">Pick a date to see which programs are available that day.</p>
                    </div>
                </div>

                <div class="mt-5 mb-5 flex flex-wrap gap-3">
                    <?php foreach ($programTitleColors as $colors): ?>
                        <span class="inline-flex items-center gap-2 rounded-full border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-700">
                            <span class="h-2.5 w-2.5 rounded-full" style="background-color: <?= e($colors['color']) ?>"></span>
                            <?= e($colors['title']) ?>
                        </span>
                    <?php endforeach; ?>
                    <span class="inline-flex items-center gap-2 rounded-full border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-700">
                        <span class="h-2.5 w-2.5 rounded-full bg-red-600"></span>Holiday / special closure
                    </span>
                    <span class="inline-flex items-center gap-2 rounded-full border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-700">
                        <span class="h-2.5 w-2.5 rounded-full bg-orange-500"></span>Saturday services
                    </span>
                    <span class="inline-flex items-center gap-2 rounded-full border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-700">
                        <span class="h-2.5 w-2.5 rounded-full bg-slate-400"></span>Sunday closed
                    </span>
                </div>

                <div class="grid grid-cols-1 gap-5 lg:grid-cols-[minmax(0,1.15fr)_minmax(280px,0.85fr)]">
                    <div id="schedule-calendar" class="rounded-xl border border-slate-200 p-4">
                        <div class="mb-4 flex items-center justify-between gap-2">
                            <h4 class="text-lg font-bold"><?= e($calendarMonth->format('F Y')) ?></h4>
                            <div class="flex items-center gap-1.5">
                                <a class="flex h-11 w-11 items-center justify-center rounded-lg border border-slate-200 text-lg hover:bg-slate-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-emerald-600"
                                   href="<?= e($monthUrl . $previousMonth . '#schedule-calendar') ?>" aria-label="Previous month">‹</a>
                                <a class="flex min-h-11 items-center rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold hover:bg-slate-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-emerald-600"
                                   href="<?= e($monthUrl . $today->format('Y-m') . '&date=' . $todayDate . '#schedule-calendar') ?>">Today</a>
                                <a class="flex h-11 w-11 items-center justify-center rounded-lg border border-slate-200 text-lg hover:bg-slate-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-emerald-600"
                                   href="<?= e($monthUrl . $nextMonth . '#schedule-calendar') ?>" aria-label="Next month">›</a>
                            </div>
                        </div>

                        <div class="grid grid-cols-7 text-center text-[11px] font-medium text-slate-500">
                            <?php foreach ([['Sun', 7], ['Mon', 1], ['Tue', 2], ['Wed', 3], ['Thu', 4], ['Fri', 5], ['Sat', 6]] as [$weekdayName, $weekdayNumber]): ?>
                                <?php $weekdayStyle = $weekdayColors[$weekdayNumber] ?? $weekendColors; ?>
                                <span class="py-2 <?= e($weekdayStyle['text']) ?>"><?= e($weekdayName) ?></span>
                            <?php endforeach; ?>
                        </div>
                        <div class="grid grid-cols-7 gap-1">
                            <?php for ($dayOffset = 0; $dayOffset < $calendarCellCount; $dayOffset++): ?>
                                <?php
                                    $calendarDate = $calendarGridStart->modify('+' . $dayOffset . ' days');
                                    $calendarDateValue = $calendarDate->format('Y-m-d');
                                    $dateEvents = $calendarEventsByDate[$calendarDateValue] ?? [];
                                    $dateAppointments = $calendarAppointmentsByDate[$calendarDateValue] ?? [];
                                    $weekdayStyle = $weekdayColors[(int) $calendarDate->format('N')] ?? $weekendColors;
                                    $isCurrentMonth = $calendarDate->format('Y-m') === $calendarMonth->format('Y-m');
                                    $isSelectedDate = $calendarDateValue === $selectedDateValue;
                                    $holidayName = philippineHolidayName($calendarDateValue);
                                    $calendarUnavailableReason = calendarDateUnavailableReason($calendarDateValue, $calendarClosuresByDate);
                                    $isBlockedSunday = $calendarUnavailableReason === 'Sunday';
                                    $shownProgramColors = [];
                                    foreach ($dateEvents as $dateEvent) {
                                        $shownProgramColors[(int) $dateEvent['programId']] = wellnessProgramColorForTitle($dateEvent['title'], $dateEvent['colorHex'] ?? null);
                                    }
                                    $dateClasses = $calendarUnavailableReason !== null
                                        ? ($isBlockedSunday
                                            ? 'border-slate-200 bg-slate-100 text-slate-500 cursor-not-allowed'
                                            : 'border-red-300 bg-red-50 text-red-700 cursor-not-allowed')
                                        : ($isSelectedDate
                                        ? $weekdayStyle['selected']
                                        : ($calendarDateValue === $todayDate
                                            ? $weekdayStyle['today'] . ' bg-white ' . $weekdayStyle['text']
                                            : 'border-transparent bg-white ' . $weekdayStyle['text'] . ' hover:border-slate-200 hover:bg-slate-50'));
                                ?>
                                <?php if ($calendarUnavailableReason !== null): ?>
                                <span
                                    class="flex min-h-[3.55rem] flex-col items-center rounded-lg border px-1 py-1.5 text-xs <?= e($dateClasses) ?> <?= $isCurrentMonth ? '' : 'opacity-40' ?>"
                                    aria-label="<?= e($calendarDate->format('F j, Y') . ' — ' . $calendarUnavailableReason . ' (cannot be selected)') ?>"
                                    aria-disabled="true"
                                    title="<?= e($calendarUnavailableReason) ?> — unavailable for appointments">
                                    <span class="font-semibold"><?= e($calendarDate->format('j')) ?></span>
                                    <span class="mt-1 h-1.5 w-1.5 rounded-full <?= $isBlockedSunday && $holidayName === null ? 'bg-slate-400' : 'bg-red-600' ?>" aria-hidden="true"></span>
                                </span>
                                <?php else: ?>
                                <a href="<?= e($monthUrl . $calendarDate->format('Y-m') . '&date=' . $calendarDateValue . '#schedule-calendar') ?>"
                                   class="flex min-h-[3.55rem] flex-col items-center rounded-lg border px-1 py-1.5 text-xs <?= e($dateClasses) ?> <?= $isCurrentMonth ? '' : 'opacity-40' ?> focus-visible:outline focus-visible:outline-2 focus-visible:outline-emerald-600"
                                   aria-label="<?= e($calendarDate->format('F j, Y')) ?><?= count($dateEvents) ? ', ' . count($dateEvents) . ' programs' : '' ?><?= count($dateAppointments) ? ', ' . count($dateAppointments) . ' appointments' : '' ?>"
                                   <?= $isSelectedDate ? 'aria-current="date"' : '' ?>>
                                    <span class="font-semibold"><?= e($calendarDate->format('j')) ?></span>
                                    <span class="mt-1 flex min-h-1.5 items-center justify-center gap-0.5">
                                        <?php foreach ($shownProgramColors as $programColor): ?>
                                            <span class="h-1.5 w-1.5 rounded-full" style="background-color: <?= e($programColor) ?>" aria-hidden="true"></span>
                                        <?php endforeach; ?>
                                        <?php if (!empty($dateAppointments)): ?>
                                            <span class="h-1.5 w-1.5 rounded-full bg-blue-500" aria-hidden="true"></span>
                                        <?php endif; ?>
                                    </span>
                                </a>
                                <?php endif; ?>
                            <?php endfor; ?>
                        </div>
                    </div>

                    <section id="selected-day-details" class="rounded-xl border border-slate-200 bg-slate-50/70 p-4" aria-live="polite">
                        <?php $selectedDateAppointments = $calendarAppointmentsByDate[$selectedDateValue] ?? []; ?>
                        <div>
                            <h4 class="mb-3 font-bold"><?= e($selectedDate->format('l, F j, Y')) ?></h4>
                            <h5 class="font-semibold text-slate-800">Appointments scheduled</h5>
                            <?php if (empty($selectedDateAppointments)): ?>
                                <p class="mt-3 rounded-lg bg-white px-4 py-4 text-center text-sm text-slate-500">
                                    No appointments scheduled for this date.
                                </p>
                            <?php else: ?>
                                <div class="mt-3 space-y-3">
                                    <?php foreach ($selectedDateAppointments as $appointment): ?>
                                        <?php
                                            $appointmentStatusStyle = match (strtolower($appointment['status'])) {
                                                'confirmed' => 'bg-emerald-50 text-emerald-700',
                                                'completed' => 'bg-blue-50 text-blue-700',
                                                'cancelled', 'canceled' => 'bg-rose-50 text-rose-700',
                                                default => 'bg-amber-50 text-amber-700',
                                            };
                                            $appointmentDate = new DateTimeImmutable($appointment['dateTime']);
                                            $appointmentDateValue = $appointmentDate->format('Y-m-d');
                                            $appointmentUrl = $monthUrl
                                                . $appointmentDate->format('Y-m')
                                                . '&date=' . $appointmentDateValue
                                                . '#selected-day-details';
                                        ?>
                                        <a href="<?= e($appointmentUrl) ?>"
                                           class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-200 bg-white px-4 py-3 transition hover:border-emerald-300 hover:bg-emerald-50/40 focus:outline-none focus:ring-2 focus:ring-emerald-600 focus:ring-offset-2"
                                           aria-label="View calendar for <?= e($appointmentDate->format('F j, Y')) ?> appointment">
                                            <p class="text-sm font-semibold text-slate-800">
                                                A new appointment was scheduled for <?= e($appointmentDate->format('M j, Y \a\t g:i A')) ?>.
                                            </p>
                                            <span class="inline-block rounded-full px-3 py-1 text-xs font-semibold <?= e($appointmentStatusStyle) ?>">
                                                <?= e($appointment['status']) ?>
                                            </span>
                                        </a>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>

                        <?php if (!empty($selectedDateEvents)): ?>
                            <div class="mt-4 border-t border-slate-200 pt-4">
                                <h4 class="font-bold"><?= e($selectedDate->format('l, F j, Y')) ?></h4>
                                <p class="mt-1 text-xs text-slate-500">
                                    <?= count($selectedDateEvents) ?> <?= count($selectedDateEvents) === 1 ? 'program' : 'programs' ?> available
                                </p>
                            </div>

                            <div class="mt-3 space-y-3">
                                <?php foreach ($selectedDateEvents as $event): ?>
                                    <?php
                                    $eventColor = wellnessProgramColorForTitle($event['title'], $event['colorHex'] ?? null);
                                    ?>
                                <article class="rounded-lg border p-3" style="border-color: <?= e($eventColor) ?>; background-color: <?= e($eventColor . '14') ?>">
                                        <p class="text-xs font-semibold text-slate-700">
                                            <?= e($event['displayStart']) ?>–<?= e($event['displayEnd']) ?>
                                        </p>
                                        <h5 class="mt-1 font-bold text-slate-900"><?= e($event['title']) ?></h5>
                                        <p class="mt-1 text-xs font-medium text-slate-600"><?= e($event['category']) ?></p>
                                        <?php if (!empty($event['description'])): ?>
                                            <p class="mt-2 text-sm leading-5 text-slate-700"><?= e($event['description']) ?></p>
                                        <?php endif; ?>
                                        <?php if (!empty($event['location'])): ?>
                                            <p class="mt-2 text-xs text-slate-600"><?= e($event['location']) ?></p>
                                        <?php endif; ?>
                                    </article>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </section>
                </div>
            </section>
        </div>
        <?php endif; ?>

        <!-- Wellness Programs -->
        <?php if ($page === 'programs'): ?>
        <section id="programs" class="mb-8 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">

            <div class="mb-5">
                <h3 class="text-xl font-bold">Wellness Programs</h3>
                <p class="mt-1 text-sm text-slate-500">
                    Explore the wellness programs available at the center.
                </p>
            </div>

            <?php if (empty($programs)): ?>

                <div class="rounded-xl bg-slate-50 p-6 text-center">
                    <p class="text-2xl"></p>
                    <p class="mt-2 font-semibold">No programs published yet</p>
                    <p class="mt-1 text-sm text-slate-500">
                        Please check again for future wellness program announcements.
                    </p>
                </div>

            <?php else: ?>

                <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">

                    <?php foreach ($programs as $program): ?>

                        <article class="rounded-xl border border-emerald-100 bg-emerald-50/50 p-5">
                            <?php if (!empty($program['photoPath'])): ?>
                                <img src="<?= e($program['photoPath']) ?>" alt="<?= e($program['title']) ?>" class="mb-4 h-40 w-full rounded-lg object-cover">
                            <?php endif; ?>
                            <div class="text-2xl"></div>

                            <h4 class="mt-3 font-bold">
                                <?= e($program['title']) ?>
                            </h4>

                            <p class="mt-2 text-sm leading-6 text-slate-600">
                                <?= nl2br(e($program['description'] ?: 'Please contact the center for more information.')) ?>
                            </p>

                            <p class="mt-4 text-xs font-semibold text-emerald-700">
                                FREE WELLNESS SERVICE
                            </p>
                        </article>

                    <?php endforeach; ?>

                </div>

            <?php endif; ?>

        </section>
        <?php endif; ?>

        <!-- ITR Assessment -->
        <?php if ($page === 'assessment'): ?>
        <section id="assessment" class="assessment-page mb-8">
            <h1 class="assessment-title">ITR Assessment</h1>
            <p class="assessment-subtitle">
                <?= $isFirstAssessment
                    ? 'Complete your patient information once, then tell us your chief complaints.'
                    : 'Tell us about your chief complaints. Your patient information is saved in My Profile.' ?>
            </p>

            <div class="assessment-progress" aria-label="ITR Assessment steps">
                <?php if ($isFirstAssessment): ?>
                <div class="progress-step is-active" data-step-indicator="1">
                    <span class="step-badge">1</span>
                    <span>Patient info</span>
                </div>
                <div class="progress-step" data-step-indicator="2" data-step-number="2">
                    <span class="step-badge">2</span>
                    <span>Chief complaints</span>
                </div>
                <div class="progress-step" data-step-indicator="3" data-step-number="3">
                    <span class="step-badge">3</span>
                    <span>Review</span>
                </div>
                <?php else: ?>
                <div class="progress-step is-active" data-step-indicator="2" data-step-number="1">
                    <span class="step-badge">1</span>
                    <span>Chief complaints</span>
                </div>
                <div class="progress-step" data-step-indicator="3" data-step-number="2">
                    <span class="step-badge">2</span>
                    <span>Review</span>
                </div>
                <?php endif; ?>
            </div>

            <?php if ($assessmentError !== ''): ?>
                <div class="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800" role="alert">
                    <?= e($assessmentError) ?>
                </div>
            <?php endif; ?>

            <?php if ($patient['verificationStatus'] !== 'Verified'): ?>
                <div class="rounded-2xl border border-amber-200 bg-amber-50 p-5 text-amber-950" role="status">
                    <h2 class="font-bold">Registration verification pending</h2>
                    <p class="mt-2 text-sm leading-6">A staff member must verify your registration details before you can submit an ITR Assessment. You will receive a notification when your account is ready.</p>
                    <a href="patient_dashboard.php?page=profile" class="mt-4 inline-flex font-semibold text-amber-900 underline underline-offset-2">Review your profile</a>
                </div>
            <?php else: ?>
            <form id="health-assessment-form" method="post" action="patient_dashboard.php?page=assessment" novalidate>
                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['dashboard_csrf']) ?>">
                <input type="hidden" name="submit_assessment" value="1">
            <div class="assessment-card">
                <?php if ($isFirstAssessment): ?>
                <div class="assessment-panel" data-assessment-step="1">
                    <div class="panel-header">
                        <span>PATIENT INFO</span>
                    </div>

                    <div class="patient-grid">
                        <div class="name-grid field-group-wide">
                            <div class="field-group">
                                <label for="patient-first-name">First name</label>
                                <input id="patient-first-name" name="first_name" type="text" maxlength="40" value="<?= e($assessmentFormValues['first_name']) ?>" required />
                            </div>
                            <div class="field-group">
                                <label for="patient-middle-initial">M.I. <span class="font-normal">(optional)</span></label>
                                <input id="patient-middle-initial" name="middle_initial" type="text" maxlength="1" value="<?= e(rtrim($assessmentFormValues['middle_initial'], '.')) ?>" placeholder="M.I." />
                            </div>
                            <div class="field-group">
                                <label for="patient-last-name">Surname</label>
                                <input id="patient-last-name" name="last_name" type="text" maxlength="40" value="<?= e($assessmentFormValues['last_name']) ?>" required />
                            </div>
                        </div>
                        <div class="field-group field-group-wide">
                            <label for="patient-address">Address</label>
                            <input id="patient-address" name="address" type="text" value="<?= e($assessmentFormValues['address']) ?>" placeholder="Address" />
                        </div>
                        <div class="field-group field-group-small">
                            <label for="patient-dob">Date of birth</label>
                            <input id="patient-dob" name="birth_date" type="date" required value="<?= e($assessmentFormValues['birth_date']) ?>" max="<?= e(date('Y-m-d')) ?>" data-today="<?= e(date('Y-m-d')) ?>" />
                        </div>
                        <div class="field-group field-group-small">
                            <label for="patient-age">Age</label>
                            <input id="patient-age" type="text" value="" placeholder="Auto" readonly aria-readonly="true" />
                        </div>
                        <div class="field-group field-group-wide">
                            <label for="patient-spouse">Spouse / guardian</label>
                            <input id="patient-spouse" name="spouse_guardian" type="text" value="<?= e($assessmentFormValues['spouse_guardian']) ?>" placeholder="Full name" />
                        </div>
                        <div class="field-group">
                            <label for="patient-family-serial">Family serial no.</label>
                            <input id="patient-family-serial" name="family_serial_no" type="text" value="<?= e($assessmentFormValues['family_serial_no']) ?>" placeholder="If known" />
                        </div>
                        <div class="field-group">
                            <label for="patient-philhealth">PhilHealth no.</label>
                            <input id="patient-philhealth" name="philhealth_no" type="text" value="<?= e($assessmentFormValues['philhealth_no']) ?>" placeholder='Write "None" if you have none' />
                        </div>
                        <div class="field-group field-group-wide">
                            <label for="patient-occupation">Occupation / education</label>
                            <input id="patient-occupation" name="occupation_education" type="text" value="<?= e($assessmentFormValues['occupation_education']) ?>" placeholder="e.g. Farmer, high school graduate" />
                        </div>
                        <div class="field-group field-group-wide">
                            <label for="patient-contact">Contact number (CP #)</label>
                            <input id="patient-contact" name="contact_no" type="text" maxlength="20" value="<?= e($assessmentFormValues['contact_no']) ?>" placeholder="09xx xxx xxxx" />
                        </div>
                    </div>

                    <div class="form-actions">
                        <button type="button" class="btn btn-secondary btn-hidden">Back</button>
                        <button type="button" class="btn btn-primary" data-next-step>Continue</button>
                    </div>
                </div>
                <?php endif; ?>

                <div class="assessment-panel<?= $isFirstAssessment ? ' hidden' : '' ?>" data-assessment-step="2">
                    <div class="panel-header">
                        <span>CHIEF COMPLAINTS</span>
                    </div>

                    <fieldset class="complaint-field">
                        <legend class="complaint-legend">Chief complaints <span>(select all that apply)</span></legend>
                        <div class="complaint-options">
                            <?php foreach ($chiefComplaintOptions as $complaintOption): ?>
                                <label class="complaint-option">
                                    <input type="checkbox" name="chief_complaint_choices[]" value="<?= e($complaintOption) ?>" <?= in_array($complaintOption, $assessmentFormValues['chief_complaint_choices'], true) ? 'checked' : '' ?>>
                                    <span><?= e($complaintOption) ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <label class="field-group other-complaint" for="chief-complaints-other">
                            Other (please specify)
                            <textarea id="chief-complaints-other" name="chief_complaints_other" rows="3" maxlength="10000" placeholder="Type a complaint not listed above"><?= e($assessmentFormValues['chief_complaints_other']) ?></textarea>
                        </label>
                    </fieldset>

                    <p class="complaint-question">
                        What is bothering you today? Staff will record the physical exam and treatment during your visit.
                    </p>

                    <div class="form-actions">
                        <?php if ($isFirstAssessment): ?>
                            <button type="button" class="btn btn-secondary" data-prev-step>Back</button>
                            <button type="button" class="btn btn-primary" data-next-step>Review</button>
                        <?php else: ?>
                            <button type="button" class="btn btn-primary" data-next-step>Review</button>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="assessment-panel hidden" data-assessment-step="3">
                    <div class="review-summary">
                        <?php if ($isFirstAssessment): ?>
                        <div class="review-section-heading">
                            <span>PATIENT INFO</span>
                            <button type="button" data-edit-step="1">Edit</button>
                        </div>
                        <div class="review-grid">
                            <div class="review-row">
                                <span class="review-label">Name</span>
                                <span id="review-name" class="review-value">[Full name]</span>
                            </div>
                            <div class="review-row">
                                <span class="review-label">Address</span>
                                <span id="review-address" class="review-value">[Address]</span>
                            </div>
                            <div class="review-row">
                                <span class="review-label">Date of birth</span>
                                <span id="review-dob" class="review-value">[MM/DD/YYYY]</span>
                            </div>
                            <div class="review-row">
                                <span class="review-label">Age</span>
                                <span id="review-age" class="review-value">[Age]</span>
                            </div>
                            <div class="review-row">
                                <span class="review-label">Spouse / guardian</span>
                                <span id="review-spouse" class="review-value">[Name]</span>
                            </div>
                            <div class="review-row">
                                <span class="review-label">Family serial no.</span>
                                <span id="review-family" class="review-value">[No.]</span>
                            </div>
                            <div class="review-row">
                                <span class="review-label">PhilHealth no.</span>
                                <span id="review-philhealth" class="review-value">[No.]</span>
                            </div>
                            <div class="review-row">
                                <span class="review-label">Occupation / education</span>
                                <span id="review-occupation" class="review-value">[Occupation / education]</span>
                            </div>
                            <div class="review-row">
                                <span class="review-label">Contact number (CP #)</span>
                                <span id="review-contact" class="review-value">[Number]</span>
                            </div>
                        </div>
                        <?php else: ?>
                        <p class="mb-4 rounded-lg bg-slate-50 px-4 py-3 text-sm text-slate-600">
                            Your patient information is saved in My Profile.
                        </p>
                        <?php endif; ?>

                        <div class="review-complaints">
                            <div class="review-section-heading">
                                <span>CHIEF COMPLAINTS</span>
                                <button type="button" data-edit-step="2">Edit</button>
                            </div>
                            <h4 id="review-complaint-label">[Chief complaints]</h4>
                            <h5 class="itr-heading">WHAT WILL BE ADDED TO YOUR ITR</h5>
                            <div class="review-table-wrap">
                                <table>
                                    <thead>
                                        <tr>
                                            <th>Date</th>
                                            <th>Chief/complaints</th>
                                            <th>Physical exam</th>
                                            <th>Treatment</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr>
                                            <td><?= e(date('M j, Y')) ?></td>
                                            <td id="review-table-complaint">[Chief complaints]</td>
                                            <td>Staff will fill in at your visit</td>
                                            <td>Staff will fill in at your visit</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <div class="form-actions">
                        <button type="button" class="btn btn-secondary" data-prev-step>Back</button>
                        <button type="submit" class="btn btn-primary btn-submit">Submit assessment</button>
                    </div>
                </div>
            </div>
            </form>
            <?php endif; ?>
        </section>

        <style>
            .assessment-page {
                width: 100%;
                max-width: 760px;
                margin: 0 auto;
                color: #173c36;
            }

            .assessment-main {
                background: #f4f6f1;
            }

            .assessment-title {
                margin: 0;
                font-family: Georgia, "Times New Roman", serif;
                font-size: clamp(1.9rem, 4vw, 2.45rem);
                line-height: 1;
                letter-spacing: -0.035em;
                font-weight: 800;
                color: #143b34;
            }

            .assessment-subtitle {
                margin-top: 0.55rem;
                font-size: 0.95rem;
                color: #52635e;
                line-height: 1.5;
            }

            .assessment-progress {
                display: flex;
                align-items: center;
                gap: 0.45rem;
                margin: 1.35rem 0 1.4rem;
                padding: 0.55rem 0.65rem;
                background: #e8efeb;
                border-radius: 0.85rem;
            }

            .progress-step {
                display: flex;
                align-items: center;
                gap: 0.5rem;
                padding: 0.15rem 0.35rem;
                border-radius: 999px;
                color: #29413b;
                font-size: 0.82rem;
                font-weight: 600;
                flex: 1;
                min-width: 0;
                opacity: 0.65;
                transition: all 0.2s ease;
            }

            .progress-step .step-badge {
                display: inline-flex;
                align-items: center;
                justify-content: center;
                width: 1.55rem;
                height: 1.55rem;
                border-radius: 999px;
                background: #fff;
                border: 1px solid #cbd6d1;
                font-size: 0.75rem;
                font-weight: 700;
                color: #31534c;
                flex: 0 0 auto;
            }

            .progress-step.is-active {
                opacity: 1;
            }

            .progress-step.is-active .step-badge {
                background: #117c76;
                border-color: #117c76;
                color: #fff;
            }

            .progress-step.is-complete {
                opacity: 1;
            }

            .progress-step.is-complete .step-badge {
                background: #117c76;
                border-color: #117c76;
                color: #fff;
            }

            .assessment-card {
                background: #fff;
                border: 1px solid #e0e6df;
                border-radius: 1.35rem;
                box-shadow: 0 1px 2px rgba(21, 54, 43, 0.03);
                overflow: hidden;
            }

            .assessment-panel {
                padding: 1.5rem 1.65rem 1.6rem;
            }

            .assessment-panel.hidden {
                display: none;
            }

            .panel-header {
                text-transform: uppercase;
                letter-spacing: 0.04em;
                font-size: 0.7rem;
                font-weight: 700;
                color: #415b54;
                padding: 0 0 0.75rem;
                border-bottom: 1px solid #edf0ed;
                margin-bottom: 1rem;
            }

            .patient-grid {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 0.8rem 1.1rem;
            }

            .name-grid {
                display: grid;
                grid-template-columns: minmax(0, 1fr) minmax(4.5rem, 0.35fr) minmax(0, 1fr);
                gap: 0.8rem;
            }

            .field-group {
                display: flex;
                flex-direction: column;
                gap: 0.45rem;
            }

            .patient-grid .field-group-wide {
                grid-column: 1 / -1;
            }

            .field-group label {
                font-size: 0.75rem;
                font-weight: 600;
                color: #354c45;
            }

            .field-group input,
            .field-group textarea {
                width: 100%;
                border: 1px solid #c4d0c9;
                border-radius: 0.55rem;
                background: #fff;
                padding: 0.68rem 0.8rem;
                font-size: 0.9rem;
                color: #213a34;
                outline: none;
                transition: border-color 0.2s ease, box-shadow 0.2s ease;
            }

            .field-group input {
                height: 2.8rem;
            }

            .field-group input::placeholder,
            .field-group textarea::placeholder {
                color: #77827e;
            }

            .field-group input:focus,
            .field-group textarea:focus {
                border-color: #2f726b;
                box-shadow: 0 0 0 3px rgba(47, 114, 107, 0.12);
            }

            .field-group-small {
                max-width: 100%;
            }

            .complaint-field {
                min-width: 0;
                margin: 0;
                padding: 0;
                border: 0;
            }

            .complaint-field {
                margin-bottom: 1rem;
            }

            .complaint-legend {
                margin-bottom: 0.65rem;
                font-size: 0.75rem;
                font-weight: 600;
                color: #354c45;
            }

            .complaint-legend span {
                font-weight: 400;
                color: #64736e;
            }

            .complaint-options {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 0.55rem;
            }

            .complaint-option {
                display: flex;
                align-items: center;
                gap: 0.6rem;
                min-height: 2.8rem;
                padding: 0.55rem 0.7rem;
                border: 1px solid #d5ded8;
                border-radius: 0.6rem;
                background: #fff;
                color: #354c45;
                font-size: 0.82rem;
                cursor: pointer;
            }

            .complaint-option input[type="checkbox"] {
                width: 1rem;
                height: 1rem;
                flex: 0 0 auto;
                margin: 0;
                padding: 0;
                accent-color: #117c76;
            }

            .other-complaint {
                margin-top: 0.85rem;
                font-size: 0.75rem;
                font-weight: 600;
                color: #354c45;
            }

            .complaint-question {
                margin: 0.45rem 0 0;
                font-size: 0.84rem;
                line-height: 1.5;
                color: #53645e;
            }

            .form-actions {
                display: flex;
                justify-content: space-between;
                gap: 1rem;
                margin-top: 1.25rem;
            }

            .btn {
                appearance: none;
                border: 1px solid #bfc9c4;
                border-radius: 0.7rem;
                padding: 0.75rem 1.4rem;
                min-width: 0;
                font-size: 0.95rem;
                font-weight: 700;
                cursor: pointer;
                transition: transform 0.2s ease, box-shadow 0.2s ease, opacity 0.2s ease;
            }

            .btn:hover {
                transform: translateY(-1px);
            }

            .btn-secondary {
                background: rgba(255,255,255,0.2);
                color: #163e3d;
                border-color: #b6c2bb;
            }

            .btn-primary {
                background: #173f3d;
                color: #f0faf7;
                border-color: #173f3d;
                box-shadow: 0 10px 20px rgba(23, 63, 61, 0.12);
            }

            .btn-hidden {
                display: none;
            }

            .form-actions .btn-primary {
                flex: 1.7;
            }

            .btn-submit {
                min-width: 0;
                flex: 1.7;
            }

            .form-actions .btn-secondary {
                flex: 1;
            }

            .review-summary {
                display: flex;
                flex-direction: column;
                gap: 1.1rem;
            }

            .review-section-heading {
                display: flex;
                align-items: center;
                justify-content: space-between;
                padding-bottom: 0.65rem;
                border-bottom: 1px solid #edf0ed;
                color: #415b54;
                font-size: 0.7rem;
                font-weight: 700;
                letter-spacing: 0.04em;
            }

            .review-section-heading button {
                border: 0;
                padding: 0.15rem 0;
                background: transparent;
                color: #117c76;
                font-size: 0.75rem;
                font-weight: 700;
                cursor: pointer;
            }

            .review-grid {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 0.75rem 1.5rem;
            }

            .review-row {
                display: flex;
                flex-direction: column;
                gap: 0.2rem;
                padding: 0.1rem 0;
            }

            .review-label {
                font-size: 0.76rem;
                text-transform: none;
                color: #546763;
                font-weight: 700;
            }

            .review-value {
                font-size: 0.9rem;
                font-weight: 700;
                color: #1b2e2b;
            }

            .review-complaints {
                margin-top: 0.2rem;
            }

            .review-complaints h4 {
                margin: 0.85rem 0 1rem;
                font-size: 0.88rem;
                font-weight: 700;
                color: #243b39;
            }

            .itr-heading {
                margin: 0 0 0.55rem;
                color: #415b54;
                font-size: 0.68rem;
                font-weight: 700;
                letter-spacing: 0.04em;
            }

            .review-table-wrap {
                overflow-x: auto;
                border: 1px solid #d3d9d6;
                border-radius: 0.7rem;
                background: rgba(255,255,255,0.18);
            }

            .review-table-wrap table {
                width: 100%;
                border-collapse: collapse;
            }

            .review-table-wrap th,
            .review-table-wrap td {
                border-bottom: 1px solid #d3d9d6;
                padding: 0.65rem 0.6rem;
                text-align: left;
                font-size: 0.75rem;
                color: #1d2c2b;
            }

            .review-table-wrap th {
                background: rgba(185, 208, 201, 0.28);
                font-weight: 800;
                text-transform: uppercase;
                font-size: 0.65rem;
                letter-spacing: 0.04em;
                color: #3e5853;
            }

            .review-table-wrap tbody tr:last-child td {
                border-bottom: none;
            }

            @media (max-width: 767px) {
                .assessment-main {
                    padding: 1.25rem 1rem;
                }

                .assessment-title {
                    font-size: 1.9rem;
                }

                .assessment-progress {
                    padding: 0.55rem 0.45rem;
                    gap: 0.15rem;
                    border-radius: 0.8rem;
                }

                .progress-step {
                    font-size: 0.68rem;
                    padding: 0.2rem 0.25rem;
                    gap: 0.3rem;
                }

                .progress-step .step-badge {
                    width: 1.35rem;
                    height: 1.35rem;
                }

                .assessment-panel {
                    padding: 1.2rem 1rem 1.25rem;
                }

                .review-grid {
                    grid-template-columns: 1fr;
                }

                .patient-grid {
                    gap: 0.75rem;
                }

                .name-grid {
                    grid-template-columns: minmax(0, 1fr) 4rem minmax(0, 1fr);
                    gap: 0.5rem;
                }

                .complaint-options {
                    grid-template-columns: 1fr;
                }

                .form-actions {
                    gap: 0.65rem;
                }

                .btn,
                .btn-submit {
                    padding: 0.75rem 0.65rem;
                    font-size: 0.86rem;
                }

                .review-table-wrap table {
                    min-width: 540px;
                }
            }
        </style>

        <script>
            (() => {
                const panels = [...document.querySelectorAll('[data-assessment-step]')];
                const indicators = [...document.querySelectorAll('[data-step-indicator]')];
                const nextButtons = [...document.querySelectorAll('[data-next-step]')];
                const prevButtons = [...document.querySelectorAll('[data-prev-step]')];
                const patientFirstName = document.getElementById('patient-first-name');
                const patientMiddleInitial = document.getElementById('patient-middle-initial');
                const patientLastName = document.getElementById('patient-last-name');
                const patientAddress = document.getElementById('patient-address');
                const patientDob = document.getElementById('patient-dob');
                const patientAge = document.getElementById('patient-age');
                const patientSpouse = document.getElementById('patient-spouse');
                const patientFamily = document.getElementById('patient-family-serial');
                const patientPhilhealth = document.getElementById('patient-philhealth');
                const patientOccupation = document.getElementById('patient-occupation');
                const patientContact = document.getElementById('patient-contact');
                const complaintChoices = [...document.querySelectorAll('input[name="chief_complaint_choices[]"]')];
                const otherComplaint = document.getElementById('chief-complaints-other');
                const editButtons = [...document.querySelectorAll('[data-edit-step]')];
                const isFirstAssessment = <?= $isFirstAssessment ? 'true' : 'false' ?>;

                let currentStep = isFirstAssessment ? 1 : 2;

                function getPatientName() {
                    if (!isFirstAssessment) return '';
                    const middleInitial = patientMiddleInitial.value.trim();
                    const formattedInitial = middleInitial ? `${middleInitial.replace(/\.+$/, '')}.` : '';
                    return [patientFirstName.value.trim(), formattedInitial, patientLastName.value.trim()]
                        .filter(Boolean)
                        .join(' ');
                }

                function getChiefComplaints() {
                    const selectedComplaints = complaintChoices
                        .filter((choice) => choice.checked)
                        .map((choice) => choice.value);
                    const otherText = otherComplaint ? otherComplaint.value.trim() : '';
                    if (otherText) {
                        selectedComplaints.push(`Other: ${otherText}`);
                    }
                    return selectedComplaints.join('; ');
                }

                function validateChiefComplaints() {
                    const hasComplaint = complaintChoices.some((choice) => choice.checked) ||
                        (otherComplaint && otherComplaint.value.trim() !== '');
                    if (otherComplaint) {
                        otherComplaint.setCustomValidity(
                            hasComplaint ? '' : 'Select at least one complaint or describe it under Other.'
                        );
                    }
                }

                function updateReview() {
                    if (isFirstAssessment) {
                        document.getElementById('review-name').textContent = getPatientName() || '[Full name]';
                        document.getElementById('review-address').textContent = patientAddress.value || '[Address]';
                        const dob = patientDob.value;
                        if (dob) {
                            const [year, month, day] = dob.split('-').map(Number);
                            document.getElementById('review-dob').textContent =
                                new Date(year, month - 1, day).toLocaleDateString('en-US');
                        } else {
                            document.getElementById('review-dob').textContent = '[MM/DD/YYYY]';
                        }
                        document.getElementById('review-age').textContent = patientAge.value !== '' ? patientAge.value : '[Age]';
                        document.getElementById('review-spouse').textContent = patientSpouse.value || '[Name]';
                        document.getElementById('review-family').textContent = patientFamily.value || '[No.]';
                        document.getElementById('review-philhealth').textContent = patientPhilhealth.value || '[No.]';
                        document.getElementById('review-occupation').textContent = patientOccupation.value || '[Occupation / education]';
                        document.getElementById('review-contact').textContent = patientContact.value || '[Number]';
                    }

                    const complaint = getChiefComplaints() || '[Chief complaints]';
                    document.getElementById('review-complaint-label').textContent = complaint;
                    document.getElementById('review-table-complaint').textContent = complaint;
                }

                function updateAge() {
                    if (!patientDob || !patientAge) return;
                    if (!patientDob.value) {
                        patientAge.value = '';
                        updateReview();
                        return;
                    }

                    const [year, month, day] = patientDob.value.split('-').map(Number);
                    const [todayYear, todayMonth, todayDay] = patientDob.dataset.today.split('-').map(Number);
                    let age = todayYear - year;

                    if (
                        todayMonth < month ||
                        (todayMonth === month && todayDay < day)
                    ) {
                        age -= 1;
                    }

                    patientAge.value = age >= 0 ? String(age) : '';
                    updateReview();
                }

                function updateStep(step) {
                    currentStep = step;

                    panels.forEach((panel) => {
                        const isVisible = Number(panel.dataset.assessmentStep) === step;
                        panel.classList.toggle('hidden', !isVisible);
                    });

                    indicators.forEach((indicator) => {
                        const indicatorStep = Number(indicator.dataset.stepIndicator);
                        indicator.classList.remove('is-active', 'is-complete');

                        if (indicatorStep < step) {
                            indicator.classList.add('is-complete');
                            const badge = indicator.querySelector('.step-badge');
                            if (badge) badge.textContent = '✓';
                        } else if (indicatorStep === step) {
                            indicator.classList.add('is-active');
                            const badge = indicator.querySelector('.step-badge');
                            if (badge) badge.textContent = indicator.dataset.stepNumber || String(indicatorStep);
                        } else {
                            const badge = indicator.querySelector('.step-badge');
                            if (badge) badge.textContent = indicator.dataset.stepNumber || String(indicatorStep);
                        }
                    });

                    updateReview();
                }

                nextButtons.forEach((button) => {
                    button.addEventListener('click', () => {
                        if (currentStep === 1 && isFirstAssessment) {
                            if (!patientFirstName.reportValidity() || !patientLastName.reportValidity()) {
                                return;
                            }
                            updateStep(2);
                            return;
                        }

                        if (currentStep === 2) {
                            validateChiefComplaints();
                            if (otherComplaint && !otherComplaint.reportValidity()) {
                                return;
                            }
                            updateStep(3);
                            return;
                        }
                    });
                });

                prevButtons.forEach((button) => {
                    button.addEventListener('click', () => {
                        if (currentStep === 2) {
                            updateStep(1);
                            return;
                        }

                        if (currentStep === 3) {
                            updateStep(2);
                            return;
                        }
                    });
                });

                editButtons.forEach((button) => {
                    button.addEventListener('click', () => {
                        updateStep(Number(button.dataset.editStep));
                    });
                });

                if (patientDob) patientDob.addEventListener('change', updateAge);

                [
                    patientFirstName,
                    patientMiddleInitial,
                    patientLastName,
                    patientAddress,
                    patientSpouse,
                    patientFamily,
                    patientPhilhealth,
                    patientOccupation,
                    patientContact,
                    otherComplaint,
                ].filter(Boolean).forEach((input) => {
                    input.addEventListener('input', updateReview);
                });
                complaintChoices.forEach((choice) => {
                    choice.addEventListener('change', () => {
                        validateChiefComplaints();
                        updateReview();
                    });
                });
                if (otherComplaint) {
                    otherComplaint.addEventListener('input', validateChiefComplaints);
                }

                const assessmentForm = document.getElementById('health-assessment-form');
                if (assessmentForm) assessmentForm.addEventListener('submit', (event) => {
                    if (isFirstAssessment && (!patientFirstName.value.trim() || !patientLastName.value.trim())) {
                        event.preventDefault();
                        updateStep(1);
                        (patientFirstName.value.trim() ? patientLastName : patientFirstName).focus();
                        return;
                    }

                    validateChiefComplaints();
                    if (!complaintChoices.some((choice) => choice.checked) && !otherComplaint.value.trim()) {
                        event.preventDefault();
                        updateStep(2);
                        otherComplaint.reportValidity();
                        return;
                    }

                    const button = document.querySelector('.btn-submit');
                    if (button) {
                        button.disabled = true;
                        button.textContent = 'Submitting...';
                    }
                });

                if (patientDob && patientDob.value) updateAge();
                updateStep(isFirstAssessment ? 1 : 2);
            })();
        </script>
        <?php endif; ?>

        <!-- Health Records -->
        <?php if ($page === 'records'): ?>
        <?php
            $recordAge = !empty($patient['birthDate'])
                ? (new DateTimeImmutable($patient['birthDate']))->diff(new DateTimeImmutable('today'))->y
                : null;
        ?>
        <div class="mx-auto max-w-5xl space-y-4 pb-4">
            <?php if ($assessmentSuccess): ?>
                <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">
                    Your ITR Assessment was saved and sent to staff for review.
                </div>
            <?php endif; ?>

            <section id="records" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                <div class="mb-5">
                    <h2 class="text-lg font-bold tracking-wide text-slate-900">INDIVIDUAL TREATMENT RECORD</h2>
                    <p class="text-xs text-slate-500">Patient information</p>
                </div>

                <dl class="grid grid-cols-1 gap-x-8 gap-y-4 text-sm sm:grid-cols-2">
                    <div class="border-b border-slate-200 pb-2">
                        <dt class="text-[0.65rem] font-semibold uppercase tracking-wide text-slate-500">Name</dt>
                        <dd class="mt-1 font-medium text-slate-800"><?= e($patient['fullName']) ?></dd>
                    </div>
                    <div class="border-b border-slate-200 pb-2">
                        <dt class="text-[0.65rem] font-semibold uppercase tracking-wide text-slate-500">Patient ID</dt>
                        <dd class="mt-1 font-medium text-slate-800"><?= e($patient['patientId']) ?></dd>
                    </div>
                    <div class="border-b border-slate-200 pb-2">
                        <dt class="text-[0.65rem] font-semibold uppercase tracking-wide text-slate-500">Date of birth</dt>
                        <dd class="mt-1 font-medium text-slate-800">
                            <?= !empty($patient['birthDate']) ? e(formatDate($patient['birthDate'])) : 'Not recorded' ?>
                        </dd>
                    </div>
                    <div class="border-b border-slate-200 pb-2">
                        <dt class="text-[0.65rem] font-semibold uppercase tracking-wide text-slate-500">Age</dt>
                        <dd class="mt-1 font-medium text-slate-800"><?= $recordAge !== null ? e($recordAge) : 'Not recorded' ?></dd>
                    </div>
                    <div class="border-b border-slate-200 pb-2 sm:col-span-2">
                        <dt class="text-[0.65rem] font-semibold uppercase tracking-wide text-slate-500">Contact number</dt>
                        <dd class="mt-1 font-medium text-slate-800">
                            <?= !empty($patient['contactNo']) ? e($patient['contactNo']) : 'Not recorded' ?>
                        </dd>
                    </div>
                    <div class="border-b border-slate-200 pb-2 sm:col-span-2">
                        <dt class="text-[0.65rem] font-semibold uppercase tracking-wide text-slate-500">Registration status</dt>
                        <dd class="mt-1 font-medium <?= $patient['verificationStatus'] === 'Verified' ? 'text-emerald-800' : 'text-amber-800' ?>">
                            <?= e($patient['verificationStatus'] === 'Verified' ? 'Verified by staff' : 'Pending staff verification') ?>
                        </dd>
                    </div>
                </dl>
            </section>

            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                <div class="mb-4">
                    <h3 class="text-lg font-bold text-slate-900">Submitted ITR Assessments</h3>
                    <p class="mt-1 text-xs text-slate-500">Submissions sent to staff for review.</p>
                </div>

                <?php if (empty($assessmentSubmissions)): ?>
                    <div class="rounded-xl bg-slate-50 px-4 py-6 text-center text-sm text-slate-500">
                        You have not submitted an ITR Assessment yet.
                    </div>
                <?php else: ?>
                    <div class="overflow-x-auto rounded-xl border border-slate-200">
                        <table class="w-full min-w-[480px] text-left text-sm">
                            <thead class="bg-slate-100 text-xs uppercase tracking-wide text-slate-600">
                                <tr>
                                    <th class="px-3 py-3 font-semibold">Date submitted</th>
                                    <th class="px-3 py-3 font-semibold">Chief complaints</th>
                                    <th class="px-3 py-3 font-semibold">Status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <?php foreach ($assessmentSubmissions as $submission): ?>
                                    <tr class="align-top text-slate-700">
                                        <td class="whitespace-nowrap px-3 py-3">
                                            <?= e(formatDate($submission['submittedAt'])) ?>
                                        </td>
                                        <td class="whitespace-pre-line px-3 py-3"><?= e($submission['chiefComplaints']) ?></td>
                                        <td class="px-3 py-3">
                                            <?php $submissionStatusStyle = strtolower($submission['status']) === 'reviewed'
                                                ? 'bg-emerald-50 text-emerald-700'
                                                : 'bg-amber-50 text-amber-800'; ?>
                                            <span class="rounded-full px-2.5 py-1 text-xs font-semibold <?= e($submissionStatusStyle) ?>">
                                                <?= e($submission['status']) ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>

            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h3 class="text-lg font-bold text-slate-900">Treatment history</h3>
                        <p class="mt-1 text-xs text-slate-500">ITR Assessments recorded by wellness center staff.</p>
                    </div>
                    <span class="rounded-full bg-blue-50 px-3 py-1 text-xs font-semibold text-blue-700">
                        Read-only for patients
                    </span>
                </div>

                <?php if (empty($healthRecords)): ?>
                    <div class="rounded-xl bg-slate-50 px-4 py-8 text-center">
                        <p class="font-semibold text-slate-700">No health records yet</p>
                        <p class="mt-1 text-sm text-slate-500">
                            Records will appear here after staff adds them to your account.
                        </p>
                    </div>
                <?php else: ?>
                    <div class="overflow-x-auto rounded-xl border border-slate-200">
                        <table class="w-full min-w-[1120px] text-left text-xs">
                            <thead class="bg-slate-100 text-[0.65rem] uppercase tracking-wide text-slate-600">
                                <tr>
                                    <th class="px-3 py-3 font-semibold">Date</th>
                                    <th class="px-3 py-3 font-semibold">Assessment</th>
                                    <th class="px-3 py-3 font-semibold">Blood pressure</th>
                                    <th class="px-3 py-3 font-semibold">Temperature</th>
                                    <th class="px-3 py-3 font-semibold">Heart rate</th>
                                    <th class="px-3 py-3 font-semibold">Height</th>
                                    <th class="px-3 py-3 font-semibold">Weight</th>
                                    <th class="px-3 py-3 font-semibold">Notes</th>
                                    <th class="px-3 py-3 font-semibold">Recorded by</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <?php foreach ($healthRecords as $record): ?>
                                    <tr class="align-top text-slate-700">
                                        <td class="whitespace-nowrap px-3 py-3 font-medium">
                                            <?= e(formatDate($record['assessmentDate'])) ?>
                                        </td>
                                        <td class="px-3 py-3 font-medium">
                                            <?= e($record['assessmentType'] ?: 'ITR Assessment') ?>
                                        </td>
                                        <td class="px-3 py-3"><?= $record['bloodPressureSystolic'] !== null ? e((int) $record['bloodPressureSystolic'] . '/' . (int) $record['bloodPressureDiastolic'] . ' mmHg') : '—' ?></td>
                                        <td class="px-3 py-3"><?= $record['temperatureCelsius'] !== null ? e($record['temperatureCelsius'] . ' °C') : '—' ?></td>
                                        <td class="px-3 py-3"><?= $record['heartRate'] !== null ? e((int) $record['heartRate'] . ' bpm') : '—' ?></td>
                                        <td class="px-3 py-3"><?= $record['heightCm'] !== null ? e($record['heightCm'] . ' cm') : '—' ?></td>
                                        <td class="px-3 py-3"><?= $record['weightKg'] !== null ? e($record['weightKg'] . ' kg') : '—' ?></td>
                                        <td class="max-w-md whitespace-pre-line px-3 py-3">
                                            <?= e($record['notes'] ?: 'No notes recorded.') ?>
                                        </td>
                                        <td class="px-3 py-3">
                                            <?= e($record['staffName'] ?: 'Wellness center staff') ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>

                <div class="mt-3 rounded-xl bg-blue-50 px-4 py-3 text-xs text-blue-900">
                    <p class="font-semibold">New complaints come from your ITR Assessment.</p>
                    <p class="mt-1">
                        Submit an assessment before your visit. Staff can review it and add examination findings and treatment to your record.
                    </p>
                </div>
            </section>
        </div>
        <?php endif; ?>

        <!-- Notifications -->
        <?php if ($page === 'notifications'): ?>
        <section id="notifications"
                 class="mb-8 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">

            <div class="mb-5">
                <h3 class="text-xl font-bold">Notifications</h3>
                <p class="mt-1 text-sm text-slate-500">
                    Updates about appointments, schedule changes, and announcements.
                </p>
            </div>

            <?php if ($notificationsReadSuccess): ?>
                <p class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">
                    Notifications marked as read.
                </p>
            <?php endif; ?>

            <?php if ($unreadNotifications > 0): ?>
                <form method="post" action="patient_dashboard.php?page=notifications" class="mb-4 text-right">
                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['dashboard_csrf']) ?>">
                    <input type="hidden" name="mark_notifications_read" value="1">
                    <button type="submit" class="rounded-lg border border-emerald-700 px-4 py-2 text-sm font-semibold text-emerald-800 hover:bg-emerald-50">
                        Mark all as read
                    </button>
                </form>
            <?php endif; ?>

            <?php if (empty($notifications)): ?>

                <div class="rounded-xl bg-slate-50 p-6 text-center">
                    <p class="text-2xl"></p>
                    <p class="mt-2 font-semibold">You're all caught up!</p>
                    <p class="mt-1 text-sm text-slate-500">
                        New notifications will appear here.
                    </p>
                </div>

            <?php else: ?>

                <div class="space-y-3">

                    <?php foreach ($notifications as $notification): ?>

                        <article class="rounded-xl border p-4
                            <?= $notification['isRead']
                                ? 'border-slate-100 bg-white'
                                : 'border-red-100 bg-red-50/50' ?>">

                            <div class="flex items-start gap-3">
                                <span class="text-xl"></span>

                                <div class="min-w-0 flex-1">
                                    <p class="text-sm leading-6">
                                        <?= e($notification['message']) ?>
                                    </p>

                                    <p class="mt-2 text-xs text-slate-500">
                                        <?= e(formatDate($notification['dateSent'])) ?>
                                        ·
                                        <?= e(formatTime($notification['dateSent'])) ?>
                                    </p>
                                </div>

                                <?php if (!$notification['isRead']): ?>
                                    <span class="rounded-full bg-red-100 px-2 py-1 text-xs font-semibold text-red-700">
                                        New
                                    </span>
                                <?php endif; ?>
                            </div>

                        </article>

                    <?php endforeach; ?>

                </div>

            <?php endif; ?>

        </section>
        <?php endif; ?>

        <!-- Profile -->
        <?php if ($page === 'profile'): ?>
        <?php
            $profileNameParts = patientProfileNameParts((string) $patient['fullName']);
            $profileDisplayValues = array_merge([
                'first_name' => $profileNameParts['first_name'],
                'middle_initial' => $profileNameParts['middle_initial'],
                'last_name' => $profileNameParts['last_name'],
                'birth_date' => (string) ($patient['birthDate'] ?? ''),
                'contact_no' => (string) ($patient['contactNo'] ?? ''),
                'address' => (string) ($patient['address'] ?? ''),
                'spouse_guardian' => (string) ($patient['spouseGuardian'] ?? ''),
                'family_serial_no' => (string) ($patient['familySerialNo'] ?? ''),
                'philhealth_no' => (string) ($patient['philHealthNo'] ?? ''),
                'occupation_education' => (string) ($patient['occupationEducation'] ?? ''),
            ], is_array($profileFormValues) ? $profileFormValues : []);
            $documentFormDisplayValues = array_merge([
                'document_type' => 'senior_id',
                'document_label' => '',
            ], is_array($documentFormValues) ? $documentFormValues : []);
            $patientDocumentTypeLabels = [
                'senior_id' => 'Senior Citizen ID',
                'other_id' => 'Other valid ID',
                'supporting_requirement' => 'Supporting requirement',
            ];
        ?>
        <section id="profile"
                 class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">

            <h3 class="text-xl font-bold">My Profile</h3>

            <p class="mt-1 text-sm text-slate-500">
                Keep your personal information up to date. ITR assessments use this information so you only need to enter it once.
            </p>

            <?php if ($profileSuccess): ?>
                <p class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">
                    Your profile was updated.
                </p>
            <?php endif; ?>
            <?php if ($profileError !== ''): ?>
                <p class="mt-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800" role="alert">
                    <?= e($profileError) ?>
                </p>
            <?php endif; ?>

            <form method="post" action="patient_dashboard.php?page=profile" class="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-2">
                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['dashboard_csrf']) ?>">
                <input type="hidden" name="update_my_profile" value="1">
                <label class="text-sm font-medium text-slate-700">First name
                    <input name="first_name" type="text" maxlength="40" required value="<?= e((string) $profileDisplayValues['first_name']) ?>" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5">
                </label>
                <label class="text-sm font-medium text-slate-700">M.I. <span class="font-normal">(optional)</span>
                    <input name="middle_initial" type="text" maxlength="1" value="<?= e(rtrim((string) $profileDisplayValues['middle_initial'], '.')) ?>" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5">
                </label>
                <label class="text-sm font-medium text-slate-700">Surname
                    <input name="last_name" type="text" maxlength="40" required value="<?= e((string) $profileDisplayValues['last_name']) ?>" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5">
                </label>
                <label class="text-sm font-medium text-slate-700">Date of birth
                    <input name="birth_date" type="date" required max="<?= e(date('Y-m-d')) ?>" value="<?= e((string) $profileDisplayValues['birth_date']) ?>" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5">
                </label>
                <label class="text-sm font-medium text-slate-700">Contact number
                    <input name="contact_no" type="text" maxlength="20" value="<?= e((string) $profileDisplayValues['contact_no']) ?>" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5">
                </label>
                <label class="text-sm font-medium text-slate-700">Email address
                    <input type="email" readonly value="<?= e($patient['email']) ?>" class="mt-1 block w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2.5 text-slate-500">
                </label>
                <label class="text-sm font-medium text-slate-700 sm:col-span-2">Address
                    <input name="address" type="text" maxlength="255" value="<?= e((string) $profileDisplayValues['address']) ?>" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5">
                </label>
                <label class="text-sm font-medium text-slate-700">Spouse / guardian
                    <input name="spouse_guardian" type="text" maxlength="150" value="<?= e((string) $profileDisplayValues['spouse_guardian']) ?>" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5">
                </label>
                <label class="text-sm font-medium text-slate-700">Family serial no.
                    <input name="family_serial_no" type="text" maxlength="100" value="<?= e((string) $profileDisplayValues['family_serial_no']) ?>" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5">
                </label>
                <label class="text-sm font-medium text-slate-700">PhilHealth no.
                    <input name="philhealth_no" type="text" maxlength="100" value="<?= e((string) $profileDisplayValues['philhealth_no']) ?>" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5">
                </label>
                <label class="text-sm font-medium text-slate-700">Occupation / education
                    <input name="occupation_education" type="text" maxlength="150" value="<?= e((string) $profileDisplayValues['occupation_education']) ?>" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5">
                </label>
                <div class="sm:col-span-2">
                    <p class="text-xs text-slate-500">Patient ID: <?= e($patient['patientId']) ?></p>
                    <button type="submit" class="mt-4 rounded-lg bg-emerald-800 px-5 py-2.5 text-sm font-semibold text-white hover:bg-emerald-900">
                        Save profile
                    </button>
                </div>
            </form>

        </section>
        <section class="mt-6 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <div class="mb-5">
                <h3 class="text-xl font-bold text-slate-900">ID and supporting documents</h3>
                <p class="mt-1 text-sm text-slate-500">Upload documents requested for your patient record. You can replace or remove them later.</p>
            </div>

            <?php if ($documentSuccess): ?>
                <p class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">
                    Document changes saved.
                </p>
            <?php endif; ?>
            <?php if ($documentError !== ''): ?>
                <p class="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800" role="alert">
                    <?= e($documentError) ?>
                </p>
            <?php endif; ?>
            <?php if ($documentWarning !== ''): ?>
                <p class="mb-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="status">
                    <?= e($documentWarning) ?>
                </p>
            <?php endif; ?>

            <?php if (empty($patientDocuments)): ?>
                <p class="rounded-xl bg-slate-50 px-4 py-5 text-sm text-slate-500">No ID or supporting documents uploaded yet.</p>
            <?php else: ?>
                <div class="space-y-4">
                    <?php foreach ($patientDocuments as $patientDocument): ?>
                        <?php
                            $patientDocumentType = $patientDocumentTypeLabels[$patientDocument['documentType']] ?? 'Supporting document';
                            $patientDocumentUrl = 'patient_document_image.php?document_id=' . (int) $patientDocument['documentId'];
                        ?>
                        <article class="rounded-xl border border-slate-200 p-4">
                            <div class="flex flex-col gap-4 sm:flex-row">
                                <a href="<?= e($patientDocumentUrl) ?>" target="_blank" rel="noopener" class="block w-full shrink-0 sm:w-44">
                                    <img src="<?= e($patientDocumentUrl) ?>" alt="<?= e($patientDocumentType . ' image') ?>" class="h-36 w-full rounded-lg border border-slate-200 bg-slate-50 object-contain">
                                    <span class="mt-1 block text-center text-xs font-medium text-emerald-800">Open image</span>
                                </a>
                                <div class="min-w-0 flex-1">
                                    <p class="text-sm font-semibold text-slate-900"><?= e($patientDocumentType) ?></p>
                                    <?php if (!empty($patientDocument['documentLabel'])): ?>
                                        <p class="mt-1 text-sm text-slate-600"><?= e($patientDocument['documentLabel']) ?></p>
                                    <?php endif; ?>
                                    <p class="mt-1 text-xs text-slate-500">
                                        Uploaded <?= e((new DateTimeImmutable($patientDocument['uploadedAt']))->format('M j, Y')) ?>
                                    </p>

                                    <form method="post" enctype="multipart/form-data" action="patient_dashboard.php?page=profile" class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2">
                                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['dashboard_csrf']) ?>">
                                        <input type="hidden" name="save_patient_document" value="1">
                                        <input type="hidden" name="document_id" value="<?= (int) $patientDocument['documentId'] ?>">
                                        <label class="text-sm font-medium text-slate-700">Document type
                                            <select name="document_type" required class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2">
                                                <?php foreach ($patientDocumentTypeLabels as $documentTypeValue => $documentTypeLabel): ?>
                                                    <option value="<?= e($documentTypeValue) ?>" <?= $patientDocument['documentType'] === $documentTypeValue ? 'selected' : '' ?>><?= e($documentTypeLabel) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </label>
                                        <label class="text-sm font-medium text-slate-700">Document name <span class="font-normal">(optional)</span>
                                            <input name="document_label" type="text" maxlength="100" value="<?= e($patientDocument['documentLabel'] ?? '') ?>" placeholder="e.g. PhilHealth ID, front side" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2">
                                        </label>
                                        <label class="text-sm font-medium text-slate-700 sm:col-span-2">Replace image <span class="font-normal">(optional)</span>
                                            <input type="file" name="patient_document" accept="image/jpeg,image/png,image/webp" class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                                        </label>
                                        <div class="sm:col-span-2">
                                            <button type="submit" class="rounded-lg bg-emerald-800 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-900">Save changes</button>
                                        </div>
                                    </form>
                                    <form method="post" action="patient_dashboard.php?page=profile" class="mt-2" data-confirm-document-delete>
                                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['dashboard_csrf']) ?>">
                                        <input type="hidden" name="delete_patient_document" value="1">
                                        <input type="hidden" name="document_id" value="<?= (int) $patientDocument['documentId'] ?>">
                                        <button type="submit" class="rounded-lg border border-red-200 px-4 py-2 text-sm font-semibold text-red-700 hover:bg-red-50">Delete</button>
                                    </form>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <form method="post" enctype="multipart/form-data" action="patient_dashboard.php?page=profile" class="mt-6 grid grid-cols-1 gap-4 rounded-xl border border-emerald-100 bg-emerald-50/40 p-4 sm:grid-cols-2">
                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['dashboard_csrf']) ?>">
                <input type="hidden" name="save_patient_document" value="1">
                <label class="text-sm font-medium text-slate-700">Document type
                    <select name="document_type" required class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5">
                        <?php foreach ($patientDocumentTypeLabels as $documentTypeValue => $documentTypeLabel): ?>
                            <option value="<?= e($documentTypeValue) ?>" <?= $documentFormDisplayValues['document_type'] === $documentTypeValue ? 'selected' : '' ?>><?= e($documentTypeLabel) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="text-sm font-medium text-slate-700">Document name
                    <input name="document_label" type="text" maxlength="100" value="<?= e((string) $documentFormDisplayValues['document_label']) ?>" placeholder="Required for supporting requirements" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5">
                </label>
                <label class="text-sm font-medium text-slate-700 sm:col-span-2">Choose image
                    <input type="file" name="patient_document" accept="image/jpeg,image/png,image/webp" required class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm">
                </label>
                <div class="sm:col-span-2">
                    <p class="text-xs leading-5 text-slate-600">
                        Upload a clear, readable image of your Senior Citizen ID or another valid ID. If the ID has a front and back, upload each side as a separate image. Add any additional requirement requested by the wellness center using “Supporting requirement.” JPG, PNG, or WebP only; maximum 5 MB and 8000 × 8000 pixels per image.
                    </p>
                    <button type="submit" class="mt-4 rounded-lg bg-emerald-800 px-5 py-2.5 text-sm font-semibold text-white hover:bg-emerald-900">Upload document</button>
                </div>
            </form>
        </section>
        <?php endif; ?>

        <footer class="mt-8 pb-4 text-center text-sm text-slate-500">
            © <?= date('Y') ?> Culianan Wellness Center.
            Community wellness services for everyone.
        </footer>

    </main>

</div>

</body>
</html>