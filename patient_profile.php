<?php

function patientProfileNameParts(string $fullName): array
{
    $parts = preg_split('/\s+/', trim($fullName), -1, PREG_SPLIT_NO_EMPTY) ?: [];

    return [
        'first_name' => $parts[0] ?? '',
        'middle_initial' => count($parts) >= 3
            ? mb_strtoupper(mb_substr(rtrim($parts[1], '.'), 0, 1)) . '.'
            : '',
        'last_name' => count($parts) >= 3
            ? implode(' ', array_slice($parts, 2))
            : (count($parts) === 2 ? $parts[1] : ''),
    ];
}

function patientProfileFullName(string $firstName, string $middleInitial, string $surname): string
{
    $middleInitial = trim($middleInitial);
    if ($middleInitial !== '') {
        $middleInitial = rtrim($middleInitial, '.') . '.';
    }

    return implode(' ', array_filter(
        [$firstName, $middleInitial, $surname],
        static fn (string $part): bool => $part !== ''
    ));
}
