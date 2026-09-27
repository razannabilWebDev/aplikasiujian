@props([
    'name' => null,
    'title' => null,
    'maxWidth' => 'max-w-lg',
])

{{--
  Modal konfirmasi. Dibuka lewat `data-modal-open="#id"` agar Room Ujian
  tetap bebas distraksi (tanpa SweetAlert2, sesuai batasan library).

  `title` WAJIB ada di daftar @props di atas. Tanpa itu, `title="..."` yang
  dikirim pemakai jatuh ke `$attributes` dan tidak pernah sampai ke
  `{{ $title }}` -- komponennya diam-diam selalu mencetak "Konfirmasi".
  KarenaBlade komponen anonim tidak melempar error untuk atribut yang tak
  mendeklarasikan, bug ini tidak akan kelihatan sampai Someone benar-benar
  memakai judul yang berbeda.

  Penarget event (Esc, klik backdrop, tombol tutup) ditangani oleh
  `resources/js/modal.js` lewat atribut `data-modal-*`, bukan di sini --
  supaya modal tetap punya satu driver untuk seluruh aplikasi.
--}}
<div id="{{ $name }}"
     class="fixed inset-0 z-40 hidden items-center justify-center bg-primary/40 p-6"
     role="dialog"
     aria-modal="true"
     aria-labelledby="{{ $name }}-title"
     {{ $attributes->only('class') }}>
    <div data-modal-panel
         class="w-full {{ $maxWidth }} rounded-lg border border-line bg-neutral p-6 shadow-lg">
        <h3 id="{{ $name }}-title" class="text-base font-semibold">
            {{ $title ?? 'Konfirmasi' }}
        </h3>

        <div class="mt-3 text-sm text-secondary">
            {{ $slot }}
        </div>

        <div class="mt-6 flex justify-end gap-3">
            {{ $footer }}
        </div>
    </div>
</div>
