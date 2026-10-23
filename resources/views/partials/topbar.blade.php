@php
    $user = auth()->user();
@endphp

{{-- `id` untuk hook `@media print` (lihat blok print di resources/css/app.css):
     topbar adalah chrome navigasi dan tidak boleh ikut tercetak.

     `sticky top-0` + `shrink-0` membuat navbar tetap terlihat saat konten
     digulir, di semua breakpoint (sidebar sendiri `sticky` hanya di `lg`+).
     `z-30` sengaja dipilih: di atas konten, tetapi di bawah overlay drawer
     (`z-40`), modal (`z-40`), sidebar & toast (`z-50`) -- jadi membuka
     drawer di ponsel tetap menutupi topbar. Latar `bg-neutral` solid di
     mode terang maupun gelap, sehingga konten tidak tembus di bawahnya. --}}
<header id="app-topbar" class="sticky top-0 z-30 flex h-16 shrink-0 items-center justify-between gap-4 border-b border-line bg-neutral px-4 lg:px-10">
    {{-- Breadcrumb + identitas pengguna --}}
    <div class="flex min-w-0 items-center gap-3">
        {{-- Tombol hamburger: hanya muncul di bawah `lg`, membuka drawer
             sidebar (lihat `resources/js/sidebar.js`). --}}
        <button type="button"
                data-sidebar-toggle
                class="flex h-9 w-9 shrink-0 items-center justify-center rounded-md text-secondary transition-colors hover:bg-muted hover:text-primary lg:hidden"
                aria-label="Buka menu navigasi"
                aria-expanded="false"
                aria-controls="app-sidebar">
            <x-icon name="menu" />
        </button>

        <p class="truncate text-sm font-semibold">{{ $user?->role->label() }}</p>
    </div>

    <div class="flex items-center gap-2">
        {{-- Identitas pengguna (DESIGN_SYSTEM.md § 4 — topbar): nama + peran.
             Menjadi tautan ke form ganti kata sandi sejak 8.6 — satu pintu
             masuk kedua yang tidak bergantung pada sidebar (sidebar hilang
             saat drawer tertutup, topbar hilang di bawah `sm`). Di ponsel
             seluruh blok ini tersembunyi, jadi grup AKUN di sidebar yang
             tetap menjadi satu-satunya jalan di sana. --}}
        <a href="{{ route('account.password.edit') }}"
           class="hidden items-center gap-2.5 rounded-md px-2 py-1 transition-colors hover:bg-muted sm:flex"
           title="Ganti kata sandi">
            <span class="flex h-8 w-8 items-center justify-center rounded-md bg-brand/10 text-sm font-bold text-brand-ink">
                {{ mb_strtoupper(mb_substr($user?->name ?? '?', 0, 1)) }}
            </span>
            <div class="leading-tight">
                <p class="text-sm font-semibold">{{ $user?->name }}</p>
                <p class="text-caption text-secondary">{{ $user?->class_name ?: $user?->role->label() }}</p>
            </div>
        </a>
        {{-- Toggle tema gelap (DESIGN_SYSTEM.md § 24; perilaku dari
             resources/js/theme.js, token dark di resources/css/app.css) --}}
        <button type="button"
                data-theme-toggle
                class="flex h-9 w-9 items-center justify-center rounded-md text-secondary transition-colors hover:bg-muted hover:text-primary"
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
    </div>
</header>