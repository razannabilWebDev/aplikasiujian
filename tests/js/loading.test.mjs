/**
 * Test unit loading state untuk POST native (DESIGN_SYSTEM.md § 30).
 *
 * Yang diuji adalah kontrak yang mudah rusak tanpa terasa di layar:
 * tombol kembali ke markup aslinya setelah gagal, tombol yang punya
 * `name` tidak kehilangan nilainya saat `disabled` diset, dan submit
 * yang dibatalkan handler lain tidak meninggalkan tombol mati.
 *
 * `loading.js` hanya memakai API DOM yang sempit, jadi cukup tiruan
 * kecil tanpa jsdom -- pola yang sama dengan `fullscreen-gate.test.mjs`.
 *
 * Jalankan: `npm test`
 */

import assert from 'node:assert/strict';
import { beforeEach, describe, it } from 'node:test';

import {
    beginBusy,
    endBusy,
    installSubmitGuards,
    resetBusyState,
} from '../../resources/js/loading.js';

/* ------------------------------------------------------------------ */
/* Tiruan DOM minimal                                                  */
/* ------------------------------------------------------------------ */

class FakeClassList {
    constructor() {
        this.set = new Set();
    }

    add(...names) {
        names.forEach((name) => this.set.add(name));
    }

    remove(...names) {
        names.forEach((name) => this.set.delete(name));
    }

    toggle(name, force) {
        const next = force === undefined ? !this.set.has(name) : Boolean(force);

        next ? this.set.add(name) : this.set.delete(name);

        return next;
    }

    contains(name) {
        return this.set.has(name);
    }
}

function matches(element, selector) {
    if (selector === '[data-loading-mirror]') {
        return element.getAttribute('data-loading-mirror') !== null;
    }

    if (selector === '[data-busy="1"]') {
        return element.dataset.busy === '1';
    }

    if (selector === '[type="submit"]') {
        return element.getAttribute('type') === 'submit';
    }

    return false;
}

class FakeDocument {
    constructor() {
        this.elements = [];
        this.listeners = new Map();
    }

    createElement(tag) {
        const element = new FakeElement(tag, this);
        this.elements.push(element);

        return element;
    }

    addEventListener(type, handler) {
        const handlers = this.listeners.get(type) ?? [];

        handlers.push(handler);
        this.listeners.set(type, handlers);
    }

    removeEventListener(type, handler) {
        const handlers = (this.listeners.get(type) ?? []).filter(
            (candidate) => candidate !== handler,
        );

        this.listeners.set(type, handlers);
    }

    dispatch(type, event) {
        (this.listeners.get(type) ?? []).forEach((handler) => handler(event));
    }

    querySelectorAll(selector) {
        return this.elements.filter((element) => matches(element, selector));
    }
}

class FakeElement {
    constructor(tag, ownerDocument) {
        this.tagName = String(tag).toUpperCase();
        this.ownerDocument = ownerDocument;
        this.dataset = {};
        this.attributes = {};
        this.children = [];
        this.classList = new FakeClassList();
        this.disabled = false;
        this.value = '';
        this.form = null;
        this.className = '';
        this.innerHTML = '';
    }

    get firstChild() {
        return this.children[0] ?? null;
    }

    set textContent(value) {
        this._text = String(value);
        this.children = [];
    }

    get textContent() {
        return this._text ?? '';
    }

    getAttribute(name) {
        return this.attributes[name] ?? null;
    }

    setAttribute(name, value) {
        this.attributes[name] = String(value);
    }

    removeAttribute(name) {
        delete this.attributes[name];
    }

    appendChild(child) {
        child.parent = this;
        this.children.push(child);

        return child;
    }

    removeChild(child) {
        this.children = this.children.filter((candidate) => candidate !== child);

        return child;
    }

    remove() {
        this.parent?.removeChild(this);
        this.ownerDocument.elements = this.ownerDocument.elements.filter(
            (element) => element !== this,
        );
    }

    replaceChildren(...children) {
        this.children = children;
    }

    querySelectorAll(selector) {
        return this.ownerDocument
            .querySelectorAll(selector)
            .filter((element) => element !== this);
    }
}

/**
 * @returns {{doc: FakeDocument, form: FakeElement, button: FakeElement}}
 */
function setup() {
    const doc = new FakeDocument();
    const form = doc.createElement('form');
    const button = doc.createElement('button');

    button.setAttribute('type', 'submit');
    button.innerHTML = '<svg></svg><span>Simpan</span>';
    button.textContent = '';
    button.form = form;
    form.appendChild(button);

    return { doc, form, button };
}

/* ------------------------------------------------------------------ */
/* Test                                                                */
/* ------------------------------------------------------------------ */

