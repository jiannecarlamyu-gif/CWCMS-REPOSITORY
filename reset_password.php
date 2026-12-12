<?php
declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '0');

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/wellness_email.php';

header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow');

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Lax',
    ]);
    session_start();
}

if (empty($_SESSION['password_reset_csrf'])) {
    $_SESSION['password_reset_csrf'] = bin2hex(random_bytes(32));
}

$accountId = (int) ($_SESSION['password_reset_account_id'] ?? 0);
$submittedEmail = (string) ($_SESSION['password_reset_email'] ?? '');
$otpExpiresAt = filter_var($_SESSION['password_reset_expires_at'] ?? null, FILTER_VALIDATE_INT);
$hasRequest = filter_var($submittedEmail, FILTER_VALIDATE_EMAIL) !== false;
$error = '';
$verifiedUntil = filter_var($_SESSION['password_reset_verified_until'] ?? null, FILTER_VALIDATE_INT);
$isVerified = $accountId > 0 && $verifiedUntil !== false && $verifiedUntil > time();
if (isset($_SESSION['password_reset_verified_until']) && !$isVerified) {
    unset($_SESSION['password_reset_verified_until']);
    $error = 'Your verification session expired. Request a new code.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $hasRequest) {
    $submittedCsrf = (string) ($_POST['csrf_token'] ?? '');
    $action = (string) ($_POST['action'] ?? '');

    if (!hash_equals($_SESSION['password_reset_csrf'], $submittedCsrf)) {
        $error = 'Your reset session expired. Refresh the page and request a new code.';
        $isVerified = false;
        unset($_SESSION['password_reset_verified_until']);
    } elseif ($action === 'verify_otp') {
        $otpDigits = $_POST['otp_digits'] ?? null;
        $validOtp = is_array($otpDigits) && count($otpDigits) === 6;
        if ($validOtp) {
            foreach ($otpDigits as $digit) {
                if (!is_string($digit) || preg_match('/\A[0-9]\z/', $digit) !== 1) {
                    $validOtp = false;
                    break;
                }
            }
        }

        if (!$validOtp) {
            $error = 'Enter the six-digit verification code from your email.';
        } elseif ($accountId <= 0) {
            $error = 'The verification code is incorrect or has expired. Request a new code and try again.';
        } else {
            $otp = implode('', $otpDigits);
            try {
                $emailConfiguration = getWellnessEmailConfiguration();
                $db->beginTransaction();
                $tokenStatement = $db->prepare(
                    'SELECT tokenHash, attempts, expiresAt
                     FROM PasswordResetToken
                     WHERE accountId = ? AND expiresAt > CURRENT_TIMESTAMP
                     LIMIT 1
                     FOR UPDATE'
                );
                $tokenStatement->execute([$accountId]);
                $resetRecord = $tokenStatement->fetch();

                if (!$resetRecord) {
                    $db->rollBack();
                    $error = 'This code is invalid or has expired. Request a new code and try again.';
                } elseif ((int) $resetRecord['attempts'] >= 5) {
                    $deleteToken = $db->prepare('DELETE FROM PasswordResetToken WHERE accountId = ?');
                    $deleteToken->execute([$accountId]);
                    $db->commit();
                    $error = 'Too many incorrect attempts. Request a new verification code.';
                } else {
                    $submittedHash = hash_hmac('sha256', $otp, $emailConfiguration['appPassword']);
                    if (!hash_equals((string) $resetRecord['tokenHash'], $submittedHash)) {
                        if ((int) $resetRecord['attempts'] >= 4) {
                            $deleteToken = $db->prepare('DELETE FROM PasswordResetToken WHERE accountId = ?');
                            $deleteToken->execute([$accountId]);
                        } else {
                            $incrementAttempts = $db->prepare(
                                'UPDATE PasswordResetToken SET attempts = attempts + 1 WHERE accountId = ?'
                            );
                            $incrementAttempts->execute([$accountId]);
                        }
                        $db->commit();
                        $error = (int) $resetRecord['attempts'] >= 4
                            ? 'Too many incorrect attempts. Request a new verification code.'
                            : 'The verification code is incorrect. Check your email and try again.';
                    } else {
                        $verifiedUntil = strtotime((string) $resetRecord['expiresAt']);
                        if ($verifiedUntil === false || $verifiedUntil <= time()) {
                            $db->rollBack();
                            unset($_SESSION['password_reset_verified_until']);
                            $error = 'This code has expired. Request a new code and try again.';
                        } else {
                            $deleteToken = $db->prepare('DELETE FROM PasswordResetToken WHERE accountId = ?');
                            $deleteToken->execute([$accountId]);
                            $db->commit();
                            $_SESSION['password_reset_verified_until'] = time() + 600;
                            $isVerified = true;
                        }
                    }
                }
            } catch (Throwable $e) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                error_log('Password reset OTP verification failed: ' . $e->getMessage());
                
                $error = 'Unable to verify the code right now. Please try again later.';
            }
        }
    } elseif ($action === 'set_password' && $isVerified) {
        $password = (string) ($_POST['password'] ?? '');
        $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

        if (strlen($password) < 8 || strlen($password) > 72) {
            $error = 'Password must be between 8 and 72 characters.';
        } elseif (preg_match('/[^a-zA-Z0-9\s]/', $password) !== 1) {
            $error = 'Password must include at least one special character.';
        } elseif (!hash_equals($password, $confirmPassword)) {
            $error = 'The passwords do not match.';
        } else {
            try {
                $db->beginTransaction();
                $updatePassword = $db->prepare(
                    'UPDATE UserAccount SET password = ? WHERE accountId = ?'
                );
                $updatePassword->execute([
                    password_hash($password, PASSWORD_DEFAULT),
                    $accountId,
                ]);
                $deleteTokens = $db->prepare(
                    'DELETE FROM PasswordResetToken WHERE accountId = ?'
                );
                $deleteTokens->execute([$accountId]);
                $db->commit();

                unset(
                    $_SESSION['password_reset_account_id'],
                    $_SESSION['password_reset_email'],
                    $_SESSION['password_reset_expires_at'],
                    $_SESSION['password_reset_verified_until'],
                    $_SESSION['password_reset_csrf']
                );
                header('Location: login.php?password_reset=1');
                exit;
            } catch (mysqli_sql_exception $e) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                error_log('Password reset database error: ' . $e->getMessage());
                $error = 'Unable to reset your password right now. Please try again later.';
            }
        }
    }
}

