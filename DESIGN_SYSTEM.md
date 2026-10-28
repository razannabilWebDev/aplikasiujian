# EduLock CBT System --- Design System

> **Source of truth:** Figma design export `EduLock CBT System`.
>
> This document is intended to be read by AI coding agents
> (OpenCode/Codex/etc.) before making UI changes in the Laravel project.
>
> **Important:** Values marked as `observed` were derived from the
> supplied Figma PDF/rendered design. If an exact Figma variable/token
> is available, prefer the exact Figma value over an observed
> approximation.

------------------------------------------------------------------------

## 1. Design Principles

1.  Follow the EduLock Figma design rather than inventing a new visual
    style.
2.  Preserve existing Laravel functionality, routes, controllers,
    models, validation, authentication, and business logic when
    performing visual redesigns.
3.  Prefer reusable Blade components over duplicated markup.
4.  Use a consistent blue/navy EduLock brand, white surfaces, light gray
    page backgrounds, and semantic status colors.
5.  Keep interfaces information-dense but clean; tables and monitoring
    screens should remain easy to scan.
6.  Use clear hierarchy for school/teacher/exam information.
7.  Exam screens must prioritize focus, timer visibility, question
    navigation, and security/status information.

------------------------------------------------------------------------

# 2. Visual Language

## 2.1 Brand

The supplied design consistently uses a dark/navy blue as the primary
brand color.

### Primary Brand

-   Name: EduLock Navy / Primary Blue
-   Observed appearance: dark royal/navy blue
-   Approximate rendered value: `#203F8F`
-   Usage:
    -   Sidebar
    -   Login page left panel
    -   Exam header
    -   Primary navigation
    -   Primary buttons
    -   Active navigation states

> **Agent rule:** Do not introduce another primary blue without a design
> requirement.

### Logo & Favicon

-   The only brand mark is `public/images/EduLock-without-text.svg`
    (mark without wordmark). Each layout renders it through
    `resources/views/partials/head-icons.blade.php`; do not add a second
    icon source.
-   Browser tab / favicon: the same mark on a transparent background,
    exported as `public/images/favicon-16.png`, `favicon-32.png`, and
    `public/favicon.ico` (16/32/48).
-   `public/images/apple-touch-icon.png` is 180x180 with a white
    background because iOS renders transparency as black.
-   When the logo changes, regenerate all icon sizes from the SVG; never
    hand-draw a separate favicon.

## 2.2 Supporting Colors

The design uses semantic colors for status and actions.

  Token              Observed role       Approximate value Usage
  ------------------ ----------------- ------------------- ----------------------------
  `primary`          EduLock navy                `#203F8F` Main brand/navigation
  `primary-dark`     Dark navy                   `#17316F` Hover/emphasis
  `surface`          White                       `#FFFFFF` Cards/forms/tables
  `page-bg`          Very light gray             `#F7F8FA` Application background
  `text-primary`     Dark text                   `#1F2937` Main headings/body
  `text-secondary`   Muted gray                  `#6B7280` Secondary information
  `border`           Light gray                  `#E5E7EB` Card/table/input borders
  `success`          Green                       `#22C55E` Active/success/verified
  `warning`          Amber                       `#F59E0B` Warning/remedial/attention
  `danger`           Red                         `#EF4444` Locked/error/critical
  `info`             Light blue                  `#3B82F6` Informational states

> These hex values are visual approximations from the supplied rendered
> export, not confirmed Figma variable values. If exact Figma variables
> are available, replace these values with the exact tokens.

------------------------------------------------------------------------

# 3. Typography

The rendered design uses a modern sans-serif UI style.

## Rules

-   Use one consistent sans-serif family throughout the application.
-   Prefer the exact font family specified by the Figma file if its font
    metadata is available.
-   Do not mix multiple unrelated font families.
-   Headings should use stronger weight than body text.
-   Labels and table headers should be visually distinct but compact.

