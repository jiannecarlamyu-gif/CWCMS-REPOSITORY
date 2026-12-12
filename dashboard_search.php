<?php
declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once __DIR__ . '/database.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');

$accountId = filter_var($_SESSION['accountId'] ?? null, FILTER_VALIDATE_INT);
$role = is_string($_SESSION['role'] ?? null) ? $_SESSION['role'] : '';
$roleTables = [
    'patient' => 'Patient',
    'staff' => 'Staff',
    'administrator' => 'Administrator',
];

if (!$accountId || !isset($roleTables[$role])) {
    http_response_code(401);
    echo json_encode(['error' => 'Sign in to search your dashboard.']);
    exit;
}

$term = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
if (mb_strlen($term) < 2) {
    echo json_encode(['results' => []]);
    exit;
}
if (mb_strlen($term) > 100) {
    http_response_code(422);
    echo json_encode(['error' => 'Search must be 100 characters or fewer.']);
    exit;
}

try {
    $accountStatement = $db->prepare(
        'SELECT ua.fullName, role_record.accountId
         FROM UserAccount ua
         INNER JOIN `' . $roleTables[$role] . '` role_record
             ON role_record.accountId = ua.accountId
         WHERE ua.accountId = ?
         LIMIT 1'
    );
    $accountStatement->execute([$accountId]);
    $account = $accountStatement->fetch();
    if (!$account) {
        http_response_code(403);
        echo json_encode(['error' => 'Your account does not have access to this dashboard.']);
        exit;
    }

    $staffId = null;
    if ($role === 'staff') {
        $staffStatement = $db->prepare('SELECT staffId FROM Staff WHERE accountId = ? LIMIT 1');
        $staffStatement->execute([$accountId]);
        $staffId = $staffStatement->fetchColumn();
        if (!$staffId) {
            http_response_code(403);
            echo json_encode(['error' => 'Your account is not linked to a staff profile.']);
            exit;
        }
    }

    $results = [];
    $addResults = static function (PDOStatement $statement, string $type) use (&$results): void {
        foreach ($statement->fetchAll() as $row) {
            $results[] = [
                'type' => $type,
                'title' => (string) $row['title'],
                'detail' => (string) ($row['detail'] ?? ''),
                'url' => (string) $row['url'],
            ];
        }
    };
    $containsTerm = '%' . $term . '%';

    $notificationStatement = $db->prepare(
        'SELECT message, dateSent
         FROM Notification
         WHERE accountId = ? AND message LIKE ?
         ORDER BY dateSent DESC
         LIMIT 3'
    );
    $notificationStatement->execute([$accountId, $containsTerm]);
    foreach ($notificationStatement->fetchAll() as $row) {
        $results[] = [
            'type' => 'Notification',
            'title' => (string) $row['message'],
            'detail' => (new DateTimeImmutable($row['dateSent']))->format('M j, Y g:i A'),
            'url' => $role === 'patient'
                ? 'patient_dashboard.php?page=notifications'
                : 'admin_dashboard.php?page=notifications',
        ];
    }

    if ($role === 'patient') {
        $patientStatement = $db->prepare('SELECT patientId FROM Patient WHERE accountId = ? LIMIT 1');
        $patientStatement->execute([$accountId]);
        $patientId = $patientStatement->fetchColumn();
        if (!$patientId) {
            http_response_code(403);
            echo json_encode(['error' => 'Your account is not linked to a patient profile.']);
            exit;
        }

        $programStatement = $db->prepare(
            'SELECT title, COALESCE(description, "Wellness program") AS detail
             FROM WellnessProgram
             WHERE title LIKE ? OR COALESCE(description, "") LIKE ?
             ORDER BY title ASC
             LIMIT 5'
        );
        $programStatement->execute([$containsTerm, $containsTerm]);
        foreach ($programStatement->fetchAll() as $row) {
            $results[] = [
                'type' => 'Wellness program',
                'title' => (string) $row['title'],
                'detail' => (string) $row['detail'],
                'url' => 'patient_dashboard.php?page=programs',
            ];
        }

        $appointmentStatement = $db->prepare(
            'SELECT dateTime, status
             FROM Schedule
             WHERE patientId = ? AND (status LIKE ? OR dateTime LIKE ?)
             ORDER BY dateTime DESC
             LIMIT 5'
        );
        $appointmentStatement->execute([$patientId, $containsTerm, $containsTerm]);
        foreach ($appointmentStatement->fetchAll() as $row) {
            $appointmentDate = new DateTimeImmutable($row['dateTime']);
            $results[] = [
                'type' => 'Appointment',
                'title' => $appointmentDate->format('M j, Y \a\t g:i A'),
                'detail' => 'Status: ' . $row['status'],
                'url' => 'patient_dashboard.php?page=schedule',
            ];
        }

        $recordStatement = $db->prepare(
            'SELECT assessmentType, notes, assessmentDate
             FROM HealthAssessment
             WHERE patientId = ? AND (assessmentType LIKE ? OR COALESCE(notes, "") LIKE ?)
             ORDER BY assessmentDate DESC
             LIMIT 5'
        );
        $recordStatement->execute([$patientId, $containsTerm, $containsTerm]);
        foreach ($recordStatement->fetchAll() as $row) {
            $results[] = [
                'type' => 'Health record',
                'title' => (string) ($row['assessmentType'] ?: 'ITR Assessment'),
                'detail' => 'Recorded ' . (new DateTimeImmutable($row['assessmentDate']))->format('M j, Y'),
                'url' => 'patient_dashboard.php?page=records',
            ];
        }

        $submissionStatement = $db->prepare(
            'SELECT chiefComplaints, status, submittedAt
             FROM PatientAssessmentSubmission
             WHERE patientId = ? AND (chiefComplaints LIKE ? OR status LIKE ?)
             ORDER BY submittedAt DESC
             LIMIT 5'
        );
        $submissionStatement->execute([$patientId, $containsTerm, $containsTerm]);
        foreach ($submissionStatement->fetchAll() as $row) {
            $results[] = [
                'type' => 'ITR Assessment',
                'title' => (string) $row['chiefComplaints'],
                'detail' => 'Status: ' . $row['status'] . ' · ' . (new DateTimeImmutable($row['submittedAt']))->format('M j, Y'),
                'url' => 'patient_dashboard.php?page=records',
            ];
        }

    } else {
        $patientStatement = $db->prepare(
            'SELECT p.patientId, ua.fullName, p.contactNo
             FROM Patient p
             INNER JOIN UserAccount ua ON ua.accountId = p.accountId
             WHERE ua.fullName LIKE ? OR p.patientId LIKE ? OR COALESCE(p.contactNo, "") LIKE ?
             ORDER BY ua.fullName ASC
             LIMIT 5'
        );
        $patientStatement->execute([$containsTerm, $containsTerm, $containsTerm]);
        foreach ($patientStatement->fetchAll() as $row) {
            $results[] = [
                'type' => 'Patient',
                'title' => (string) $row['fullName'],
                'detail' => 'Patient ID: ' . $row['patientId'] . ($row['contactNo'] ? ' · ' . $row['contactNo'] : ''),
                'url' => 'admin_dashboard.php?page=appointments',
            ];
        }

        $appointmentSql = '
            SELECT s.dateTime, s.status, ua.fullName AS patientName, s.patientId
            FROM Schedule s
            INNER JOIN Patient p ON p.patientId = s.patientId
            INNER JOIN UserAccount ua ON ua.accountId = p.accountId
            WHERE (ua.fullName LIKE ? OR s.patientId LIKE ? OR s.status LIKE ? OR s.dateTime LIKE ?)';
        $appointmentParameters = [$containsTerm, $containsTerm, $containsTerm, $containsTerm];
        if ($role === 'staff') {
            $appointmentSql .= '
              AND EXISTS (
                  SELECT 1 FROM Staff linked_staff WHERE linked_staff.accountId = ?
              )';
            $appointmentParameters[] = $accountId;
        }
        $appointmentSql .= ' ORDER BY s.dateTime DESC LIMIT 5';
        $appointmentStatement = $db->prepare($appointmentSql);
        $appointmentStatement->execute($appointmentParameters);
        foreach ($appointmentStatement->fetchAll() as $row) {
            $results[] = [
                'type' => 'Appointment',
                'title' => (string) $row['patientName'],
                'detail' => (new DateTimeImmutable($row['dateTime']))->format('M j, Y g:i A') . ' · ' . $row['status'],
                'url' => 'admin_dashboard.php?page=appointments',
            ];
        }

        $programSql = '
            SELECT wp.title, COALESCE(wp.description, "Wellness program") AS detail
            FROM WellnessProgram wp
            WHERE (wp.title LIKE ? OR COALESCE(wp.description, "") LIKE ?)';
        $programParameters = [$containsTerm, $containsTerm];
        if ($role === 'staff') {
            $programSql .= ' AND wp.staffId = ?';
            $programParameters[] = $staffId;
        }
        $programSql .= ' ORDER BY wp.title ASC LIMIT 5';
        $programStatement = $db->prepare($programSql);
        $programStatement->execute($programParameters);
        foreach ($programStatement->fetchAll() as $row) {
            $results[] = [
                'type' => 'Wellness program',
                'title' => (string) $row['title'],
                'detail' => (string) $row['detail'],
                'url' => 'admin_dashboard.php?page=programs',
            ];
        }

        if ($role === 'staff') {
            $assessmentStatement = $db->prepare(
                'SELECT pas.submissionId, pas.patientName, pas.patientId, pas.chiefComplaints, pas.submittedAt
                 FROM PatientAssessmentSubmission pas
                 WHERE pas.status = "Pending"
                   AND (pas.patientName LIKE ? OR pas.patientId LIKE ? OR pas.chiefComplaints LIKE ?)
                 ORDER BY pas.submittedAt ASC
                 LIMIT 5'
            );
            $assessmentStatement->execute([$containsTerm, $containsTerm, $containsTerm]);
            foreach ($assessmentStatement->fetchAll() as $row) {
                $results[] = [
                    'type' => 'Pending assessment',
                    'title' => (string) $row['patientName'] . ' · ' . $row['patientId'],
                    'detail' => (string) $row['chiefComplaints'],
                    'url' => 'admin_dashboard.php?page=assessments',
                ];
            }
        }
    }

    echo json_encode(
        ['results' => array_slice($results, 0, 8)],
        JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
    );
} catch (Throwable $error) {
    error_log('Dashboard search failed: ' . $error->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Search is temporarily unavailable. Please try again.']);
}
