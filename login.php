<?php
declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '0');

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/wellness_email.php';

$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';

$rememberMe = $isPost
    && ($_POST['auth_action'] ?? 'login') !== 'request_password_reset'
    && ($_POST['remember_me'] ?? '') === '1';

if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.gc_maxlifetime', (string) (30 * 24 * 60 * 60));

    session_set_cookie_params([
        'lifetime' => $rememberMe ? 30 * 24 * 60 * 60 : 0,
        'path' => '/',
        'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Lax',
    ]);

    session_start();
}

if (empty($_SESSION['login_csrf'])) {
    $_SESSION['login_csrf'] = bin2hex(random_bytes(32));
}

$roles = [
    'patient' => 'Patient',
    'staff' => 'Staff',
    'administrator' => 'Administrator',
];

$roleTables = [
    'patient' => 'Patient',
    'staff' => 'Staff',
    'administrator' => 'Administrator',
];

$requestedRole = (string) ($_GET['role'] ?? 'patient');
$selectedRole = isset($roleTables[$requestedRole]) ? $requestedRole : 'patient';
$email = '';
$error = '';
$notice = isset($_GET['registered'])
    ? 'Your patient account is ready. You can sign in now.'
    : (isset($_GET['password_reset'])
        ? 'Your password has been updated. You can sign in with your new password.'
        : '');

