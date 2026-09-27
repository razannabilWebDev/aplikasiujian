@props([
    'title' => null,
    'padded' => true,
])

{{--
  Kartu datar: design.md "Don't" → tanpa drop shadow tebal, pemisahan
  memakai border tipis abu-abu. Bayangan sangat halus sesuai spesifikasi card.
--}}
<div {{ $attributes->class([
        'rounded-lg border border-line bg-neutral shadow-[0_1px_3px_rgba(0,0,0,0.05)]',
        'p-6' => $padded,
    ]) }}>
    @if ($title)
        <h2 class="mb-4 text-base font-semibold">{{ $title }}</h2>
    @endif

    {{ $slot }}
</div>
