@props(['href', 'active' => false])

{{--
  DESIGN_SYSTEM.md § 4 (sidebar) & § 6 (navigation states).

  Sidebar EduLock berlatar NAVY, jadi warna teks bawaannya putih —
  bukan `text-secondary` seperti di dasbor. State aktif tidak boleh
  bergantung pada warna saja (§ 24), maka EMPAT sinyal sekaligus:
  `aria-current="page"`, baris border kiri putih, `font-semibold`, dan
  latar putih transparan.
--}}
<a href="{{ $href }}"
   @class([
       'flex items-center gap-3 rounded-md border-l-2 px-3 py-2.5 text-sm transition-colors',
       'border-white bg-white/10 font-semibold text-white' => $active,
       'border-transparent font-medium text-white/60 hover:bg-white/5 hover:text-white' => ! $active,
   ])
   @if ($active) aria-current="page" @endif>
    {{ $slot }}
</a>
