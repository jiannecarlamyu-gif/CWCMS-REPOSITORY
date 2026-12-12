<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Culianan Wellness Center</title>

    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>

    <!-- JavaScript -->
    <script src="app.js" defer></script>

    <meta name="description"
          content="Culianan Wellness Center provides free community wellness services.">
</head>

<body class="bg-stone-50 text-slate-800">

<!-- NAVIGATION -->
<header class="sticky top-0 z-50 border-b bg-white/95 backdrop-blur">
    <div class="mx-auto flex max-w-7xl items-center justify-between px-5 py-4">

        <a href="index.php" class="flex items-center gap-4">
            <span class="flex h-12 w-12 shrink-0 items-center justify-center overflow-hidden rounded-full bg-white">
                <img src="zamboanga-city-seal.png" alt="" class="h-full w-full object-contain">
            </span>

            <span class="block">
                <span class="block text-xl font-bold leading-6 text-slate-900">
                    Culianan Wellness Center
                </span>
                <span class="mt-1 block text-sm leading-5 text-slate-500">
                    Care for every community member
                </span>
            </span>
        </a>

        <nav class="hidden items-center gap-6 md:flex">
            <a href="#home" class="font-medium hover:text-emerald-700">
                Home
            </a>

            <a href="#weekly-schedule" class="font-medium hover:text-emerald-700">
                Weekly Schedule
            </a>

            <a href="#services" class="font-medium hover:text-emerald-700">
                Services
            </a>

            <a href="#how-it-works" class="font-medium hover:text-emerald-700">
                How It Works
            </a>

            <a href="login.php"
               class="rounded-xl border border-emerald-800 px-5 py-2 font-bold text-emerald-800 hover:bg-emerald-50">
                Sign In
            </a>

            <a href="register.php"
               class="rounded-xl bg-emerald-800 px-5 py-2 font-bold text-white hover:bg-emerald-900">
                Register
            </a>
        </nav>

        <button id="menuButton"
                class="rounded-lg border px-4 py-2 text-xl md:hidden"
                aria-label="Open navigation menu"
                aria-controls="mobileMenu"
                aria-expanded="false">
            ☰
        </button>
    </div>

    <!-- MOBILE MENU -->
    <nav id="mobileMenu" class="hidden border-t bg-white p-5 md:hidden">
        <div class="flex flex-col gap-4">
            <a href="#home">Home</a>
            <a href="#weekly-schedule">Weekly Schedule</a>
            <a href="#services">Services</a>
            <a href="#how-it-works">How It Works</a>
            <a href="login.php">Sign In</a>
            <a href="register.php"
               class="rounded-lg bg-emerald-800 p-3 text-center font-bold text-white">
                Register as Patient
            </a>
        </div>
    </nav>
</header>

<!-- HERO SECTION -->
<section
    id="home"
    class="scroll-mt-24 bg-emerald-950 bg-cover bg-center text-white"
    style="background-image: linear-gradient(rgba(2, 44, 34, 0.84), rgba(2, 44, 34, 0.84)), url('Image1.jpg');"
>
    <div class="mx-auto grid max-w-7xl items-center gap-12 px-6 py-20 md:grid-cols-2 md:py-28">

        <div>
            <span class="rounded-full border border-emerald-400/30 bg-emerald-900 px-4 py-2 text-sm text-emerald-200">
                Your Community Wellness Center
            </span>

            <h2 class="mt-7 text-4xl font-black leading-tight md:text-6xl">
                Your Health Matters.
                <span class="text-emerald-300">
                    We're Here for You.
                </span>
            </h2>

            <p class="mt-6 max-w-xl text-lg leading-8 text-emerald-100">
                Welcome to Culianan Wellness Center. Discover our weekly
                health activities, manage your appointments, and stay
                connected with your community health team.
            </p>

            <div class="mt-8 flex flex-wrap gap-4">
                <a href="register.php"
                   class="rounded-xl bg-white px-6 py-3 font-bold text-emerald-950 transition hover:bg-emerald-100">
                    Get Started 
                </a>

                <a href="#weekly-schedule"
                   class="rounded-xl border border-white/40 px-6 py-3 font-bold transition hover:bg-white/10">
                    View Weekly Schedule
                </a>
            </div>
        </div>

    </div>
</section>

<!-- WEEKLY SCHEDULE -->
<section id="weekly-schedule" class="scroll-mt-24 py-20">
    <div class="mx-auto max-w-7xl px-6">

        <div class="text-center">
            <p class="font-bold uppercase tracking-widest text-emerald-700">
                Plan Your Visit
            </p>

            <h2 class="mt-3 text-3xl font-black md:text-4xl">
                Weekly Schedule of Activities
            </h2>

            <p class="mx-auto mt-4 max-w-2xl leading-7 text-slate-600">
                Check the wellness center's regular activities and find the services offered throughout the week.
            </p>
        </div>

        <?php
        $schedule = [
            [
                "Monday",
                "Primary Health Care",
                "Primary health services and general consultation.",
                "bg-emerald-50"
            ],
            [
                "Tuesday",
                "Prenatal Check-up",
                "Maternal health support and prenatal check-ups.",
                "bg-rose-50"
            ],
            [
                "Wednesday",
                "Immunization",
                "Immunization services and preventive care.",
                "bg-sky-50"
            ],
            [
                "Thursday",
                "Family Planning",
                "Family planning information and counseling.",
                "bg-amber-50"
            ],
            [
                "Friday",
                "Consultation / Clinic Day",
                "Consultation and clinic services.",
                "bg-violet-50"
            ],
            [
                "Saturday",
                "Records & Coordination",
                "Half-day operations and record updating.",
                "bg-orange-50"
            ]
        ];
        ?>

        <div class="mt-12 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">

            <?php foreach ($schedule as $item): ?>

                <article class="<?= htmlspecialchars($item[3]) ?> rounded-2xl border border-slate-200 p-7 transition duration-300 hover:-translate-y-1 hover:shadow-lg">

                    <p class="font-bold uppercase tracking-widest text-emerald-800">
                        <?= htmlspecialchars($item[0]) ?>
                    </p>

                    <h3 class="mt-4 text-xl font-black">
                        <?= htmlspecialchars($item[1]) ?>
                    </h3>

                    <p class="mt-3 leading-7 text-slate-600">
                        <?= htmlspecialchars($item[2]) ?>
                    </p>

                </article>

            <?php endforeach; ?>

        </div>

        <p class="mt-6 text-center text-sm text-slate-500">
            Please confirm service availability and appointment details with center staff.
        </p>

    </div>
