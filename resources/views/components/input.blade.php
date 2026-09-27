@props([
    'label' => null,
    'name' => null,
    'error' => null,
    'hint' => null,
    'inputClass' => null,
])

<div {{ $attributes->only('class')->class('w-full') }}>
    @if ($label)
        <label @if ($name) for="{{ $name }}" @endif
               class="mb-1.5 block text-label font-medium text-secondary">{{ $label }}</label>
    @endif

    {{--
      $attributes Aside dari `class` diteruskan ke <input>. Nilai `value` dan
      `old()` ditangani terpisah supaya error tidak muncul sebagai teks mentah
      di dalam atribut (XSS).
    --}}
    {{--
      $attributes Aside dari `class` diteruskan ke <input>. Nilai `value` dan
      `old()` ditangani terpisah supaya error tidak muncul sebagai teks mentah
      di dalam atribut (XSS).

      `class` milik pemakai jatuh ke <div> pembungkus, bukan ke <input> --
      kalau tidak, class itu akan menimpa gaya dasar input. Butuh gaya
      tambahan pada elemen inputnya? Pakai prop `inputClass`.
    --}}
    <input
        name="{{ $name }}"
        value="{{ old($name) }}"
        @class([
            'w-full rounded-md border bg-neutral px-3 py-2 text-sm transition-colors',
            'focus:border-tertiary focus:outline-none',
            'border-danger' => $error,
            'border-line' => ! $error,
            $inputClass,
        ])
        @if ($error) aria-invalid="true" aria-describedby="{{ $name }}-error" @endif
        {{ $attributes->except('class') }}
    />

    @if ($hint && ! $error)
        <p class="mt-1.5 text-label text-secondary">{{ $hint }}</p>
    @endif

    @if ($error)
        <p id="{{ $name }}-error" class="mt-1.5 text-label text-danger">{{ $error }}</p>
    @endif
</div>
