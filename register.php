<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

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

if (empty($_SESSION['register_csrf'])) {
    $_SESSION['register_csrf'] = bin2hex(random_bytes(32));
}

$errors = [];
$firstName = '';
$middleInitial = '';
$surname = '';
$fullName = '';
$email = '';
$birthDate = '';
$contactNo = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? '';
    $firstName = trim((string) ($_POST['firstName'] ?? ''));
    $middleInitial = strtoupper(trim((string) ($_POST['middleInitial'] ?? ''), " \t\n\r\0\x0B."));
    $surname = trim((string) ($_POST['surname'] ?? ''));
    $fullName = trim(implode(' ', array_filter([
        $firstName,
        $middleInitial !== '' ? $middleInitial . '.' : '',
        $surname,
    ])));
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $birthDate = trim((string) ($_POST['birthDate'] ?? ''));
    $contactNo = trim((string) ($_POST['contactNo'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $confirmPassword = (string) ($_POST['confirmPassword'] ?? '');

    if (!is_string($submittedToken) || !hash_equals($_SESSION['register_csrf'], $submittedToken)) {
        $errors[] = 'Your registration session expired. Refresh the page and try again.';
    }
    if ($firstName === '' || mb_strlen($firstName) > 40) {
        $errors[] = 'Enter your first name (up to 40 characters).';
    }
    if ($middleInitial !== '' && (mb_strlen($middleInitial) !== 1 || !preg_match('/\pL/u', $middleInitial))) {
        $errors[] = 'Middle initial must be a single letter.';
    }
    if ($surname === '' || mb_strlen($surname) > 40) {
        $errors[] = 'Enter your surname (up to 40 characters).';
    }
    if (mb_strlen($fullName) > 100) {
        $errors[] = 'Your full name must be 100 characters or fewer.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150) {
        $errors[] = 'Enter a valid email address (up to 150 characters).';
    }

    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $birthDate);
    $dateErrors = DateTimeImmutable::getLastErrors();
    if (!$date || ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0)) || $date->format('Y-m-d') !== $birthDate || $date > new DateTimeImmutable('today')) {
        $errors[] = 'Enter a valid birth date that is not in the future.';
    }
    if ($contactNo !== '' && mb_strlen($contactNo) > 20) {
        $errors[] = 'Contact number must be 20 characters or fewer.';
    }
    if (strlen($password) < 8 || strlen($password) > 72) {
        $errors[] = 'Password must be between 8 and 72 characters.';
    } elseif (preg_match('/[^a-zA-Z0-9\s]/', $password) !== 1) {
        $errors[] = 'Password must include at least one special character.';
    }
    if ($password !== $confirmPassword) {
        $errors[] = 'Passwords do not match.';
    }

    if (!$errors) {
        try {
            $checkEmail = $db->prepare('SELECT 1 FROM UserAccount WHERE LOWER(email) = LOWER(?) LIMIT 1');
            $checkEmail->execute([$email]);

            if ($checkEmail->fetchColumn()) {
                $errors[] = 'This email is already registered.';
            } else {
                $db->beginTransaction();

                $insertAccount = $db->prepare(
                    'INSERT INTO UserAccount (fullName, email, password) VALUES (?, ?, ?)'
                );
                $insertAccount->execute([
                    $fullName,
                    $email,
                    password_hash($password, PASSWORD_DEFAULT),
                ]);
                $accountId = (int) $db->lastInsertId();

                $patientId = '';
                $checkPatientId = $db->prepare('SELECT 1 FROM Patient WHERE patientId = ? LIMIT 1');
                for ($attempt = 0; $attempt < 5; $attempt++) {
                    $candidate = 'P-' . random_int(100000, 999999);
                    $checkPatientId->execute([$candidate]);
                    if (!$checkPatientId->fetchColumn()) {
                        $patientId = $candidate;
                        break;
                    }
                }
                if ($patientId === '') {
                    throw new RuntimeException('Unable to generate a unique patient ID.');
                }

                $insertPatient = $db->prepare(
                    'INSERT INTO Patient (patientId, accountId, birthDate, contactNo) VALUES (?, ?, ?, ?)'
                );
                $insertPatient->execute([
                    $patientId,
                    $accountId,
                    $birthDate,
                    $contactNo !== '' ? $contactNo : null,
                ]);

                $db->commit();
                unset($_SESSION['register_csrf']);
                header('Location: login.php?registered=1');
                exit;
            }
        } catch (mysqli_sql_exception $exception) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }

            error_log('Patient registration failed: ' . $exception->getMessage());
            if (in_array((int) $exception->getCode(), [1062, 1060], true) || stripos($exception->getMessage(), 'duplicate') !== false) {
                $errors[] = 'This email is already registered.';
            } else {
                $errors[] = 'Registration could not be completed. Check the details and try again.';
            }
        } catch (RuntimeException $exception) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }

            error_log('Patient registration failed: ' . $exception->getMessage());
            $errors[] = 'Registration could not be completed. Please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Patient Account | Culianan Wellness Center</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="flex min-h-screen flex-col bg-stone-50 text-slate-800">
