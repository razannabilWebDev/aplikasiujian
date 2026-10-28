<x-layouts.exam
    :exam-title="$exam?->title ?? 'Ujian'"
    :exam-meta="($exam?->subject?->name ? $exam->subject->name.' · ' : '').'Sesi terkunci'">

    <script type="application/json" id="exam-config">{!! json_encode([
        'session_id' => $session->id,
        'status_url' => route('exam.lock-status', $session),
        'room_url' => route('exam.room', $session),
        'exams_url' => route('student.exams'),
    ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) !!}</script>
    <div class="mx-auto max-w-2xl">
        <x-card class="mt-6">
            <div class="flex flex-col items-center text-center">
                <div class="flex h-12 w-12 items-center justify-center rounded-full bg-danger/10 text-danger">
                    <x-icon name="lock" class="h-6 w-6" />
                </div>
                <h1 class="mt-4 text-h2 font-semibold">Sesi dihentikan</h1>
                <p class="mt-2 max-w-xl text-secondary">
                    Sesi ujian Anda dihentikan karena keluar dari mode layar penuh atau meninggalkan halaman ujian.
                    Jawaban yang sudah tersimpan tetap aman di server.
                </p>
            </div>

            <div class="mt-6 rounded-md border border-line bg-muted/40 p-4 text-left">
                <p class="text-sm font-medium">Cara melanjutkan</p>
                <ol class="mt-2 list-decimal space-y-1 pl-5 text-sm text-secondary">
                    <li>Hubungi pengawas ujian (guru pemilik ujian).</li>
                    <li>Minta token pelepasan sekali pakai yang berlaku 10 menit.</li>
                    <li>Masukkan token di bawah ini untuk melanjutkan ujian.</li>
                </ol>
            </div>

            <form method="POST" action="{{ route('exam.unlock', $session) }}" class="mt-6 space-y-4">
                @csrf
                <div>
                    <x-input
                        name="token"
                        label="Token Pelepasan"
                        :error="$errors->first('token')"
                        inputmode="text"
                        autocomplete="off"
                        maxlength="20"
                        required
                        input-class="h-14 text-center font-mono text-lg uppercase tracking-[0.4em]"
                        placeholder="XXXXXXXX" />
                </div>
                <div class="flex justify-center">
                    <x-button variant="primary" type="submit" data-loading-label="Memeriksa token…">Kirim Token</x-button>
                </div>
            </form>

            <div class="mt-4 text-center text-caption text-secondary">
                Halaman ini akan diperbarui otomatis jika pengawas menutup sesi.
            </div>
        </x-card>
    </div>

    @push('scripts')
        @vite('resources/js/exam/locked.js')
    @endpush
</x-layouts.exam>