$maskedEmail = '';
if (filter_var($submittedEmail, FILTER_VALIDATE_EMAIL)) {
    [$emailName, $emailDomain] = explode('@', $submittedEmail, 2);
    $maskedEmail = substr($emailName, 0, 1) . str_repeat('*', max(1, strlen($emailName) - 1)) . '@' . $emailDomain;
}
$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verify Password Reset | Culianan Wellness Center</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="flex min-h-screen items-center justify-center bg-stone-50 px-4 py-8 text-slate-800">
    <main class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-6 shadow-lg">
        <p class="text-xs font-bold uppercase tracking-[0.16em] text-emerald-700">Culianan Wellness Center</p>
        <h1 class="mt-2 text-2xl font-bold text-slate-900">
            <?= $isVerified ? 'Create a new password' : 'Please Verify Account' ?>
        </h1>
        <p class="mt-2 text-sm text-slate-600">
            <?php if ($isVerified): ?>
                Your code is verified. Choose a new password for your account.
            <?php else: ?>
                Enter the six-digit code sent to your email address to verify your account.
                <?php if ($maskedEmail !== ''): ?>
                    <span class="mt-1 block">Check <?= $escape($maskedEmail) ?>, including its spam folder.</span>
                <?php endif; ?>
            <?php endif; ?>
        </p>

        <?php if ($error !== ''): ?>
            <p class="mt-4 rounded-lg border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800" role="alert">
                <?= $escape($error) ?>
            </p>
        <?php endif; ?>

        <?php if ($hasRequest): ?>
            <?php if ($isVerified && $accountId > 0): ?>
                <form method="post" action="reset_password.php" class="mt-5 space-y-4">
                    <input type="hidden" name="action" value="set_password">
                    <input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['password_reset_csrf']) ?>">
                    <label class="block text-sm font-medium text-slate-700">
                        New password
                        <span class="mt-1 flex">
                            <input
                                id="newPassword"
                                type="password"
                                name="password"
                                minlength="8"
                                maxlength="72"
                                autocomplete="new-password"
                                required
                                class="min-w-0 flex-1 rounded-l-lg border border-r-0 border-slate-300 px-3 py-2.5 outline-none focus:border-emerald-700 focus:ring-2 focus:ring-emerald-100"
                            >
                            <button
                                type="button"
                                class="rounded-r-lg border border-slate-300 px-3 text-emerald-800 hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-emerald-100"
                                aria-label="Show password"
                                aria-controls="newPassword"
                                aria-pressed="false"
                                data-password-toggle
                            >
                                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                    <path d="M2.5 12s3.4-7 9.5-7 9.5 7 9.5 7-3.4 7-9.5 7-9.5-7-9.5-7Z" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"/>
                                    <circle cx="12" cy="12" r="3" stroke="currentColor" stroke-width="1.8"/>
                                </svg>
                            </button>
                        </span>
                    </label>
                    <label class="block text-sm font-medium text-slate-700">
                        Confirm new password
                        <span class="mt-1 flex">
                            <input
                                id="confirmPassword"
                                type="password"
                                name="confirm_password"
                                minlength="8"
                                maxlength="72"
                                autocomplete="new-password"
                                required
                                class="min-w-0 flex-1 rounded-l-lg border border-r-0 border-slate-300 px-3 py-2.5 outline-none focus:border-emerald-700 focus:ring-2 focus:ring-emerald-100"
                            >
                            <button
                                type="button"
                                class="rounded-r-lg border border-slate-300 px-3 text-emerald-800 hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-emerald-100"
                                aria-label="Show password"
                                aria-controls="confirmPassword"
                                aria-pressed="false"
                                data-password-toggle
                            >
                                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                    <path d="M2.5 12s3.4-7 9.5-7 9.5 7 9.5 7-3.4 7-9.5 7-9.5-7-9.5-7Z" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"/>
                                    <circle cx="12" cy="12" r="3" stroke="currentColor" stroke-width="1.8"/>
                                </svg>
                            </button>
                        </span>
                    </label>
                    <button type="submit" class="w-full rounded-lg bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-800">Save new password</button>
                </form>
            <?php else: ?>
                <form method="post" action="reset_password.php" class="mt-5 space-y-4">
                    <input type="hidden" name="action" value="verify_otp">
                    <input type="hidden" name="csrf_token" value="<?= $escape($_SESSION['password_reset_csrf']) ?>">
                    <fieldset>
                        <legend class="block text-center text-sm font-medium text-slate-700">Six-digit verification code</legend>
                        <div class="mt-3 flex justify-center gap-2" aria-label="Six-digit verification code">
                            <?php for ($digitIndex = 0; $digitIndex < 6; $digitIndex++): ?>
                                <input
                                    type="text"
                                    name="otp_digits[]"
                                    inputmode="numeric"
                                    pattern="[0-9]"
                                    maxlength="1"
                                    autocomplete="<?= $digitIndex === 0 ? 'one-time-code' : 'off' ?>"
                                    <?= $digitIndex === 0 ? 'autofocus' : '' ?>
                                    aria-label="Verification code digit <?= $digitIndex + 1 ?>"
                                    data-otp-digit
                                    required
                                    class="h-12 w-11 rounded-md border border-slate-300 bg-slate-100 text-center text-xl font-semibold text-slate-900 outline-none focus:border-emerald-600 focus:bg-white focus:ring-2 focus:ring-emerald-100"
                                >
                            <?php endfor; ?>
                        </div>
                    </fieldset>
                    <p
                        id="otp-countdown"
                        class="text-center text-sm font-medium text-slate-600"
                        data-expires-at="<?= $otpExpiresAt !== false ? (int) $otpExpiresAt : time() ?>"
                        aria-live="polite"
                    >The code expires in 05:00.</p>
                    <button type="submit" id="verify-otp-button" class="w-full rounded-lg bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-800">Verify &amp; Continue</button>
                </form>
            <?php endif; ?>
            <a href="login.php" class="mt-4 inline-block text-sm font-semibold text-emerald-800 hover:underline">Return to sign in to request another code</a>
        <?php else: ?>
            <a href="login.php" class="mt-5 inline-block text-sm font-semibold text-emerald-800 hover:underline">Return to sign in and request a code</a>
        <?php endif; ?>
    </main>
    <script>
        document.querySelectorAll('[data-password-toggle]').forEach((toggle) => {
            const passwordField = document.getElementById(toggle.getAttribute('aria-controls'));
            const eyePath = toggle.querySelector('path');
            const eyePupil = toggle.querySelector('circle');

            toggle.addEventListener('click', () => {
                const isHidden = passwordField.type === 'password';

                passwordField.type = isHidden ? 'text' : 'password';
                toggle.setAttribute('aria-label', isHidden ? 'Hide password' : 'Show password');
                toggle.setAttribute('aria-pressed', String(isHidden));
                eyePath.setAttribute(
                    'd',
                    isHidden
                        ? 'M3 3 21 21M10.6 10.6a2 2 0 0 0 2.8 2.8M9.9 5.2A10.8 10.8 0 0 1 12 5c6.1 0 9.5 7 9.5 7a16.5 16.5 0 0 1-3.2 4.2M6.2 6.2C3.8 7.8 2.5 12 2.5 12s3.4 7 9.5 7c1 0 2-.2 2.9-.5'
                        : 'M2.5 12s3.4-7 9.5-7 9.5 7 9.5 7-3.4 7-9.5 7-9.5-7-9.5-7Z'
                );
                eyePupil.classList.toggle('hidden', isHidden);
            });
        });

        const otpInputs = Array.from(document.querySelectorAll('[data-otp-digit]'));
        const otpForm = otpInputs.length ? otpInputs[0].form : null;

        otpInputs.forEach((input, index) => {
            input.addEventListener('input', () => {
                input.value = input.value.replace(/\D/g, '').slice(-1);
                if (input.value && otpInputs[index + 1]) {
                    otpInputs[index + 1].focus();
                }
            });

            input.addEventListener('keydown', (event) => {
                if (event.key === 'Backspace' && input.value === '' && otpInputs[index - 1]) {
                    otpInputs[index - 1].focus();
                } else if (event.key === 'ArrowLeft' && otpInputs[index - 1]) {
                    otpInputs[index - 1].focus();
                } else if (event.key === 'ArrowRight' && otpInputs[index + 1]) {
                    otpInputs[index + 1].focus();
                }
            });

            input.addEventListener('paste', (event) => {
                const pastedDigits = event.clipboardData.getData('text').replace(/\D/g, '').slice(0, 6);
                if (!pastedDigits) {
                    return;
                }
                event.preventDefault();
                const startIndex = otpInputs.indexOf(input);
                pastedDigits.split('').forEach((digit, pastedIndex) => {
                    if (otpInputs[startIndex + pastedIndex]) {
                        otpInputs[startIndex + pastedIndex].value = digit;
                    }
                });
                const focusIndex = Math.min(startIndex + pastedDigits.length, otpInputs.length) - 1;
                otpInputs[focusIndex].focus();
            });
        });

        if (otpForm) {
            otpForm.addEventListener('submit', (event) => {
                if (otpInputs.some((input) => !/^[0-9]$/.test(input.value))) {
                    event.preventDefault();
                    otpInputs.find((input) => input.value === '').focus();
                }
            });
        }

        const countdown = document.getElementById('otp-countdown');
        if (countdown) {
            const expiresAt = Number(countdown.dataset.expiresAt) * 1000;
            const verifyButton = document.getElementById('verify-otp-button');
            const updateCountdown = () => {
                const secondsLeft = Math.max(0, Math.ceil((expiresAt - Date.now()) / 1000));
                const minutes = Math.floor(secondsLeft / 60).toString().padStart(2, '0');
                const seconds = (secondsLeft % 60).toString().padStart(2, '0');
                countdown.textContent = secondsLeft > 0
                    ? `The code expires in ${minutes}:${seconds}.`
                    : 'This code has expired. Request a new one.';
                if (secondsLeft === 0) {
                    otpInputs.forEach((input) => { input.disabled = true; });
                    if (verifyButton) {
                        verifyButton.disabled = true;
                        verifyButton.classList.add('cursor-not-allowed', 'opacity-50');
                    }
                }
            };
            updateCountdown();
            window.setInterval(updateCountdown, 1000);
        }
    </script>
</body>
</html>