<header class="border-b bg-white">
    <div class="mx-auto flex max-w-7xl items-center justify-between gap-4 px-5 py-4">
        <a href="index.php" class="flex items-center gap-4">
            <span class="flex h-12 w-12 shrink-0 items-center justify-center overflow-hidden rounded-full bg-white">
                <img src="zamboanga-city-seal.png" alt="" class="h-full w-full object-contain">
            </span>
            <span class="block">
                <span class="block text-lg font-bold leading-6 text-slate-900">Culianan Wellness Center</span>
                <span class="mt-1 block text-xs leading-5 text-slate-500">Care for every community member</span>
            </span>
        </a>
        <a href="login.php" class="text-xs font-semibold text-emerald-800 hover:underline sm:text-sm">Sign in</a>
    </div>
</header>

<main class="flex flex-1 items-center justify-center px-3 py-3">
    <section class="w-full max-w-xl rounded-3xl border border-slate-200 bg-white p-5 shadow-lg sm:p-6">
        <p class="text-xs font-bold uppercase tracking-[0.18em] text-emerald-700">Culianan Wellness Center</p>
        <h1 class="mt-2 text-xl font-bold tracking-tight text-slate-900 sm:text-2xl">Create your patient account</h1>
        <p class="mt-2 text-sm text-slate-600">Register to access your wellness center workspace.</p>

        <?php if ($errors): ?>
            <div role="alert" class="mt-3 rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-800">
                <ul class="list-inside list-disc space-y-1">
                    <?php foreach ($errors as $error): ?>
                        <li><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="post" action="register.php" class="mt-4 space-y-2.5">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['register_csrf'], ENT_QUOTES, 'UTF-8') ?>">
            <div class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_5rem_minmax(0,1fr)]">
                <label class="block">
                    <span class="mb-1 block text-sm font-semibold text-slate-900">First name</span>
                    <input class="w-full rounded-xl border border-slate-300 px-4 py-2.5 text-sm outline-none transition placeholder:text-slate-400 focus:border-emerald-700 focus:ring-2 focus:ring-emerald-100"
                           type="text" name="firstName" value="<?= htmlspecialchars($firstName, ENT_QUOTES, 'UTF-8') ?>"
                           maxlength="40" autocomplete="given-name" placeholder="First name" required>
                </label>

                <label class="block">
                    <span class="mb-1 block text-sm font-semibold text-slate-900">M.I.</span>
                    <input class="w-full rounded-xl border border-slate-300 px-3 py-2.5 text-center text-sm uppercase outline-none transition placeholder:text-slate-400 focus:border-emerald-700 focus:ring-2 focus:ring-emerald-100"
                           type="text" name="middleInitial" value="<?= htmlspecialchars($middleInitial, ENT_QUOTES, 'UTF-8') ?>"
                           maxlength="1" placeholder="M" pattern="[A-Za-z]">
                </label>

                <label class="block">
                    <span class="mb-1 block text-sm font-semibold text-slate-900">Surname</span>
                    <input class="w-full rounded-xl border border-slate-300 px-4 py-2.5 text-sm outline-none transition placeholder:text-slate-400 focus:border-emerald-700 focus:ring-2 focus:ring-emerald-100"
                           type="text" name="surname" value="<?= htmlspecialchars($surname, ENT_QUOTES, 'UTF-8') ?>"
                           maxlength="40" autocomplete="family-name" placeholder="Surname" required>
                </label>
            </div>

            <label class="block">
                <span class="mb-1 block text-sm font-semibold text-slate-900">Email address</span>
                <input class="w-full rounded-xl border border-slate-300 px-4 py-2.5 text-sm outline-none transition placeholder:text-slate-400 focus:border-emerald-700 focus:ring-2 focus:ring-emerald-100"
                       type="email" name="email" value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>"
                       maxlength="150" autocomplete="email" placeholder="you@example.com" required>
            </label>

            <div class="grid gap-3 sm:grid-cols-2">
                <label class="block">
                    <span class="mb-1 block text-sm font-semibold text-slate-900">Birth date</span>
                    <input class="w-full rounded-xl border border-slate-300 px-4 py-2.5 text-sm outline-none transition focus:border-emerald-700 focus:ring-2 focus:ring-emerald-100"
                           type="date" name="birthDate" value="<?= htmlspecialchars($birthDate, ENT_QUOTES, 'UTF-8') ?>"
                           max="<?= date('Y-m-d') ?>" autocomplete="bday" required>
                </label>

                <label class="block">
                    <span class="mb-1 block text-sm font-semibold text-slate-900">Contact number <span class="font-normal text-slate-500"></span></span>
                    <input class="w-full rounded-xl border border-slate-300 px-4 py-2.5 text-sm outline-none transition placeholder:text-slate-400 focus:border-emerald-700 focus:ring-2 focus:ring-emerald-100"
                           type="tel" name="contactNo" value="<?= htmlspecialchars($contactNo, ENT_QUOTES, 'UTF-8') ?>"
                           maxlength="20" autocomplete="tel" placeholder="09xx xxx xxxx">
                </label>
            </div>

            <label class="block">
                <span class="mb-1 block text-sm font-semibold text-slate-900">Password</span>
                <span class="flex">
                    <input id="registerPassword"
                           class="min-w-0 flex-1 rounded-l-xl border border-r-0 border-slate-300 px-4 py-2.5 text-sm outline-none transition placeholder:text-slate-400 focus:border-emerald-700 focus:ring-2 focus:ring-emerald-100"
                           type="password" name="password" minlength="8" maxlength="72" autocomplete="new-password"
                           placeholder="8+ characters, include a special character" required>
                    <button type="button" id="toggleRegisterPassword"
                            class="rounded-r-xl border border-slate-300 px-3 text-emerald-800 hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-emerald-100"
                            aria-label="Show password" aria-controls="registerPassword" aria-pressed="false">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="M2.5 12s3.4-7 9.5-7 9.5 7 9.5 7-3.4 7-9.5 7-9.5-7-9.5-7Z" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"/>
                            <circle cx="12" cy="12" r="3" stroke="currentColor" stroke-width="1.8"/>
                        </svg>
                    </button>
                </span>
            </label>

            <label class="block">
                <span class="mb-1 block text-sm font-semibold text-slate-900">Confirm password</span>
                <span class="flex">
                    <input id="confirmPassword"
                           class="min-w-0 flex-1 rounded-l-xl border border-r-0 border-slate-300 px-4 py-2.5 text-sm outline-none transition placeholder:text-slate-400 focus:border-emerald-700 focus:ring-2 focus:ring-emerald-100"
                           type="password" name="confirmPassword" minlength="8" maxlength="72" autocomplete="new-password"
                           placeholder="Re-enter your password" required>
                    <button type="button" id="toggleConfirmPassword"
                            class="rounded-r-xl border border-slate-300 px-3 text-emerald-800 hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-emerald-100"
                            aria-label="Show confirm password" aria-controls="confirmPassword" aria-pressed="false">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="M2.5 12s3.4-7 9.5-7 9.5 7 9.5 7-3.4 7-9.5 7-9.5-7-9.5-7Z" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"/>
                            <circle cx="12" cy="12" r="3" stroke="currentColor" stroke-width="1.8"/>
                        </svg>
                    </button>
                </span>
            </label>

            <button type="submit" class="flex min-h-11 w-full items-center justify-center rounded-xl bg-emerald-700 px-4 py-2.5 text-sm font-bold text-white transition hover:bg-emerald-800 focus:outline-none focus:ring-2 focus:ring-emerald-700 focus:ring-offset-2">
                Create patient account
            </button>
        </form>

        <p class="mt-4 text-center text-sm text-slate-600">
            Already have an account?
            <a href="login.php" class="font-bold text-emerald-800 hover:underline">Sign in</a>
        </p>

        <div class="mt-4 flex items-start gap-3 rounded-xl bg-emerald-50/70 px-4 py-3 text-sm leading-5 text-slate-600">
            <svg aria-hidden="true" class="mt-0.5 h-5 w-5 shrink-0 text-emerald-700" viewBox="0 0 24 24" fill="none">
                <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="1.5"/>
                <path d="M12 11v5m0-8h.01" stroke="currentColor" stroke-linecap="round" stroke-width="1.5"/>
            </svg>
            <p>All wellness services are free. Keep your account credentials private.</p>
        </div>
    </section>