### Suggested semantic scale

  Token         Suggested size     Weight
  ----------- ---------------- ----------
  `display`           28--32px        700
  `h1`                    24px        700
  `h2`                    20px        700
  `h3`                    18px        600
  `body`              14--16px        400
  `label`             13--14px   500--600
  `caption`               12px   400--500
  `button`            13--14px        600

> Treat these as implementation guidance until exact Figma typography
> tokens are extracted.

------------------------------------------------------------------------

# 4. Layout

## 4.1 Teacher/Admin Application Layout

The desktop application follows a two-part layout:

``` text
┌───────────────┬──────────────────────────────────────────┐
│               │ Top/header area                          │
│   Sidebar     ├──────────────────────────────────────────┤
│               │                                          │
│   Dashboard   │ Main content                             │
│   Ujian       │                                          │
│   Monitoring  │                                          │
│   Nilai       │                                          │
│               │                                          │
│   Log Out     │                                          │
└───────────────┴──────────────────────────────────────────┘
```

### Persistent chrome

-   The sidebar and the top/header area are persistent: they stay in
    place and do not scroll together with the page content.
-   Only the main content area scrolls.
-   If the sidebar navigation is taller than the viewport, the
    navigation list scrolls on its own; the logo block at the top and
    the identity/Log Out block at the bottom remain visible.
-   On mobile the sidebar becomes a drawer while the header stays
    persistent at the top of the viewport.

### Sidebar

Observed characteristics:

-   Dark navy background.
-   EduLock/logo area at the top.
-   Vertical navigation.
-   Navigation items include:
    -   Dashboard
    -   Ujian
    -   Monitoring
    -   Nilai
-   Logout appears at the bottom.
-   Active/current navigation is visually highlighted.
-   Teacher identity is displayed in the application header/content
    context.

### Main Content

-   Light page background.
-   White cards/panels.
-   Clear page title.
-   Content organized into cards, tables, forms, and status blocks.
-   Avoid unnecessarily wide content when a compact layout is
    sufficient.

------------------------------------------------------------------------

# 5. Authentication / Login

The login design uses a split visual composition.

``` text
┌────────────────────┬─────────────────────────────────┐
│                    │                                 │
│   Navy panel       │          LOGIN FORM             │
│                    │                                 │
│                    │  LOGO                           │
│                    │  NIP / USERNAME                 │
│                    │  PASSWORD                       │
│                    │  Ingat Saya / Lupa kata sandi  │
│                    │  [ Masuk ]                      │
└────────────────────┴─────────────────────────────────┘
```

### Login fields

The supplied design shows:

-   NIP / Username
-   Password
-   Remember-me checkbox
-   Forgot-password action
-   Primary `Masuk` button

### Rules

-   Keep the login form visually centered in its white area.
-   Primary button uses EduLock primary blue.
-   Inputs should have clear borders and readable labels.
-   Password input should support a password visibility control if the
    existing implementation provides one.

------------------------------------------------------------------------

# 6. Navigation

## Teacher navigation

The supplied screens consistently show:

-   Dashboard
-   Ujian
-   Monitoring
-   Nilai
-   Log Out

Do not rename these navigation concepts unless the product requirement
changes.

## Navigation states

Every navigation item should support:

-   Default
-   Hover
-   Active
-   Focus
-   Disabled, when applicable

The active state must be visually obvious without relying on color
alone.

------------------------------------------------------------------------

# 7. Dashboard

The teacher dashboard contains:

1.  Page/application navigation.
2.  Summary statistic cards.
3.  Upcoming/recent exam information.
4.  Subject/class information.
5.  Exam schedule/list data.
6.  Action/status indicators.

The supplied design includes summary values such as:

-   Total Soal
-   Ujian Aktif
-   Total Siswa

### Statistic cards

Use:

``` text
┌────────────────────┐
│ Label              │
│ Large number       │
│ Supporting text    │
└────────────────────┘
```

Rules:

-   White surface.
-   Subtle border/shadow.
-   Large readable number.
-   Small descriptive label.
-   Optional semantic icon/accent.
-   Cards should align consistently in a row on desktop.

