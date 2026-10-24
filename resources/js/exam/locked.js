/**
 * Polling halaman kunci.
 *
 * Halaman ini sengaja tidak memuat `room.js`: tidak ada soal, timer,
 * navigasi, auto-save, atau tombol kumpulkan yang boleh hidup selama
 * sesi terkunci. Satu-satunya pekerjaan di sini adalah menanyakan
 * apakah guru sudah membuka kunci (pindah ke ruang ujian) atau menutup
 * sesi (pindah ke daftar ujian sambil membuang draf lokal).
 */

const configElement = document.getElementById('exam-config');

const config = (() => {
    if (!configElement) {
        return {};
    }

    try {
        return JSON.parse(configElement.textContent || '{}');
    } catch {
        return {};
    }
})();

const sessionId = config.session_id ?? null;

function clearDrafts() {
    if (!sessionId) {
        return;
    }

    try {
        localStorage.removeItem(`exam:drafts:${sessionId}`);
    } catch {
        // Storage diblokir: tidak ada draf yang bisa dibersihkan.
    }
}

async function poll() {
    if (!config.status_url) {
        return;
    }

    try {
        const response = await fetch(config.status_url, {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
        });

        if (!response.ok) {
            return;
        }

        const data = await response.json();

        if (data.finished) {
            // Sesi final (mis. ditolak guru): draf yang belum terkirim
            // tidak akan pernah diterima server lagi.
            clearDrafts();
            window.location.href = data.redirect_exams || config.exams_url || '/student/exams';

            return;
        }

        if (data.released || data.active) {
            // Draf DIPERTAHANKAN: `room.js` akan memulihkannya setelah
            // token diterima, dan jawaban yang sempat gagal terkirim
            // tetap bisa disimpan.
            window.location.href = data.redirect_room || config.room_url || '/student/exams';
        }
    } catch {
        // Jaringan putus: coba lagi pada interval berikutnya.
    }
}

poll();
setInterval(poll, 5000);
