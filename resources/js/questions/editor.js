/**
 * Editor teks soal — toolbar vanilla mini (PRD § 2D "Rich Text Editor").
 *
 * Catatan teknis (tasklist, Catatan № 31):
 *  - Toolbar memakai `document.execCommand` untuk format inline & list.
 *    API ini sudah deprecated oleh WHATWG, tetapi TIDAK ada pengganti
 *    cross-browser untuk format seleksi di contenteditable, dan browser
 *    modern masih mendukungnya penuh. Implementasi custom dengan Selection
 *    API sengaja TIDAK dipakai di 2A karena rawan bug pada seleksi parsial;
 *    custom engine dicatat sebagai technical-debt yang bisa dikejar di
 *    putaran polish (10.x).
 *  - Paste dibatasi ke teks polos: mencegah HTML kotor (style bawaan Word,
 *    img onerror, dsb.) masuk ke storage. Pagar kedua ada di server
 *    (App\Support\HtmlSanitizer) saat simpan DAN saat render.
 *  - Output disinkronkan ke <textarea name="text"> saat submit; tanpa JS,
 *    textarea tetap bisa diisi manual dan tetap disanitasi server-side.
 */

const INLINE_COMMANDS = {
    bold: 'bold',
    italic: 'italic',
    underline: 'underline',
    strikeThrough: 'strikeThrough',
    unorderedList: 'insertUnorderedList',
    orderedList: 'insertOrderedList',
};

/**
 * @param {HTMLElement} editor  Elemen contenteditable.
 * @param {HTMLTextAreaElement|null} input  Penyimpan output (textarea).
 */
export function initRichEditor(editor, input = null) {
    /** Apply perintah toolbar.. */
    function applyCommand(command) {
        editor.focus();
        const ok = document.execCommand(command, false, null);
        // ExecCommand tidak memicu event `input` di sebagian browser —
        // sinkronkan manual supaya nilai form selalu segar.
        sync();
        return ok;
    }

    /** Salin innerHTML editor ke textarea. */
    function sync() {
        if (input) {
            input.value = editor.innerHTML;
        }
    }

    // Toolbar dibangun dari DOM (bukan template string) supaya atribut
    // aksi tidak pernah bisa disuntikkan dari teks soal (amen XSS).
    const toolbar = document.createElement('div');
    toolbar.className =
        'flex flex-wrap items-center gap-1 rounded-t-md border border-b-0 border-line bg-muted px-2 py-1.5';
    toolbar.setAttribute('role', 'toolbar');
    toolbar.setAttribute('aria-label', 'Format teks soal');

    const labels = {
        bold: { title: 'Tebal', html: '<strong>B</strong>' },
        italic: { title: 'Miring', html: '<em>I</em>' },
        underline: { title: 'Garis bawah', html: '<u>U</u>' },
        strikeThrough: { title: 'Coret', html: '<s>S</s>' },
        unorderedList: { title: 'Daftar berpoin', html: '•≡' },
        orderedList: { title: 'Daftar bernomor', html: '1≡' },
    };

    Object.entries(labels).forEach(([key, { title, html }]) => {
        const button = document.createElement('button');
        button.type = 'button';
        button.dataset.rteCmd = key;
        button.title = title;
        button.setAttribute('aria-label', title);
        button.innerHTML = html;
        button.className =
            'flex h-8 min-w-8 items-center justify-center rounded px-1.5 text-sm font-medium ' +
            'text-secondary transition-colors hover:bg-neutral hover:text-primary ' +
            'focus-visible:outline-none';
        button.addEventListener('mousedown', (event) => {
            // Mencegah toolbar mengambil fokus dari editor (seleksi hilang).
            event.preventDefault();
        });
        button.addEventListener('click', () => {
            applyCommand(INLINE_COMMANDS[key]);
        });
        toolbar.appendChild(button);
    });

    // Sisipkan toolbar di atas editor. `editor` diharapkan punya induk.
    editor.parentNode?.insertBefore(toolbar, editor);

    // Editor: hanya teks polos saat paste — HTML dari sumber luar (Word,
    // browser) adalah sumber utama markup kotor (lihat komentar di atas).
    editor.addEventListener('paste', (event) => {
        event.preventDefault();
        const plain = (event.clipboardData || window.clipboardData).getData('text/plain');
        if (plain) {
            document.execCommand('insertText', false, plain);
            sync();
        }
    });

    // Sinkronkan saat guru mengetik (fallback apabila execCommand tidak
    // memicu `input`).
    editor.addEventListener('input', sync);

    return { applyCommand, sync };
}