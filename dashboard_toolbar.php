<?php
$toolbarEscape ??= static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$toolbarRoleLabel ??= 'Dashboard';
$toolbarPageLabel ??= 'Dashboard';
$toolbarFullName ??= 'Wellness Center User';
$toolbarActionUrl ??= 'dashboard.php';
$toolbarNotificationsUrl ??= $toolbarActionUrl;
$toolbarNotifications ??= [];
$toolbarUnreadCount = isset($toolbarUnreadCount) ? (int) $toolbarUnreadCount : 0;

$toolbarInitials = '';
foreach (preg_split('/\s+/', trim((string) $toolbarFullName)) ?: [] as $namePart) {
    if ($namePart !== '') {
        $toolbarInitials .= mb_strtoupper(mb_substr($namePart, 0, 1));
    }
}
$toolbarInitials = mb_substr($toolbarInitials !== '' ? $toolbarInitials : 'CW', 0, 2);
?>
<header class="-mx-5 -mt-5 mb-8 border-b border-slate-200 bg-white px-5 py-4 md:-mx-8 md:-mt-8 md:px-8">
    <div class="flex min-h-12 flex-wrap items-center justify-between gap-3">
        <div class="flex min-w-0 items-center gap-3">
            <button type="button"
                    data-mobile-sidebar-toggle
                    aria-controls="dashboard-sidebar"
                    aria-expanded="false"
                    aria-label="Open navigation menu"
                    class="dashboard-mobile-sidebar-toggle h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-700 transition hover:bg-slate-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-emerald-600 md:hidden">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                    <path d="M4 6h16M4 12h16M4 18h16" stroke-linecap="round"></path>
                </svg>
            </button>
            <nav class="min-w-0 text-sm" aria-label="Breadcrumb">
                <ol class="flex items-center gap-2">
                    <li class="text-slate-500"><?= $toolbarEscape($toolbarRoleLabel) ?></li>
                    <li class="text-slate-300" aria-hidden="true">/</li>
                    <li class="truncate font-semibold text-slate-900" aria-current="page"><?= $toolbarEscape($toolbarPageLabel) ?></li>
                </ol>
            </nav>
        </div>

        <div class="ml-auto flex items-center gap-2 sm:gap-3">
            <div class="relative w-[min(48vw,18rem)] sm:w-64 lg:w-72">
                <label for="dashboard-search" class="sr-only">Search dashboard</label>
                <div class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-slate-500" aria-hidden="true">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <circle cx="10.8" cy="10.8" r="6.8"></circle>
                        <path d="m16 16 4.2 4.2" stroke-linecap="round"></path>
                    </svg>
                </div>
                <input id="dashboard-search"
                       type="search"
                       autocomplete="off"
                       placeholder="Search anything..."
                       aria-label="Search patients, appointments, programs, and records"
                       aria-controls="dashboard-search-results"
                       aria-expanded="false"
                       data-search-url="dashboard_search.php"
                       class="h-10 w-full rounded-xl border border-slate-200 bg-slate-50 pl-10 pr-3 text-sm text-slate-800 outline-none transition placeholder:text-slate-500 focus:border-emerald-500 focus:bg-white focus:ring-2 focus:ring-emerald-100">
                <div id="dashboard-search-results"
                     class="absolute right-0 top-full z-50 mt-2 hidden max-h-[min(70vh,28rem)] w-[min(90vw,24rem)] overflow-y-auto rounded-xl border border-slate-200 bg-white py-2 shadow-xl"
                     role="listbox"
                     aria-label="Search results">
                </div>
            </div>

            <details class="relative" data-notification-menu>
                <summary class="relative flex h-10 w-10 cursor-pointer list-none items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-700 transition hover:bg-slate-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-emerald-600 [&::-webkit-details-marker]:hidden"
                         aria-label="Open notifications">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9" stroke-linecap="round" stroke-linejoin="round"></path>
                        <path d="M10 21h4" stroke-linecap="round"></path>
                    </svg>
                    <?php if ($toolbarUnreadCount > 0): ?>
                        <span class="absolute -right-1 -top-1 flex h-[18px] min-w-[18px] items-center justify-center rounded-full bg-red-600 px-1 text-[10px] font-bold leading-none text-white"
                              data-unread-indicator
                              aria-label="<?= (int) $toolbarUnreadCount ?> unread notifications">
                            <?= $toolbarUnreadCount > 99 ? '99+' : (int) $toolbarUnreadCount ?>
                        </span>
                    <?php endif; ?>
                </summary>

                <section class="fixed left-3 right-3 top-16 z-50 max-h-[calc(100dvh-5rem)] w-auto overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl sm:absolute sm:left-auto sm:right-0 sm:top-auto sm:mt-3 sm:max-h-none sm:w-[min(92vw,30rem)]"
                         aria-label="Notifications">
                    <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-5 py-4">
                        <div>
                            <h2 class="font-semibold text-slate-900">Notifications</h2>
                            <p class="mt-0.5 text-xs text-slate-500" data-unread-summary>
                                <?= $toolbarUnreadCount > 0
                                    ? 'You have ' . (int) $toolbarUnreadCount . ' unread ' . ((int) $toolbarUnreadCount === 1 ? 'message' : 'messages')
                                    : 'You’re all caught up' ?>
                            </p>
                        </div>
                        <a href="<?= $toolbarEscape($toolbarNotificationsUrl) ?>"
                           class="text-xs font-semibold text-emerald-700 hover:text-emerald-900 focus-visible:outline focus-visible:outline-2 focus-visible:outline-emerald-600">
                            View all
                        </a>
                        <?php if ($toolbarUnreadCount > 0): ?>
                            <form method="post" action="<?= $toolbarEscape($toolbarActionUrl) ?>" data-mark-notifications>
                                <input type="hidden" name="csrf_token" value="<?= $toolbarEscape($_SESSION['dashboard_csrf']) ?>">
                                <input type="hidden" name="mark_notifications_read" value="1">
                                <button type="submit" class="text-xs font-semibold text-emerald-700 hover:text-emerald-900 focus-visible:outline focus-visible:outline-2 focus-visible:outline-emerald-600">
                                    Mark all read
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>

                    <p class="hidden px-5 pt-3 text-xs text-slate-600" role="status" data-notification-feedback></p>

                    <?php if (empty($toolbarNotifications)): ?>
                        <p class="px-5 py-8 text-center text-sm text-slate-500">New updates will appear here.</p>
                    <?php else: ?>
                        <ul class="max-h-[calc(100dvh-11rem)] divide-y divide-slate-200 overflow-y-auto overscroll-contain sm:max-h-[min(60vh,24rem)]">
                            <?php foreach ($toolbarNotifications as $notification): ?>
                                <li class="flex gap-3 <?= empty($notification['isRead']) ? 'bg-red-50/40' : 'bg-white' ?>"
                                    data-notification-item>
                                    <a href="<?= $toolbarEscape($toolbarNotificationsUrl) ?>"
                                       class="flex min-w-0 flex-1 gap-3 px-5 py-4 transition hover:bg-red-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-red-600">
                                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl <?= empty($notification['isRead']) ? 'bg-red-50 text-red-700' : 'bg-slate-100 text-slate-600' ?>" aria-hidden="true">
                                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                                <path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9" stroke-linecap="round" stroke-linejoin="round"></path>
                                                <path d="M10 21h4" stroke-linecap="round"></path>
                                            </svg>
                                        </span>
                                        <div class="min-w-0 flex-1">
                                            <p class="break-words text-sm font-semibold text-slate-800" data-notification-message><?= $toolbarEscape($notification['message']) ?></p>
                                            <time class="mt-1 block text-xs text-slate-500" datetime="<?= $toolbarEscape((new DateTimeImmutable($notification['dateSent']))->format(DateTimeInterface::ATOM)) ?>">
                                                <?= $toolbarEscape((new DateTimeImmutable($notification['dateSent']))->format('M j, Y \a\t g:i A')) ?>
                                            </time>
                                        </div>
                                        <?php if (empty($notification['isRead'])): ?>
                                            <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-red-600" aria-label="Unread" data-unread-indicator></span>
                                        <?php endif; ?>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </section>
            </details>

            <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-emerald-800 text-sm font-bold text-white"
                  aria-label="Signed in as <?= $toolbarEscape($toolbarFullName) ?>">
                <?= $toolbarEscape($toolbarInitials) ?>
            </span>
        </div>
    </div>
</header>
<script src="dashboard_toolbar.js?v=<?= (int) filemtime(__DIR__ . '/dashboard_toolbar.js') ?>" defer></script>
<script src="dashboard-sidebar.js?v=<?= (int) filemtime(__DIR__ . '/dashboard-sidebar.js') ?>" defer></script>