------------------------------------------------------------------------

# 8. Exam Creation / Import Word

The Figma design includes a dedicated screen titled:

**Buat Ujian & Import Soal Word**

The workflow is divided into:

### Step 1 --- Informasi Ujian

Fields shown include:

-   Judul Ujian
-   Mata Pelajaran
-   Durasi (Menit)
-   Kelas

### Step 2 --- Unggah File Word (.docx)

The interface supports:

-   `.docx` upload
-   Drag/drop or file selection area
-   Microsoft Word format guidance
-   Parsing result
-   Detected question count
-   Answer-key preview

The design also includes:

-   Acak Urutan Soal
-   Template Baku
-   Pratinjau Soal
-   Edit Soal
-   Simpan Draft
-   Simpan & Terbitkan Ujian

### Import result states

The interface must clearly communicate:

-   Uploading
-   Parsing
-   Success
-   Error
-   Parsed question count
-   Invalid format

Do not remove existing Word parser functionality when redesigning this
page.

------------------------------------------------------------------------

# 9. Exam Token Confirmation

Before starting an exam, the supplied design presents a token
confirmation card.

Content includes:

-   `Konfirmasi Token Ujian`
-   Explanation for entering the supervisor-provided token
-   Kode Token Ujian
-   Mata Pelajaran
-   Jumlah Soal
-   Alokasi Waktu
-   Sistem Keamanan
-   Anti-cheating rules
-   Start button

Example information represented in the design:

-   30 multiple-choice questions
-   90 minutes
-   Lock Screen & Anti Tab Switch
-   Maximum 3 warnings before the participant is locked

> **Catatan produk (EduLock — keputusan № 25 di `tasklist.md`):** angka
> "Maximum 3 warnings" dan **semua** angka jatah/batas pelanggaran tidak
> ditampilkan kepada siswa, baik di kartu token ini maupun di ruang
> ujian (lihat § 10). Siswa tidak diberi tahu jatahnya; batas itu hanya
> menjadi ambang tandai di laporan pengawas. Halaman token yang sudah
> diimplementasikan memakai blok "Sistem keamanan aktif"-nya untuk
> komunikasi non-angka: jawaban tersimpan otomatis, kunci tidak pernah
> ditampilkan, pengumpulan lewat konfirmasi ganda.

### Rules

The security warning must be visually prominent but understandable.

The primary action is:

**Mulai Mengerjakan Ujian**

------------------------------------------------------------------------

# 10. Exam Interface

The exam screen is a focused layout and must not look like a normal
dashboard.

The supplied design includes:

-   Exam title / subject
-   Remaining time
-   Refresh action
-   Current question
-   Question number navigation
-   Multiple-choice answers
-   Previous/next controls
-   Ragu-ragu action
-   Question status
-   Final `Kumpulkan & Akhiri` action

### Exam layout

``` text
┌──────────────────────────────────────────────────────┐
│ Subject              Sisa Waktu                     │
├────────────────────────────────┬─────────────────────┤
│                                │ Daftar Nomor Soal   │
│ Question                       │                     │
│                                │ 1 2 3 4 5 ...       │
│ ○ A. ...                       │                     │
│ ○ B. ...                       │                     │
│ ○ C. ...                       │                     │
│ ○ D. ...                       │                     │
│                                │                     │
│ Sebelumnya   Ragu-ragu   Berikutnya                │
└────────────────────────────────┴─────────────────────┘
```

### Question states

At minimum support:

-   Unanswered
-   Answered
-   Doubt / Ragu-ragu
-   Current
-   Locked/disabled where applicable

The design uses a compact numbered question navigator.

### Security

The exam UI explicitly communicates:

-   Lock Screen & Anti Tab Switch
-   Anti-cheating rules
-   Warning count
-   Secure answer storage

Do not turn these security concepts into purely decorative UI. Existing
functionality must remain intact.

