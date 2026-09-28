/**
 * Lihat / sembunyikan kata sandi — DESIGN_SYSTEM.md § 5.
 *
 * Murni presentasional: ia hanya menukar atribut `type` pada <input> dan
 * label tombolnya. Atribut `name` yang dikirim ke server tidak pernah
 * disentuh, dan `autocomplete="current-password"` dibiarkan apa adanya
 * supaya password manager tetap bekerja.
 *
 * Vanilla JS, tanpa library (batasan AGENTS.md § 2).
 *
 * Ikon ditukar lewat `data-password-icon`, bukan menulis `innerHTML`:
 * SVG-nya sudah ada di markup Blade, dan menyisipkan HTML dari string
 * adalah jalur XSS yang tidak perlu dibuka untuk fitur setipis ini.
 */

/**
 * @param {HTMLButtonElement} button
 * @param {HTMLInputElement} input
 * @param {boolean} isVisible true = sandi sedang tampil
 */
function syncButton(button, input, isVisible) {
    const label = isVisible ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi';

    button.setAttribute('aria-label', label);
    button.setAttribute('title', label);

    // Ikon "mata" dipakai saat sandi masih tersembunyi; ikon "mata
    // coret" saat sudah terlihat. `classList.toggle` dipakai supaya
    // tidak perlu tahu keadaan sebelumnya.
    button
        .querySelector('[data-password-icon="hidden"]')
        ?.classList.toggle('hidden', isVisible);
    button
        .querySelector('[data-password-icon="visible"]')
        ?.classList.toggle('hidden', !isVisible);
}

function bind() {
    document.querySelectorAll('[data-password-toggle]').forEach((button) => {
        const input = document.getElementById(button.dataset.passwordToggle ?? '');

        if (!input) {
            return;
        }

        // Keadaan awal dibaca dari DOM, bukan diasumsikan selalu tersembunyi.
        syncButton(button, input, input.type !== 'password');

        button.addEventListener('click', () => {
            const willShow = input.type === 'password';

            input.type = willShow ? 'text' : 'password';
            syncButton(button, input, willShow);

            // Fokus dikembalikan ke input supaya pengetik lanjut di tempat
            // yang sama, bukan melompat ke elemen <body>.
            input.focus();
        });
    });
}

document.addEventListener('DOMContentLoaded', bind);
