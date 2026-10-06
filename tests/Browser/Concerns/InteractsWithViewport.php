<?php

declare(strict_types=1);

namespace Tests\Browser\Concerns;

use Facebook\WebDriver\Chrome\ChromeDevToolsDriver;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Assert;

/**
 * Alat bantu mengukur responsivitas lewat Dusk (item 10.7).
 *
 * 10.7 tidak bisa diselesaikan dengan membaca kode Blade: aturan
 * DESIGN_SYSTEM.md § 23 (sidebar jadi drawer, tabel bergulir mendatar,
 * timer tetap terlihat, tombol tetap besar untuk ditekuk) semuanya
 * menyangkut hasil-hasil hitungan CSS -- `scrollWidth`, tinggi tombol,
 * posisi timer setelah halaman digulir. Satu-satunya cara mengukurnya
 * benar adalah merenderhalaman sungguhan di viewport sungguhan, dan itu
 * yang sudah ada sejak 10.6.
 *
 * Prinsip yang dipakai trait ini:
 *
 *   1. Satu probe JavaScript, satu tempat. `probe()` adalah satu-satunya
 *      sumber angka untuk semua assertion di bawah, supaya laporan
 *      kegagalan tidak pernah berbeda antara dua test.
 *   2. Mengukur, bukan menebak. Tidak ada `pause()` tebakan; yang dipakai
 *      `waitUntil()` atas kondisi DOM yang memang harus terpenuhi
 *      (CSS siap, font siap).
 *   3. Elemen yang memang boleh meluber TIDAK ikut dihitung. Drawer
 *      sidebar di layar kecil sengaja `-translate-x-full`, jadi berada
 *      di luar layar secara sengaja -- menghitungnya sebagai "bug"
 *      akan membuat test alarm palsu.
 */
trait InteractsWithViewport
{
    /**
     * Lebar viewpor yang dipakai selama pengujian, dalam piksel.
     *
     * `MOBILE` = 375 (iPhone SE/8/12 mini, angka yang dipakai Tailwind
     * sebagai layar terkecil yang masih masuk akal untuk produk ini).
     * `TABLET` = 768 -- penting karena breakpoint `md` Tailwind mulai di
     * sini, jadi pengujian TEPAT di 768 memastikan aturan `md:` benar
     * aktif, bukan belum.
     * `DESKTOP` = 1440, cuma sebagai pembanding: kalau halaman meluber
     * di desktop berarti masalahnya bukan responsivitas.
     */
    protected const VIEWPORT_MOBILE = [375, 812];

    protected const VIEWPORT_TABLET = [768, 1024];

    protected const VIEWPORT_DESKTOP = [1440, 900];

    /**
     * Probe tunggal untuk semua pengukuran responsivitas.
     *
     * Mengembalikan array dengan:
     *   - `clientWidth`  : lebar viewport yang bisa dipakai konten.
     *   - `scrollWidth`  : lebar dokumen. Lebih besar dari `clientWidth`
     *                     berarti halaman bisa digulir mendatar, dan itu
     *                     persis gejala yang dilarang DESIGN_SYSTEM.md § 23.
     *   - `offenders`    : elemen yang keluar dari viewport BUKAN karena
     *                     berada di dalam wadah bergulir, jadi daftar
     *                    arter penyebab yang bisa langsung dicari di Blade.
     *
     * `position: fixed` sengaja dilewati: drawer sidebar yang tertutup
     * memang di luar layar, dan toast container juga dipatok ke tepi.
     * Elemen di dalam wadah `overflow-x` (auto/scroll/hidden) juga
     * dilewati karena itu justru pola yang diminta § 23 ("Tables scroll
     * horizontally") -- isinya boleh lebih lebar daripada wadahnya.
     */
    protected function probe(Browser $browser): array
    {
        $script = <<<'JS'
            const doc = document.documentElement;
            const clientWidth = doc.clientWidth;
            const offenders = [];

            const describe = (el) => {
                let label = el.tagName.toLowerCase();

                if (el.id) {
                    label += '#' + el.id;
                }

                const own = (el.getAttribute('class') || '').trim().split(/\s+/).slice(0, 3);
                if (own.length) {
                    label += '.' + own.join('.');
                }

                const text = (el.textContent || '').trim().replace(/\s+/g, ' ').slice(0, 40);

                return label + (text ? ' «' + text + '»' : '');
            };

            // Elemen yang boleh meluber karena memang berada di dalam
            // wadah bergulir (tabel lebar, drawer, teks panjang).
            const insideScroller = (el) => {
                let parent = el.parentElement;

                while (parent) {
                    if (/(auto|scroll|hidden)/.test(getComputedStyle(parent).overflowX)) {
                        return true;
                    }

                    parent = parent.parentElement;
                }

                return false;
            };

            document.querySelectorAll('body *').forEach((el) => {
                const style = getComputedStyle(el);

                if (style.display === 'none' || style.visibility === 'hidden') {
                    return;
                }

                if (style.position === 'fixed') {
                    return;
                }

                const rect = el.getBoundingClientRect();

                if (rect.width === 0 || rect.height === 0) {
                    return;
                }

                if (insideScroller(el)) {
                    return;
                }

                if (rect.right > clientWidth + 1 || rect.left < -1) {
                    offenders.push(
                        describe(el)
                        + ' [left=' + Math.round(rect.left)
                        + ' right=' + Math.round(rect.right)
                        + ' lebar=' + Math.round(rect.width) + ']',
                    );
                }
            });

            return {
                clientWidth: clientWidth,
                scrollWidth: doc.scrollWidth,
                offenders: offenders.slice(0, 12),
            };
            JS;

        /*
         * `script()` mengembalikan hasil per jendela browser, jadi kunci
         * array-nya bisa 0 maupun 1 tergantung urutan handle yang diberikan
         * ChromeDriver. `array_values()` dipakai supaya pemanggil tidak
         * pernah perlu tahu hal itu.
         */
        $result = $browser->script($script);
        $report = $result === [] ? [] : array_values($result)[0];

        Assert::assertIsArray($report, 'Probe responsivitas tidak mengembalikan array.');

        return $report;
    }

