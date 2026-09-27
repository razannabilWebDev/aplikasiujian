{{-- Halaman placeholder untuk modul yang belum diimplementasikan. --}}
<x-layouts.app :title="$title" :subtitle="$phase">
    <x-card>
        <div class="flex flex-col items-center gap-3 py-8 text-center">
            <x-icon name="exam" class="h-10 w-10 text-secondary" />

            <p class="text-sm text-secondary">
                Modul <strong class="text-primary">{{ $title }}</strong> sedang dibangun.
            </p>

            <x-badge variant="tertiary">{{ $phase }}</x-badge>

            <p class="max-w-md text-label text-secondary">
                Rute dan proteksi RBAC sudah aktif. Implementasi modul ini
                dijadwalkan pada fase yang tertera di atas.
            </p>
        </div>
    </x-card>
</x-layouts.app>
