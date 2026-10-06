{{--
  Tombol lihat / sembunyikan kata sandi — DESIGN_SYSTEM.md § 5.

  Digunakan oleh form login, form ganti kata sandi (8.6), dan halaman mana
  pun yang membutuhkannya. Markup SVG diambil dari login lama supaya tampilan
  halaman login tidak berubah sama sekali — komponen ini memang sengaja
  mengekstrak yang sudah ada, bukan menambah gaya baru.

  Kontrak:
  - `target` = id pada `<input type="password">` yang dikendalikan.
    Dipakai oleh `resources/js/auth/password-toggle.js` lewat
    `data-password-toggle` + `getElementById`.
  - `type="button"` — ia tidak boleh mengirim nama apa pun ke server.
  - Atribut `aria-controls` dan `aria-label` dipasang oleh JS saat
    sinkronisasi awal, jadi di markup cukup nilai awal yang benar.
--}}
@props(['target'])

<button type="button"
        data-password-toggle="{{ $target }}"
        aria-controls="{{ $target }}"
        aria-label="Tampilkan kata sandi"
        {{ $attributes->class([
            'absolute inset-y-1 right-1 flex w-9 items-center justify-center rounded-md text-secondary transition-colors hover:bg-muted hover:text-primary',
        ]) }}>
    <svg data-password-icon="hidden" viewBox="0 0 24 24" fill="none" stroke="currentColor"
         stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"
         aria-hidden="true" class="h-5 w-5">
        <path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12Z"/>
        <circle cx="12" cy="12" r="3"/>
    </svg>
    <svg data-password-icon="visible" viewBox="0 0 24 24" fill="none" stroke="currentColor"
         stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"
         aria-hidden="true" class="hidden h-5 w-5">
        <path d="M4 4l16 16"/>
        <path d="M9.9 5.8A9.6 9.6 0 0 1 12 5.5c6 0 9.5 6.5 9.5 6.5a17 17 0 0 1-2.7 3.5"/>
        <path d="M6.3 7.8A16.7 16.7 0 0 0 2.5 12S6 18.5 12 18.5c1.3 0 2.5-.3 3.5-.8"/>
        <path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/>
    </svg>
</button>