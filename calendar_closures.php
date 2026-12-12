<?php
declare(strict_types=1);

function ensureCalendarClosureStorage(MysqliDatabase $db): void
{
    $db->exec(
        'CREATE TABLE IF NOT EXISTS CalendarClosure (
            closureDate DATE NOT NULL PRIMARY KEY,
            closureName VARCHAR(120) NOT NULL,
            createdByAccountId INT NOT NULL,
            createdAt TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );
}

function calendarClosureMap(MysqliDatabase $db, string $startDate, string $endDate): array
{
    $statement = $db->prepare(
        'SELECT closureDate, closureName
         FROM CalendarClosure
         WHERE closureDate BETWEEN ? AND ?
         ORDER BY closureDate ASC'
    );
    $statement->execute([$startDate, $endDate]);

    $closures = [];
    foreach ($statement->fetchAll() as $closure) {
        $closures[$closure['closureDate']] = $closure['closureName'];
    }

    return $closures;
}

function calendarDateUnavailableReason(string $date, array $closures = []): ?string
{
    $parsedDate = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    if (!$parsedDate || $parsedDate->format('Y-m-d') !== $date) {
        return null;
    }

    if (isset($closures[$date])) {
        return (string) $closures[$date];
    }

    $holidayName = philippineHolidayName($date);
    if ($holidayName !== null) {
        return $holidayName;
    }

    if ((int) $parsedDate->format('N') === 7) {
        return 'Sunday';
    }

    return null;
}

function calendarAppointmentDateRestriction(MysqliDatabase $db, string $date): ?string
{
    $reason = calendarDateUnavailableReason($date);
    if ($reason !== null) {
        return $reason;
    }

    $statement = $db->prepare(
        'SELECT closureName FROM CalendarClosure WHERE closureDate = ? LIMIT 1'
    );
    $statement->execute([$date]);
    $closureName = $statement->fetchColumn();

    return is_string($closureName) ? $closureName : null;
}

function saveCalendarClosure(
    MysqliDatabase $db,
    string $date,
    string $name,
    int $accountId,
    ?string $originalDate = null
): void {
    $parsedDate = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    if (!$parsedDate || $parsedDate->format('Y-m-d') !== $date) {
        throw new InvalidArgumentException('Choose a valid closure date.');
    }
    if ($name === '' || mb_strlen($name) > 120) {
        throw new InvalidArgumentException('Enter a closure name up to 120 characters.');
    }

    if ($originalDate === null) {
        $statement = $db->prepare(
            'INSERT INTO CalendarClosure (closureDate, closureName, createdByAccountId)
             VALUES (?, ?, ?)'
        );
        $statement->execute([$date, $name, $accountId]);
        return;
    }

    $statement = $db->prepare(
        'UPDATE CalendarClosure SET closureDate = ?, closureName = ? WHERE closureDate = ?'
    );
    $statement->execute([$date, $name, $originalDate]);
}

function deleteCalendarClosure(MysqliDatabase $db, string $date): bool
{
    $statement = $db->prepare('DELETE FROM CalendarClosure WHERE closureDate = ?');
    $statement->execute([$date]);
    return $statement->rowCount() > 0;
}
