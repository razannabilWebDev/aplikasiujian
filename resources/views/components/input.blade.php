@props([
    'label' => null,
    'name' => null,
    'error' => null,
    'hint' => null,
    'inputClass' => null,
    'value' => null,
])

{{--
  DESIGN_SYSTEM.md § 17 — Input.

  State yang diimplementasikan: default · focus · filled · disabled ·
  error · success (lewat `input-class` pemakai).

  Fokus keyboard sengaja TIDAK memakai `focus:outline-none`. Aturan global
  `:focus-visible` di `resources/css/app.css` sudah memberi outline navy
  yang hanya muncul untuk navigasi keyboard — persis yang diminta § 24
  ("Visible focus states"). Kalau `focus:outline-none` ditambahkan, aturan
  itu ikut mati karena layer utility menang atas layer base, dan bentuk
  fokus keyboard hilang sama sekali.
--}}
<div {{ $attributes->only('class')->class('w-full') }}>
    @if ($label)
        <label @if ($name) for="{{ $name }}" @endif
               class="mb-1.5 block text-label font-medium text-secondary">{{ $label }}</label>
    @endif

    {{-- $attributes Aside dari `class` diteruskan ke <input>. Nilai `value` dan
      `old()` ditangani terpisah supaya error tidak muncul sebagai teks mentah
      di dalam atribut (XSS).

      `old()` tetap menang kalau ada: form yang me-redirect (create, update,
      import) harus selalu menampilkan isian terakhir siswa, bukan nilai
      bawaan pemanggil. Prop `value` hanya untuk form yang TIDAK me-redirect --
      terutama form filter GET, yang isiannya hanya hidup di query string.
      Tanpa prop itu, combo filter harus menulis gaya input mentah sendiri dan
      berakhir dengan dua atribut `value` yang saling bertabrakan.

      `class` milik pemakai jatuh ke <div> pembungkus, bukan ke <input> --
      kalau tidak, class itu akan menimpa gaya dasar input. Butuh gaya
      tambahan pada elemen inputnya? Pakai prop `inputClass`.

      Slot `$trailing` dipakai untuk affix di dalam input (mis. tombol
      lihat/sembunyikan kata sandi di login). Karena berada di dalam
      pembungkus `relative` yang sama, ia bisa di-*abs* terhadap input
      dengan `inset-y-*` tanpa perlu tahu tinggi label. --}}
    <div class="relative">
        <input
            name="{{ $name }}"
            value="{{ $value ?? old($name) }}"
            @class([
                'h-11 w-full rounded-md border bg-neutral px-3 text-sm transition-colors',
                'focus:border-brand',
                'disabled:cursor-not-allowed disabled:bg-muted disabled:text-secondary',
                'border-danger' => $error,
                'border-line' => ! $error,
                $inputClass,
            ])
            @if ($error) aria-invalid="true" aria-describedby="{{ $name }}-error" @endif
            {{ $attributes->except('class') }}
        />

        @isset($trailing)
            {{ $trailing }}
        @endisset
    </div>

    @if ($hint && ! $error)
        <p class="mt-1.5 text-caption text-secondary">{{ $hint }}</p>
    @endif

    @if ($error)
        <p id="{{ $name }}-error" class="mt-1.5 text-caption text-danger">{{ $error }}</p>
    @endif
</div>