if ($isPost) {
    $submittedToken = (string) ($_POST['csrf_token'] ?? '');
    $selectedRole = (string) ($_POST['role'] ?? 'patient');
    $email = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $authAction = (string) ($_POST['auth_action'] ?? 'login');

    if (!hash_equals($_SESSION['login_csrf'], $submittedToken)) {
        $error = 'Your sign-in session expired. Refresh the page and try again.';
    } elseif (!isset($roleTables[$selectedRole])) {
        $error = 'Choose a valid account type.';
    } elseif ($authAction === 'request_password_reset') {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Enter the email address registered to your account.';
        } else {
            try {
                $emailConfiguration = getWellnessEmailConfiguration();
                $db->beginTransaction();
                $accountStatement = $db->prepare(
                    'SELECT ua.accountId, ua.fullName, ua.email
                     FROM UserAccount ua
                     INNER JOIN `' . $roleTables[$selectedRole] . '` role_record
                         ON role_record.accountId = ua.accountId
                     WHERE ua.email = ?
                     LIMIT 1
                     FOR UPDATE'
                );
                $accountStatement->execute([$email]);
                $account = $accountStatement->fetch();
                $cooldownActive = false;
                $otp = '';
                $otpHash = '';
                $expiresAt = (new DateTimeImmutable('+5 minutes'))->format('Y-m-d H:i:s');

                if ($account) {
                    $existingTokenStatement = $db->prepare(
                        'SELECT createdAt, expiresAt
                         FROM PasswordResetToken
                         WHERE accountId = ?
                         ORDER BY createdAt DESC
                         LIMIT 1
                         FOR UPDATE'
                    );
                    $existingTokenStatement->execute([(int) $account['accountId']]);
                    $existingToken = $existingTokenStatement->fetch();
                    $cooldownActive = $existingToken &&
                        new DateTimeImmutable($existingToken['createdAt']) > new DateTimeImmutable('-60 seconds');

                    if ($cooldownActive) {
                        $expiresAt = (string) $existingToken['expiresAt'];
                    } else {
                        $deleteAccountTokens = $db->prepare(
                            'DELETE FROM PasswordResetToken WHERE accountId = ?'
                        );
                        $deleteAccountTokens->execute([(int) $account['accountId']]);
                        $deleteExpiredTokens = $db->prepare(
                            'DELETE FROM PasswordResetToken WHERE expiresAt <= CURRENT_TIMESTAMP'
                        );
                        $deleteExpiredTokens->execute();

                        $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                        $otpHash = hash_hmac('sha256', $otp, $emailConfiguration['appPassword']);
                        $insertToken = $db->prepare(
                            'INSERT INTO PasswordResetToken (accountId, tokenHash, expiresAt, attempts) VALUES (?, ?, ?, 0)'
                        );
                        $insertToken->execute([
                            (int) $account['accountId'],
                            $otpHash,
                            $expiresAt,
                        ]);
                    }
                }
                $db->commit();

                $emailDeliveryFailed = false;
                if ($account && !$cooldownActive) {
                    try {
                        sendPasswordResetOtpEmail(
                            (string) $account['email'],
                            (string) $account['fullName'],
                            $otp,
                            $emailConfiguration
                        );
                    } catch (Throwable $mailError) {
                        $emailDeliveryFailed = true;
                        error_log('Password reset OTP email delivery failed: ' . $mailError->getMessage());
                        try {
                            $removeUnsentToken = $db->prepare(
                                'DELETE FROM PasswordResetToken WHERE accountId = ? AND tokenHash = ?'
                            );
                            $removeUnsentToken->execute([(int) $account['accountId'], $otpHash]);
                        } catch (mysqli_sql_exception $cleanupError) {
                            error_log('Unable to remove unsent password reset OTP: ' . $cleanupError->getMessage());
                        }
                    }
                }

                if ($emailDeliveryFailed) {
                    $error = 'Unable to send the verification code. Please ask the administrator to check the email server settings and try again later.';
                } else {
                    session_regenerate_id(true);
                    $_SESSION['password_reset_email'] = $email;
                    $_SESSION['password_reset_account_id'] = isset($account['accountId'])
                        ? (int) $account['accountId']
                        : 0;
                    $_SESSION['password_reset_expires_at'] = strtotime($expiresAt) ?: time() + 300;
                    unset($_SESSION['password_reset_verified_until']);
                    header('Location: reset_password.php');
                    exit;
                }
            } catch (mysqli_sql_exception $e) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                error_log('Password reset request database error: ' . $e->getMessage());
                $error = 'Unable to process the password reset request right now. Please try again later.';
            } catch (RuntimeException $configurationError) {
                error_log('Password reset email configuration error: ' . $configurationError->getMessage());
                $error = 'Unable to send a verification code right now. Please try again later.';
            } catch (Throwable $e) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                error_log('Password reset request failed: ' . $e->getMessage());
                $error = 'Unable to process the password reset request right now. Please try again later.';
            }
        }
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
        $error = 'Enter your email address and password.';
    } else {
        try {
            $sql = '
                SELECT
                    ua.accountId,
                    ua.fullName,
                    ua.email,
                    ua.password
                FROM UserAccount AS ua
                INNER JOIN `' . $roleTables[$selectedRole] . '` AS role_record
                    ON role_record.accountId = ua.accountId
                WHERE ua.email = ?
                LIMIT 1
            ';

            $statement = $db->prepare($sql);
            $statement->execute([$email]);
            $account = $statement->fetch();

            if (
                !$account ||
                !is_string($account['password']) ||
                !password_verify($password, $account['password'])
            ) {
                $error = 'Incorrect email, password, or account type.';
            } else {
                session_regenerate_id(true);

                $_SESSION['accountId'] = (int) $account['accountId'];
                $_SESSION['role'] = $selectedRole;
                $_SESSION['fullName'] = $account['fullName'];
                $_SESSION['remember_me'] = $rememberMe;

                unset($_SESSION['login_csrf']);

                if ($rememberMe) {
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

                $dashboard = match ($selectedRole) {
                    'patient' => 'patient_dashboard.php',
                    'staff' => 'staff_dashboard.php',
                    default => 'admin_dashboard.php',
                };
                header('Location: ' . $dashboard);
                exit;
            }
        } catch (mysqli_sql_exception $e) {
            error_log('Sign-in database error: ' . $e->getMessage());
            $error = 'Unable to sign in right now. Please try again later.';
        }
    }
}
$showResetRequest = ($_GET['action'] ?? '') === 'forgot-password'
    || ($isPost && ($_POST['auth_action'] ?? '') === 'request_password_reset');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Sign In | Culianan Wellness Center</title>

    <script src="https://cdn.tailwindcss.com"></script>

    <style>
        @media (max-height: 700px) {
            .login-main {
                align-items: flex-start;
                padding-top: .5rem;
                padding-bottom: .5rem;
            }

            .login-card {
                padding: 1rem;
            }
        }

        @media (max-height: 560px) {
            .login-header {
                display: none;
            }

            .login-main {
                min-height: 0;
            }

            .login-card {
                padding: .75rem;
            }

            .login-card h1 {
                font-size: 1.35rem;
                line-height: 1.2;
            }

            .login-card form {
                margin-top: .5rem;
            }

            .login-card label {
                margin-top: .5rem;
            }

            .login-card label > span:first-child {
                margin-bottom: .25rem;
            }

            .login-card input {
                padding-top: .5rem;
                padding-bottom: .5rem;
            }

            .login-card .role-tab {
                min-height: 2rem;
            }

            .login-submit {
                min-height: 2.5rem;
                margin-top: .5rem;
                padding-top: .5rem;
                padding-bottom: .5rem;
            }

            .login-register {
                margin-top: .5rem;
            }
        }
    </style>
