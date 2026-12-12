<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

$document = ($_GET['document'] ?? '') === 'terms' ? 'terms' : 'privacy';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, follow">
    <title><?= $document === 'privacy' ? 'Privacy Policy' : 'Terms of Use' ?> | Culianan Wellness Center</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-stone-50 text-slate-800">
    <header class="border-b bg-white">
        <div class="mx-auto flex max-w-4xl items-center justify-between gap-4 px-5 py-5">
            <a href="index.php" class="font-bold text-emerald-900 hover:underline">Culianan Wellness Center</a>
            <a href="index.php" class="text-sm font-semibold text-emerald-800 hover:underline">Back to home</a>
        </div>
    </header>

    <main class="mx-auto max-w-4xl px-4 py-10 sm:px-6">
        <nav class="mb-6 flex flex-wrap gap-3 text-sm font-semibold" aria-label="Legal documents">
            <a
                href="legal.php?document=privacy"
                class="rounded-lg px-4 py-2 <?= $document === 'privacy' ? 'bg-emerald-800 text-white' : 'border border-emerald-800 text-emerald-800 hover:bg-emerald-50' ?>"
                <?= $document === 'privacy' ? 'aria-current="page"' : '' ?>
            >Privacy policy</a>
            <a
                href="legal.php?document=terms"
                class="rounded-lg px-4 py-2 <?= $document === 'terms' ? 'bg-emerald-800 text-white' : 'border border-emerald-800 text-emerald-800 hover:bg-emerald-50' ?>"
                <?= $document === 'terms' ? 'aria-current="page"' : '' ?>
            >Terms of use</a>
        </nav>

        <?php if ($document === 'privacy'): ?>
            <article class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-10">
                <p class="text-sm font-bold uppercase tracking-widest text-emerald-700">Culianan Wellness Center</p>
                <h1 class="mt-2 text-3xl font-black text-slate-900">Privacy Policy</h1>
                <p class="mt-2 text-sm text-slate-500">Last updated: November 15, 2026</p>

                <div class="mt-8 space-y-7 leading-7 text-slate-700">
                    <section>
                        <h2 class="text-xl font-bold text-slate-900">1. About this policy</h2>
                        <p class="mt-2">This policy explains how Culianan Wellness Center handles personal information submitted through this website and its patient services. We handle information in accordance with applicable Philippine privacy laws, including the Data Privacy Act of 2012 (Republic Act No. 10173) and its implementing rules.</p>
                    </section>

                    <section>
                        <h2 class="text-xl font-bold text-slate-900">2. Information we collect</h2>
                        <p class="mt-2">Depending on the services you use, the website may collect:</p>
                        <ul class="mt-2 list-inside list-disc space-y-1">
                            <li>Account details such as your name and email address, and a securely hashed password.</li>
                            <li>Registration and contact details such as date of birth and contact number.</li>
                            <li>Appointment details such as schedule date, time, and status.</li>
                            <li>Patient profile and ITR Assessment information, which may include address, date of birth, guardian or spouse details, family or PhilHealth numbers, occupation or education, contact details, and chief complaints. Profile details are reused for future ITR Assessments and can be updated in My Profile.</li>
                            <li>Limited technical information needed to operate and protect the website, such as session data and security logs, depending on the hosting configuration.</li>
                        </ul>
                        <p class="mt-2">Health and identification details may be sensitive personal information. Please provide only accurate information requested for the service.</p>
                    </section>

                    <section>
                        <h2 class="text-xl font-bold text-slate-900">3. How we use information</h2>
                        <p class="mt-2">We use submitted information to create and manage patient accounts, verify registrations, coordinate appointments and wellness services, review ITR Assessments, send account or appointment messages, protect the website, and comply with applicable obligations.</p>
                    </section>

                    <section>
                        <h2 class="text-xl font-bold text-slate-900">4. Who may receive information</h2>
                        <p class="mt-2">Authorized wellness center staff and administrators may access information when needed to provide and manage services. The website may use its configured email delivery provider to send password-reset codes and appointment notices to the registered address. Appointment notices may include your name, appointment date and time, and status. Email providers process messages under their own privacy terms.</p>
                        <p class="mt-2">We do not sell personal information. We disclose it outside the center only when needed to operate the service, when you request or authorize it, or when required or permitted by law.</p>
                    </section>

                    <section>
                        <h2 class="text-xl font-bold text-slate-900">5. Passwords, OTPs, and security</h2>
                        <p class="mt-2">Passwords are stored as password hashes and are not sent back to you by email. Password-reset codes are temporary, expire after five minutes, and are intended for one-time use. We use reasonable administrative and technical safeguards, but no website or email transmission can be guaranteed completely secure. Never share your password or OTP.</p>
                    </section>

                    <section>
                        <h2 class="text-xl font-bold text-slate-900">6. Retention</h2>
                        <p class="mt-2">We keep information for as long as needed to provide services, maintain required patient and appointment records, resolve issues, and meet applicable legal or operational requirements. Retention periods may differ by record type. When information is no longer needed, it should be securely deleted or anonymized in accordance with applicable requirements.</p>
                    </section>

                    <section>
                        <h2 class="text-xl font-bold text-slate-900">7. Cookies and sessions</h2>
                        <p class="mt-2">The website uses a session cookie to support sign-in and protect account activity. Your browser can be configured to block cookies, but some account features may then not work correctly.</p>
                    </section>

                    <section>
                        <h2 class="text-xl font-bold text-slate-900">8. Your privacy rights</h2>
                        <p class="mt-2">Subject to applicable law and verification of your identity, you may have the right to be informed about, access, correct, object to, or request blocking, erasure, or other action concerning your personal information. You may also raise a concern with the National Privacy Commission. Contact the Culianan Wellness Center through its official channels to make a privacy request.</p>
                    </section>

                    <section>
                        <h2 class="text-xl font-bold text-slate-900">9. Changes and questions</h2>
                        <p class="mt-2">We may update this policy when the website or its practices change. The updated date above indicates the latest revision. For questions or requests, contact the Culianan Wellness Center through its official contact channels.</p>
                    </section>
                </div>
            </article>
        <?php else: ?>
            <article class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-10">
                <p class="text-sm font-bold uppercase tracking-widest text-emerald-700">Culianan Wellness Center</p>
                <h1 class="mt-2 text-3xl font-black text-slate-900">Terms of Use</h1>
                <p class="mt-2 text-sm text-slate-500">Last updated: November 15, 2026</p>

                <div class="mt-8 space-y-7 leading-7 text-slate-700">
                    <section>
                        <h2 class="text-xl font-bold text-slate-900">1. Using this website</h2>
                        <p class="mt-2">These terms apply when you access the Culianan Wellness Center website and patient services. By using an account or submitting information, you agree to use the service lawfully and follow these terms. If you do not agree, do not use the account features.</p>
                    </section>

                    <section>
                        <h2 class="text-xl font-bold text-slate-900">2. Account responsibilities</h2>
                        <p class="mt-2">Provide accurate, current information and update it when it changes. Keep your password and one-time verification codes private. You are responsible for activity performed through your account. Notify the center through its official channels if you believe your account has been accessed without permission.</p>
                    </section>

                    <section>
                        <h2 class="text-xl font-bold text-slate-900">3. Acceptable use</h2>
                        <p class="mt-2">Do not use the website to submit knowingly false information, impersonate another person, interfere with its operation, attempt unauthorized access, or misuse information belonging to another patient or staff member. Access may be limited or suspended when needed to protect users, records, or the service, subject to applicable law.</p>
                    </section>

                    <section>
                        <h2 class="text-xl font-bold text-slate-900">4. Appointments and services</h2>
                        <p class="mt-2">Appointment requests and schedules are subject to review, availability, and confirmation by authorized center staff. Check your account and email for updates. Email delivery may be delayed or filtered, so it is not the only source of appointment information. The website does not guarantee that every listed activity or service will be available at a particular time.</p>
                        <p class="mt-2">Wellness services provided by the center are free as stated on this website; availability and eligibility may depend on the center's operating guidelines.</p>
                    </section>

                    <section>
                        <h2 class="text-xl font-bold text-slate-900">5. Health and emergency information</h2>
                        <p class="mt-2">Website content and account tools are for service coordination and general information. They do not replace a consultation with a qualified health professional, diagnosis, or treatment. Do not use this website for emergencies. If you need urgent medical help, contact local emergency services or go to the nearest emergency facility.</p>
                    </section>

                    <section>
                        <h2 class="text-xl font-bold text-slate-900">6. Privacy</h2>
                        <p class="mt-2">Our collection and handling of personal information is described in the <a href="legal.php?document=privacy" class="font-semibold text-emerald-800 underline">Privacy Policy</a>, which forms part of these terms.</p>
                    </section>

                    <section>
                        <h2 class="text-xl font-bold text-slate-900">7. Availability and changes</h2>
                        <p class="mt-2">We work to keep the website available and current, but access may be interrupted for maintenance, technical issues, or circumstances beyond the center's control. Features and these terms may be changed to reflect service or legal requirements. Continued use after an update means you accept the revised terms, to the extent permitted by law.</p>
                    </section>

                    <section>
                        <h2 class="text-xl font-bold text-slate-900">8. Applicable law and contact</h2>
                        <p class="mt-2">These terms are governed by applicable laws of the Republic of the Philippines. For questions about the website or these terms, contact the Culianan Wellness Center through its official contact channels.</p>
                    </section>
                </div>
            </article>
        <?php endif; ?>
    </main>

    <footer class="bg-emerald-950 px-6 py-6 text-center text-sm text-emerald-200">
        &copy; <?= date('Y') ?> Culianan Wellness Center
    </footer>
</body>
</html>
