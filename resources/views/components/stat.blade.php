@props([
    'label' => null,
    'value' => null,
    'hint' => null,
    'tone' => 'neutral',
    'icon' => null,
])

@php
    $tones = [
        'neutral' => 'text-primary',
        'success' => 'text-success',
        'warning' => 'text-warning',
        'danger' => 'text-danger',
        'tertiary' => 'text-tertiary',
    ];
@endphp

<div {{ $attributes->class('rounded-lg border border-line bg-neutral p-6') }}>
    @if ($label)
        <p class="text-label font-medium text-secondary">{{ $label }}</p>
    @endif

    <p class="mt-2 text-3xl font-bold {{ $tones[$tone] ?? $tones['neutral'] }}">
        {{ $value ?? '—' }}
    </p>

    @if ($hint)
        <p class="mt-1 text-label text-secondary">{{ $hint }}</p>
    @endif
</div>
