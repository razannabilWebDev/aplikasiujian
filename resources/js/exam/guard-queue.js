/**
 * Antrean laporan pelanggaran untuk ruang ujian (sub-tahap 1B3a + 1B3b).
 *
 * Sengaja dipisah dari `guard.js` dan TIDAK punya satu pun import, dengan
 * alasan yang sama seperti `backoff.js`: Node ESM hanya bisa menguji berkas
 * yang benar-benar bebas dependency. `guard.js` menarik `bridge.js` yang
 * menarik `toast.js`, dan `toast.js` menyentuh `document`. Kalau throttle
 * ikut di sana, tidak ada satu pun aturanQuota yang bisa diuji tanpa
 * peramban.
 *
 * Fungsi-fungsinya murni: tidak ada jam, tidak ada jaringan, tidak ada
 * DOM. `now` selalu sengaja diteruskan dari pemanggil supaya test bisa
 * memanipulasi waktu tanpa menunggu.
 *
 * BANGUNAN SOAL throttle ini
 * =========================
 *
 * Endpoint `POST .../violation` berbagi rate limiter `exam-poll` (30
 * per menit) dengan heartbeat, yang sudah memakan 3 per menit. Jadi
 * anggaran riil untuk log pelanggaran hanya sekitar 27 per menit.
 *
 * Throttle per-jenis (1 log per jenis per 3 detik) TIDAK cukup: dengan
 * sepuluh jenis, siswa yang menahan klik kanan bisa menghasilkan 10 x 20 =
 * 200 request per menit, dan limiter akan membuang sebagian besar
 * secara diam-diam.
 * Worse, heartbeat ikut terpangkas -- dan heartbeat
 * yang terputus berarti `last_heartbeat_at` basi, yang pada sub-tahap 1C
 * justru menutup sesi karena siswa dianggap diam. Jadi guard yang
 * ceroboh bisa menutup ujian yang sedang dikerjakan dengan benar.
 *
 * Karena itu throttlenya GLOBAL, bukan per-jenis, dan kejadian berulang
 * dalam satu jendela digabung jadi satu laporan.
 */

/**
 * Jeda minimum GLOBAL antar request, dalam milidetik.
 *
 * 3000 ms = 20 request per menit. Digabung heartbeat 3 per menit
 *artinya total 23, masih di bawah 30 dengan sisa 7 per menit untuk
 * absorbsi. Jangan diturunkan tanpa menghitung ulang: angka ini
 * menentukan apakah heartbeat sempat jalan atau tidak.
 */
export const DEFAULT_THROTTLE_MS = 3000;

/**
 * Batas jenis yang boleh keluar dari satu `drain()`.
 *
 * `ViolationType` kini berisi 10 jenis (6 blokir bobot 0 termasuk
 * `screenshot_attempt` + 4 deteksi bobot 1),
 * tapi cap ini sengaja TETAP 5 karena kuota rate limiter `exam-poll`
 * (30/menit, dibagi heartbeat 3/menit) tidak ikut dinaikkan. Hitungan
 * terburuk: 20/menit (jeda global 3 detik) + 3 heartbeat = 23, sehingga
 * headroom untuk burst `drain()` hanya sekitar 7 -- cap 9 akan
 * menghasilkan maks 32/menit, limiter membuang sebagian, dan yang
 * terbuang bisa jadi heartbeat → sub-tahap 1C menutup sesi yang
 * sedang dikerjakan dengan benar.
 *
 * Konsekuensi cap 5: pada kasus ekstrem (10 jenis semuanya tertunda saat
 * halaman ditutup), 5 jenis paling akhir dibuang. Ini diterima: jalur
 * normal throttle memastikan tiap jenis terkirim dalam 3 detik, jadi
 * sisa yang menumpuk saat tutup hanyalah kejadian di detik-detik
 * terakhir. Naikkan cap ini HANYA bersamaan dengan naiknya kuota limiter.
 */
export const MAX_DRAIN_PER_FLUSH = 5;

/**
 * Pembuat antrean. Satu pemanggil satu antrean.
 *
 * @param {number} intervalMs jeda minimum GLOBAL antar pengiriman
 * @returns {{
 *     record: (type: string) => number,
 *     take: (now: number) => {type: string, count: number}|null,
 *     drain: () => Array<{type: string, count: number}>,
 *     isPending: () => boolean,
 *     pendingTypes: () => number,
 *     countOf: (type: string) => number,
 * }}
 */
