@props(['href', 'active' => false])

<a href="{{ $href }}"
   @class([
       'flex items-center gap-3 rounded-md px-3 py-2 font-medium transition-colors',
       'bg-tertiary/10 text-tertiary' => $active,
       'text-secondary hover:bg-neutral hover:text-primary' => ! $active,
   ])
   @if ($active) aria-current="page" @endif>
    {{ $slot }}
</a>