> **Catatan produk (EduLock — keputusan № 25 di `tasklist.md`):** *warning
> count* sengaja **tidak** ditampilkan di ruang ujian. Kalimat "Warning
> count" di atas dibaca sebagai "ukuran jumlah pelanggaran yang dikelola
> sistem" (untuk laporan pengawas), bukan angka yang boleh dibaca siswa.
> Grid "Daftar Nomor Soal" hanya menampilkan tiga status: belum dijawab,
> sudah dijawab, ragu-ragu — tidak ada sisa batas pelanggaran.
>
> Aturan jujur untuk klaim keamanan: hanya fitur yang benar-benar aktif
> yang boleh disebut "aktif" di UI (mis. jawaban tersimpan otomatis,
> kunci tidak pernah dirender, konfirmasi ganda saat mengumpulkan).
> Fitur yang belum ada (mis. lock screen) tidak boleh diiklankan sebagai
> dekorasi. Implementasi: `exam/index.blade.php` (kartu token) dan
> `exam/room.blade.php`; konvensi warna grid di `resources/js/exam/autosave.js`
> `NAV_STATES` + legenda di `room.blade.php` — dua tempat itu wajib satu suara.

------------------------------------------------------------------------

# 11. Exam Submission

After submission, the supplied design shows a confirmation/success
screen:

**Ujian Berhasil Terkirim!**

It includes:

-   Confirmation icon
-   Mata Pelajaran
-   Waktu Selesai
-   Status Pengiriman
-   Verification status
-   Action to leave/exit the exam

### Success state

Use the semantic success color and a clear success icon.

The success state should be visually calm and unambiguous.

------------------------------------------------------------------------

# 12. Monitoring Ujian

The monitoring screen is a real-time teacher view.

The supplied design contains summary cards:

-   TOTAL SISWA
-   Mengerjakan Aman
-   Pindah TAB
-   Fullscreen Aktif
-   Terkunci
-   Keluar Sesi Ujian

It also contains a participant table.

### Participant table fields

The design shows concepts including:

-   Nama Siswa
-   NISN
-   Waktu
-   Nilai
-   Status Layar
-   Pelanggaran
-   Aksi
-   Pengawas

### Status examples

The supplied design represents states such as:

-   Normal
-   Terdeteksi Pindah Tab
-   Warning count
-   Terkunci
-   Unlock / Buka Kunci
-   Teguran

### Rules

Use semantic status badges:

-   Green → safe/normal
-   Amber → warning/attention
-   Red → critical/locked

Never use color as the only indicator; pair it with text.

------------------------------------------------------------------------

# 13. Results / Nilai

The results page is titled:

**Rekapitulasi Nilai Ujian**

The supplied design includes:

-   Student name
-   NISN
-   Class
-   Correct answers
-   Wrong answers
-   Final score
-   Status
-   Export Excel
-   Export PDF

### Status examples

The design shows:

-   Lulus KKM
-   Remidial

### Score display

Scores should remain easy to scan.

Example structure:

``` text
NAMA SISWA | NISN | KELAS | BENAR | SALAH | NILAI AKHIR | STATUS
```

Export actions should be visually separated from destructive actions.

------------------------------------------------------------------------

# 14. Tables

Tables are a major UI pattern in the EduLock design.

### Table rules

-   White background.
-   Clear header row.
-   Compact but readable rows.
-   Consistent column alignment.
-   Status represented with badges.
-   Action controls aligned consistently.
-   Avoid excessive borders.
-   Preserve adequate horizontal spacing.

### Responsive behavior

On smaller screens:

1.  Prefer horizontal scrolling for information-dense tables.
2.  Do not compress text until it becomes unreadable.
3.  Keep action controls usable.
4.  Do not arbitrarily hide critical security/status columns.

------------------------------------------------------------------------

# 15. Cards

Cards are used for:

-   Statistics
-   Forms
-   Exam information
-   Security information
-   Preview blocks
-   Success confirmation

### Card anatomy

``` text
┌───────────────────────────┐
│ Optional icon             │
│ Title                     │
│ Main content              │
│ Supporting content        │
│ Optional action           │
└───────────────────────────┘
```

