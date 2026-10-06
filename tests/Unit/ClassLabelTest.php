<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\ClassLabel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Normalisasi label kelas (App\Support\ClassLabel).
 *
 * Ini aturan yang menjaga "x-a" dan "X-A" tidak menjadi dua kelas berbeda.
 * Kalau satu label bisadobleh dalam dua bentuk, filter `?class=X-A` hanya
 * menemukan salah satunya dan guru tidak punya cara untuk tahu mana yang salah.
 */
final class ClassLabelTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: string|null}>
     */
    public static function kasusNormalisasi(): array
    {
        return [
            'huruf besar dijaga' => ['X-A', 'X-A'],
            'huruf kecil jadi besar' => ['x-a', 'X-A'],
            'campuran jadi besar' => ['x-A', 'X-A'],
            'spasi luar dipangkas' => ['  X-A  ', 'X-A'],
            'spasi dalam dirapatkan' => ['XI  IPA   1', 'XI IPA 1'],
            'tab dianggap spasi' => ["X-A\tX-B", 'X-A X-B'],
            'koma tidak dipecah di sini' => ['X-A, X-B', 'X-A, X-B'],
            'label kosong jadi null' => ['', null],
            'spasi saja jadi null' => ['    ', null],
            'tab saja jadi null' => ["\t\n", null],
        ];
    }

    #[DataProvider('kasusNormalisasi')]
    public function test_normalisasi(string $masuk, ?string $harapan): void
    {
        $this->assertSame($harapan, ClassLabel::normalize($masuk));
    }

    public function test_bukan_string_selalu_null(): void
    {
        $this->assertNull(ClassLabel::normalize(null));
        $this->assertNull(ClassLabel::normalize(123));
        $this->assertNull(ClassLabel::normalize(['X-A']));
        $this->assertNull(ClassLabel::normalize(true));
    }

    public function test_label_dipisah_koma_diperpecah(): void
    {
        $this->assertSame(
            ['X-A', 'X-B'],
            ClassLabel::normalizeMany('X-A, X-B'),
        );
    }

    public function test_koma_di_dalam_item_juga_diperpecah(): void
    {
        // Dua sumber input digabung jadi satu daftar sebelum disimpan; salah
        // satunya bisa berupa teks koma sementara sisanya hasil checkbox.
        $this->assertSame(
            ['X-A', 'X-B', 'X-C'],
            ClassLabel::normalizeMany(['X-A', 'X-B, X-C']),
        );
    }

    public function test_duplikat_huruf_kecil_dibuang(): void
    {
        $this->assertSame(
            ['X-A'],
            ClassLabel::normalizeMany(['X-A', 'x-a', ' X-A ']),
        );
    }

    public function test_label_kosong_diabaikan_bukan_disimpan(): void
    {
        // Pivot tidak boleh menyimpan baris dengan label kosong: baris seperti
        // itu tidak akan pernah tampil di mana pun dan diam-diam ikut ter-filter.
        $this->assertSame(['X-A'], ClassLabel::normalizeMany(['X-A', '', '   ', null]));
    }

    public function test_hasil_terurut_supaya_stabil(): void
    {
        $this->assertSame(
            ['X-A', 'X-B', 'X-C'],
            ClassLabel::normalizeMany(['x-c', 'X-A', 'X-B']),
        );
    }

    public function test_merge_menggabungkan_beberapa_sumber_tanpa_duplikat(): void
    {
        $this->assertSame(
            ['X-A', 'X-B', 'XI IPA 1'],
            ClassLabel::merge(['x-a', 'X-B'], ['X-A'], ['XI IPA 1', 'x-a']),
        );
    }

    public function test_merge_dari_sumber_kosong_tetap_aman(): void
    {
        $this->assertSame([], ClassLabel::merge([], [], []));
    }

    public function test_batas_panjang_sama_dengan_kolom_users(): void
    {
        // Panjang pivot harus sama dengan `users.class_name` supaya label yang
        // sama bisa dipakai di kedua sisi tanpa ada yang terpotong.
        $this->assertSame(50, ClassLabel::MAX_LENGTH);
    }
}
