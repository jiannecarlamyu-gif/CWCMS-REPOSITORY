<?php

declare(strict_types=1);

function philippineEasterDate(int $year): DateTimeImmutable
{
    $timestamp = easter_date($year);
    return (new DateTimeImmutable('@' . $timestamp))->setTimezone(new DateTimeZone('Asia/Manila'));
}

function philippineHolidays(int $year): array
{
    $holidays = [
        sprintf('%04d-01-01', $year) => 'New Year\'s Day',
        sprintf('%04d-04-09', $year) => 'Araw ng Kagitingan',
        sprintf('%04d-05-01', $year) => 'Labor Day',
        sprintf('%04d-06-12', $year) => 'Independence Day',
        sprintf('%04d-08-21', $year) => 'Ninoy Aquino Day',
        sprintf('%04d-11-30', $year) => 'Bonifacio Day',
        sprintf('%04d-12-08', $year) => 'Feast of the Immaculate Conception',
        sprintf('%04d-12-25', $year) => 'Christmas Day',
    ];

    $lastAugustDay = new DateTimeImmutable(sprintf('%04d-08-31', $year));
    $daysToPreviousMonday = ((int) $lastAugustDay->format('N') - 1) % 7;
    $holidays[$lastAugustDay->modify('-' . $daysToPreviousMonday . ' days')->format('Y-m-d')] = 'National Heroes Day';

    $easter = philippineEasterDate($year);
    $holidays[$easter->modify('-3 days')->format('Y-m-d')] = 'Maundy Thursday';
    $holidays[$easter->modify('-2 days')->format('Y-m-d')] = 'Good Friday';
    $holidays[$easter->modify('-1 days')->format('Y-m-d')] = 'Black Saturday';

    if ($year >= 2026) {
        $holidays[sprintf('%04d-02-25', $year)] = 'EDSA People Power Revolution Anniversary';
        $holidays[sprintf('%04d-11-01', $year)] = 'All Saints\' Day';
        $holidays[sprintf('%04d-11-02', $year)] = 'All Souls\' Day';
        $holidays[sprintf('%04d-12-24', $year)] = 'Christmas Eve';
        $holidays[sprintf('%04d-12-30', $year)] = 'Rizal Day';
        $holidays[sprintf('%04d-12-31', $year)] = 'Last Day of the Year';
    }

    if ($year === 2026) {
        $holidays['2026-02-17'] = 'Chinese New Year';
        $holidays['2026-03-20'] = 'Eid al-Fitr';
        $holidays['2026-05-27'] = 'Eid al-Adha';
    }

    ksort($holidays);
    return $holidays;
}

function philippineHolidayName(string $date): ?string
{
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    if (!$parsed || $parsed->format('Y-m-d') !== $date) {
        return null;
    }
    $holidays = philippineHolidays((int) $parsed->format('Y'));
    return $holidays[$date] ?? null;
}
