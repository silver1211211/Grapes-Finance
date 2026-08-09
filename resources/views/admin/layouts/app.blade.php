<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Admin') — Grapes Finance</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        [x-cloak] { display: none !important; }

        /* Prevent horizontal scrolling globally */
        html, body { overflow-x: hidden; max-width: 100%; }

        /* Sidebar slide transition */
        #sidebar {
            transition: transform 0.28s cubic-bezier(0.4, 0, 0.2, 1);
        }

        /* Overlay fade transition */
        #sidebarOverlay {
            transition: opacity 0.28s ease;
        }

        /* Responsive table scroll */
        .table-responsive { overflow-x: auto; -webkit-overflow-scrolling: touch; }
    </style>
</head>
<body class="bg-gray-100 min-h-screen">

<div class="flex h-screen overflow-hidden">

    {{-- ── Mobile overlay (behind sidebar, in front of content) ──────────── --}}
    <div id="sidebarOverlay"
         class="fixed inset-0 bg-black/50 z-30 opacity-0 pointer-events-none lg:hidden"></div>

    {{-- ── Sidebar ─────────────────────────────────────────────────────────── --}}
    {{-- Mobile: fixed, slides from left. Desktop (lg+): relative, always visible --}}
    <aside id="sidebar"
           class="fixed inset-y-0 left-0 z-40 w-64 bg-purple-900 text-white flex-shrink-0 flex flex-col
                  -translate-x-full
                  lg:relative lg:translate-x-0 lg:z-auto">

        <div class="px-6 py-5 border-b border-purple-700 flex items-center justify-between">
            <div>
                <h1 class="text-xl font-bold">🍇 Grapes Finance</h1>
                <p class="text-purple-300 text-xs mt-1">Admin Panel</p>
            </div>
            {{-- Close button — mobile only --}}
            <button id="sidebarCloseBtn"
                    class="lg:hidden text-purple-300 hover:text-white focus:outline-none ml-2"
                    aria-label="Close menu">
                <i class="fas fa-times text-lg"></i>
            </button>
        </div>

        <nav class="flex-1 px-4 py-4 space-y-1 overflow-y-auto">
            <a href="{{ route('admin.dashboard') }}"
               class="nav-link flex items-center gap-3 px-3 py-2 rounded-lg {{ request()->routeIs('admin.dashboard') ? 'bg-purple-700' : 'hover:bg-purple-800' }} transition">
                <i class="fas fa-home w-5"></i> Dashboard
            </a>
            <a href="{{ route('admin.users.index') }}"
               class="nav-link flex items-center gap-3 px-3 py-2 rounded-lg {{ request()->routeIs('admin.users.*') ? 'bg-purple-700' : 'hover:bg-purple-800' }} transition">
                <i class="fas fa-users w-5"></i> Users
            </a>
            <a href="{{ route('admin.transactions.index') }}"
               class="nav-link flex items-center gap-3 px-3 py-2 rounded-lg {{ request()->routeIs('admin.transactions.*') ? 'bg-purple-700' : 'hover:bg-purple-800' }} transition">
                <i class="fas fa-exchange-alt w-5"></i> Transactions
            </a>
            <a href="{{ route('admin.deposits.index') }}"
               class="nav-link flex items-center gap-3 px-3 py-2 rounded-lg {{ request()->routeIs('admin.deposits.*') ? 'bg-purple-700' : 'hover:bg-purple-800' }} transition">
                <i class="fas fa-arrow-down w-5"></i> Deposits
            </a>
            <a href="{{ route('admin.withdrawals.index') }}"
               class="nav-link flex items-center gap-3 px-3 py-2 rounded-lg {{ request()->routeIs('admin.withdrawals.*') ? 'bg-purple-700' : 'hover:bg-purple-800' }} transition">
                <i class="fas fa-arrow-up w-5"></i> Withdrawals
            </a>
            <a href="{{ route('admin.treasury.index') }}" class="nav-link flex items-center gap-3 px-3 py-2 rounded-lg {{ request()->routeIs('admin.treasury.*') ? 'bg-purple-700' : 'hover:bg-purple-800' }} transition">
                <i class="fas fa-vault w-5"></i> Treasury
            </a>
            <a href="{{ route('admin.investments.index') }}"
               class="nav-link flex items-center gap-3 px-3 py-2 rounded-lg {{ request()->routeIs('admin.investments.*') ? 'bg-purple-700' : 'hover:bg-purple-800' }} transition">
                <i class="fas fa-chart-line w-5"></i> Investments
            </a>

            <div class="pt-3 border-t border-purple-700 mt-3">
                <p class="text-purple-400 text-xs uppercase px-3 mb-2">Settings</p>
                <a href="{{ route('admin.settings.index') }}"
                   class="nav-link flex items-center gap-3 px-3 py-2 rounded-lg {{ request()->routeIs('admin.settings.index') ? 'bg-purple-700' : 'hover:bg-purple-800' }} transition">
                    <i class="fas fa-cog w-5"></i> Bot Settings
                </a>
                <a href="{{ route('admin.settings.referral') }}"
                   class="nav-link flex items-center gap-3 px-3 py-2 rounded-lg {{ request()->routeIs('admin.settings.referral') ? 'bg-purple-700' : 'hover:bg-purple-800' }} transition">
                    <i class="fas fa-share-alt w-5"></i> Referral Settings
                </a>
                <a href="{{ route('admin.referrals.index') }}"
                   class="nav-link flex items-center gap-3 px-3 py-2 rounded-lg {{ request()->routeIs('admin.referrals.*') ? 'bg-purple-700' : 'hover:bg-purple-800' }} transition">
                    <i class="fas fa-network-wired w-5"></i> Referral Overview
                </a>
                <a href="{{ route('admin.demo-activity.index') }}"
                   class="nav-link flex items-center gap-3 px-3 py-2 rounded-lg {{ request()->routeIs('admin.demo-activity.*') ? 'bg-purple-700' : 'hover:bg-purple-800' }} transition">
                    <i class="fas fa-flask w-5"></i> Demo Activity
                </a>
                <a href="{{ route('admin.settings.platform-stats') }}"
                   class="nav-link flex items-center gap-3 px-3 py-2 rounded-lg {{ request()->routeIs('admin.settings.platform-stats') ? 'bg-purple-700' : 'hover:bg-purple-800' }} transition">
                    <i class="fas fa-chart-bar w-5"></i> Platform Stats
                </a>
                <a href="{{ route('admin.settings.affiliated-bots') }}"
                   class="nav-link flex items-center gap-3 px-3 py-2 rounded-lg {{ request()->routeIs('admin.settings.affiliated-bots') ? 'bg-purple-700' : 'hover:bg-purple-800' }} transition">
                    <i class="fas fa-robot w-5"></i> Affiliated Bots
                </a>
                <a href="{{ route('admin.red-packets.index') }}"
                   class="nav-link flex items-center gap-3 px-3 py-2 rounded-lg {{ request()->routeIs('admin.red-packets.*') ? 'bg-purple-700' : 'hover:bg-purple-800' }} transition">
                    <i class="fas fa-gift w-5"></i> Red Packets
                </a>
                <a href="{{ route('admin.daily-bonus.index') }}"
                   class="nav-link flex items-center gap-3 px-3 py-2 rounded-lg {{ request()->routeIs('admin.daily-bonus.*') ? 'bg-purple-700' : 'hover:bg-purple-800' }} transition">
                    <i class="fas fa-apple-alt w-5"></i> Daily Bonus
                </a>
                <a href="{{ route('admin.support.index') }}"
                   class="nav-link flex items-center gap-3 px-3 py-2 rounded-lg {{ request()->routeIs('admin.support.*') ? 'bg-purple-700' : 'hover:bg-purple-800' }} transition">
                    <i class="fas fa-comments w-5"></i>
                    <span>Chats</span>
                    @php $supportUnread = \App\Models\SupportConversation::sum('unread_admin_count'); @endphp
                    @if($supportUnread > 0)
                        <span class="ml-auto bg-red-500 text-white text-xs rounded-full px-1.5 py-0.5 min-w-[18px] text-center">{{ $supportUnread }}</span>
                    @endif
                </a>
            </div>
        </nav>

        <div class="px-4 py-4 border-t border-purple-700">
            <p class="text-purple-300 text-sm mb-2">{{ session('admin_name') }}</p>
            <form action="{{ route('admin.logout') }}" method="POST">
                @csrf
                <button type="submit" class="w-full text-left text-red-300 hover:text-red-100 text-sm flex items-center gap-2">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </button>
            </form>
        </div>
    </aside>

    {{-- ── Main content area ───────────────────────────────────────────────── --}}
    <main class="flex-1 min-w-0 flex flex-col overflow-hidden">

        {{-- Topbar — fixed at top of main content column --}}
        <header class="bg-white shadow-sm px-4 py-3 flex items-center justify-between flex-shrink-0 sticky top-0 z-20">
            <div class="flex items-center gap-3 min-w-0">
                {{-- Hamburger — mobile only --}}
                <button id="menuBtn"
                        class="lg:hidden flex-shrink-0 inline-flex items-center justify-center w-9 h-9 rounded-lg text-gray-600 hover:bg-gray-100 focus:outline-none transition"
                        aria-label="Open menu">
                    <i class="fas fa-bars text-lg"></i>
                </button>
                <h2 class="text-lg font-semibold text-gray-800 truncate">@yield('page-title', 'Dashboard')</h2>
            </div>
            <span class="text-sm text-gray-500 flex-shrink-0 ml-3">{{ now()->format('D, d M Y') }}</span>
        </header>

        {{-- Page content --}}
        <div class="flex-1 overflow-y-auto overflow-x-hidden">
            <div class="p-4 md:p-6">
                @if(session('success'))
                    <div class="mb-4 bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded">
                        {{ session('success') }}
                    </div>
                @endif

                @if($errors->any())
                    <div class="mb-4 bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded">
                        @foreach($errors->all() as $error)
                            <div>{{ $error }}</div>
                        @endforeach
                    </div>
                @endif

                @yield('content')
            </div>
        </div>
    </main>
