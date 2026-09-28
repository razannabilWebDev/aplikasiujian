@props([
    'title' => null,
    'padded' => true,
])

{{--
  Kartu — DESIGN_SYSTEM.md § 15.

  Permukaan putih, border tipis, `radius-lg` (12px), dan `shadow-sm` yang
  merupakan level bayangan paling ringan di § 21. Design system ini sengaja
  bersih dan datar: kartu tidak boleh memakai bayangan dekoratif besar,
  pemisahan Lapisan dilakukan oleh whitespace dan border.
--}}
<div {{ $attributes->class([
        'rounded-lg border border-line bg-neutral shadow-sm',
        'p-6' => $padded,
    ]) }}>
    @if ($title)
        <h2 class="mb-4 text-h3 font-semibold">{{ $title }}</h2>
    @endif

    {{ $slot }}
</div>
