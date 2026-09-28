@props([
    'name' => null,
    'required' => false,
])

{{-- DESIGN_SYSTEM.md § 17 — label input: selalu terlihat, compact, 500. --}}
<label @if ($name) for="{{ $name }}" @endif
       class="mb-1.5 block text-label font-medium text-secondary">
    {{ $slot ?? '' }}
    @if ($required)
        <span class="text-danger" aria-hidden="true">*</span>
    @endif
</label>