export function createThrottle(intervalMs = DEFAULT_THROTTLE_MS) {
    /*
     * Map, bukan array: urutan penyisipan dijamin, dan `count` per jenis
     * bisa langsung diambil tanpa scan. Jenis yang tidak masuk daftar
     * allowed akan ditolak di `guard.js`, bukan di sini.
     */
    const pending = new Map();

    /*
     * `null` berarti "belum pernah mengirim", dan itu berbeda dari 0.
     * Kalau diinisialisasi 0, request pertama pada jam sistem yang
     * kebetulan bernilai 0 akan tertahan oleh jeda.
     */
    let lastSentAt = null;

    return {
        /**
         * Catat satu kejadian diblokir. Tidak pernah melempar error --
          * kalau jenisnya tidak dikenal, ia tetap dihitung supaya
         * `take()` tidak diam-diam membuang apa pun.
         *
         * @param {string} type
         * @returns {number} berapa kali jenis ini tertunda
         */
        record(type) {
            const next = (pending.get(type) ?? 0) + 1;

            pending.set(type, next);

            return next;
        },

        /**
         * Ambil satu jenis yang boleh dikirim sekarang, atau `null` kalau
         * antrean kosong atau jeda global belum habis.
         *
         * `Map` menjaga urutan sisip, jadi jenis yang tercatat pertama
         * yang keluar lebih dulu. Untuk log pelanggaran itu pilihan yang
         * wajar: yang pertama terjadi biasanya yang paling menentukan
         * (mis. `copy` mendahului `paste` di dalam satu tindakan curang).
         *
         * @param {number} now  `Date.now()` dari pemanggil
         * @returns {{type: string, count: number}|null}
         */
        take(now) {
            if (pending.size === 0) {
                return null;
            }

            if (lastSentAt !== null && now - lastSentAt < intervalMs) {
                return null;
            }

            const [type, count] = pending.entries().next().value;

            pending.delete(type);
            lastSentAt = now;

            return { type, count };
        },

        /**
         * Ambil SEMUA yang tertinggal, tanpa menghormati jeda.
         *
         * Dipakai sekali saja, saat halaman sudah tidak bisa dipakai
         * lagi (`visibilitychange` ke hidden). Di titik itu tidak ada
          *ada request kedua -- jadi sedikit pembuangan kuota di detik
         * terakhir jauh lebih murah daripada kehilangan log sama sekali.
         *
         * Jumlah jenis yang terkirim dibatasi MAX_DRAIN_PER_FLUSH supaya
         * satu kali flush tidak bisa menembus kuota.
         *
         * @returns {Array<{type: string, count: number}>}
         */
        drain() {
            const drained = [];

            for (const [type, count] of pending) {
                if (drained.length >= MAX_DRAIN_PER_FLUSH) {
                    break;
                }

                drained.push({ type, count });
            }

            drained.forEach(({ type }) => pending.delete(type));

            return drained;
        },

        isPending() {
            return pending.size > 0;
        },

        /**
         * Berapa jenis yang masih tertunda (bukan berapa kejadian).
         * Dipakai untuk memutuskan apakah perlu memasang timer.
         */
        pendingTypes() {
            return pending.size;
        },

        countOf(type) {
            return pending.get(type) ?? 0;
        },
    };
}


/**
 * Deskripsi singkat untuk satu laporan gabungan.
 *
 * Dipakai supaya pengawas di Fase 3 bisa membedakan "siswa klik kanan
 * sekali" dari "siswa menahan klik kanan 40 kali dalam 3 detik" --
 * keduanya menghasilkan satu baris `violations`, jadi tanpa keterangan
 * ini angka keduanya terbaca sama saja.
 *
 * Teksnya sengaja tidak menyebut angka throttle atau batas rate
 * limiter. Siswa bisa membaca respons server sendiri, jadi angka itu
 * tidak memberi informasi baru.
 *
 * @param {{type: string, count: number}} entry
 * @returns {string|null} null kalau cuma satu kejadian
 */
export function describeEntry({ count }) {
    if (count <= 1) {
        return null;
    }

    return `Berulang ${count}x dalam satu jendela waktu pendek.`;
}