    /**
     * Pindahkan viewport dan tunggu halaman benar-benar siap diukur.
     *
     * `resize()` hanya mengubah ukuran jendela Chrome; layout, gambar, dan
     * font masih bisa menyusul. Tanpa tunggu, pengukuran bisa membaca
     * keadaan setengah jadi dan menghasilkan kesimpulan yang salah.
     */
    protected function atViewport(Browser $browser, int $width, int $height): void
    {
        /*
         * Viewport disetel lewat CDP, BUKAN `resize()`.
         *
         * `resize()` mengubah ukuran JENDELA Chrome, dan jendela punya
         * LEBAR MINIMUM yang diatur OS (terukur di mesin ini: 489px).
         * Artinya `resize(375, ...)` tidak pernah menghasilkan 375px --
         * ia mentok di 489px. Lebih buruk lagi, resize jendela berlaku
         * ASINKRON: kalau CDP dipanggil tepat setelahnya, resize yang
         * mendarat belakangan menimpa override CDP dan viewport kembali
         * ke 489px. Dua hal itu bersama-sama membuat test mengaku menguji
         * 375px padahal mengukur 489px.
         *
         * `Emulation.setDeviceMetricsOverride` bekerja di tingkat Halaman,
         * jadi hasilnya persis angka yang diminta tanpa peduli ukuran
         * jendela, dan bertahan melewati navigasi. Inilah cara yang benar
         * untuk menirukan viewport perangkat.
         *
         * Perintahnya dikirim lewat `ChromeDevToolsDriver` (endpoint
         * `/session/:id/goog/cdp/execute`), BUKAN `driver->execute()`:
         * `RemoteWebDriver::execute()` hanya menerima nama perintah yang
         * terdaftar di tabel W3C, dan `setDeviceMetricsOverride` bukan
         * salah satunya -- memanggilnya di sana akan gagal sebelum
         * perintah apa pun dikirim.
         *
         * Kalau `waitUntil` di bawah gagal, test TIDAK menghijau dengan
         * pengukuran yang salah: ia berhenti dengan pesan yang menyebut
         * angka sebenarnya. Diam-diam menguji 489px sambil mengaku
         * menguji 375px jauh lebih berbahaya daripada gagal.
         *
         * Kondisi tunggu memakai `window.innerWidth`, BUKAN
         * `document.documentElement.clientWidth`. Keduanya tidak sama:
         * begitu halaman cukup tinggi untuk memunculkan scrollbar tegak,
         * `clientWidth` menyusut selebar scrollbar (terukur: 360px untuk
         * viewport 375px), sedangkan `innerWidth` tetap 375px. Memakai
         * `clientWidth` akan menggantung selamanya pada halaman berisi
         * banyak -- yang justru semua halaman yang diuji di sini.
         */
        (new ChromeDevToolsDriver($browser->driver))->execute(
            'Emulation.setDeviceMetricsOverride',
            [
                'width' => $width,
                'height' => $height,
                'deviceScaleFactor' => 1,
                'mobile' => false,
            ],
        );

        $browser->waitUntil(
            "window.innerWidth === {$width};",
            10,
            "Viewport tidak bisa disetel ke {$width}px.",
        );

        $browser->waitUntil('document.readyState === "complete";', 10);
        $browser->waitUntil('document.fonts ? document.fonts.status === "loaded" : true;', 10);
        $browser->pause(120);
    }

