/**
 * Heartbeat ruang ujian (PRD § 2A "Timer Ujian Real-time", PRD § 4).
 *
 * Dua pekerjaan dalam satu request, dan keduanya memang satu:
 *
 *  1. BUKTIKAN CLIENT MASIH HIDUP. `EnsureExamSessionActive` menulis
 *     `last_heartbeat_at` pada SETIAP request yang menyentuh sesi, jadi
 *     "tidak hidup" cukup dibuktikan dengan tidak adanya request -- bukan
 *     dengan mempercayai klaim yang dikirim browser. Inilah yang akan
 *     dipakai job Fase 1C untuk menutup sesi yang ditinggalkan.
 *
 *  2. TOLAK ANGKA TIMER LOKAL. Hitungan mundur di layar bisa dimanipulasi
 *     lewat Inspect Element, dan lebih buruk lagi bisa melenceng dengan
 *     sendirinya karena browser MEMBATAS `setInterval` di tab latar --
 *     bisa jadi hanya sekali per menit. Karena itu angka di layar tidak
 *     pernah dipercaya penuh: setiap heartbeat membawanya untuk dikoreksi.
 *
 * Yang dikoreksi adalah SISA WAKTU dari server, BUKAN `deadline` mentah.
 * Mengirim `deadline` ke browser berarti siswa bisa membacanya dari
 * Inspect Element; yang dikirim hanya "berapa detik lagi", dan itu pun
 * hanya untuk ditampilkan.
 *
 * Interval 20 detik dipilih karena `HEARTBEAT_GRACE_SECONDS` di server
 * adalah 90 detik = 4,5x interval. Artinya request ini boleh hilang tiga
 * kali berturut-turut tanpa sesi dianggap "dingin" -- penting di ruang
 * komputer sekolah yang jaringannya sering naik-turun, dan untuk browser
 * yang memperlambat `setInterval` di tab latar.
 */

import { isTerminal, readConfig, reportRecoverable, reportTerminal, send } from './bridge';
import { sleep, waitBefore } from './backoff';

/**
 * @param {{
 *   onSnapshot: (state: Object) => void,
 *   onTerminal?: (error: Object) => void,
 * }} options
 */
export function createHeartbeat(options) {
    const { onSnapshot, onTerminal = null } = options;
    const config = readConfig();

    const intervalMs = Number(config.heartbeat_interval_ms) || 20000;
    const maxRetries = Number(config.max_retries) || 3;

    let intervalId = null;
    let running = false;
    let stopped = false;

    /**
     * Satu heartbeat, lengkap dengan percobaan ulang.
     *
     * @returns {Promise<boolean>} true kalau server sempat dijawab
     */
    async function beat() {
        if (stopped) {
            return false;
        }

        for (let tryIndex = 0; tryIndex <= maxRetries; tryIndex += 1) {
            if (stopped) {
                return false;
            }

            try {
                const envelope = await send(config.endpoints.heartbeat);

                if (stopped) {
                    return false;
                }

                onSnapshot(envelope.state ?? {});

                return true;
            } catch (error) {
                if (isTerminal(error)) {
                    reportTerminal(error);
                    stopped = true;
                    onTerminal?.(error);

                    return false;
                }

                if (reportRecoverable(error)) {
                    return false;
                }

                if (!error.transient || tryIndex === maxRetries) {
                    /*
                     * Jaringan hilang tidak menutup halaman ini.
                     *
                     * Auto-submit untuk client yang diam dikerjakan SERVER
                     * (Fase 1C) berdasarkan `last_heartbeat_at`, bukan
                     * berdasarkan klaim yang dikirim browser. Tugas modul ini
                     * cuma menyesuaikan angka timer, dan kalau server tidak
                     * bisa dihubungi, angka lamanya dibiarkan saja -- lebih
                     * baik menampilkan angka yang mungkin basi daripada
                     * mengunci halaman siswa di tempat yang salah.
                     */
                    return false;
                }

                await sleep(waitBefore(error, tryIndex));
            }
        }

        return false;
    }

    /**
     * Beat langsung, dipakai saat tab kembali terlihat.
     *
     * Justru karena browser membekukan `setInterval` di tab latar, begitu
     * siswa kembali ke halaman ini angka di layar bisa menyimpang jauh.
     * Menunggu heartbeat berikutnya berarti menunggu sampai 20 detik
     * menampilkan angka yang salah.
     */
    function resync() {
        if (document.hidden) {
            return;
        }

        beat();
    }

    function start() {
        if (running || stopped) {
            return;
        }

        running = true;

        /*
         * Beat pertama dikirim langsung, bukan menunggu 20 detik. Nilai
         * timer berasal dari `remainingSeconds()` yang di-render server,
         * dan `data-remaining` bisa saja sudah basi karena HTML-nya sempat
         * disimpan cache browser.
         */
        beat();

        intervalId = window.setInterval(beat, intervalMs);

        /*
         * `visibilitychange` dipasang di sini, bukan di modul anti-cheat
         * 1B3b, karena tujuannya murni menyinkronkan TIMER. Modul 1B3b
         * nanti memasang listener-nya sendiri pada event yang sama; dua
         * listener pada satu event itu hal yang normal, bukan bentrok.
         */
        document.addEventListener('visibilitychange', resync);

        // `pagehide`, bukan `beforeunload`: yang kedua memunculkan dialog
        // konfirmasi bawaan browser, dan dialog itu sendiri sudah jadi
        // gangguan di ruang ujian.
        window.addEventListener('pagehide', stop);
    }

    function stop() {
        if (stopped) {
            return;
        }

        stopped = true;

        if (intervalId !== null) {
            window.clearInterval(intervalId);
            intervalId = null;
        }

        document.removeEventListener('visibilitychange', resync);

        running = false;
    }

    return {
        start,
        stop,
        beat,
        resync,
        isStopped() {
            return stopped;
        },
    };
}
