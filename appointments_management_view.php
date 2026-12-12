<?php
$appointmentManagementPath = $role === 'staff' ? 'staff_dashboard.php' : 'admin_dashboard.php';
?>
<section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-lg font-bold">Patient appointments</h2>
            <p class="mt-1 text-sm text-slate-500">Update an appointment time or status below.</p>
        </div>
        <div class="flex rounded-lg border border-slate-200 p-1" role="group" aria-label="Appointment display">
            <button type="button" data-appointment-view="cards" aria-pressed="true" class="rounded-md bg-emerald-800 px-3 py-1.5 text-xs font-semibold text-white">Cards</button>
            <button type="button" data-appointment-view="table" aria-pressed="false" class="rounded-md px-3 py-1.5 text-xs font-semibold text-slate-600 hover:bg-slate-100">Table</button>
        </div>
    </div>
    <?php if (empty($appointments)): ?>
        <p class="rounded-xl bg-slate-50 px-4 py-6 text-center text-sm text-slate-500">No appointments have been scheduled.</p>
    <?php else: ?>
        <div data-appointment-cards class="space-y-3">
            <?php foreach ($appointments as $appointment): ?>
                <?php
                    $appointmentDateInput = (new DateTimeImmutable($appointment['dateTime']))->format('Y-m-d\TH:i');
                    $appointmentFormId = 'appointment-update-' . (int) $appointment['scheduleId'];
                    $appointmentDeleteFormId = 'appointment-delete-' . (int) $appointment['scheduleId'];
                ?>
                <article class="rounded-xl border border-slate-200 p-4">
                    <form id="<?= dashboardEscape($appointmentFormId) ?>" method="post" action="<?= dashboardEscape($appointmentManagementPath) ?>?page=appointments">
                        <input type="hidden" name="csrf_token" value="<?= dashboardEscape($_SESSION['dashboard_csrf']) ?>">
                        <input type="hidden" name="update_appointment" value="1">
                        <input type="hidden" name="schedule_id" value="<?= (int) $appointment['scheduleId'] ?>">
                    </form>
                    <form id="<?= dashboardEscape($appointmentDeleteFormId) ?>" method="post" action="<?= dashboardEscape($appointmentManagementPath) ?>?page=appointments" onsubmit="return confirm('Delete this appointment?');">
                        <input type="hidden" name="csrf_token" value="<?= dashboardEscape($_SESSION['dashboard_csrf']) ?>">
                        <input type="hidden" name="delete_appointment" value="1">
                        <input type="hidden" name="schedule_id" value="<?= (int) $appointment['scheduleId'] ?>">
                    </form>
                    <div class="grid grid-cols-1 gap-3 md:grid-cols-[1fr_1fr_1fr_auto] md:items-end">
                        <div>
                            <p class="text-sm font-semibold text-slate-900"><?= dashboardEscape($appointment['patientName']) ?></p>
                            <p class="mt-1 text-xs text-slate-500">Patient ID: <?= dashboardEscape($appointment['patientId']) ?><?= $appointment['contactNo'] ? ' · ' . dashboardEscape($appointment['contactNo']) : '' ?></p>
                        </div>
                        <label class="text-xs font-semibold text-slate-600">Date and time
                            <input form="<?= dashboardEscape($appointmentFormId) ?>" type="datetime-local" name="appointment_datetime" required value="<?= dashboardEscape($appointmentDateInput) ?>" data-appointment-date data-original-value="<?= dashboardEscape($appointmentDateInput) ?>" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm font-normal text-slate-800">
                        </label>
                        <label class="text-xs font-semibold text-slate-600">Status
                            <select form="<?= dashboardEscape($appointmentFormId) ?>" name="status" required class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-normal text-slate-800">
                                <?php foreach ($appointmentStatuses as $status): ?>
                                    <option value="<?= dashboardEscape($status) ?>" <?= $appointment['status'] === $status ? 'selected' : '' ?>><?= dashboardEscape($status) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <div class="flex gap-2">
                            <button form="<?= dashboardEscape($appointmentFormId) ?>" type="submit" class="rounded-lg border border-emerald-800 px-4 py-2 text-sm font-semibold text-emerald-800 hover:bg-emerald-50">Save</button>
                            <button form="<?= dashboardEscape($appointmentDeleteFormId) ?>" type="submit" class="rounded-lg border border-rose-200 px-3 py-2 text-xs font-semibold text-rose-700 hover:bg-rose-50">Delete</button>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>

        <div hidden>
            <?php foreach ($appointments as $appointment): ?>
                <?php
                    $appointmentTableFormId = 'appointment-table-update-' . (int) $appointment['scheduleId'];
                    $appointmentTableDeleteFormId = 'appointment-table-delete-' . (int) $appointment['scheduleId'];
                ?>
                <form id="<?= dashboardEscape($appointmentTableFormId) ?>" method="post" action="<?= dashboardEscape($appointmentManagementPath) ?>?page=appointments">
                    <input type="hidden" name="csrf_token" value="<?= dashboardEscape($_SESSION['dashboard_csrf']) ?>">
                    <input type="hidden" name="update_appointment" value="1">
                    <input type="hidden" name="schedule_id" value="<?= (int) $appointment['scheduleId'] ?>">
                </form>
                <form id="<?= dashboardEscape($appointmentTableDeleteFormId) ?>" method="post" action="<?= dashboardEscape($appointmentManagementPath) ?>?page=appointments" onsubmit="return confirm('Delete this appointment?');">
                    <input type="hidden" name="csrf_token" value="<?= dashboardEscape($_SESSION['dashboard_csrf']) ?>">
                    <input type="hidden" name="delete_appointment" value="1">
                    <input type="hidden" name="schedule_id" value="<?= (int) $appointment['scheduleId'] ?>">
                </form>
            <?php endforeach; ?>
        </div>
        <div data-appointment-table hidden class="overflow-x-auto">
            <table class="w-full min-w-[820px] text-left text-sm">
                <thead class="text-xs uppercase tracking-wide text-slate-500">
                    <tr class="border-b border-slate-200">
                        <th class="px-3 py-3">Patient</th>
                        <th class="px-3 py-3">Patient ID / contact</th>
                        <th class="px-3 py-3">Date and time</th>
                        <th class="px-3 py-3">Status</th>
                        <th class="px-3 py-3">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php foreach ($appointments as $appointment): ?>
                        <?php
                            $appointmentDateInput = (new DateTimeImmutable($appointment['dateTime']))->format('Y-m-d\TH:i');
                            $appointmentFormId = 'appointment-table-update-' . (int) $appointment['scheduleId'];
                            $appointmentDeleteFormId = 'appointment-table-delete-' . (int) $appointment['scheduleId'];
                        ?>
                        <tr>
                            <td class="px-3 py-3 font-semibold"><?= dashboardEscape($appointment['patientName']) ?></td>
                            <td class="px-3 py-3 text-xs text-slate-600"><?= dashboardEscape($appointment['patientId']) ?><?= $appointment['contactNo'] ? '<span class="block">' . dashboardEscape($appointment['contactNo']) . '</span>' : '' ?></td>
                            <td class="px-3 py-3">
                                <input form="<?= dashboardEscape($appointmentFormId) ?>" type="datetime-local" name="appointment_datetime" required value="<?= dashboardEscape($appointmentDateInput) ?>" data-appointment-date data-original-value="<?= dashboardEscape($appointmentDateInput) ?>" class="rounded-lg border border-slate-300 px-2 py-1.5 text-xs">
                            </td>
                            <td class="px-3 py-3">
                                <select form="<?= dashboardEscape($appointmentFormId) ?>" name="status" required class="rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs">
                                    <?php foreach ($appointmentStatuses as $status): ?>
                                        <option value="<?= dashboardEscape($status) ?>" <?= $appointment['status'] === $status ? 'selected' : '' ?>><?= dashboardEscape($status) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                            <td class="whitespace-nowrap px-3 py-3">
                                <button form="<?= dashboardEscape($appointmentFormId) ?>" type="submit" class="rounded-lg border border-emerald-800 px-3 py-1.5 text-xs font-semibold text-emerald-800 hover:bg-emerald-50">Save</button>
                                <button form="<?= dashboardEscape($appointmentDeleteFormId) ?>" type="submit" class="ml-1 rounded-lg border border-rose-200 px-3 py-1.5 text-xs font-semibold text-rose-700 hover:bg-rose-50">Delete</button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if (count($appointments) === 200): ?>
            <p class="mt-4 text-xs text-slate-500">Showing the latest 200 appointments.</p>
        <?php endif; ?>
    <?php endif; ?>
</section>