    protected function atMobileViewport(Browser $browser): void
    {
        $this->atViewport($browser, ...self::VIEWPORT_MOBILE);
    }

    protected function atTabletViewport(Browser $browser): void
    {
        $this->atViewport($browser, ...self::VIEWPORT_TABLET);
    }

    protected function atDesktopViewport(Browser $browser): void
    {
        $this->atViewport($browser, ...self::VIEWPORT_DESKTOP);
    }

    /**
     * Halaman tidak boleh bisa digulir mendatar.
     *
     * Ini assertion induk 10.7. Elemen yang meluber adalah causa-nya, tapi
     * gejalanya -- dan yang dirasakan pengguna -- adalah "halaman bisa
     * digeser ke samping".
     *
     * @param  string  $context  nama halaman, untuk pesan kegagalan
     */
    protected function assertNoHorizontalOverflow(Browser $browser, string $context): void
    {
        $report = $this->probe($browser);

        $details = '';

        if ($report['offenders'] !== []) {
            $details = "\n  Elemen yang keluar viewport:\n    - "
                .implode("\n    - ", $report['offenders']);
        }

        Assert::assertLessThanOrEqual(
            $report['clientWidth'] + 1,
            $report['scrollWidth'],
            "Halaman [{$context}] bisa digulir mendatar: lebar dokumen "
            ."{$report['scrollWidth']}px untuk viewport {$report['clientWidth']}px."
            .$details,
        );
    }

    /**
     * Tombol yang dipakai siswa harus tetap muat untuk ditekuk.
     *
     * DESIGN_SYSTEM.md § 23: "Buttons remain large enough to tap."
     * Batas 40px dipakai karena itulah tinggi tombol `x-button`
     * (`py-[10px]` + `text-sm`), jadi angka ini menguji konsistensi
     * dengan komponen yang sudah ada -- bukan angka baru yang dipaksakan.
     */
    protected function assertTapTargetHeight(Browser $browser, string $selector, int $minimum = 40, string $context = ''): void
    {
        /*
         * Selector digabung dengan string biasa, bukan interpolasi `${}`
         * di dalam heredoc: bentuk terakhir memaksa PHP menebak tipe dan
         * memunculkan deprecation `${expr}` pada PHP 8.3.
         */
        $script = 'const nodes = document.querySelectorAll('.json_encode($selector).');'
            .' return Array.from(nodes).map((el) => Math.round(el.getBoundingClientRect().height));';

        $heights = $browser->script($script);

        $heights = $heights === [] ? [] : array_values($heights)[0];

        Assert::assertNotEmpty(
            $heights,
            "Selector [{$selector}] tidak menemukan apa pun"
            .($context === '' ? '.' : " di halaman [{$context}]."),
        );

        foreach ($heights as $height) {
            Assert::assertGreaterThanOrEqual(
                $minimum,
                $height,
                "Kontrol [{$selector}] hanya {$height}px tinggi, minimal {$minimum}px"
                .($context === '' ? '' : " di halaman [{$context}]").'.',
            );
        }
    }

    /**
     * Posisi horizontal satu elemen terhadap viewport.
     *
     * Dipisahkan dari `assertNoHorizontalOverflow()` karena elemen `fixed`
     * sengaja tidak dihitung di sana: drawer sidebar yang tertutup memang
     * berada di luar layar secara sengaja, jadi menghitungnya sebagai "bug"
     * akan membuat probe horizontal beralarm terus.
     *
     * @return array{left: int, right: int, width: int}
     */
    private function horizontalBox(Browser $browser, string $selector, string $context): array
    {
        $rect = $browser->script(
            'const el = document.querySelector('.json_encode($selector).');'
            .' if (! el) { return null; }'
            .' const box = el.getBoundingClientRect();'
            .' return {'
            .' left: Math.round(box.left),'
            .' right: Math.round(box.right),'
            .' width: Math.round(box.width),'
            .' clientWidth: document.documentElement.clientWidth,'
            .' };',
        );

        $rect = $rect === [] ? null : array_values($rect)[0];

        Assert::assertIsArray($rect, "Selector [{$selector}] tidak ada di halaman [{$context}].");

        return $rect;
    }