Rules:

-   White surface.
-   Subtle border.
-   Moderate corner radius.
-   Avoid heavy shadows.
-   Keep padding consistent.

------------------------------------------------------------------------

# 16. Buttons

## Primary

Use for the main action of a page.

Examples:

-   Masuk
-   Buat Soal
-   Mulai Mengerjakan Ujian
-   Simpan & Terbitkan Ujian
-   Kumpulkan & Akhiri

Visual:

-   EduLock primary blue.
-   White text.
-   Medium/semibold weight.
-   Rounded corners.
-   Clear hover/focus state.

## Secondary

Use for:

-   Refresh
-   Edit
-   Lihat Semua
-   Previous/next secondary actions

## Success

Use only for actions/states explicitly related to successful
confirmation or publishing.

## Danger

Use for:

-   Critical destructive actions
-   Locked/critical state actions
-   Final termination when the design calls for a danger treatment

Do not use red for ordinary navigation.

------------------------------------------------------------------------

# 17. Inputs

Input fields should have:

-   Visible label.
-   Clear boundary.
-   Consistent height.
-   Rounded corners.
-   Adequate horizontal padding.
-   Clear focus state.
-   Error state where validation fails.

### Input states

Implement:

-   Default
-   Focus
-   Filled
-   Disabled
-   Error
-   Success where applicable

------------------------------------------------------------------------

# 18. Badges / Status

Use compact badges for statuses.

Examples from the supplied design:

-   Aktif
-   Selesai
-   Draf
-   Normal
-   Pindah Tab
-   Terkunci
-   Lulus KKM
-   Remidial

Semantic mapping:

  State                       Treatment
  --------------------------- --------------
  Normal / Active / Success   Green
  Warning / Attention         Amber
  Error / Locked / Critical   Red
  Informational               Blue/primary

Always include readable text.

------------------------------------------------------------------------

# 19. Spacing

Use a consistent spacing scale.

Recommended base scale:

``` text
4px
8px
12px
16px
20px
24px
32px
40px
48px
64px
```

Prefer these values over arbitrary values such as `13px`, `17px`, or
`27px` unless the Figma measurement requires them.

------------------------------------------------------------------------

# 20. Border Radius

Use a restrained rounded visual language.

Recommended semantic tokens:

  Token              Value
  --------------- --------
  `radius-sm`          6px
  `radius-md`          8px
  `radius-lg`         12px
  `radius-xl`         16px
  `radius-pill`     9999px

Use pill radius primarily for badges/status indicators.

------------------------------------------------------------------------

# 21. Shadows

The supplied UI is relatively clean and flat.

Prefer:

-   subtle card shadows
-   subtle dropdown/modal shadows
-   no large decorative shadows

Recommended semantic levels:

``` text
shadow-sm
shadow-md
shadow-lg
```

Use the smallest shadow that provides sufficient separation.

------------------------------------------------------------------------

# 22. Icons

Icons should be:

-   Simple
-   Consistent
-   Visually balanced with text
-   Used consistently for repeated actions

Likely UI icon categories:

-   Dashboard
-   Exam/Ujian
-   Monitoring
-   Nilai
-   Logout
-   Upload
-   Edit
-   Refresh
-   Lock
-   Warning
-   Success
-   User/student
-   Clock/time
-   File/Word
-   Excel
-   PDF

If the existing Laravel project already has an icon library, reuse it
rather than adding a second icon library without reason.

------------------------------------------------------------------------

# 23. Responsive Design

The supplied design is primarily desktop-oriented.

When adapting to responsive screens:

### Desktop

-   Persistent sidebar.
-   Multi-column dashboard cards.
-   Full-width tables.
-   Exam question + question navigator side-by-side.

### Tablet

-   Reduce content width.
-   Preserve sidebar when practical.
-   Allow table horizontal scrolling.
-   Stack dense cards when necessary.

### Mobile

