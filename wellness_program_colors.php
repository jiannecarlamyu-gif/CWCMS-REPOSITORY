<?php
declare(strict_types=1);

function wellnessProgramPalette(): array
{
    return ['#047857', '#16A34A', '#EC4899', '#3B82F6', '#F59E0B', '#8B5CF6'];
}

function wellnessProgramLegendTitles(): array
{
    return [
        'Primary Health Care',
        'Prenatal Check-up',
        'Immunization',
        'Family Planning',
        'Consultation / Clinic Day',
    ];
}

function wellnessProgramTitleMatchesStandard(mixed $title, mixed $standardTitle): bool
{
    if (!is_string($title) || !is_string($standardTitle)) {
        return false;
    }

    $title = wellnessProgramTitleKey($title);
    $standardTitle = wellnessProgramTitleKey($standardTitle);

    return $title === $standardTitle
        || strncmp($title, $standardTitle . '/', strlen($standardTitle) + 1) === 0;
}

function wellnessProgramTitleKey(mixed $title): string
{
    if (!is_string($title)) {
        return '';
    }

    return strtolower(
        preg_replace('/\s*\/\s*/', '/', preg_replace('/\s+/', ' ', trim($title)) ?? '') ?? ''
    );
}

function wellnessProgramTitlesMatch(mixed $firstTitle, mixed $secondTitle): bool
{
    if (!is_string($firstTitle) || !is_string($secondTitle)) {
        return false;
    }

    $firstTitle = wellnessProgramTitleKey($firstTitle);
    $secondTitle = wellnessProgramTitleKey($secondTitle);
    if ($firstTitle === $secondTitle) {
        return true;
    }

    foreach (wellnessProgramLegendTitles() as $standardTitle) {
        if (
            wellnessProgramTitleMatchesStandard($firstTitle, $standardTitle) &&
            wellnessProgramTitleMatchesStandard($secondTitle, $standardTitle)
        ) {
            return true;
        }
    }

    return false;
}

function wellnessProgramColorForTitle(mixed $title, mixed $savedColor = null): string
{
    if (is_string($savedColor) && preg_match('/^#[0-9A-Fa-f]{6}$/', $savedColor) === 1) {
        return strtoupper($savedColor);
    }

    if (!is_string($title)) {
        return '#047857';
    }

    return [
        'Primary Health Care' => '#16A34A',
        'Prenatal Check-up' => '#EC4899',
        'Immunization' => '#3B82F6',
        'Family Planning' => '#F59E0B',
        'Consultation / Clinic Day' => '#8B5CF6',
    ][$title] ?? '#047857';
}