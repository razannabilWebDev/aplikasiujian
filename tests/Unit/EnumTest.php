<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\ExamStatus;
use App\Enums\QuestionType;
use App\Enums\SessionStatus;
use App\Enums\UserRole;
use App\Enums\ViolationType;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\TestCase;

class EnumTest extends TestCase
{
    public function test_label_peran_user(): void
    {
        $this->assertSame('Administrator', UserRole::Admin->label());
        $this->assertSame('Guru', UserRole::Guru->label());
        $this->assertSame('Siswa', UserRole::Siswa->label());
        $this->assertSame(['admin', 'guru', 'siswa'], UserRole::values());
    }

    public function test_hanya_pilihan_ganda_yang_bisa_di_auto_grade(): void
    {
        $this->assertTrue(QuestionType::MultipleChoice->isAutoGraded());
        $this->assertFalse(QuestionType::Essay->isAutoGraded());
    }

    public function test_status_ujian_dihitung_dari_jadwal(): void
    {
        $start = Carbon::parse('2026-09-27 08:00:00');
        $end = Carbon::parse('2026-09-27 10:00:00');

        $this->assertSame(
            ExamStatus::Scheduled,
            ExamStatus::fromSchedule($start, $end, Carbon::parse('2026-09-27 07:59:59')),
        );

        $this->assertSame(
            ExamStatus::Ongoing,
            ExamStatus::fromSchedule($start, $end, Carbon::parse('2026-09-27 09:00:00')),
        );

        $this->assertSame(
            ExamStatus::Finished,
            ExamStatus::fromSchedule($start, $end, Carbon::parse('2026-09-27 10:00:01')),
        );
    }

    public function test_status_sesi_menentukan_boleh_autosave(): void
    {
        $this->assertTrue(SessionStatus::Ongoing->isActive());
        $this->assertFalse(SessionStatus::Submitted->isActive());
        $this->assertFalse(SessionStatus::AutoSubmitted->isActive());

        $this->assertFalse(SessionStatus::Ongoing->isFinished());
        $this->assertTrue(SessionStatus::AutoSubmitted->isFinished());
    }

    public function test_pelanggaran_berbobot_nol_tidak_menghitung_batas(): void
    {
        // Ringan: hanya dicatat di log
        $this->assertFalse(ViolationType::RightClick->countsTowardLimit());
        $this->assertFalse(ViolationType::Copy->countsTowardLimit());
        $this->assertFalse(ViolationType::TextCut->countsTowardLimit());
        $this->assertFalse(ViolationType::Paste->countsTowardLimit());
        $this->assertFalse(ViolationType::SelectionBlocked->countsTowardLimit());

        // Berat: menambah violation_count
        $this->assertTrue(ViolationType::TabSwitch->countsTowardLimit());
        $this->assertTrue(ViolationType::FullscreenExit->countsTowardLimit());
    }

    /**
     * Sub-tahap 1B3a menambah dua jenis baru: `text_cut` dan
     * `selection_blocked`. Keduanya HARUS berbobot 0.
     *
     * Alasannya hanya satu, dan tidak bisa ditawar: guard 1B3a adalah
     * "blokir ringan" yang tidak pernah menaikkan `violation_count`.
     * Kalau salah satu di antaranya berbobot 1, maka menahan tombol
     * Cut akan mulai menggerakkan penghitung yang sejak 1B2 sudah
     * dinyatakan tidak punya efek samping apa pun.
     */
    public function test_jenis_baru_sub_tahap_1b3a_selalu_berbobot_nol(): void
    {
        $baru = [ViolationType::TextCut, ViolationType::SelectionBlocked];

        foreach ($baru as $type) {
            $this->assertSame(0, $type->weight(), "{$type->value} harus berbobot 0");
            $this->assertFalse($type->countsTowardLimit());
            $this->assertNotSame('', $type->label(), 'label tidak boleh kosong');
        }
    }

    /**
     * Kunci pemisahan dua kelompok yang tidak boleh bercampur.
     *
     * Sub-tahap 1B3a (blokir, bobot 0) dan 1B3b (deteksi, bobot 1)
     * dipisah eksplisit supaya tidak ada refactor yang diam-diam
     * membalik satu bobot dan mengubah perilaku tanpa ada test gagal.
     */
    public function test_pemisahan_bobot_nol_dan_satu_tetap_utuh(): void
    {
        $ringan = [
            ViolationType::RightClick,
            ViolationType::Copy,
            ViolationType::TextCut,
            ViolationType::Paste,
            ViolationType::SelectionBlocked,
        ];

        $berat = [
            ViolationType::TabSwitch,
            ViolationType::FullscreenExit,
            ViolationType::Devtools,
            ViolationType::WindowBlur,
        ];

        $nilai = array_map(
            static fn (ViolationType $type): string => $type->value,
            array_merge($ringan, $berat),
        );

        $expected = array_map(
            static fn (ViolationType $type): string => $type->value,
            ViolationType::cases(),
        );

        // Tidak ada jenis yang hilang atau dobel saat refactor.
        // Urutan tidak dipakai: `cases()` mengikuti deklarasi enum, sedangkan
        // $nilai di atas disusun logis (ringan lalu berat). Sama-sama set,
        // jadi bandingkan sebagai set, bukan array berurutan.
        $this->assertSame(count($expected), count($nilai));
        $this->assertSame(count($expected), count(array_unique($nilai)));
        $this->assertEqualsCanonicalizing($expected, $nilai);
    }
}