-   Sidebar should become a collapsible/drawer navigation.
-   Dashboard cards stack vertically.
-   Tables scroll horizontally.
-   Exam interface prioritizes question content and navigation.
-   Buttons remain large enough to tap.
-   Timer must remain visible.
-   Avoid excessive horizontal compression.

Do not redesign the information architecture merely to make it
responsive.

------------------------------------------------------------------------

# 24. Accessibility

The implementation should maintain:

-   Sufficient text/background contrast.
-   Visible focus states.
-   Keyboard-accessible controls.
-   Labels for form inputs.
-   Text labels alongside status colors.
-   Descriptive button labels.
-   No color-only meaning.
-   Readable text sizes.
-   Accessible error messages.

------------------------------------------------------------------------

# 25. Laravel Implementation Rules

## Preserve backend

For a visual redesign, do not modify these unless explicitly required:

-   Database schema
-   Migrations
-   Models
-   Controllers
-   Routes
-   Authentication
-   Authorization
-   Validation
-   Business logic
-   Existing exam-security logic
-   Word parsing logic
-   Scoring logic

## UI-first changes

Prioritize changes in:

``` text
resources/views/
resources/css/
resources/js/
public/assets/
Blade components
layouts
```

## Reuse components

Create/reuse components for:

``` text
Button
Input
Select
Card
Badge
Alert
Modal
Table
Sidebar
Navbar/Header
StatCard
QuestionNavigator
StatusIndicator
```

Do not duplicate the same component with slightly different styling.

------------------------------------------------------------------------

# 26. Page-to-Component Mapping

  -----------------------------------------------------------------------
  Page                                Major UI components
  ----------------------------------- -----------------------------------
  Login                               Auth layout, Input, Button

  Dashboard                           App layout, Sidebar, Header,
                                      StatCard, Table/Card

  Buat Ujian                          Form, FileUpload, PreviewCard,
                                      Button

  Konfirmasi Token                    Confirmation Card, Input, Security
                                      Alert, Button

  Exam                                Exam Header, Timer, Question,
                                      Answer Option, QuestionNavigator,
                                      ActionBar

  Submission Success                  Success Card, Status, Button

  Monitoring                          StatCard, Monitoring Table, Status
                                      Badge, Action

  Rekap Nilai                         Results Table, Status Badge, Export
                                      Buttons
  -----------------------------------------------------------------------

------------------------------------------------------------------------

# 27. AI Coding Agent Rules

Before changing a UI file:

1.  Read this `DESIGN_SYSTEM.md`.
2.  Inspect the existing Blade layout and reusable components.
3.  Identify the route and controller used by the page.
4.  Preserve existing data bindings and Laravel directives.
5.  Reuse existing components where possible.
6.  Do not invent new colors, typography, spacing, or component styles
    without a reason.
7.  Do not redesign unrelated pages during a targeted task.
8.  Do not modify backend logic for a CSS/UI problem.
9.  Do not remove existing functionality because it is not visible in a
    Figma frame.
10. Keep status colors semantically consistent.
11. Check desktop and responsive behavior.
12. Test the affected route after implementation.

------------------------------------------------------------------------

# 28. Figma-to-Laravel Migration Strategy

Perform the redesign in this order:

### Phase 1 --- Foundation

-   App layout
-   Sidebar
-   Header
-   Global typography
-   Colors
-   Buttons
-   Inputs
-   Cards
-   Badges

### Phase 2 --- Authentication

-   Login
-   Password-related screens

### Phase 3 --- Teacher Dashboard

-   Dashboard
-   Statistics
-   Exam list/schedule

### Phase 4 --- Exam Management

-   Create exam
-   Word import
-   Preview
-   Draft/publish

### Phase 5 --- Student Exam Flow

-   Token confirmation
-   Exam interface
-   Question navigator
-   Timer
-   Submission

### Phase 6 --- Monitoring

-   Monitoring dashboard
-   Participant table
-   Security status
-   Unlock/warning actions

### Phase 7 --- Results

-   Results table
-   Status
-   Export actions

