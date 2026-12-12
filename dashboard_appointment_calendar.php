<?php
$calendarToday = new DateTimeImmutable('today');
$requestedCalendarMonth = is_string($_GET['month'] ?? null) ? $_GET['month'] : '';
$calendarMonthIsValid = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $requestedCalendarMonth) === 1;
$calendarMonthParsed = $calendarMonthIsValid
    ? DateTimeImmutable::createFromFormat('!Y-m-d', $requestedCalendarMonth . '-01')
    : false;
$calendarMonthErrors = DateTimeImmutable::getLastErrors();
$calendarMonthIsValid = $calendarMonthIsValid &&
    $calendarMonthParsed &&
    ($calendarMonthErrors === false || ($calendarMonthErrors['warning_count'] === 0 && $calendarMonthErrors['error_count'] === 0)) &&
    $calendarMonthParsed->format('Y-m') === $requestedCalendarMonth;
$calendarMonth = $calendarMonthIsValid
    ? $calendarMonthParsed
    : $calendarToday->modify('first day of this month');
$calendarGridStart = $calendarMonth->modify('-' . (int) $calendarMonth->format('w') . ' days');
$calendarCellCount = (int) (
    ceil(((int) $calendarMonth->format('w') + (int) $calendarMonth->format('t')) / 7) * 7
);
$calendarGridEnd = $calendarGridStart->modify('+' . ($calendarCellCount - 1) . ' days');
$calendarClosures = calendarClosureMap(
    $db,
    $calendarGridStart->format('Y-m-d'),
    $calendarGridEnd->format('Y-m-d')
);

$calendarProgramSql = '
    SELECT wps.eventId, wps.programId, wps.eventDate, wps.startTime, wps.endTime,
           wps.category, wps.location, wp.title, wp.description, wp.colorHex
    FROM WellnessProgramSchedule wps
    INNER JOIN WellnessProgram wp ON wp.programId = wps.programId
    WHERE wps.eventDate BETWEEN ? AND ?';
$calendarProgramParams = [$calendarGridStart->format('Y-m-d'), $calendarGridEnd->format('Y-m-d')];
$calendarProgramSql .= ' ORDER BY wps.eventDate, wps.startTime, wp.title';
$calendarProgramStatement = $db->prepare($calendarProgramSql);
$calendarProgramStatement->execute($calendarProgramParams);
$calendarProgramsByDate = [];
$programsByTitle = [];
foreach ($programList as $program) {
    $programsByTitle[wellnessProgramTitleKey($program['title'])] ??= $program;
}
$programColorsByTitle = [];
$programTitles = array_column($programList, 'title');
$suppressedStandardTitles = [];
$standardProgramTitles = wellnessProgramLegendTitles();
foreach ($standardProgramTitles as $title) {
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

    $programColorsByTitle[$titleKey] = [
        'title' => $title,
        'color' => wellnessProgramColorForTitle($title, $programsByTitle[$titleKey]['colorHex'] ?? null),
    ];
}
foreach ($programList as $program) {
    $programTitleKey = wellnessProgramTitleKey($program['title']);
    if (isset($suppressedStandardTitles[$programTitleKey]) || isset($programColorsByTitle[$programTitleKey])) {
        continue;
    }

    $programColorsByTitle[$programTitleKey] = [
        'title' => $program['title'],
        'color' => wellnessProgramColorForTitle($program['title'], $program['colorHex'] ?? null),
    ];
}
$programColors = array_values($programColorsByTitle);
foreach ($calendarProgramStatement->fetchAll() as $calendarProgram) {
    $calendarProgramsByDate[$calendarProgram['eventDate']][] = $calendarProgram;
}

$calendarAppointmentStatement = $db->prepare(
    "SELECT s.scheduleId, s.patientId, s.dateTime, s.status, ua.fullName AS patientName
     FROM Schedule s
     INNER JOIN Patient p ON p.patientId = s.patientId
     INNER JOIN UserAccount ua ON ua.accountId = p.accountId
     WHERE s.dateTime >= ? AND s.dateTime < ?
       AND s.status NOT IN ('Cancelled', 'Canceled', 'Completed')
     ORDER BY s.dateTime"
);
$calendarAppointmentStatement->execute([
    $calendarGridStart->format('Y-m-d'),
    $calendarGridEnd->modify('+1 day')->format('Y-m-d'),
]);
$calendarAppointmentsByDate = [];
foreach ($calendarAppointmentStatement->fetchAll() as $calendarAppointment) {
    $appointmentDate = (new DateTimeImmutable($calendarAppointment['dateTime']))->format('Y-m-d');
    $calendarAppointmentsByDate[$appointmentDate][] = $calendarAppointment;
}

