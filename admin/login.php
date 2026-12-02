<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Bootstrap.php';

if (\App\Auth::check()) {
    redirect('index.php');
}

$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if ($email === '' || $password === '') {
        $error = 'Please enter both your email address and password.';
    } elseif (\App\Auth::attempt($email, $password)) {
        flash('success', 'Welcome back to the GLAD Academy Certificate Portal.');
        redirect('index.php');
    } else {
        $error = 'Invalid email address or password. Please check your credentials and try again.';
    }
}

$flashes = get_flashes();
$academyName = \App\Settings::get('academy_name', 'GLAD SOLAR & CCTV ACADEMY');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Login — <?= e($academyName) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;500;600;700;800&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        navy: '#1f1f8a',
                        'navy-deep': '#1a237e',
                        'navy-dark': '#16166b',
                        solar: '#f26a2e',
                        'solar-deep': '#e0561c',
                        gold: '#f2b705',
                        'gold-bright': '#ffe800',
                        cream: '#fcfbf7',
                    },
                    fontFamily: {
                        sans: ['Montserrat', 'ui-sans-serif', 'system-ui', 'sans-serif'],
                        serif: ['Playfair Display', 'Georgia', 'serif'],
                    }
                }
            }
        }
    </script>
    <link rel="stylesheet" href="../assets/css/app.css">
</head>
<body class="min-h-screen bg-navy-dark flex flex-col justify-center items-center px-4 py-10 font-sans relative overflow-x-hidden">
    <!-- Subtle geometric background accents -->
    <div class="fixed inset-0 pointer-events-none overflow-hidden">
        <div class="absolute -top-24 -right-24 w-96 h-96 rounded-full bg-navy/60 blur-3xl"></div>
        <div class="absolute -bottom-24 -left-24 w-96 h-96 rounded-full bg-solar/15 blur-3xl"></div>
    </div>

    <div class="w-full max-w-md relative z-10">
        <!-- Main Card -->
        <div class="bg-cream rounded-2xl shadow-2xl overflow-hidden border border-gold/40">
            <!-- Top Tri-Stripe Accent -->
            <div class="h-2 w-full flex">
                <div class="flex-1 bg-solar"></div>
                <div class="flex-1 bg-gold-bright"></div>
                <div class="flex-1 bg-navy"></div>
            </div>

            <!-- Navy Brand Header -->
            <div class="bg-navy px-8 pt-7 pb-6 text-center text-white border-b border-gold/30">
                <div class="mx-auto w-20 h-20 rounded-full bg-white p-1.5 shadow-lg ring-4 ring-gold/60 flex items-center justify-center mb-4">
                    <img src="../assets/img/logo_round.png" alt="GLAD Academy Logo" class="w-full h-full object-contain rounded-full">
                </div>
                <h1 class="font-serif text-xl sm:text-2xl font-bold tracking-wide text-white"><?= e($academyName) ?></h1>
                <p class="text-xs font-semibold tracking-widest uppercase text-gold-bright mt-1">Admin Certificate Portal</p>
            </div>

            <!-- Form Body -->
            <div class="p-6 sm:p-8">
                <?php foreach ($flashes as $flash):
                    $isErr = ($flash['type'] ?? '') === 'error';
                    $cls = $isErr
                        ? 'bg-red-50 border-red-200 text-red-800'
                        : 'bg-indigo-50 border-indigo-200 text-navy-deep';
                ?>
                    <div class="mb-5 px-4 py-3 rounded-xl border text-xs sm:text-sm font-medium <?= $cls ?>" role="alert">
                        <?= e($flash['message'] ?? '') ?>
                    </div>
                <?php endforeach; ?>

                <?php if ($error !== ''): ?>
                    <div class="mb-5 flex items-start gap-2.5 px-4 py-3 rounded-xl bg-red-50 border border-red-200 text-red-800 text-xs sm:text-sm font-medium" role="alert">
                        <svg class="w-5 h-5 text-red-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        <span><?= e($error) ?></span>
                    </div>
                <?php endif; ?>

                <form method="post" action="login.php" class="space-y-5" novalidate>
                    <?= csrf_field() ?>

                    <div>
                        <label for="email" class="block text-xs font-bold uppercase tracking-wider text-navy-deep mb-1.5">Email Address</label>
                        <input
                            type="email"
                            id="email"
                            name="email"
                            value="<?= e($email) ?>"
                            required
                            autofocus
                            autocomplete="email"
                            placeholder="admin@anaedogroup.net"
                            class="w-full px-4 py-2.5 rounded-xl border border-slate-300 bg-white text-slate-900 text-sm focus:outline-none focus:ring-2 focus:ring-navy focus:border-navy transition"
                        >
                    </div>

                    <div>
                        <label for="password" class="block text-xs font-bold uppercase tracking-wider text-navy-deep mb-1.5">Password</label>
                        <div class="relative">
                            <input
                                type="password"
                                id="password"
                                name="password"
                                required
                                autocomplete="current-password"
                                placeholder="Enter your password"
                                class="w-full px-4 py-2.5 pr-11 rounded-xl border border-slate-300 bg-white text-slate-900 text-sm focus:outline-none focus:ring-2 focus:ring-navy focus:border-navy transition"
                            >
                            <button
                                type="button"
                                id="toggle-password"
                                class="absolute inset-y-0 right-0 px-3 flex items-center text-slate-500 hover:text-navy focus:outline-none"
                                aria-label="Show or hide password"
                            >
                                <svg id="eye-show" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                </svg>
                                <svg id="eye-hide" class="w-5 h-5 hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"/>
                                </svg>
                            </button>
                        </div>
                    </div>

                    <button
                        type="submit"
                        class="w-full py-3 px-4 rounded-xl bg-solar hover:bg-solar-deep text-white font-bold text-sm tracking-wide shadow-md hover:shadow-lg transition-all focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-solar"
                    >
                        Sign In to Admin Portal
                    </button>
                </form>

                <div class="mt-6 pt-5 border-t border-slate-200/80 text-center">
                    <a href="../index.php" class="inline-flex items-center gap-1.5 text-xs font-semibold text-navy hover:text-solar transition-colors">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
                        Back to Public Verification Portal
                    </a>
                </div>
            </div>
        </div>
    </div>

    <script>
        (function () {
            const btn = document.getElementById('toggle-password');
            const input = document.getElementById('password');
            const eyeShow = document.getElementById('eye-show');
            const eyeHide = document.getElementById('eye-hide');
            if (!btn || !input) return;

            btn.addEventListener('click', function () {
                const isPwd = input.type === 'password';
                input.type = isPwd ? 'text' : 'password';
                eyeShow.classList.toggle('hidden', isPwd);
                eyeHide.classList.toggle('hidden', !isPwd);
            });
        })();
    </script>
</body>
</html>
