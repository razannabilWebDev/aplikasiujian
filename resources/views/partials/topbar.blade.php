@php
    $user = auth()->user();
@endphp

<header class="flex h-16 items-center justify-between gap-4 border-b border-line px-6 lg:px-10">
    {{-- Judul breadcrumb sederhana --}}
    <div class="min-w-0">
        <p class="truncate text-sm font-semibold">{{ $user?->role->label() }}</p>
    </div>

    <div class="flex items-center gap-2">
        {{-- Toggle tema gelap (design.md: Dark Mode Inversion) --}}
        <button type="button"
                data-theme-toggle
                class="flex h-9 w-9 items-center justify-center rounded-md text-secondary transition-colors hover:bg-surface hover:text-primary"
                aria-label="Ganti mode terang/gelap">
            <svg data-icon="light" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"
                 stroke-linecap="round" aria-hidden="true" class="h-5 w-5">
                <circle cx="12" cy="12" r="4.5"/>
                <path d="M12 2v2M12 20v2M2 12h2M20 12h2M4.9 4.9l1.5 1.5M17.6 17.6l1.5 1.5M19.1 4.9l-1.5 1.5M6.4 17.6l-1.5 1.5"/>
            </svg>
            <svg data-icon="dark" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"
                 stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="hidden h-5 w-5">
                <path d="M20 14.5A8.5 8.5 0 0 1 9.5 4a8.5 8.5 0 1 0 10.5 10.5z"/>
            </svg>
        </button>

        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit"
                    class="flex h-9 items-center gap-2 rounded-md px-3 text-sm font-medium text-secondary transition-colors hover:bg-surface hover:text-primary">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"
                     stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="h-5 w-5">
                    <path d="M15 17l5-5-5-5M20 12H9M12 3H6a1 1 0 0 0-1 1v16a1 1 0 0 0 1 1h6"/>
                </svg>
                Keluar
            </button>
        </form>
    </div>
</header>
