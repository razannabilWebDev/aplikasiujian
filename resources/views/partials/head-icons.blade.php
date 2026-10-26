{{--
  Ikon tab browser & home-screen — memakai mark EduLock yang sama dengan
  `public/images/EduLock-without-text.svg` (DESIGN_SYSTEM.md § 2).

  - PNG 16/32 untuk tab, `favicon.ico` (16/32/48) sebagai cadangan browser
    lama yang meminta /favicon.ico langsung.
  - `apple-touch-icon` 180x180 berlatar putih: iOS merender area transparan
    sebagai hitam, jadi versi bertanda transparan tidak dipakai di sana.

  Partial ini sengaja dipisah agar ketiga layout (app/exam/guest) tidak
  menduplikasi markup yang sama.
--}}
<link rel="icon" type="image/png" sizes="32x32" href="{{ asset('images/favicon-32.png') }}">
<link rel="icon" type="image/png" sizes="16x16" href="{{ asset('images/favicon-16.png') }}">
<link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
<link rel="apple-touch-icon" sizes="180x180" href="{{ asset('images/apple-touch-icon.png') }}">