### Phase 8 --- Final UI Audit

Check:

-   visual consistency
-   responsive behavior
-   accessibility
-   broken layouts
-   missing states
-   Laravel functionality/regression

------------------------------------------------------------------------

# 29. Definition of Done

A page is considered migrated only when:

-   [ ] Layout follows the Figma structure.
-   [ ] Colors follow the design tokens.
-   [ ] Typography is consistent.
-   [ ] Components are reusable.
-   [ ] Existing Laravel data still renders.
-   [ ] Existing actions still work.
-   [ ] Forms still validate.
-   [ ] Tables still load correctly.
-   [ ] Status indicators are correct.
-   [ ] Responsive behavior is acceptable.
-   [ ] No unrelated backend functionality was changed.
-   [ ] No duplicate component was unnecessarily created.

------------------------------------------------------------------------

# 30. Loading & Feedback

Loading feedback exists to answer one question: **"did my click do
something?"** It is a functional state, not decoration. It must never
become the visual focus of the page.

### Allowed patterns

-   **Button busy state.** The submit button is disabled, keeps its
    width, and its label becomes a verb + ellipsis
    (`Menyimpan…`, `Membaca dokumen…`, `Menilai…`). The leading icon is
    replaced by a spinner so the line height does not jump.
-   **Inline wait placeholder.** For content fetched without a page
    reload (e.g. opening an inline question form), reserve the space and
    show a spinner + short text (`Memuat form…`) inside that space.
-   **Quiet save status.** In the exam room, a small caption in the
    progress row reflects server confirmation only:
    `Tersimpan otomatis` → `Menyimpan…` → `Tersimpan`, and
    `Gagal menyimpan — dicoba ulang otomatis` on failure.
    `Tersimpan` must never appear before the server confirms.

### Spinner

-   Diameter 16px (12px inside the exam room progress row).
-   `border-2` in `currentColor`, one segment transparent, 700ms linear
    rotation. One class: `.spinner` (`resources/css/app.css`).
-   Never place a spinner over question text, the timer, or the answer
    options.

### Rules

-   No skeleton screens for tables, cards, or dashboards.
-   No global top progress bar, page-transition animation, splash
    overlay, or counting-up numbers.
-   No fake percentage progress. Native full-page POST uploads cannot
    report real upload progress; use an indeterminate spinner plus an
    honest label instead.
-   Do not animate anything inside the exam question area. Status text
    changes are enough; the spinner stays in the progress row.
-   Loading state must never hide or delay an error message. When the
    request finishes, the label is restored or replaced by the real
    result.
-   Every waiting state needs `aria-busy` on the busy control; status
    text uses `role="status"`. Announce only final states and throttle
    announcements (typing an essay triggers a request every 500ms).

### Reduced motion

Under `prefers-reduced-motion: reduce`, spinners stop rotating and are
rendered as a static muted ring. Text and disabled state still change.

------------------------------------------------------------------------

# 31. Important Source Notes

The supplied Figma export contains visual screens for:

-   Login
-   Teacher dashboard
-   Create exam / Word import
-   Token confirmation
-   Student exam interface
-   Exam submission success
-   Exam monitoring
-   Exam result recap

The source also shows terminology such as:

-   Dashboard
-   Ujian
-   Monitoring
-   Nilai
-   Buat Soal
-   Import Soal Word
-   Konfirmasi Token Ujian
-   Lock Screen & Anti Tab Switch
-   Monitoring Ujian
-   Rekapitulasi Nilai Ujian
-   Lulus KKM
-   Remidial

These labels should be preserved in the UI unless the product
requirements explicitly change them.

------------------------------------------------------------------------

## Final Agent Instruction

**Figma is the visual source of truth. This file is the implementation
contract for the UI.**

When Figma and an existing implementation disagree visually, follow this
document/Figma for the UI while preserving the existing Laravel
functionality.

When this document and the actual Figma design disagree, the actual
Figma design takes precedence; update this document before propagating a
new visual pattern throughout the application.
