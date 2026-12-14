<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard') | CDO Staff Portal</title>
    <script>
        try {
            if (localStorage.getItem('cdo-theme') === 'dark') {
                document.documentElement.dataset.theme = 'dark';
            }
        } catch (error) {
            console.error('Unable to load the saved appearance preference.', error);
        }
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-50 font-sans text-slate-800 antialiased">
    <div id="sidebar-overlay" class="fixed inset-0 z-30 hidden bg-slate-950/50 lg:hidden"></div>
    <aside id="dashboard-sidebar" class="fixed inset-y-0 left-0 z-40 flex w-64 -translate-x-full flex-col overflow-hidden border-r border-slate-200 bg-[#172b3a] text-white shadow-xl transition-transform duration-200 lg:translate-x-0">
        <div class="flex h-16 shrink-0 items-center gap-2 px-2.5">
            <button id="sidebar-logo-toggle" type="button" class="hidden h-10 w-10 shrink-0 items-center justify-center overflow-hidden rounded-xl border border-white/15 bg-white p-1.5 shadow-sm transition hover:bg-slate-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#f2b84b]" aria-label="Expand sidebar" title="Expand sidebar">
                <img src="{{ asset('cdo-logo.png') }}" alt="CDO VAMS home" class="h-full w-full object-contain">
            </button>
            <a id="sidebar-brand-link" href="{{ route('profile.show') }}" class="flex min-w-0 flex-1 items-center gap-2">
                <img src="{{ asset('cdo-logo.png') }}" alt="CDO VAMS logo" class="h-10 w-10 shrink-0 rounded-xl border border-white/15 bg-white p-1 object-contain shadow-sm">
                <span class="sidebar-copy flex min-w-0 flex-1 flex-col">
                    <span class="truncate text-base font-bold leading-tight tracking-tight text-white">CDO VAMS</span>
                    <span class="truncate text-[10px] font-medium leading-tight text-slate-300">{{ auth()->user()->role === 'Guard' ? 'Gate Personnel Console' : 'Administrator Panel' }}</span>
                </span>
            </a>
            <button id="sidebar-toggle" type="button" class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg border border-white/15 bg-white/10 p-2.5 text-white transition hover:bg-white/15 hover:text-[#f2b84b] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#f2b84b]" aria-label="Collapse sidebar" aria-expanded="true" aria-controls="dashboard-sidebar" title="Collapse sidebar">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" d="M4 6h16M4 12h16M4 18h16"/>
                </svg>
            </button>
        </div>

        <div class="flex min-h-0 flex-1 flex-col overflow-y-auto px-3 pb-3 pt-4">
            <nav class="flex flex-col gap-3">
                @if (auth()->user()->hasModuleAccess('dashboard'))
                <a href="{{ route('dashboard') }}" title="Dashboard" @class([
                    'sidebar-nav-link flex min-h-11 items-center gap-3 rounded-lg px-2.5 text-sm font-semibold transition-colors',
                    'bg-[#f2b84b] text-[#172b3a] shadow-sm' => request()->routeIs('dashboard'),
                    'text-slate-600 hover:bg-slate-100 hover:text-[#172b3a]' => ! request()->routeIs('dashboard'),
                ])>
                    <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <rect x="3" y="3" width="7" height="7" rx="1"/>
                        <rect x="14" y="3" width="7" height="7" rx="1"/>
                        <rect x="3" y="14" width="7" height="7" rx="1"/>
                        <rect x="14" y="14" width="7" height="7" rx="1"/>
                    </svg>
                    <span class="sidebar-copy">Dashboard</span>
                </a>
                @endif

                @if (auth()->user()->hasModuleAccess('employees'))
                <a href="{{ route('employees.index') }}" title="Employees" @class([
                    'sidebar-nav-link flex min-h-11 items-center gap-3 rounded-lg px-2.5 text-sm font-semibold transition-colors',
                    'bg-[#f2b84b] text-[#172b3a] shadow-sm' => request()->routeIs('employees.*'),
                    'text-slate-600 hover:bg-slate-100 hover:text-[#172b3a]' => ! request()->routeIs('employees.*'),
                ])>
                    <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <circle cx="9" cy="7" r="3"/>
                        <circle cx="17" cy="9" r="2.5"/>
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 20v-2a5 5 0 0 1 5-5h2a5 5 0 0 1 5 5v2M15 14a4 4 0 0 1 6 3v3"/>
                    </svg>
                    <span class="sidebar-copy">Employees</span>
                </a>
                @endif

                @if (auth()->user()->hasModuleAccess('vehicles'))
                <a href="{{ route('vehicles.index') }}" title="Registered Vehicles" @class([
                    'sidebar-nav-link flex min-h-11 items-center gap-3 rounded-lg px-2.5 text-sm font-semibold transition-colors',
                    'bg-[#f2b84b] text-[#172b3a] shadow-sm' => request()->routeIs('vehicles.*'),
                    'text-slate-600 hover:bg-slate-100 hover:text-[#172b3a]' => ! request()->routeIs('vehicles.*'),
                ])>
                    <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 17h14l-1-7H6l-1 7Zm2-7 2-4h6l2 4M7 17v2m10-2v2M9 13h6"/>
                    </svg>
                    <span class="sidebar-copy">Registered Vehicles</span>
                </a>
                @endif

                @if (auth()->user()->hasModuleAccess('gate-scanner'))
                <a href="{{ route('gate-scanner.index') }}" title="Gate Scanner" @class([
                    'sidebar-nav-link flex min-h-11 items-center gap-3 rounded-lg px-2.5 text-sm font-semibold transition-colors',
                    'bg-[#f2b84b] text-[#172b3a] shadow-sm' => request()->routeIs('gate-scanner.*'),
                    'text-slate-600 hover:bg-slate-100 hover:text-[#172b3a]' => ! request()->routeIs('gate-scanner.*'),
                ])>
                    <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M8 3H5a2 2 0 0 0-2 2v3m13-5h3a2 2 0 0 1 2 2v3M8 21H5a2 2 0 0 1-2-2v-3m13 5h3a2 2 0 0 0 2-2v-3M8 8h8v8H8z"/>
                    </svg>
                    <span class="sidebar-copy">Gate Scanner</span>
                </a>
                @endif

                @if (auth()->user()->hasModuleAccess('logs'))
                <a href="{{ route('logs.index') }}" title="Logs &amp; Reports" @class([
                    'sidebar-nav-link flex min-h-11 items-center gap-3 rounded-lg px-2.5 text-sm font-semibold transition-colors',
                    'bg-[#f2b84b] text-[#172b3a] shadow-sm' => request()->routeIs('logs.*'),
                    'text-slate-600 hover:bg-slate-100 hover:text-[#172b3a]' => ! request()->routeIs('logs.*'),
                ])>
                    <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <rect x="5" y="4" width="14" height="17" rx="2"/>
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 2v4m6-4v4M9 10h6M9 14h6M9 18h4"/>
                    </svg>
                    <span class="sidebar-copy">Logs &amp; Reports</span>
                </a>
                @endif

                @if (auth()->user()->hasModuleAccess('my-vehicles'))
                <a href="{{ route('my-vehicles.index') }}" title="My Vehicles" @class([
                    'sidebar-nav-link flex min-h-11 items-center gap-3 rounded-lg px-2.5 text-sm font-semibold transition-colors',
                    'bg-[#f2b84b] text-[#172b3a] shadow-sm' => request()->routeIs('my-vehicles.*'),
                    'text-slate-600 hover:bg-slate-100 hover:text-[#172b3a]' => ! request()->routeIs('my-vehicles.*'),
                ])>
                    <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 16l2-5h14l2 5v4h-2v-2H5v2H3v-4Zm3-5 2-4h8l2 4M7 14h.01M17 14h.01"/>
                    </svg>
                    <span class="sidebar-copy">My Vehicles</span>
                </a>
                @endif
                </nav>

            @if (auth()->user()->hasModuleAccess('settings'))
            <div class="sidebar-bottom-links mt-auto pt-8">
                <a href="{{ route('settings.index') }}" title="Settings &amp; Permissions" @class([
                    'sidebar-nav-link flex min-h-11 items-center gap-3 rounded-lg px-2.5 text-sm font-semibold transition-colors',
                    'bg-[#f2b84b] text-[#172b3a] shadow-sm' => request()->routeIs('settings.*'),
                    'text-slate-600 hover:bg-slate-100 hover:text-[#172b3a]' => ! request()->routeIs('settings.*'),
                ])>
                    <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <circle cx="12" cy="12" r="3"/>
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19.4 15a1.7 1.7 0 0 0 .34 1.88l.06.06-1.42 1.42-.06-.06a1.7 1.7 0 0 0-1.88-.34 1.7 1.7 0 0 0-1.04 1.56V19.6h-2v-.08a1.7 1.7 0 0 0-1.04-1.56 1.7 1.7 0 0 0-1.88.34l-.06.06-1.42-1.42.06-.06A1.7 1.7 0 0 0 9.3 15a1.7 1.7 0 0 0-1.56-1.04H7.6v-2h.14A1.7 1.7 0 0 0 9.3 10.92a1.7 1.7 0 0 0-.34-1.88l-.06-.06L10.32 7.56l.06.06A1.7 1.7 0 0 0 12.26 7.28 1.7 1.7 0 0 0 13.3 5.72v-.14h2v.14a1.7 1.7 0 0 0 1.04 1.56 1.7 1.7 0 0 0 1.88-.34l.06-.06L19.7 8.3l-.06.06A1.7 1.7 0 0 0 19.3 10.24a1.7 1.7 0 0 0 1.56 1.04h.14v2h-.14A1.7 1.7 0 0 0 19.4 15Z"/>
                    </svg>
                    <span class="sidebar-copy">Settings &amp; Permissions</span>
                </a>
            </div>
            @endif
        </div>

        @auth
            <div class="sidebar-account shrink-0">
                <div class="sidebar-profile-card mx-3 my-3 flex items-center gap-3 rounded-xl border border-white/15 bg-white/10 p-2.5">
                    <a href="{{ route('profile.show') }}" class="flex min-w-0 flex-1 items-center gap-3 rounded-lg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#172b3a]" aria-label="View profile details">
                        @if (auth()->user()->profile_photo_path)
                            <img src="{{ Storage::disk('public')->url(auth()->user()->profile_photo_path) }}" alt="{{ auth()->user()->name }} profile photo" class="h-11 w-11 shrink-0 rounded-full object-cover ring-2 ring-white shadow-sm">
                        @else
                            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-blue-100 text-lg font-bold text-blue-700 ring-2 ring-white shadow-sm" role="img" aria-label="{{ auth()->user()->name }} profile photo">
                                {{ strtoupper(substr(auth()->user()->name, 0, 1)) }}
                            </span>
                        @endif
                        <span class="sidebar-profile-details min-w-0">
                            <span class="block truncate text-sm font-semibold text-white">{{ auth()->user()->name }}</span>
                            <span class="mt-0.5 block truncate text-xs text-slate-300">{{ auth()->user()->role }}</span>
                        </span>
                    </a>
                    <form method="POST" action="{{ route('logout') }}" class="sidebar-logout shrink-0" data-alert-action="logout">
                        @csrf
                        <button type="submit" class="flex h-9 w-9 items-center justify-center rounded-lg text-slate-300 transition hover:bg-rose-500/15 hover:text-rose-300 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-400" aria-label="Log out" title="Log out">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M10 17l5-5-5-5m5 5H3m9-9h6a3 3 0 0 1 3 3v12a3 3 0 0 1-3 3h-6"/>
                            </svg>
                        </button>
                    </form>
                </div>
            </div>
        @endauth

    </aside>

    <div id="dashboard-content" class="min-h-screen lg:ml-64">
        <header class="sticky top-0 z-20 flex h-16 items-center justify-between border-b border-slate-200 bg-[#172b3a] px-5 text-white backdrop-blur sm:px-8">
            <div class="flex items-center gap-3">
                <button id="sidebar-mobile-toggle" type="button" class="rounded-lg p-2 text-white/80 hover:bg-white/10 hover:text-white lg:hidden" aria-label="Open navigation" aria-expanded="false" aria-controls="dashboard-sidebar">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" d="M4 6h16M4 12h16M4 18h16"/>
                    </svg>
                </button>
                <span class="text-sm font-medium text-white/65">CDO VAMS</span>
                <span class="hidden text-white/30 sm:inline">/</span>
                <span class="hidden text-sm font-semibold text-white sm:inline">@yield('breadcrumb', 'Dashboard')</span>
            </div>
            <div class="flex items-center gap-3">
                <span class="hidden rounded-full border border-amber-200 bg-amber-50 px-3 py-1 text-[11px] font-bold uppercase tracking-wide text-amber-700 sm:inline-flex">Test mode</span>
            </div>
        </header>

        <main class="mx-auto w-full max-w-[1440px] px-4 py-7 sm:px-8 sm:py-9">
            @yield('content')
        </main>
    </div>

    @if ($errors->any() || session()->has('status'))
        <div
            id="session-alert"
            data-alert-type="{{ $errors->any() ? 'error' : 'success' }}"
            data-alert-message="{{ $errors->any() ? $errors->first() : session('status') }}"
            hidden
        ></div>
    @endif

    <div id="app-alert-toast" role="status" aria-live="polite" aria-atomic="true" hidden class="fixed left-1/2 top-5 z-[80] hidden w-[min(24rem,calc(100vw-2rem))] -translate-x-1/2 items-start gap-3 rounded-xl border border-emerald-200 bg-white p-4 text-slate-800 shadow-xl">
        <span data-alert-icon="success" class="mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-emerald-50 text-emerald-700" aria-hidden="true">
            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="m5 12 4 4L19 6"/>
            </svg>
        </span>
        <span data-alert-icon="error" hidden class="mt-0.5 hidden flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-rose-50 text-rose-700" aria-hidden="true">
            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4m0 4h.01M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/>
            </svg>
        </span>
        <p data-alert-message class="min-w-0 flex-1 pt-1 text-sm font-medium leading-5"></p>
        <button type="button" data-alert-dismiss aria-label="Dismiss message" class="rounded-md p-1 text-slate-400 transition hover:bg-slate-100 hover:text-slate-700">
            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path stroke-linecap="round" d="m6 6 12 12M18 6 6 18"/>
            </svg>
        </button>
    </div>

    <dialog id="action-confirmation" aria-labelledby="action-confirmation-title" aria-describedby="action-confirmation-message" class="fixed left-1/2 top-1/2 m-0 w-[min(90vw,28rem)] -translate-x-1/2 -translate-y-1/2 rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-slate-950/50 backdrop:backdrop-blur-sm">
        <div class="p-6 sm:p-7">
            <div class="flex items-start gap-4">
                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-amber-50 text-[#172b3a]" aria-hidden="true">
                    <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9.1 9a3 3 0 0 1 5.8 1c0 2-3 3-3 3m.1 4h.01M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/>
                    </svg>
                </span>
                <div class="pt-0.5">
                    <h2 id="action-confirmation-title" class="text-lg font-bold tracking-tight text-[#172b3a]">Confirm action</h2>
                    <p id="action-confirmation-message" class="mt-1 text-sm leading-5 text-slate-600"></p>
                </div>
            </div>
            <div class="mt-6 flex justify-end gap-3">
                <button type="button" data-alert-cancel autofocus class="inline-flex h-10 items-center justify-center rounded-lg border border-slate-300 px-4 text-sm font-semibold text-slate-700 transition hover:bg-slate-50 focus:outline-none focus:ring-4 focus:ring-slate-200">Cancel</button>
                <button type="button" data-alert-confirm class="inline-flex h-10 items-center justify-center rounded-lg bg-[#172b3a] px-4 text-sm font-semibold text-white transition hover:bg-[#10212d] focus:outline-none focus:ring-4 focus:ring-amber-200">Continue</button>
            </div>
        </div>
    </dialog>
</body>
</html>
