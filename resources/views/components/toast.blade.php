{{--
  Wadah notifikasi. Isi dirender sepenuhnya oleh resources/js/toast.js
  (Vanilla JS, tanpa SweetAlert2 sesuai batasan library).

  Palet warna mengikuti DESIGN_SYSTEM.md § 18: hijau = sukses, amber =
  perhatian, merah = kritis, biru = informasional. Teks selalu ikut, tidak
  pernah warna saja.
--}}
@props([
    'position' => 'bottom-right',
])

<div id="toast-container"
     data-position="{{ $position }}"
     class="pointer-events-none fixed z-50 flex w-full max-w-sm flex-col gap-2
            {{ $position === 'top-right' ? 'right-6 top-6' : 'bottom-6 right-6' }}"
     role="status"
     aria-live="polite"></div>