</head>

<body class="flex min-h-screen flex-col bg-stone-50 text-slate-800">

<header class="login-header border-b bg-white">
    <div class="mx-auto flex max-w-7xl items-center justify-between gap-4 px-5 py-4">
        <a href="index.php" class="flex items-center gap-4">
            <span class="flex h-12 w-12 shrink-0 items-center justify-center overflow-hidden rounded-full bg-white">
                <img src="zamboanga-city-seal.png" alt="" class="h-full w-full object-contain">
            </span>

            <span>
                <span class="block text-lg font-bold leading-6 text-slate-900">
                    Culianan Wellness Center
                </span>
                <span class="mt-1 block text-xs leading-5 text-slate-500">
                    Care for every community member
                </span>
            </span>
        </a>

        <a href="index.php"
           class="text-xs font-semibold text-emerald-800 hover:underline sm:text-sm">
            Back to Home
        </a>
    </div>
</header>

<?php if ($showResetRequest): ?>
<main class="login-main flex flex-1 items-center justify-center px-3 py-3">
    <section class="login-card w-full max-w-xl rounded-3xl border border-slate-200 bg-white p-5 shadow-lg sm:p-6">
        <p class="text-xs font-bold uppercase tracking-[0.18em] text-emerald-700">Password Reset</p>
        <h1 class="mt-2 text-xl font-bold tracking-tight text-slate-900 sm:text-2xl">Enter your registered email address</h1>
        <p class="mt-2 text-sm text-slate-600">We will send a six-digit OTP to your email. The code expires in 5 minutes.</p>

        <?php if ($error !== ''): ?>
            <div role="alert" class="mt-3 rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-800">
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <form action="login.php" method="post" class="mt-5">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['login_csrf'], ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="role" value="<?= htmlspecialchars($selectedRole, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="auth_action" value="request_password_reset">

            <label class="block">
                <span class="mb-1.5 block text-sm font-semibold text-slate-900">Email Address</span>
                <input
                    class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm outline-none transition placeholder:text-slate-400 focus:border-emerald-700 focus:ring-2 focus:ring-emerald-100"
                    id="resetEmail"
                    name="email"
                    type="email"
                    value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>"
                    placeholder="name@example.com"
                    autocomplete="email"
                    required
                >
            </label>

            <button type="submit" class="mt-5 flex min-h-12 w-full items-center justify-center rounded-xl bg-emerald-700 px-4 py-3 text-sm font-bold text-white transition hover:bg-emerald-800 focus:outline-none focus:ring-2 focus:ring-emerald-700 focus:ring-offset-2">
                Send OTP
            </button>
        </form>

        <a href="login.php" class="mt-4 inline-block text-sm font-semibold text-emerald-800 hover:underline">Back to sign in</a>
    </section>
