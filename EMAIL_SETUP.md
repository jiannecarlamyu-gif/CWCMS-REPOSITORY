# Gmail email setup

Password reset verification codes and patient appointment notifications use
Gmail SMTP through PHPMailer. Configure:

- `CWC_GMAIL_ADDRESS`: the Gmail account used to send reset codes and
  appointment notifications.
- `CWC_GMAIL_APP_PASSWORD`: a Google App Password for that account.

For XAMPP, copy `email_config.example.php` to `email_config.local.php` in the
project root and replace the example values. The local file is excluded from
Git and blocked from direct web requests. Alternatively, set both variables
above in the PHP/Apache process environment.

For hosted deployments, configure these values on the web server too; a
local `email_config.local.php` is not automatically copied to production.
The host must allow outbound SMTP on port 587 (STARTTLS) or 465 (SMTPS). If
both attempts fail, check the PHP error log for the `Password reset SMTP
attempt failed on port ...` entries. Some hosts block outbound SMTP; use an
email relay supported by the host in that case.

Enable 2-Step Verification on the Gmail account and create an App Password in
Google Account security settings. Use an App Password, not the normal Gmail
password. Revoke any App Password previously pasted into source code or chat;
never commit credentials.

Install the project dependency from the project root:

```powershell
& 'C:\xampp\php\php.exe' -d extension=zip 'C:\ProgramData\ComposerSetup\bin\composer.phar' install
```

Run `password_reset_migration.sql` against the database configured in
`database.php`. Patients enter their registered email on the sign-in page and
then enter the emailed six-digit code at `reset_password.php`. The screen
counts down to the code's 5-minute expiry. Codes allow at most five
verification attempts and can only be used once; only a keyed hash is stored.
New passwords are hashed with PHP's `password_hash()`; existing passwords are
never emailed.

When staff or administrators schedule or update an appointment, the
notification is emailed to the patient's registered email address. The
appointment remains saved if email delivery fails; the technical error is
logged and the dashboard reports the delivery issue.
