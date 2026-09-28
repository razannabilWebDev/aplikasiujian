<!--
  ═══════════════════════════════════════════════════════════════════════
  ARSIP — DOKUMEN TIDAK LAGI DIPAKAI.

  Dokumen ini digantikan oleh `DESIGN_SYSTEM.md` (EduLock CBT System,
  referensi Figma navy). Jangan jadikan nilai di sini sebagai sumber
  kebenaran: semua token warna, tipografi, radius, dan komponen sekarang
  hanya boleh dibaca dari `DESIGN_SYSTEM.md` dan diimplementasikan lewat
  `resources/css/app.css`.

  Yang berubah dari versi ini:
    - accent `tertiary` (#3B82F6) → `info` (tetap biru, peran bergeser
      dari CTA menjadi informasional)
    - CTA utama → navy brand (#203F8F); `surface` (#F3F4F6) → `muted`
    - `bg-surface` tidak lagi menjadi token (putih = `neutral`)
    - kontras teks naik: `primary` text = #1F2937 (bukan #111827)

  Isi file asli tetap dibiarkan utuh di bawah banner ini untuk jejak
  sejarah. Lihat Catatan Teknis № 27 di `tasklist.md`.
  ═══════════════════════════════════════════════════════════════════════
-->
---
version: 1.0.0
name: CBT SMA Minimalist
description: Modern, clean, and distraction-free. Putih Abu-abu aesthetic.
colors:
    primary: "#111827"
    secondary: "#9CA3AF"
    tertiary: "#3B82F6"
    neutral: "#FFFFFF"
    surface: "#F3F4F6"
    on-primary: "#FFFFFF"
    danger: "#EF4444"
    warning: "#F59E0B"
    success: "#10B981"
typography:
    display:
        fontFamily: Inter
        fontSize: 2.25rem
        fontWeight: 700
        letterSpacing: "-0.02em"
    h1:
        fontFamily: Inter
        fontSize: 1.5rem
        fontWeight: 600
    body:
        fontFamily: Inter
        fontSize: 0.95rem
        lineHeight: 1.6
    label:
        fontFamily: Inter
        fontSize: 0.75rem
        fontWeight: 500
rounded:
    sm: 4px
    md: 8px
    lg: 12px
    full: 9999px
spacing:
    sm: 8px
    md: 16px
    lg: 24px
    xl: 32px
components:
    button-primary:
        backgroundColor: "{colors.tertiary}"
        textColor: "{colors.on-primary}"
        rounded: "{rounded.md}"
        padding: 10px 18px
        fontWeight: 600
    card:
        backgroundColor: "{colors.neutral}"
        borderColor: "{colors.surface}"
        textColor: "{colors.primary}"
        rounded: "{rounded.lg}"
        padding: 24px
        shadow: "0 1px 3px rgba(0,0,0,0.05)"
---

## Overview

Desain antarmuka yang bersih dan memprioritaskan konsentrasi penuh. Palet ini mengambil inspirasi dari filosofi seragam SMA (Putih Abu-abu), di mana warna putih mendominasi sebagai ruang bernapas (*negative space*), dan abu-abu bertindak sebagai penyeimbang struktural.

Sistem ini bersifat adaptif dan dirancang untuk mendukung *Dark Mode* secara mulus tanpa kehilangan identitas minimalisnya.

## Colors

Palet dibangun di atas fondasi warna terang (putih) yang luas, dengan warna abu-abu untuk memisahkan hierarki informasi.

- **Neutral (`#FFFFFF`):** Dominasi warna latar belakang utama. Memberikan kesan bersih, luas, dan fokus.
- **Surface (`#F3F4F6`):** Abu-abu muda untuk elemen pendukung seperti latar belakang navigasi ujian, batas kartu (*card borders*), atau panel samping.
- **Primary (`#111827`):** Abu-abu hampir hitam untuk teks utama dan *headline*. Memastikan tingkat keterbacaan (kontras) yang optimal.
- **Secondary (`#9CA3AF`):** Abu-abu khas SMA. Digunakan untuk teks *placeholder*, ikon sekunder, nomor soal yang belum dijawab, dan detail meta.
- **Tertiary (`#3B82F6`):** Biru modern sebagai aksen utama untuk tombol interaktif (CTA) seperti "Mulai Ujian" atau "Simpan Jawaban".

### Dark Mode Inversion (Panduan Implementasi)
Saat sistem beralih ke *Dark Mode*, gunakan logika inversi berikut agar UI tetap nyaman di mata:
- **Neutral** berubah menjadi `#0F172A` (Biru dongker sangat gelap).
- **Surface** berubah menjadi `#1E293B` (Untuk kartu soal).
- **Primary Text** berubah menjadi `#F8FAFC` (Putih tulang).
- **Secondary Text** berubah menjadi `#94A3B8`.

## Typography

- **display:** Inter 2.25rem — Digunakan untuk judul utama halaman (misal: "Ujian Akhir Semester").
- **h1:** Inter 1.5rem — Digunakan untuk judul sub-bagian atau teks soal.
- **body:** Inter 0.95rem — Font utama untuk pengerjaan soal dan membaca teks panjang. Dirancang agar tidak membuat mata lelah.
- **label:** Inter 0.75rem — Digunakan untuk elemen UI kecil seperti *badge* status, timer, atau nomor urut soal.

## Do's and Don'ts

- **Do** gunakan *Neutral* (Putih) sebanyak mungkin sebagai latar belakang. Biarkan ruang kosong (*whitespace*) memisahkan antar elemen soal.
- **Do** gunakan warna indikator fungsional untuk ujian: *Success* (Hijau) untuk soal terjawab, dan *Warning* (Kuning) untuk fitur "Ragu-Ragu".
- **Don't** menggunakan bayangan (*drop shadow*) yang berlebihan. Gunakan border tipis warna *Surface* (Abu-abu) untuk memisahkan kartu soal demi kesan modern dan datar (*flat*).
- **Don't** menempatkan banyak warna cerah di layar yang sama. Fokuskan perhatian pengguna (siswa) murni pada teks soal dan tombol *Tertiary* (Biru) untuk navigasi.