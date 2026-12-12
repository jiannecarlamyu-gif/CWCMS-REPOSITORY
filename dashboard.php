<?php
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

require_once __DIR__ . '/database.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.gc_maxlifetime', (string) (30 * 24 * 60 * 60));
    session_set_cookie_params([
        'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Lax',
    ]);
    session_start();
}

if (!empty($_SESSION['remember_me'])) {
    $cookie = session_get_cookie_params();
    setcookie(session_name(), session_id(), [
        'expires' => time() + (30 * 24 * 60 * 60),
        'path' => $cookie['path'],
        'domain' => $cookie['domain'],
        'secure' => $cookie['secure'],
        'httponly' => $cookie['httponly'],
        'samesite' => $cookie['samesite'] ?? 'Lax',
    ]);
}

$roleTables = [
    'staff' => 'Staff',
    'administrator' => 'Administrator',
];
$roleLabels = [
    'staff' => 'Staff',
    'administrator' => 'Administrator',
];

$accountId = (int) ($_SESSION['accountId'] ?? 0);
$role = (string) ($_SESSION['role'] ?? '');
if ($accountId <= 0 || !isset($roleTables[$role])) {
    header('Location: login.php');
    exit;
}

$statement = $db->prepare(
    'SELECT ua.fullName
     FROM UserAccount ua
     INNER JOIN `' . $roleTables[$role] . '` role_record
         ON role_record.accountId = ua.accountId
     WHERE ua.accountId = ?
     LIMIT 1'
);
$statement->execute([$accountId]);
$account = $statement->fetch();

if (!$account) {
    $_SESSION = [];
    session_destroy();
    header('Location: login.php');
    exit;
}

if (empty($_SESSION['dashboard_csrf'])) {
    $_SESSION['dashboard_csrf'] = bin2hex(random_bytes(32));
}
$_SESSION['fullName'] = $account['fullName'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($roleLabels[$role], ENT_QUOTES, 'UTF-8') ?> Dashboard | Culianan Wellness Center</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-stone-50 text-slate-800">
    <header class="border-b bg-white">
        <div class="mx-auto flex max-w-5xl items-center justify-between gap-4 px-5 py-4">
            <a href="index.php" class="flex items-center gap-3 font-bold text-emerald-900">
                <span class="flex h-11 w-11 shrink-0 items-center justify-center overflow-hidden rounded-full bg-white" aria-hidden="true">
                    <img src="zamboanga-city-seal.png" alt="" class="h-full w-full object-contain">
                </span>
                <span>Culianan Wellness Center</span>
            </a>
            <form action="logout.php" method="post">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['dashboard_csrf'], ENT_QUOTES, 'UTF-8') ?>">
                <button type="submit" class="rounded-lg border border-emerald-800 px-4 py-2 text-sm font-semibold text-emerald-800 hover:bg-emerald-50">
                    Sign out
                </button>
            </form>
        </div>
    </header>
    <main class="mx-auto max-w-5xl px-5 py-10">
        <section class="rounded-2xl bg-emerald-950 bg-cover bg-center p-6 text-white sm:p-8"
                 style="background-image: linear-gradient(90deg, rgba(2, 44, 34, 0.82) 0%, rgba(2, 44, 34, 0.58) 55%, rgba(2, 44, 34, 0.3) 100%), url('Image2.png');">
            <p class="text-sm font-semibold text-emerald-100"><?= htmlspecialchars($roleLabels[$role], ENT_QUOTES, 'UTF-8') ?> account</p>
            <h1 class="mt-2 text-2xl font-bold sm:text-3xl">Welcome, <?= htmlspecialchars($account['fullName'], ENT_QUOTES, 'UTF-8') ?>!</h1>
            <p class="mt-3 text-sm leading-6 text-emerald-50">You are signed in to Culianan Wellness Center.</p>
        </section>
    </main>
</body>
</html>