</div>


{{-- ── Custom Confirm Modal ─────────────────────────────────────────── --}}
<div id="confirmModal" style="display:none" class="fixed inset-0 z-50 flex items-center justify-center">
    <div class="absolute inset-0 bg-black/50" id="confirmOverlay"></div>
    <div class="relative bg-white rounded-2xl shadow-2xl w-full max-w-sm mx-4 p-6">
        <div class="flex items-start gap-4 mb-4">
            <div class="w-10 h-10 shrink-0 rounded-full bg-red-100 flex items-center justify-center">
                <i class="fas fa-exclamation-triangle text-red-600 text-sm"></i>
            </div>
            <div>
                <h3 class="font-semibold text-gray-800 text-base leading-tight" id="confirmTitle">Confirm Action</h3>
                <p class="text-sm text-gray-500 mt-1" id="confirmMessage">Are you sure?</p>
            </div>
        </div>
        <div class="flex gap-3 justify-end mt-6">
            <button id="confirmCancel"
                class="px-5 py-2 text-sm rounded-lg border border-gray-300 text-gray-700 hover:bg-gray-50 transition font-medium">
                Cancel
            </button>
            <button id="confirmOk"
                class="px-5 py-2 text-sm rounded-lg bg-red-600 hover:bg-red-700 text-white font-semibold transition">
                Confirm
            </button>
        </div>
    </div>
