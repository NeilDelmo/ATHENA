<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <x-favicon />
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title>@yield('page_title') | {{ config('app.name', 'ATHENA') }}</title>

        @include('partials.theme-script')

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=plus-jakarta-sans:400,500,600,700,800&display=swap" rel="stylesheet" />
        @vite('resources/css/app.css')
    </head>
    <body class="font-sans antialiased">
        <main class="relative flex min-h-screen items-center justify-center overflow-hidden bg-slate-50 px-6 py-12 text-slate-900 dark:bg-slate-950 dark:text-white">
            <div class="absolute inset-x-0 top-0 h-1 bg-red-600"></div>
            <div class="absolute -left-24 -top-24 h-72 w-72 rounded-full bg-gray-50 blur-3xl dark:bg-slate-800"></div>
            <div class="absolute -bottom-24 -right-24 h-72 w-72 rounded-full bg-slate-200/80 blur-3xl dark:bg-slate-800/50"></div>

            <section class="relative w-full max-w-lg rounded-3xl border border-slate-200 bg-white p-8 text-center shadow-xl shadow-slate-200/60 dark:border-slate-800 dark:bg-slate-900 dark:shadow-black/20 sm:p-10">
                <a href="{{ url('/') }}" class="inline-flex items-center gap-2 text-sm font-black tracking-[0.2em] text-red-600 dark:text-red-400">
                    <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-red-600 text-base tracking-normal text-white shadow-lg shadow-red-600/20">A</span>
                    ATHENA
                </a>

                <div class="mx-auto mt-8 flex h-16 w-16 items-center justify-center rounded-2xl bg-gray-100 text-red-600 dark:bg-slate-800 dark:text-red-300">
                    <svg class="h-8 w-8" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z" />
                    </svg>
                </div>

                <p class="mt-6 text-xs font-black uppercase tracking-[0.24em] text-red-600 dark:text-red-400">Error @yield('code')</p>
                <h1 class="mt-3 text-3xl font-black tracking-tight text-slate-900 dark:text-white">@yield('heading')</h1>
                <p class="mx-auto mt-3 max-w-sm text-sm leading-6 text-slate-500 dark:text-slate-400">
                    @yield('message')
                </p>

                <div class="mt-8 flex justify-center">
                    <a href="@yield('recovery_url', auth()->check() ? route('dashboard') : url('/'))" class="inline-flex items-center justify-center rounded-xl bg-red-600 px-5 py-3 text-sm font-bold text-white shadow-lg shadow-red-600/20 transition hover:bg-red-700 focus:outline-none focus:ring-2 focus:ring-red-500 focus:ring-offset-2 dark:focus:ring-offset-slate-900">
                        @yield('recovery_label', auth()->check() ? 'Go to my dashboard' : 'Return home')
                    </a>
                </div>

                <p class="mt-8 text-xs text-slate-400 dark:text-slate-500">If this keeps happening, contact the ATHENA system administrator.</p>
            </section>
        </main>
        <x-back-link href="{{ $__env->yieldContent('recovery_url', auth()->check() ? route('dashboard') : url('/')) }}"
            onclick="if (history.length > 1) { event.preventDefault(); history.back(); }">Back to previous page</x-back-link>
    </body>
</html>