$requestedCalendarDate = is_string($_GET['date'] ?? null) ? $_GET['date'] : '';
$calendarDateIsValid = preg_match('/^\d{4}-\d{2}-\d{2}$/', $requestedCalendarDate) === 1;
$calendarDateParsed = $calendarDateIsValid
    ? DateTimeImmutable::createFromFormat('!Y-m-d', $requestedCalendarDate)
    : false;
$calendarDateErrors = DateTimeImmutable::getLastErrors();
$calendarDateIsValid = $calendarDateParsed &&
    ($calendarDateErrors === false || ($calendarDateErrors['warning_count'] === 0 && $calendarDateErrors['error_count'] === 0)) &&
    $calendarDateParsed->format('Y-m-d') === $requestedCalendarDate &&
    $calendarDateParsed->format('Y-m') === $calendarMonth->format('Y-m') &&
    calendarDateUnavailableReason($requestedCalendarDate, $calendarClosures) === null;
$selectedCalendarDate = $calendarDateIsValid
    ? $calendarDateParsed
    : ($calendarMonth->format('Y-m') === $calendarToday->format('Y-m')
        ? $calendarToday
        : $calendarMonth);
$selectedCalendarDateValue = $selectedCalendarDate->format('Y-m-d');
$selectedCalendarPrograms = $calendarProgramsByDate[$selectedCalendarDateValue] ?? [];
$selectedCalendarAppointments = $calendarAppointmentsByDate[$selectedCalendarDateValue] ?? [];
$calendarPreviousMonth = $calendarMonth->modify('-1 month')->format('Y-m');
$calendarNextMonth = $calendarMonth->modify('+1 month')->format('Y-m');
$calendarDashboardPath = $role === 'staff' ? 'staff_dashboard.php' : 'admin_dashboard.php';
$calendarMonthUrl = $calendarDashboardPath . '?page=schedule&month=';
$weekdayColors = [
    1 => ['text' => 'text-green-700', 'dot' => 'bg-green-600', 'card' => 'border-green-200 bg-green-50', 'selected' => 'border-green-600 bg-green-50 text-green-900 ring-1 ring-green-600'],
    2 => ['text' => 'text-pink-700', 'dot' => 'bg-pink-500', 'card' => 'border-pink-200 bg-pink-50', 'selected' => 'border-pink-600 bg-pink-50 text-pink-900 ring-1 ring-pink-600'],
    3 => ['text' => 'text-blue-700', 'dot' => 'bg-blue-500', 'card' => 'border-blue-200 bg-blue-50', 'selected' => 'border-blue-600 bg-blue-50 text-blue-900 ring-1 ring-blue-600'],
    4 => ['text' => 'text-amber-700', 'dot' => 'bg-amber-500', 'card' => 'border-amber-200 bg-amber-50', 'selected' => 'border-amber-600 bg-amber-50 text-amber-900 ring-1 ring-amber-600'],
    5 => ['text' => 'text-violet-700', 'dot' => 'bg-violet-500', 'card' => 'border-violet-200 bg-violet-50', 'selected' => 'border-violet-600 bg-violet-50 text-violet-900 ring-1 ring-violet-600'],
    6 => ['text' => 'text-orange-700', 'dot' => 'bg-orange-500', 'card' => 'border-orange-200 bg-orange-50', 'selected' => 'border-orange-600 bg-orange-50 text-orange-900 ring-1 ring-orange-600'],
];
$weekendColors = ['text' => 'text-slate-500', 'dot' => 'bg-slate-500', 'card' => 'border-slate-200 bg-slate-50', 'selected' => 'border-slate-500 bg-slate-50 text-slate-900 ring-1 ring-slate-500'];
?>
<section id="health-program-calendar" class="mb-6">
    <header class="rounded-2xl bg-gradient-to-r from-emerald-800 to-emerald-500 px-6 py-6 text-white shadow-sm sm:px-8">
        <h1 class="text-2xl font-bold">Health programs calendar</h1>
        <p class="mt-2 text-sm text-emerald-50">Pick a date to view its health programs and appointments.</p>
    </header>
    <div class="mt-4 flex justify-end">
        <button type="button" onclick="document.getElementById('manage-health-programs-modal').showModal()" class="rounded-xl bg-emerald-800 px-5 py-3 text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-900">
            + Add / Edit / Delete program
        </button>
    </div>
    <?php if ($scheduleSuccess): ?>
        <p class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">Wellness program calendar was updated.</p>
    <?php endif; ?>
    <?php if ($scheduleError !== ''): ?>
        <p class="mt-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800" role="alert"><?= dashboardEscape($scheduleError) ?></p>
    <?php endif; ?>
    <?php if ($programCreateSuccess): ?>
        <p class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">Wellness program was created.</p>
    <?php endif; ?>
    <?php if ($programCreateError !== ''): ?>
        <p class="mt-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800" role="alert"><?= dashboardEscape($programCreateError) ?></p>
    <?php endif; ?>
    <?php if ($programManageSuccess !== ''): ?>
        <p class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status"><?= dashboardEscape($programManageSuccess) ?></p>
    <?php endif; ?>
    <?php if ($programManageError !== ''): ?>
        <p class="mt-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800" role="alert"><?= dashboardEscape($programManageError) ?></p>
    <?php endif; ?>
    <dialog id="manage-health-programs-modal" class="m-auto max-h-[90vh] w-[min(92vw,40rem)] max-w-none overflow-y-auto rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-slate-950/45">
        <div class="p-5 sm:p-6">
            <div class="mb-4 flex items-start justify-between gap-3">
                <div>
                    <h2 class="text-xl font-bold">Manage health programs</h2>
                    <p class="mt-1 text-sm text-slate-500"><?= count($programList) ?> health programs</p>
                </div>
                <button type="button" onclick="this.closest('dialog').close()" class="rounded-lg border border-slate-200 px-3 py-2 text-sm text-slate-600 hover:bg-slate-50" aria-label="Close dialog">×</button>
            </div>
            <?php if (!$programList): ?>
                <p class="mb-4 rounded-xl bg-slate-50 px-4 py-4 text-sm text-slate-500">There are no saved programs yet. Add the standard health programs or create a custom program below.</p>
            <?php else: ?>
                <div class="mb-5 max-h-60 space-y-2 overflow-y-auto">
                    <?php foreach ($programList as $program): ?>
                        <?php $editProgramFormId = 'calendar-edit-program-' . (int) $program['programId']; ?>
                        <?php $programColor = wellnessProgramColorForTitle($program['title'], $program['colorHex'] ?? null); ?>
                        <article class="rounded-xl border border-slate-200 border-l-4 bg-white p-3" style="border-left-color: <?= dashboardEscape($programColor) ?>">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <h3 class="font-semibold text-slate-800"><?= dashboardEscape($program['title']) ?></h3>
                                <div class="flex items-center gap-2">
                                    <button type="button" onclick="document.getElementById('<?= dashboardEscape($editProgramFormId) ?>').hidden = !document.getElementById('<?= dashboardEscape($editProgramFormId) ?>').hidden" class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">Edit</button>
                                    <form method="post" action="<?= dashboardEscape($calendarDashboardPath) ?>?page=schedule#health-program-calendar" onsubmit="return confirm('Delete this wellness program and its scheduled dates?');">
                                        <input type="hidden" name="csrf_token" value="<?= dashboardEscape($_SESSION['dashboard_csrf']) ?>">
                                        <input type="hidden" name="delete_program" value="1">
                                        <input type="hidden" name="return_page" value="schedule">
                                        <input type="hidden" name="return_month" value="<?= dashboardEscape($calendarMonth->format('Y-m')) ?>">
                                        <input type="hidden" name="program_id" value="<?= (int) $program['programId'] ?>">
                                        <button type="submit" class="rounded-lg border border-rose-200 px-3 py-1.5 text-xs font-semibold text-rose-700 hover:bg-rose-50">Delete</button>
                                    </form>
                                </div>
                            </div>
                            <form id="<?= dashboardEscape($editProgramFormId) ?>" hidden method="post" action="<?= dashboardEscape($calendarDashboardPath) ?>?page=schedule#health-program-calendar" class="mt-3 space-y-3 border-t border-slate-100 pt-3">
                                <input type="hidden" name="csrf_token" value="<?= dashboardEscape($_SESSION['dashboard_csrf']) ?>">
                                <input type="hidden" name="update_program" value="1">
                                <input type="hidden" name="return_page" value="schedule">
                                <input type="hidden" name="return_month" value="<?= dashboardEscape($calendarMonth->format('Y-m')) ?>">
                                <input type="hidden" name="program_id" value="<?= (int) $program['programId'] ?>">
                                <input type="hidden" name="program_color" value="<?= dashboardEscape($programColor) ?>">
                                <?php if ($role === 'administrator'): ?>
                                    <label class="block text-xs font-medium text-slate-700">Assigned staff
                                        <select name="staff_id" required class="mt-1 block w-full rounded-lg border border-slate-200 bg-white px-3 py-2">
                                            <?php foreach ($availableStaff as $staffMember): ?>
                                                <option value="<?= dashboardEscape($staffMember['staffId']) ?>" <?= (string) $staffMember['staffId'] === (string) $program['staffId'] ? 'selected' : '' ?>><?= dashboardEscape($staffMember['fullName']) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </label>
                                <?php endif; ?>
                                <label class="block text-xs font-medium text-slate-700">Program name
                                    <input type="text" name="program_title" maxlength="150" required value="<?= dashboardEscape($program['title']) ?>" class="mt-1 block w-full rounded-lg border border-slate-200 px-3 py-2">
                                </label>
                                <fieldset>
                                    <legend class="sr-only">Choose program color</legend>
                                    <div class="flex items-center gap-2">
                                        <?php foreach (wellnessProgramPalette() as $paletteColor): ?>
                                            <label class="cursor-pointer" title="<?= dashboardEscape($paletteColor) ?>">
                                                <input type="radio" name="palette_color_choice" value="<?= dashboardEscape($paletteColor) ?>" class="peer sr-only" <?= strtoupper($programColor) === $paletteColor ? 'checked' : '' ?> onchange="setWellnessProgramColor(this.form, this.value)" aria-label="Select <?= dashboardEscape($paletteColor) ?>">
                                                <span class="block h-9 w-9 rounded-full border border-white ring-1 ring-slate-200 peer-checked:ring-2 peer-checked:ring-emerald-800 peer-checked:ring-offset-2" style="background-color: <?= dashboardEscape($paletteColor) ?>"></span>
                                            </label>
                                        <?php endforeach; ?>
                                        <input type="color" value="<?= dashboardEscape($programColor) ?>" class="h-10 w-10 cursor-pointer rounded-lg border border-slate-200 bg-white p-1" onchange="setWellnessProgramColor(this.form, this.value)" aria-label="Choose a custom program color">
                                    </div>
                                </fieldset>
                                <details class="rounded-lg border border-slate-200 px-3 py-2">
                                    <summary class="cursor-pointer text-xs font-medium text-slate-700">Description (optional)</summary>
                                    <textarea name="program_description" rows="2" maxlength="10000" class="mt-2 block w-full rounded-lg border border-slate-200 px-3 py-2 text-sm"><?= dashboardEscape($program['description'] ?? '') ?></textarea>
                                </details>
                                <button type="submit" class="w-full rounded-lg bg-emerald-800 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-900">Save changes</button>
                            </form>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <?php
                $calendarProgramTitles = array_column($programList, 'title');
                $missingStandardProgramTitles = [];
                foreach (wellnessProgramLegendTitles() as $standardProgramTitle) {
                    $standardProgramExists = false;
                    foreach ($calendarProgramTitles as $calendarProgramTitle) {
                        if (wellnessProgramTitleMatchesStandard($calendarProgramTitle, $standardProgramTitle)) {
                            $standardProgramExists = true;
                            break;
                        }
                    }
                    if (!$standardProgramExists) {
                        $missingStandardProgramTitles[] = $standardProgramTitle;
                    }
                }
            ?>
            <?php if ($missingStandardProgramTitles): ?>
                <form method="post" action="<?= dashboardEscape($calendarDashboardPath) ?>?page=schedule#health-program-calendar" class="mb-4 rounded-xl border border-emerald-100 bg-emerald-50/60 p-3">
                    <input type="hidden" name="csrf_token" value="<?= dashboardEscape($_SESSION['dashboard_csrf']) ?>">
                    <input type="hidden" name="seed_standard_programs" value="1">
                    <input type="hidden" name="return_month" value="<?= dashboardEscape($calendarMonth->format('Y-m')) ?>">
                    <?php if ($role === 'administrator'): ?>
                        <label class="mb-3 block text-xs font-medium text-slate-700">Assign standard programs to
                            <select name="staff_id" required class="mt-1 block w-full rounded-lg border border-slate-200 bg-white px-3 py-2">
                                <option value="">Select staff</option>
                                <?php foreach ($availableStaff as $staffMember): ?>
                                    <option value="<?= dashboardEscape($staffMember['staffId']) ?>"><?= dashboardEscape($staffMember['fullName']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                    <?php endif; ?>
                    <button type="submit" class="w-full rounded-lg border border-emerald-700 px-4 py-2.5 text-sm font-semibold text-emerald-800 hover:bg-emerald-100">Add <?= count($missingStandardProgramTitles) ?> standard program<?= count($missingStandardProgramTitles) === 1 ? '' : 's' ?></button>
                </form>
            <?php endif; ?>
            <?php $newProgramColor = '#047857'; ?>
            <form method="post" action="<?= dashboardEscape($calendarDashboardPath) ?>?page=schedule#health-program-calendar" class="space-y-3 border-t border-slate-200 pt-4">
                <input type="hidden" name="csrf_token" value="<?= dashboardEscape($_SESSION['dashboard_csrf']) ?>">
                <input type="hidden" name="create_program" value="1">
                <input type="hidden" name="return_page" value="schedule">
                <input type="hidden" name="return_month" value="<?= dashboardEscape($calendarMonth->format('Y-m')) ?>">
                <input type="hidden" name="program_color" value="<?= dashboardEscape($newProgramColor) ?>">
                <?php if ($role === 'administrator'): ?>
                    <label class="block text-xs font-medium text-slate-700">Assigned staff
                        <select name="staff_id" required class="mt-1 block w-full rounded-lg border border-slate-200 bg-white px-3 py-2">
                            <option value="">Select staff</option>
                            <?php foreach ($availableStaff as $staffMember): ?>
                                <option value="<?= dashboardEscape($staffMember['staffId']) ?>"><?= dashboardEscape($staffMember['fullName']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                <?php endif; ?>
                <label class="block text-xs font-medium text-slate-700">Program name
                    <input type="text" name="program_title" maxlength="150" required placeholder="Pangalan ng program" class="mt-1 block w-full rounded-lg border border-slate-200 px-3 py-2">
                </label>
                <fieldset>
                    <legend class="sr-only">Choose program color</legend>
                    <div class="flex items-center gap-2">
                        <?php foreach (wellnessProgramPalette() as $paletteColor): ?>
                            <label class="cursor-pointer" title="<?= dashboardEscape($paletteColor) ?>">
                                <input type="radio" name="palette_color_choice" value="<?= dashboardEscape($paletteColor) ?>" class="peer sr-only" <?= $paletteColor === $newProgramColor ? 'checked' : '' ?> onchange="setWellnessProgramColor(this.form, this.value)" aria-label="Select <?= dashboardEscape($paletteColor) ?>">
                                <span class="block h-9 w-9 rounded-full border border-white ring-1 ring-slate-200 peer-checked:ring-2 peer-checked:ring-emerald-800 peer-checked:ring-offset-2" style="background-color: <?= dashboardEscape($paletteColor) ?>"></span>
                            </label>
                        <?php endforeach; ?>
                        <input type="color" value="<?= dashboardEscape($newProgramColor) ?>" class="h-10 w-10 cursor-pointer rounded-lg border border-slate-200 bg-white p-1" onchange="setWellnessProgramColor(this.form, this.value)" aria-label="Choose a custom program color">
                    </div>
                </fieldset>
                <details class="rounded-lg border border-slate-200 px-3 py-2">
                    <summary class="cursor-pointer text-xs font-medium text-slate-700">Description (optional)</summary>
                    <textarea name="program_description" rows="2" maxlength="10000" class="mt-2 block w-full rounded-lg border border-slate-200 px-3 py-2 text-sm"></textarea>
                </details>
                <button type="submit" class="w-full rounded-lg bg-emerald-800 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-900">+ Add program</button>
            </form>
        </div>
    </dialog>
    <script>
        function setWellnessProgramColor(form, color) {
            form.elements.program_color.value = color.toUpperCase();
            form.querySelectorAll('input[name="palette_color_choice"]').forEach(function (option) {
                option.checked = option.value.toLowerCase() === color.toLowerCase();
            });
        }
    </script>
    <div class="mt-5 mb-5 flex flex-wrap gap-3">
        <?php foreach ($programColors as $programColor): ?>
            <span class="inline-flex items-center gap-2 rounded-full border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-700">
                <span class="h-2.5 w-2.5 rounded-full" style="background-color: <?= dashboardEscape($programColor['color']) ?>"></span><?= dashboardEscape($programColor['title']) ?>
            </span>
        <?php endforeach; ?>
        <span class="inline-flex items-center gap-2 rounded-full border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-700"><span class="h-2.5 w-2.5 rounded-full bg-red-600"></span>Holiday / special closure</span>
        <span class="inline-flex items-center gap-2 rounded-full border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-700"><span class="h-2.5 w-2.5 rounded-full bg-orange-500"></span>Saturday services</span>
        <span class="inline-flex items-center gap-2 rounded-full border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-700"><span class="h-2.5 w-2.5 rounded-full bg-slate-400"></span>Sunday closed</span>
    </div>
    <div class="grid grid-cols-1 gap-5 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6 lg:grid-cols-[minmax(0,1.15fr)_minmax(280px,0.85fr)]">
        <div id="calendar-grid" class="rounded-xl border border-slate-200 p-4">
            <div class="mb-4 flex items-center justify-between gap-2">
                <h3 class="text-lg font-bold"><?= dashboardEscape($calendarMonth->format('F Y')) ?></h3>
                <div class="flex items-center gap-1.5">
                    <a class="flex h-11 w-11 items-center justify-center rounded-lg border border-slate-200 text-lg hover:bg-slate-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-emerald-600" href="<?= dashboardEscape($calendarMonthUrl . $calendarPreviousMonth . '#calendar-grid') ?>" aria-label="Previous month">‹</a>
                    <a class="flex min-h-11 items-center rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold hover:bg-slate-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-emerald-600" href="<?= dashboardEscape($calendarMonthUrl . $calendarToday->format('Y-m') . '&date=' . $calendarToday->format('Y-m-d') . '#calendar-grid') ?>">Today</a>
                    <a class="flex h-11 w-11 items-center justify-center rounded-lg border border-slate-200 text-lg hover:bg-slate-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-emerald-600" href="<?= dashboardEscape($calendarMonthUrl . $calendarNextMonth . '#calendar-grid') ?>" aria-label="Next month">›</a>
                </div>
            </div>
            <div class="grid grid-cols-7 text-center text-[11px] font-medium text-slate-500">
                <?php foreach ([['Sun', 7], ['Mon', 1], ['Tue', 2], ['Wed', 3], ['Thu', 4], ['Fri', 5], ['Sat', 6]] as [$weekdayName, $weekdayNumber]): ?>
                    <span class="py-2 <?= dashboardEscape(($weekdayColors[$weekdayNumber] ?? $weekendColors)['text']) ?>"><?= $weekdayName ?></span>
                <?php endforeach; ?>
            </div>
            <div class="grid grid-cols-7 gap-1">
                <?php for ($dayOffset = 0; $dayOffset < $calendarCellCount; $dayOffset++): ?>
                    <?php
                        $calendarDate = $calendarGridStart->modify('+' . $dayOffset . ' days');
                        $calendarDateValue = $calendarDate->format('Y-m-d');
                        $datePrograms = $calendarProgramsByDate[$calendarDateValue] ?? [];
                        $dateAppointments = $calendarAppointmentsByDate[$calendarDateValue] ?? [];
                        $weekdayStyle = $weekdayColors[(int) $calendarDate->format('N')] ?? $weekendColors;
                        $isCurrentMonth = $calendarDate->format('Y-m') === $calendarMonth->format('Y-m');
                        $isSelectedDate = $calendarDateValue === $selectedCalendarDateValue;
                        $unavailableReason = calendarDateUnavailableReason($calendarDateValue, $calendarClosures);
                        $dateProgramColors = [];
                        foreach ($datePrograms as $dateProgram) {
                            $dateProgramColors[(int) $dateProgram['programId']] = wellnessProgramColorForTitle($dateProgram['title'], $dateProgram['colorHex'] ?? null);
                        }
                        $dayClasses = $unavailableReason !== null
                            ? ($unavailableReason === 'Sunday'
                                ? 'border-slate-200 bg-slate-100 text-slate-500 cursor-not-allowed'
                                : 'border-red-300 bg-red-50 text-red-700 cursor-not-allowed')
                            : ($isSelectedDate ? $weekdayStyle['selected'] : 'border-transparent bg-white ' . $weekdayStyle['text'] . ' hover:border-slate-200 hover:bg-slate-50');
                        $dayHref = $calendarMonthUrl . $calendarDate->format('Y-m') . '&date=' . $calendarDateValue . '#selected-day-details';
                    ?>
                    <?php if ($unavailableReason !== null): ?>
                        <span class="flex min-h-[3.55rem] flex-col items-center rounded-lg border px-1 py-1.5 text-xs <?= dashboardEscape($dayClasses) ?> <?= $isCurrentMonth ? '' : 'opacity-40' ?>" aria-label="<?= dashboardEscape($calendarDate->format('F j, Y') . ' — ' . $unavailableReason) ?>" aria-disabled="true">
                            <span class="font-semibold"><?= dashboardEscape($calendarDate->format('j')) ?></span>
                            <span class="mt-1 h-1.5 w-1.5 rounded-full <?= $unavailableReason === 'Sunday' ? 'bg-slate-400' : 'bg-red-600' ?>" aria-hidden="true"></span>
                        </span>
                    <?php else: ?>
                        <a href="<?= dashboardEscape($dayHref) ?>" class="flex min-h-[3.55rem] flex-col items-center rounded-lg border px-1 py-1.5 text-xs <?= dashboardEscape($dayClasses) ?> <?= $isCurrentMonth ? '' : 'opacity-40' ?> focus-visible:outline focus-visible:outline-2 focus-visible:outline-emerald-600" aria-label="<?= dashboardEscape($calendarDate->format('F j, Y')) ?><?= count($datePrograms) ? ', ' . count($datePrograms) . ' programs' : '' ?><?= count($dateAppointments) ? ', ' . count($dateAppointments) . ' appointments' : '' ?>">
                            <span class="font-semibold"><?= dashboardEscape($calendarDate->format('j')) ?></span>
                            <span class="mt-1 flex min-h-1.5 items-center justify-center gap-0.5">
                                <?php foreach ($dateProgramColors as $programColor): ?><span class="h-1.5 w-1.5 rounded-full" style="background-color: <?= dashboardEscape($programColor) ?>" aria-hidden="true"></span><?php endforeach; ?>
                                <?php if ($dateAppointments): ?><span class="h-1.5 w-1.5 rounded-full bg-blue-500" aria-hidden="true"></span><?php endif; ?>
                            </span>
                        </a>
                    <?php endif; ?>
                <?php endfor; ?>
            </div>
        </div>
        <section id="selected-day-details" class="rounded-xl border border-slate-200 bg-slate-50/70 p-4" aria-live="polite">
            <h3 class="font-semibold text-slate-800"><?= dashboardEscape($selectedCalendarDate->format('l, F j, Y')) ?></h3>
            <h4 class="mt-4 text-sm font-semibold text-slate-800">Appointments scheduled</h4>
            <?php if (!$selectedCalendarAppointments): ?>
                <p class="mt-2 rounded-lg bg-white px-3 py-3 text-center text-sm text-slate-500">No appointments scheduled for this date.</p>
            <?php else: ?>
                <ul class="mt-2 space-y-2">
                    <?php foreach ($selectedCalendarAppointments as $appointment): ?>
                        <?php $appointmentTime = new DateTimeImmutable($appointment['dateTime']); ?>
                        <li class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm"><span class="font-semibold"><?= dashboardEscape($appointment['patientName']) ?></span><span class="text-slate-500"> · <?= dashboardEscape($appointmentTime->format('g:i A')) ?></span><span class="mt-1 inline-block rounded-full bg-amber-50 px-2 py-0.5 text-xs font-semibold text-amber-700"><?= dashboardEscape($appointment['status']) ?></span></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <div class="mt-4 border-t border-slate-200 pt-4">
                <h4 class="font-bold">Health programs</h4>
                <p class="mt-1 text-xs text-slate-500"><?= count($selectedCalendarPrograms) ?> <?= count($selectedCalendarPrograms) === 1 ? 'program' : 'programs' ?> scheduled</p>
            </div>
            <?php if (!$selectedCalendarPrograms): ?>
                <p class="mt-3 rounded-lg bg-white px-3 py-3 text-center text-sm text-slate-500">No health programs scheduled for this date.</p>
            <?php else: ?>
                <div class="mt-3 space-y-3">
                    <?php foreach ($selectedCalendarPrograms as $programEvent): ?>
                        <?php
                            $eventColor = wellnessProgramColorForTitle($programEvent['title'], $programEvent['colorHex'] ?? null);
                            $eventEditable = new DateTimeImmutable($programEvent['eventDate'] . ' ' . $programEvent['startTime']) > new DateTimeImmutable('now');
                        ?>
                        <article class="rounded-lg border p-3" style="border-color: <?= dashboardEscape($eventColor) ?>; background-color: <?= dashboardEscape($eventColor . '14') ?>">
                            <p class="text-xs font-semibold text-slate-700"><?= dashboardEscape(date('g:i A', strtotime($programEvent['startTime'])) . '–' . date('g:i A', strtotime($programEvent['endTime']))) ?></p>
                            <h5 class="mt-1 font-bold text-slate-900"><?= dashboardEscape($programEvent['title']) ?></h5>
                            <p class="mt-1 text-xs font-medium text-slate-600"><?= dashboardEscape($programEvent['category']) ?></p>
                            <?php if (!empty($programEvent['description'])): ?><p class="mt-2 text-sm leading-5 text-slate-700"><?= dashboardEscape($programEvent['description']) ?></p><?php endif; ?>
                            <?php if (!empty($programEvent['location'])): ?><p class="mt-2 text-xs text-slate-600"><?= dashboardEscape($programEvent['location']) ?></p><?php endif; ?>
                            <details class="mt-3 rounded-lg border border-white/80 bg-white/70 p-2.5">
                                <summary class="cursor-pointer text-xs font-semibold text-emerald-900">Manage program date</summary>
                                <?php if ($eventEditable): ?>
                                    <form method="post" action="<?= dashboardEscape($calendarDashboardPath) ?>?page=schedule&amp;month=<?= dashboardEscape($calendarMonth->format('Y-m')) ?>&amp;date=<?= dashboardEscape($selectedCalendarDateValue) ?>#health-program-calendar" class="mt-3 space-y-2">
                                        <input type="hidden" name="csrf_token" value="<?= dashboardEscape($_SESSION['dashboard_csrf']) ?>">
                                        <input type="hidden" name="update_program_schedule" value="1">
                                        <input type="hidden" name="schedule_id" value="<?= (int) $programEvent['eventId'] ?>">
                                        <input type="hidden" name="return_page" value="schedule">
                                        <input type="hidden" name="return_month" value="<?= dashboardEscape($calendarMonth->format('Y-m')) ?>">
                                        <input type="hidden" name="return_date" value="<?= dashboardEscape($selectedCalendarDateValue) ?>">
                                        <label class="block text-xs font-medium text-slate-700">Program<select name="program_id" required class="mt-1 block w-full rounded-md border border-slate-200 bg-white px-2 py-1.5 text-xs"><?php foreach ($availablePrograms as $availableProgram): ?><option value="<?= (int) $availableProgram['programId'] ?>" <?= (int) $availableProgram['programId'] === (int) $programEvent['programId'] ? 'selected' : '' ?>><?= dashboardEscape($availableProgram['title']) ?></option><?php endforeach; ?></select></label>
                                        <label class="block text-xs font-medium text-slate-700">Date<input type="date" name="event_date" min="<?= dashboardEscape(date('Y-m-d')) ?>" value="<?= dashboardEscape($programEvent['eventDate']) ?>" required data-holiday-picker class="mt-1 block w-full rounded-md border border-slate-200 bg-white px-2 py-1.5 text-xs"></label>
                                        <div class="grid grid-cols-2 gap-2">
                                            <label class="text-xs font-medium text-slate-700">Start<input type="time" name="start_time" value="<?= dashboardEscape(substr($programEvent['startTime'], 0, 5)) ?>" required class="mt-1 block w-full rounded-md border border-slate-200 bg-white px-2 py-1.5 text-xs"></label>
                                            <label class="text-xs font-medium text-slate-700">End<input type="time" name="end_time" value="<?= dashboardEscape(substr($programEvent['endTime'], 0, 5)) ?>" required class="mt-1 block w-full rounded-md border border-slate-200 bg-white px-2 py-1.5 text-xs"></label>
                                        </div>
                                        <label class="block text-xs font-medium text-slate-700">Category<select name="category" required class="mt-1 block w-full rounded-md border border-slate-200 bg-white px-2 py-1.5 text-xs"><?php foreach ($programCategories as $category): ?><option value="<?= dashboardEscape($category) ?>" <?= $category === $programEvent['category'] ? 'selected' : '' ?>><?= dashboardEscape($category) ?></option><?php endforeach; ?></select></label>
                                        <label class="block text-xs font-medium text-slate-700">Location<input type="text" name="location" maxlength="180" value="<?= dashboardEscape($programEvent['location'] ?? '') ?>" class="mt-1 block w-full rounded-md border border-slate-200 bg-white px-2 py-1.5 text-xs"></label>
                                        <button type="submit" class="w-full rounded-md bg-emerald-800 px-3 py-2 text-xs font-semibold text-white">Save changes</button>
                                    </form>
                                <?php else: ?>
                                    <p class="mt-2 text-xs text-slate-600">Past program dates can no longer be edited.</p>
                                <?php endif; ?>
                                <form method="post" action="<?= dashboardEscape($calendarDashboardPath) ?>?page=schedule&amp;month=<?= dashboardEscape($calendarMonth->format('Y-m')) ?>&amp;date=<?= dashboardEscape($selectedCalendarDateValue) ?>#health-program-calendar" class="mt-2" onsubmit="return confirm('Delete this scheduled program date?');">
                                    <input type="hidden" name="csrf_token" value="<?= dashboardEscape($_SESSION['dashboard_csrf']) ?>">
                                    <input type="hidden" name="delete_program_schedule" value="1">
                                    <input type="hidden" name="schedule_id" value="<?= (int) $programEvent['eventId'] ?>">
                                    <input type="hidden" name="return_page" value="schedule">
                                    <input type="hidden" name="return_month" value="<?= dashboardEscape($calendarMonth->format('Y-m')) ?>">
                                    <input type="hidden" name="return_date" value="<?= dashboardEscape($selectedCalendarDateValue) ?>">
                                    <button type="submit" class="w-full rounded-md border border-rose-200 px-3 py-2 text-xs font-semibold text-rose-700">Delete program date</button>
                                </form>
                            </details>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>
</section>
