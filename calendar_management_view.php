<?php
$calendarManagementPath = $role === 'staff' ? 'staff_dashboard.php' : 'admin_dashboard.php';
$calendarManagementMonthValue = is_string($_GET['month'] ?? null) ? $_GET['month'] : '';
$calendarManagementMonthIsValid = preg_match('/^\d{4}-\d{2}$/', $calendarManagementMonthValue) === 1;
$calendarManagementParsedMonth = $calendarManagementMonthIsValid
    ? DateTimeImmutable::createFromFormat('!Y-m-d', $calendarManagementMonthValue . '-01')
    : false;
$calendarManagementMonthErrors = DateTimeImmutable::getLastErrors();
$calendarManagementMonthIsValid = $calendarManagementParsedMonth &&
    ($calendarManagementMonthErrors === false || ($calendarManagementMonthErrors['warning_count'] === 0 && $calendarManagementMonthErrors['error_count'] === 0)) &&
    $calendarManagementParsedMonth->format('Y-m') === $calendarManagementMonthValue;
$calendarManagementMonth = $calendarManagementMonthIsValid
    ? $calendarManagementParsedMonth
    : new DateTimeImmutable('first day of this month');
$calendarManagementGridStart = $calendarManagementMonth->modify(
    '-' . (int) $calendarManagementMonth->format('w') . ' days'
);
$calendarManagementCellCount = (int) (
    ceil(((int) $calendarManagementMonth->format('w') + (int) $calendarManagementMonth->format('t')) / 7) * 7
);
$calendarManagementClosures = $db->query(
    'SELECT closureDate, closureName
     FROM CalendarClosure
     ORDER BY closureDate ASC
     LIMIT 500'
)->fetchAll();
$calendarManagementClosureMap = calendarClosureMap(
    $db,
    $calendarManagementGridStart->format('Y-m-d'),
    $calendarManagementGridStart->modify('+' . ($calendarManagementCellCount - 1) . ' days')->format('Y-m-d')
);
$calendarManagementPreviousMonth = $calendarManagementMonth->modify('-1 month')->format('Y-m');
$calendarManagementNextMonth = $calendarManagementMonth->modify('+1 month')->format('Y-m');
?>
<section class="mb-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
    <div class="mb-5">
        <h1 class="text-xl font-bold text-slate-900">Calendar management</h1>
        <p class="mt-1 text-sm text-slate-500">Manage special dates when appointments cannot be scheduled. Sundays and Philippine holidays are blocked automatically.</p>
    </div>
    <?php if ($calendarManagementSuccess): ?>
        <p class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" role="status">Calendar closure saved.</p>
    <?php endif; ?>
    <?php if ($calendarManagementError !== ''): ?>
        <p class="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800" role="alert"><?= dashboardEscape($calendarManagementError) ?></p>
    <?php endif; ?>
    <div class="mb-4 flex flex-wrap gap-3 text-xs text-slate-600">
        <span class="inline-flex items-center gap-2"><span class="h-2.5 w-2.5 rounded-full bg-red-500"></span>Holiday / special closure</span>
        <span class="inline-flex items-center gap-2"><span class="h-2.5 w-2.5 rounded-full bg-slate-300"></span>Sunday (closed)</span>
    </div>
    <div class="grid grid-cols-1 gap-5 lg:grid-cols-[minmax(0,1fr)_minmax(300px,0.9fr)]">
        <section class="rounded-xl border border-slate-200 p-4">
            <div class="mb-3 flex items-center justify-between gap-2">
                <h2 class="font-bold"><?= dashboardEscape($calendarManagementMonth->format('F Y')) ?></h2>
                <div class="flex items-center gap-1.5">
                    <a href="<?= dashboardEscape($calendarManagementPath) ?>?page=calendar_management&amp;month=<?= dashboardEscape($calendarManagementPreviousMonth) ?>" class="flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 hover:bg-slate-50" aria-label="Previous month">‹</a>
                    <a href="<?= dashboardEscape($calendarManagementPath) ?>?page=calendar_management" class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold hover:bg-slate-50">Today</a>
                    <a href="<?= dashboardEscape($calendarManagementPath) ?>?page=calendar_management&amp;month=<?= dashboardEscape($calendarManagementNextMonth) ?>" class="flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 hover:bg-slate-50" aria-label="Next month">›</a>
                </div>
            </div>
            <div class="grid grid-cols-7 text-center text-[11px] font-medium text-slate-500">
                <?php foreach (['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as $weekday): ?><span class="py-2"><?= $weekday ?></span><?php endforeach; ?>
            </div>
            <div class="grid grid-cols-7 gap-1">
                <?php for ($dayOffset = 0; $dayOffset < $calendarManagementCellCount; $dayOffset++): ?>
                    <?php
                        $managementDate = $calendarManagementGridStart->modify('+' . $dayOffset . ' days');
                        $managementDateValue = $managementDate->format('Y-m-d');
                        $managementReason = calendarDateUnavailableReason($managementDateValue, $calendarManagementClosureMap);
                        $managementIsSunday = $managementReason === 'Sunday';
                        $managementIsCurrentMonth = $managementDate->format('Y-m') === $calendarManagementMonth->format('Y-m');
                        $managementDateClass = $managementIsSunday
                            ? 'border-slate-200 bg-slate-100 text-slate-500'
                            : ($managementReason !== null
                                ? 'border-red-300 bg-red-50 text-red-700'
                                : 'border-slate-200 bg-white text-slate-700');
                    ?>
                    <div class="flex min-h-[3.1rem] flex-col items-center rounded-lg border px-1 py-1.5 text-xs <?= $managementDateClass ?> <?= $managementIsCurrentMonth ? '' : 'opacity-40' ?>"
                         title="<?= dashboardEscape($managementReason ?? $managementDate->format('F j, Y')) ?>"
                         aria-label="<?= dashboardEscape($managementDate->format('F j, Y')) ?><?= $managementReason ? ', ' . dashboardEscape($managementReason) : '' ?>">
                        <span class="font-semibold"><?= dashboardEscape($managementDate->format('j')) ?></span>
                        <?php if ($managementReason !== null): ?><span class="mt-1 h-1.5 w-1.5 rounded-full <?= $managementIsSunday ? 'bg-slate-400' : 'bg-red-500' ?>"></span><?php endif; ?>
                    </div>
                <?php endfor; ?>
            </div>
        </section>
        <div class="space-y-5">
            <form method="post" action="<?= dashboardEscape($calendarManagementPath) ?>?page=calendar_management" class="rounded-xl border border-slate-200 bg-slate-50 p-4">
                <input type="hidden" name="csrf_token" value="<?= dashboardEscape($_SESSION['dashboard_csrf']) ?>">
                <input type="hidden" name="save_calendar_closure" value="1">
                <h2 class="font-semibold text-slate-900">Add special closure</h2>
                <label class="mt-3 block text-sm font-medium text-slate-700">Date
                    <input type="date" name="closure_date" required class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2">
                </label>
                <label class="mt-3 block text-sm font-medium text-slate-700">Reason / holiday name
                    <input type="text" name="closure_name" maxlength="120" required placeholder="e.g. Special non-working day" class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2">
                </label>
                <button type="submit" class="mt-4 rounded-lg bg-emerald-800 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-900">Add closure</button>
            </form>
            <section class="rounded-xl border border-slate-200 p-4">
                <h2 class="font-semibold text-slate-900">Managed special closures</h2>
                <?php if (!$calendarManagementClosures): ?>
                    <p class="mt-3 rounded-lg bg-slate-50 px-3 py-4 text-sm text-slate-500">No special closures have been added.</p>
                <?php else: ?>
                    <ul class="mt-3 max-h-[28rem] space-y-3 overflow-y-auto">
                        <?php foreach ($calendarManagementClosures as $managedClosure): ?>
                            <li class="rounded-lg border border-slate-200 p-3">
                                <form method="post" action="<?= dashboardEscape($calendarManagementPath) ?>?page=calendar_management" class="grid grid-cols-1 gap-2 sm:grid-cols-[1fr_1.2fr_auto] sm:items-end">
                                    <input type="hidden" name="csrf_token" value="<?= dashboardEscape($_SESSION['dashboard_csrf']) ?>">
                                    <input type="hidden" name="save_calendar_closure" value="1">
                                    <input type="hidden" name="original_date" value="<?= dashboardEscape($managedClosure['closureDate']) ?>">
                                    <label class="text-xs font-medium text-slate-600">Date
                                        <input type="date" name="closure_date" value="<?= dashboardEscape($managedClosure['closureDate']) ?>" required class="mt-1 block w-full rounded-md border border-slate-300 px-2 py-2 text-sm">
                                    </label>
                                    <label class="text-xs font-medium text-slate-600">Reason
                                        <input type="text" name="closure_name" value="<?= dashboardEscape($managedClosure['closureName']) ?>" maxlength="120" required class="mt-1 block w-full rounded-md border border-slate-300 px-2 py-2 text-sm">
                                    </label>
                                    <button type="submit" class="rounded-md border border-emerald-700 px-3 py-2 text-xs font-semibold text-emerald-800 hover:bg-emerald-50">Save</button>
                                </form>
                                <form method="post" action="<?= dashboardEscape($calendarManagementPath) ?>?page=calendar_management" class="mt-2 text-right" onsubmit="return confirm('Remove this special closure?');">
                                    <input type="hidden" name="csrf_token" value="<?= dashboardEscape($_SESSION['dashboard_csrf']) ?>">
                                    <input type="hidden" name="delete_calendar_closure" value="1">
                                    <input type="hidden" name="closure_date" value="<?= dashboardEscape($managedClosure['closureDate']) ?>">
                                    <button type="submit" class="rounded-md border border-rose-200 px-3 py-1.5 text-xs font-semibold text-rose-700 hover:bg-rose-50">Delete</button>
                                </form>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <?php if (count($calendarManagementClosures) === 500): ?><p class="mt-3 text-xs text-slate-500">Showing the first 500 closures.</p><?php endif; ?>
                <?php endif; ?>
            </section>
        </div>
    </div>
</section>