    /**
     * Elemen berada sepenuhnya di dalam viewport -- tidak ada yang terpotong.
     */
    protected function assertElementInsideViewport(Browser $browser, string $selector, string $context): void
    {
        $box = $this->horizontalBox($browser, $selector, $context);

        Assert::assertGreaterThanOrEqual(
            -1,
            $box['left'],
            "Elemen [{$selector}] terpotong di sisi kiri viewport di [{$context}]: "
            ."{$box['left']}px dari {$box['clientWidth']}px.",
        );

        Assert::assertLessThanOrEqual(
            $box['clientWidth'] + 1,
            $box['right'],
            "Elemen [{$selector}] terpotong di sisi kanan viewport di [{$context}]: "
            ."{$box['right']}px dari {$box['clientWidth']}px.",
        );
    }

    /**
     * Elemen benar-benar TERLUTAR dari viewport, bukan sekadar lebih kecil.
     *
     * Assertions-nya dua arah supaya tidak bisa lolos karena elemennya
     * menghilang (lebar 0) atau bergeser ke tengah. Drawer tertutup harus
     * berada di kiri viewport, dan itu yang diukur di sini.
     */
    protected function assertElementOutsideViewport(Browser $browser, string $selector, string $context): void
    {
        $box = $this->horizontalBox($browser, $selector, $context);

        Assert::assertGreaterThan(
            0,
            $box['width'],
            "Elemen [{$selector}] tidak terlihat sama sekali di [{$context}] "
            .'(lebar 0px), jadi tidak bisa disebut "di luar viewport".',
        );

        /*
         * Ambangnya `0`, bukan `-1`. Drawer tertutup memakai
         * `-translate-x-full`, yang menempatkan ujung kanannya TEPAT di
         * tepi kiri viewport (terukur: `right = 0`), bukan di sebelah
         * kirinya. Selama ujung kanannya tidak melewati tepi kiri,
         * seluruh elemen memang tidak terlihat -- dan itu yang penting.
         */
        Assert::assertLessThanOrEqual(
            0,
            $box['right'],
            "Elemen [{$selector}] masih berada di dalam viewport di [{$context}]: "
            ."ujung kanalnya {$box['right']}px, sedangkan viewport hanya "
            ."{$box['clientWidth']}px.",
        );
    }

    /**
     * Elemen wajib benar-benar terlihat di layar pertama.
     *
     * Untuk ruang ujian ini bukan kalimat retoris: timer adalah satu-satunya
     * penanda waktu yang boleh dilihat siswa (Catatan Teknis № 25 melarang
     * angka lain ditampilkan), jadi kalau timer ikut ter-scroll keluar layar
     * bersama header, siswa kehilangan informasi itu tepat saat paling
     * dibutuhkan.
     */
    protected function assertStaysInViewportWhileScrolled(Browser $browser, string $selector, string $context): void
    {
        $browser->script('window.scrollTo(0, document.body.scrollHeight);');
        $browser->pause(200);

        // Selector dikirim sebagai JSON, bukan disisipkan mentah: selector
        // dari test bisa memuat karakter yang berarti apa pun di JavaScript.
        $rect = $browser->script(
            'const el = document.querySelector('.json_encode($selector).');'
            .' if (! el) { return null; }'
            .' const box = el.getBoundingClientRect();'
            .' return { top: Math.round(box.top), bottom: Math.round(box.bottom),'
            .' viewportHeight: window.innerHeight };',
        );

        $rect = $rect === [] ? null : array_values($rect)[0];

        Assert::assertIsArray(
            $rect,
            "Selector [{$selector}] tidak ada di halaman [{$context}].",
        );

        Assert::assertGreaterThanOrEqual(
            0,
            $rect['top'],
            "Elemen [{$selector}] keluar dari atas layar di halaman [{$context}] setelah digulir ke bawah.",
        );

        Assert::assertLessThanOrEqual(
            $rect['viewportHeight'],
            $rect['bottom'],
            "Elemen [{$selector}] keluar dari bawah layar di halaman [{$context}] setelah digulir ke bawah.",
        );
    }
}