describe('beginBusy / endBusy', () => {
    it('mengganti isi tombol dengan spinner dan label', () => {
        const { button } = setup();

        assert.equal(beginBusy(button, 'Menyimpan…'), true);
        assert.equal(button.dataset.busy, '1');
        assert.equal(button.disabled, true);
        assert.equal(button.getAttribute('aria-busy'), 'true');
        assert.equal(button.children.length, 2);
        assert.equal(button.children[0].className, 'spinner');
        assert.equal(button.children[0].getAttribute('aria-hidden'), 'true');
        assert.equal(button.children[1].textContent, 'Menyimpan…');
    });

    it('membaca label dari data-loading-label saat label tidak diberikan', () => {
        const { button } = setup();

        button.dataset.loadingLabel = 'Menilai…';

        assert.equal(beginBusy(button), true);
        assert.equal(button.children[1].textContent, 'Menilai…');
    });

    it('menolak tombol tanpa label', () => {
        const { button } = setup();

        assert.equal(beginBusy(button), false);
        assert.equal(button.dataset.busy, undefined);
        assert.equal(button.disabled, false);
    });

    it('idempoten: pemanggilan kedua tidak menumpuk spinner', () => {
        const { button } = setup();

        beginBusy(button, 'Menyimpan…');

        assert.equal(beginBusy(button, 'Menyimpan…'), false);
        assert.equal(button.children.length, 2);
    });

    it('mengembalikan markup asli dan mengaktifkan tombol lagi', () => {
        const { button } = setup();

        beginBusy(button, 'Menyimpan…');

        assert.equal(endBusy(button), true);
        assert.equal(button.dataset.busy, undefined);
        assert.equal(button.disabled, false);
        assert.equal(button.getAttribute('aria-busy'), null);
        assert.equal(button.innerHTML, '<svg></svg><span>Simpan</span>');
    });

    it('mencerminkan nilai tombol bernama ke input tersembunyi', () => {
        const { doc, form, button } = setup();

        button.setAttribute('name', 'action');
        button.value = 'publish';

        beginBusy(button, 'Menyimpan…');

        const mirrors = doc.querySelectorAll('[data-loading-mirror]');

        assert.equal(mirrors.length, 1);
        assert.equal(mirrors[0].name, 'action');
        assert.equal(mirrors[0].value, 'publish');

        endBusy(button);

        assert.equal(doc.querySelectorAll('[data-loading-mirror]').length, 0);
        assert.equal(form.children.includes(mirrors[0]), false);
    });
});

describe('installSubmitGuards', () => {
    /** @type {FakeDocument} */
    let doc;
    /** @type {FakeElement} */
    let form;
    /** @type {FakeElement} */
    let button;

    beforeEach(() => {
        ({ doc, form, button } = setup());
    });

    it('mengubah tombol saat form di-submit', () => {
        button.dataset.loadingLabel = 'Menyimpan…';

        installSubmitGuards({ root: doc });
        doc.dispatch('submit', { target: form, submitter: button, defaultPrevented: false });

        assert.equal(button.dataset.busy, '1');
        assert.equal(button.disabled, true);
    });

    it('memakai label di form kalau tombol tidak punya label', () => {
        form.dataset.loadingLabel = 'Mengunggah…';

        installSubmitGuards({ root: doc });
        doc.dispatch('submit', { target: form, submitter: button, defaultPrevented: false });

        assert.equal(button.children[1].textContent, 'Mengunggah…');
    });

    it('tidak menyentuh submit yang dibatalkan handler lain', () => {
        button.dataset.loadingLabel = 'Menyimpan…';

        installSubmitGuards({ root: doc });
        doc.dispatch('submit', { target: form, submitter: button, defaultPrevented: true });

        assert.equal(button.dataset.busy, undefined);
        assert.equal(button.disabled, false);
    });

    it('tidak menyentuh form tanpa data-loading-label', () => {
        installSubmitGuards({ root: doc });
        doc.dispatch('submit', { target: form, submitter: button, defaultPrevented: false });

        assert.equal(button.dataset.busy, undefined);
    });

    it('tidak menebak tombol saat form punya beberapa submit tanpa event.submitter', () => {
        const second = doc.createElement('button');

        second.setAttribute('type', 'submit');
        form.appendChild(second);
        button.dataset.loadingLabel = 'Menyimpan…';

        installSubmitGuards({ root: doc });
        doc.dispatch('submit', { target: form, submitter: null, defaultPrevented: false });

        assert.equal(button.dataset.busy, undefined);
        assert.equal(second.dataset.busy, undefined);
    });

    it('idempoten saat dipasang dua kali', () => {
        button.dataset.loadingLabel = 'Menyimpan…';

        const first = installSubmitGuards({ root: doc });
        const second = installSubmitGuards({ root: doc });

        assert.equal(first, second);

        doc.dispatch('submit', { target: form, submitter: button, defaultPrevented: false });

        assert.equal(doc.querySelectorAll('[data-loading-mirror]').length, 0);
        assert.equal(button.dataset.busy, '1');
    });

    it('melepas listener saat uninstall dipanggil', () => {
        button.dataset.loadingLabel = 'Menyimpan…';

        const uninstall = installSubmitGuards({ root: doc });

        uninstall();
        doc.dispatch('submit', { target: form, submitter: button, defaultPrevented: false });

        assert.equal(button.dataset.busy, undefined);
    });
});

describe('resetBusyState', () => {
    it('mengaktifkan kembali semua tombol yang tertinggal sibuk', () => {
        const { doc, button } = setup();

        button.dataset.loadingLabel = 'Menyimpan…';
        beginBusy(button);

        resetBusyState(doc);

        assert.equal(button.dataset.busy, undefined);
        assert.equal(button.disabled, false);
    });
});
