<?php
declare(strict_types=1);

function findWellnessProgramScheduleConflict(
    MysqliDatabase $db,
    string $eventDate,
    string $startTime,
    string $endTime,
    ?string $location = null,
    ?int $excludeEventId = null
): ?array {
    $sql = '
        SELECT wps.startTime, wps.endTime, wps.location, wp.title
        FROM WellnessProgramSchedule wps
        INNER JOIN WellnessProgram wp ON wp.programId = wps.programId
        WHERE wps.eventDate = ?
          AND wps.startTime < ?
          AND wps.endTime > ?';
    $parameters = [$eventDate, $endTime, $startTime];

    if ($excludeEventId !== null) {
        $sql .= ' AND wps.eventId <> ?';
        $parameters[] = $excludeEventId;
    }

    $sql .= ' ORDER BY wps.startTime';
    $statement = $db->prepare($sql);
    $statement->execute($parameters);

    $requestedLocation = mb_strtolower(trim((string) $location));
    foreach ($statement->fetchAll() as $schedule) {
        $existingLocation = mb_strtolower(trim((string) ($schedule['location'] ?? '')));
        if (
            $requestedLocation === '' ||
            $existingLocation === '' ||
            $requestedLocation === $existingLocation
        ) {
            return $schedule;
        }
    }

    return null;
}

function appointmentSlotHasConflict(
    MysqliDatabase $db,
    string $dateTime,
    ?int $excludeScheduleId = null
): bool {
    $sql = "
        SELECT 1
        FROM Schedule
        WHERE dateTime = ?
          AND status NOT IN ('Cancelled', 'Canceled', 'Completed')";
    $parameters = [$dateTime];

    if ($excludeScheduleId !== null) {
        $sql .= ' AND scheduleId <> ?';
        $parameters[] = $excludeScheduleId;
    }

    $sql .= ' LIMIT 1';
    $statement = $db->prepare($sql);
    $statement->execute($parameters);

    return (bool) $statement->fetchColumn();
}