</section>

<!-- SERVICES -->
<section id="services" class="scroll-mt-24 bg-white py-20">
    <div class="mx-auto max-w-7xl px-6">

        <div class="text-center">
            <p class="font-bold uppercase tracking-widest text-emerald-700">
                What You Can Do
            </p>

            <h2 class="mt-3 text-3xl font-black md:text-4xl">
                Wellness Center Services
            </h2>
        </div>

        <div class="mt-12 grid gap-6 md:grid-cols-2 lg:grid-cols-4">

            <?php
            $services = [
                ["01", "Patient Registration", "Register your information and maintain your personal account."],
                ["02", "ITR Assessment", "Complete your assessment form and review your information."],
                ["03", "Appointments", "View appointment details and stay updated about schedule changes."],
                ["04", "Health Records", "Access the records and information available to your account."]
            ];

            foreach ($services as $service):
            ?>

                <article class="rounded-2xl border border-slate-200 p-6 transition hover:border-emerald-300 hover:shadow-lg">

                    <span class="text-sm font-black text-emerald-700">
                        <?= htmlspecialchars($service[0]) ?>
                    </span>

                    <h3 class="mt-4 text-xl font-black">
                        <?= htmlspecialchars($service[1]) ?>
                    </h3>

                    <p class="mt-3 leading-7 text-slate-600">
                        <?= htmlspecialchars($service[2]) ?>
                    </p>

                </article>

            <?php endforeach; ?>

        </div>

    </div>
</section>

<!-- HOW IT WORKS -->
<section id="how-it-works" class="scroll-mt-24 bg-gray px-6 py-16 md:py-16">
    <div class="mx-auto max-w-7xl">

        <div class="text-center">
            <p class="font-bold uppercase tracking-[0.2em] text-emerald-700">
                How It Works
            </p>

            <h2 class="mt-3 text-3xl font-black md:text-4xl">
                Start in three simple steps
            </h2>
        </div>

        <div class="relative mt-16 grid gap-10 md:grid-cols-3 md:gap-0">
            <div aria-hidden="true"
                 class="absolute left-[16.67%] right-[16.67%] top-[30px] hidden border-t border-dashed border-emerald-300 md:block">
            </div>

            <article class="relative z-10 text-center">
                <span class="mx-auto flex h-[60px] w-[60px] items-center justify-center rounded-full bg-emerald-700 text-xl font-bold text-white">
                    1
                </span>
                <h3 class="mt-8 text-xl font-semibold text-slate-900">Register</h3>
                <p class="mx-auto mt-4 max-w-md text-base leading-7 text-slate-600">
                    Fill in your personal information. The system checks it and prevents duplicate records.
                </p>
            </article>

            <article class="relative z-10 text-center">
                <span class="mx-auto flex h-[60px] w-[60px] items-center justify-center rounded-full bg-emerald-700 text-xl font-bold text-white">
                    2
                </span>
                <h3 class="mt-8 text-xl font-semibold text-slate-900">Staff review</h3>
                <p class="mx-auto mt-4 max-w-md text-base leading-7 text-slate-600">
                    Wellness Center staff verify your registration, and you are notified of the result.
                </p>
            </article>

            <article class="relative z-10 text-center">
                <span class="mx-auto flex h-[60px] w-[60px] items-center justify-center rounded-full bg-emerald-700 text-xl font-bold text-white">
                    3
                </span>
                <h3 class="mt-8 text-xl font-semibold text-slate-900">Sign in and use</h3>
                <p class="mx-auto mt-4 max-w-md text-base leading-7 text-slate-600">
                    Check schedules, complete your ITR Assessment, and follow your notifications.
                </p>
            </article>
        </div>

    </div>
</section>

<!-- FOOTER -->
<footer class="bg-emerald-950 px-6 py-10 text-center text-white">
    <h2 class="text-xl font-black">
        Culianan Wellness Center
    </h2>

    <p class="mt-3 text-emerald-200">
        Caring for our community, one visit at a time.
    </p>

    <p class="mt-2 font-bold text-amber-200">
        Wellness services are free.
    </p>

    <p class="mt-6 text-sm text-emerald-200">
        <a href="legal.php?document=privacy" class="hover:text-white hover:underline">Privacy policy</a>
        <span class="px-1.5">·</span>
        <a href="legal.php?document=terms" class="hover:text-white hover:underline">Terms of use</a>
    </p>

    <p class="mt-3 text-sm text-emerald-300">
        &copy; <?= date("Y") ?> Culianan Wellness Center
    </p>
</footer>

</body>
</html>