</div>

<script>
// ── Confirm modal ─────────────────────────────────────────────────────────
(function () {
    const modal     = document.getElementById('confirmModal');
    const msgEl     = document.getElementById('confirmMessage');
    const titleEl   = document.getElementById('confirmTitle');
    const okBtn     = document.getElementById('confirmOk');
    const cancelBtn = document.getElementById('confirmCancel');
    const overlay   = document.getElementById('confirmOverlay');
    let pendingForm  = null;

    function open(message, title, form) {
        msgEl.textContent   = message;
        titleEl.textContent = title || 'Confirm Action';
        pendingForm = form;
        modal.style.display = 'flex';
    }

    function close() {
        modal.style.display = 'none';
        pendingForm = null;
    }

    cancelBtn.addEventListener('click', close);
    overlay.addEventListener('click', close);
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });

    okBtn.addEventListener('click', function () {
        if (pendingForm) pendingForm.submit();
        close();
    });

    // Capture phase so stopPropagation on parent elements (e.g. row-expand guards) can't block us
    document.addEventListener('click', function (e) {
        const trigger = e.target.closest('[data-confirm]');
        if (!trigger) return;
        e.preventDefault();
        const form = trigger.closest('form')
            || (trigger.dataset.confirmForm ? document.getElementById(trigger.dataset.confirmForm) : null);
        open(trigger.dataset.confirm, trigger.dataset.confirmTitle || 'Confirm Action', form);
    }, true);
})();

// ── Responsive sidebar ────────────────────────────────────────────────────
(function () {
    const sidebar       = document.getElementById('sidebar');
    const overlay       = document.getElementById('sidebarOverlay');
    const menuBtn       = document.getElementById('menuBtn');
    const closeBtn      = document.getElementById('sidebarCloseBtn');
    const LG_BREAKPOINT = 1024;

    function isMobile() { return window.innerWidth < LG_BREAKPOINT; }

    function openSidebar() {
        sidebar.classList.remove('-translate-x-full');
        overlay.classList.remove('opacity-0', 'pointer-events-none');
        overlay.classList.add('opacity-100');
        document.body.style.overflow = 'hidden'; // prevent body scroll while sidebar open
    }

    function closeSidebar() {
        sidebar.classList.add('-translate-x-full');
        overlay.classList.remove('opacity-100');
        overlay.classList.add('opacity-0', 'pointer-events-none');
        document.body.style.overflow = '';
    }

    // On resize to desktop — always show sidebar, reset state
    function handleResize() {
        if (!isMobile()) {
            sidebar.classList.remove('-translate-x-full');
            overlay.classList.add('opacity-0', 'pointer-events-none');
            overlay.classList.remove('opacity-100');
            document.body.style.overflow = '';
        } else {
            // Back to mobile — ensure sidebar is hidden
            if (!sidebar.classList.contains('sidebar-open')) {
                sidebar.classList.add('-translate-x-full');
            }
        }
    }

    menuBtn?.addEventListener('click', function () {
        if (isMobile()) openSidebar();
    });

    closeBtn?.addEventListener('click', function () {
        if (isMobile()) closeSidebar();
    });

    overlay?.addEventListener('click', function () {
        if (isMobile()) closeSidebar();
    });

    // Close when any nav link is clicked on mobile
    sidebar?.querySelectorAll('a.nav-link').forEach(function (link) {
        link.addEventListener('click', function () {
            if (isMobile()) closeSidebar();
        });
    });

    // Close on Escape
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && isMobile()) closeSidebar();
    });

    window.addEventListener('resize', handleResize);

    // Initial state — ensure desktop shows sidebar on first load
    handleResize();
})();
</script>

@stack('scripts')
</body>
</html>
