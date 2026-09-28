<?php

declare(strict_types=1);

use App\Services\ExamSessionService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * Enforcement sub-tahap 1C: tutup sesi ujian yang client-nya diam lebih
 * dari HEARTBEAT_GRACE_SECONDS (90 detik). Heartbeat (yang menyegarkan
 * `last_heartbeat_at`) dan auto-submit lewat `deadline` (middleware
 * `exam.active`) ditangani di tempat lain; command ini satu-satunya
 * penutup untuk siswa yang benar-benar meninggalkan ujian.
 *
 * Produksi WAJIB memakai cron:
 *   * * * * * cd /path/proyek && php artisan schedule:run >> /dev/null 2>&1
 * Pengembangan lokal: `php artisan schedule:work` (atau jalankan command
 * ini manual kapan pun dibutuhkan).
 */
Schedule::command('exam:enforce-idle')
    ->everyMinute()
    ->withoutOverlapping();

/*
 * Nama command sengaja netral ("enforce-idle"), bukan soal batas waktu:
 * penutup `expired` bukan urusan di sini dan tidak boleh dicampur.
 */
Artisan::command('exam:enforce-idle', function (ExamSessionService $sessions) {
    $closed = $sessions->closeIdleSessions();

    $this->info("Sesi diam ditutup: {$closed}.");
})->purpose('Auto-submit sesi ujian yang client-nya diam (sub-tahap 1C)');