</main>

<footer class="px-3 pb-4 pt-2 text-center text-xs leading-5 text-slate-500 sm:text-sm">
    <p>
        <a href="legal.php?document=privacy" class="hover:text-emerald-800 hover:underline">Privacy policy</a>
        <span class="px-1.5">·</span>
        <a href="legal.php?document=terms" class="hover:text-emerald-800 hover:underline">Terms of use</a>
    </p>
    <p class="mt-1">© 2026 Culianan Wellness Center <span class="px-1">·</span> Care for every community member</p>
</footer>
<script>
    [
        ['registerPassword', 'toggleRegisterPassword', 'password'],
        ['confirmPassword', 'toggleConfirmPassword', 'confirm password']
    ].forEach(([inputId, buttonId, label]) => {
        const passwordField = document.getElementById(inputId);
        const toggleButton = document.getElementById(buttonId);
        const eyePath = toggleButton.querySelector('path');
        const eyePupil = toggleButton.querySelector('circle');

        toggleButton.addEventListener('click', () => {
            const isHidden = passwordField.type === 'password';
            passwordField.type = isHidden ? 'text' : 'password';
            toggleButton.setAttribute(
                'aria-label',
                `${isHidden ? 'Hide' : 'Show'} ${label}`
            );
            toggleButton.setAttribute('aria-pressed', String(isHidden));
            eyePath.setAttribute(
                'd',
                isHidden
                    ? 'M3 3 21 21M10.6 10.6a2 2 0 0 0 2.8 2.8M9.9 5.2A10.8 10.8 0 0 1 12 5c6.1 0 9.5 7 9.5 7a16.5 16.5 0 0 1-3.2 4.2M6.2 6.2C3.8 7.8 2.5 12 2.5 12s3.4 7 9.5 7c1 0 2-.2 2.9-.5'
                    : 'M2.5 12s3.4-7 9.5-7 9.5 7 9.5 7-3.4 7-9.5 7-9.5-7-9.5-7Z'
            );
            eyePupil.classList.toggle('hidden', isHidden);
        });
    });
</script>
</body>
</html>