</main>
<?php else: ?>
<main class="login-main flex flex-1 items-center justify-center px-3 py-3">
    <section class="login-card w-full max-w-xl rounded-3xl border border-slate-200 bg-white p-5 shadow-lg sm:p-6">

        <p class="text-xs font-bold uppercase tracking-[0.18em] text-emerald-700">
            Welcome Back
        </p>

        <h1 class="mt-2 text-xl font-bold tracking-tight text-slate-900 sm:text-2xl">
            Sign in to your workspace
        </h1>

        <p class="mt-2 text-sm text-slate-600">
            Sign in to your Culianan Wellness Center account.
        </p>

        <?php if ($notice !== ''): ?>
            <div role="status"
                 class="mt-3 rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-900">
                <?= htmlspecialchars($notice, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
            <div role="alert"
                 class="mt-3 rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-800">
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <form action="login.php" method="post" class="mt-5">
            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars($_SESSION['login_csrf'], ENT_QUOTES, 'UTF-8') ?>"
            >

            <input
                type="hidden"
                name="role"
                id="selectedRole"
                value="<?= htmlspecialchars($selectedRole, ENT_QUOTES, 'UTF-8') ?>"
            >

            <p class="mb-2 mt-4 text-sm font-medium text-slate-900">
                I'm signing in as
            </p>

            <div class="grid grid-cols-3 gap-1 rounded-2xl bg-slate-100 p-1"
                 role="group"
                 aria-label="Choose account type">

                <?php foreach ($roles as $role => $label): ?>
                    <button
                        type="button"
                        class="role-tab min-h-10 rounded-xl px-1 text-xs font-semibold transition sm:px-2 sm:text-sm <?= $selectedRole === $role ? 'bg-white text-emerald-800 shadow-sm' : 'text-slate-600 hover:text-emerald-800' ?>"
                        data-role="<?= htmlspecialchars($role, ENT_QUOTES, 'UTF-8') ?>"
                        aria-pressed="<?= $selectedRole === $role ? 'true' : 'false' ?>"
                    >
                        <?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?>
                    </button>
                <?php endforeach; ?>
            </div>

            <label class="mt-4 block">
                <span class="mb-1.5 block text-sm font-semibold text-slate-900">
                    Email address
                </span>

                <input
                    class="w-full rounded-xl border border-slate-300 px-4 py-2.5 text-sm outline-none transition placeholder:text-slate-400 focus:border-emerald-700 focus:ring-2 focus:ring-emerald-100"
                    id="email"
                    name="email"
                    type="email"
                    value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>"
                    placeholder="you@example.com"
                    autocomplete="username"
                    required
                >
            </label>

            <label class="mt-3 block">
                <span class="mb-1.5 block text-sm font-semibold text-slate-900">
                    Password
                </span>

                <span class="flex">
                    <input
                        class="min-w-0 flex-1 rounded-l-xl border border-r-0 border-slate-300 px-4 py-2.5 text-sm outline-none transition placeholder:text-slate-400 focus:border-emerald-700 focus:ring-2 focus:ring-emerald-100"
                        id="password"
                        name="password"
                        type="password"
                        placeholder="Enter your password"
                        autocomplete="current-password"
                        required
                    >

                    <button
                        type="button"
                        id="togglePassword"
                        class="rounded-r-xl border border-slate-300 px-3 text-emerald-800 hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-emerald-100"
                        aria-label="Show password"
                        aria-controls="password"
                        aria-pressed="false"
                    >
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="M2.5 12s3.4-7 9.5-7 9.5 7 9.5 7-3.4 7-9.5 7-9.5-7-9.5-7Z" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"/>
                            <circle cx="12" cy="12" r="3" stroke="currentColor" stroke-width="1.8"/>
                        </svg>
                    </button>
                </span>
            </label>

            <div class="mt-3 flex flex-wrap items-center justify-between gap-x-3 gap-y-2 text-xs sm:text-sm">
                <label class="flex cursor-pointer items-center gap-2 text-slate-600">
                    <input
                        class="h-4 w-4 rounded border-slate-300 text-emerald-700 focus:ring-emerald-600"
                        type="checkbox"
                        name="remember_me"
                        value="1"
                        <?= $rememberMe ? 'checked' : '' ?>
                    >
                    <span>Remember me for 30 days</span>
                </label>

                <a
                    href="login.php?action=forgot-password&amp;role=<?= urlencode($selectedRole) ?>"
                    id="forgotPassword"
                    class="font-semibold text-emerald-800 hover:underline"
                >
                    Forgot password?
                </a>
            </div>

            <button
                id="submitButton"
                type="submit"
                class="login-submit mt-3 flex min-h-11 w-full items-center justify-center gap-3 rounded-xl bg-emerald-700 px-4 py-2.5 text-sm font-bold text-white transition hover:bg-emerald-800 focus:outline-none focus:ring-2 focus:ring-emerald-700 focus:ring-offset-2"
            >
                <span id="submitLabel">
                    Sign in as <?= htmlspecialchars($roles[$selectedRole], ENT_QUOTES, 'UTF-8') ?>
                </span>
                <span aria-hidden="true">→</span>
            </button>
        </form>

        <p class="login-register mt-4 text-center text-sm text-slate-600">
            New to the center?
            <a href="register.php" class="font-bold text-emerald-800 hover:underline">
                Create a patient account
            </a>
        </p>

    </section>
</main>
<?php endif; ?>

<footer class="px-3 pb-4 pt-2 text-center text-xs leading-5 text-slate-500 sm:text-sm">
    <p>
        <a href="legal.php?document=privacy" class="hover:text-emerald-800 hover:underline">Privacy policy</a>
        <span class="px-1.5">·</span>
        <a href="legal.php?document=terms" class="hover:text-emerald-800 hover:underline">Terms of use</a>
    </p>
    <p class="mt-1">
        © 2026 Culianan Wellness Center <span class="px-1">·</span>
        Care for every community member
    </p>
</footer>

<script>
    const roleInput = document.getElementById('selectedRole');
    const submitLabel = document.getElementById('submitLabel');
    const forgotPassword = document.getElementById('forgotPassword');
    const roleTabs = document.querySelectorAll('.role-tab');

    const roleLabels = {
        patient: 'Patient',
        staff: 'Staff',
        administrator: 'Administrator'
    };

    roleTabs.forEach((tab) => {
        tab.addEventListener('click', () => {
            const role = tab.dataset.role;

            roleInput.value = role;
            submitLabel.textContent = `Sign in as ${roleLabels[role]}`;
            forgotPassword.href = `login.php?action=forgot-password&role=${encodeURIComponent(role)}`;

            roleTabs.forEach((roleTab) => {
                const isSelected = roleTab === tab;

                roleTab.setAttribute('aria-pressed', String(isSelected));
                roleTab.classList.toggle('bg-white', isSelected);
                roleTab.classList.toggle('text-emerald-800', isSelected);
                roleTab.classList.toggle('shadow-sm', isSelected);
                roleTab.classList.toggle('text-slate-600', !isSelected);
            });
        });
    });

    const passwordField = document.getElementById('password');
    const toggleButton = document.getElementById('togglePassword');
    const eyePath = toggleButton.querySelector('path');
    const eyePupil = toggleButton.querySelector('circle');

    toggleButton.addEventListener('click', () => {
        const isHidden = passwordField.type === 'password';

        passwordField.type = isHidden ? 'text' : 'password';
        toggleButton.setAttribute(
            'aria-label',
            isHidden ? 'Hide password' : 'Show password'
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

</script>

</body>
</html>