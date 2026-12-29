# Opinikoe SEO

![Opinikoe SEO — Ringan, Modular & Siap Google AI 2026](docs/images/hero.jpg)

[![License: MIT](https://img.shields.io/badge/License-MIT-blue.svg)](LICENSE)
[![WordPress](https://img.shields.io/badge/WordPress-6.0%2B-21759b.svg)](https://wordpress.org/)
[![PHP](https://img.shields.io/badge/PHP-7.4%2B-777bb4.svg)](https://www.php.net/)
[![Version](https://img.shields.io/badge/Version-1.2.0-16a34a.svg)](CHANGELOG.md)

**Opinikoe SEO** adalah plugin SEO WordPress modular **karya developer Indonesia ([Opinikoe.id](https://www.opinikoe.id/))** yang dibangun dari nol secara *clean-room* untuk memenuhi standar **Google Search, Google Discover, Bing/Yandex (IndexNow), dan AI Overviews / GEO 2026** — 100% gratis, bebas iklan, tanpa *upsell* Pro, dan tanpa membebani kecepatan halaman pengunjung (*Zero-Bloat Frontend*).

---

## Keunggulan Utama

- **Zero-Bloat Frontend (Core Web Vitals):** Tidak memuat aset JS/CSS berat di sisi pengunjung (`CLS = 0`, `Total Blocking Time = 0 ms`).
- **SEO Teknis Lengkap:** Single `<title>`, anti-duplikasi `<meta name="description">`, Canonical URL, directive `max-snippet:-1, max-image-preview:large, max-video-preview:-1`, Open Graph, Twitter Card, dan `@graph` JSON-LD (`Organization`/`Person`, `WebSite`, `WebPage`, `Article`, `BreadcrumbList`, `FAQPage`, serta E-E-A-T Author).
- **Siap Era AI (`/llms.txt` & AI Crawler Policy):** Menyediakan endpoint `/llms.txt` otomatis serta kontrol granular crawler AI (`Googlebot`, `GPTBot`, `CCBot`) pada `robots.txt` virtual.
- **Asisten AI Gratis Multi-Provider:** Mendukung **Google Gemini**, **Groq Cloud**, **OpenRouter (`:free`)**, dan **Cloudflare Workers AI** lengkap dengan manajemen multi-profil dan *auto-fallback*.
- **Editor Gutenberg Cerdas:**
  - Sidebar kanan **Opinikoe SEO & AI** + skor *real-time* (Basic SEO, Additional & AIO 2026, GEO 2026).
  - Tombol **Review AI** langsung di toolbar atas Gutenberg (`B`, `I`, `Link`, `Review AI`) untuk koreksi **EYD V & Humanizer** dengan 1-klik Replace.
  - Pop-up lebar **Optimasi Artikel (AI)** (1-klik sisip **H2 + Answer-First**, **GEO List**, **FAQPage Schema**, dan **Auto-Embed Internal Link**) serta pop-up **Edit Snippet** dengan rekomendasi AI.
- **IndexNow Instant Indexing:** Auto-generate key verifikasi `/{key}.txt` dan ping otomatis ke `api.indexnow.org` setiap artikel terbit/diperbarui.
- **404 Monitor + Auto-Block Bot Scanner:** Menolak probe berbahaya (`.env`, `.git`, `up.php`, dll.) dengan `410 Gone` ringan sebelum tema dimuat — sambil tetap mengamankan `/ads.txt` dan `/app-ads.txt`.
- **Deteksi *Orphan Content* & Link Counter:** Kolom `SEO & Links` di daftar Posts & Pages menampilkan Focus Keyword, link keluar (`↗`), link masuk (`↙`), dan penanda `Orphan`.
- **Multi-Plugin SEO Migrator (7 Sumber):** Auto-deteksi & impor non-destruktif dari **Rank Math, Yoast SEO, All in One SEO (AIOSEO), SEOPress, The SEO Framework, Slim SEO**, dan plugin **Redirection**.

---

## Tampilan Menu & Fitur

### 1. Dashboard Admin Terstruktur (9 Tab)
![Dashboard & Susunan 9 Tab Menu Opinikoe SEO](docs/images/dashboard-menu.jpg)

### 2. Panel Samping Gutenberg & Tombol Review AI
![Panel Samping Opinikoe SEO & Tombol Review AI](docs/images/editor-sidebar.jpg)

### 3. Pop-up Optimasi Artikel (AI) & Edit Snippet
![Pop-up Optimasi Artikel AI & Edit Snippet](docs/images/ai-modal.jpg)

---

## Perbandingan Kelebihan Opinikoe SEO vs Plugin SEO Gratis Lainnya

| Fitur / Aspek | **Opinikoe SEO (Gratis / MIT)** | **Rank Math / Yoast / AIOSEO / SEOPress (Versi Free)** |
| :--- | :--- | :--- |
| **Beban Frontend (Core Web Vitals)** | **Zero-Bloat** (`CLS 0`, `TBT 0 ms`) | Sebagian memuat script/style tambahan atau banner admin |
| **Iklan & Upsell Pro di Dashboard** | **0% (Bersih Total)** | Banyak promosi upgrade Pro |
| **Asisten AI SEO Multi-Provider** | **Gratis** (Gemini, Groq, OpenRouter, Cloudflare) | Umumnya terkunci di paket berbayar / kuota kredit terbatas |
| **Review Paragraf EYD V & Humanizer** | **Ada di Toolbar Atas Gutenberg** (1-klik Replace) | Tidak tersedia di versi gratis |
| **Fix 1-Klik AIO & GEO 2026** | **H2 + Answer-First, GEO List, FAQPage Schema** | Manual / fitur AI berbayar |
| **Auto-Embed Internal Link (AI)** | **Otomatis cari kata & sematkan link** | Umumnya fitur Pro/berbayar |
| **Kesiapan AI Search (`/llms.txt`)** | **Bawaan + kontrol crawler AI di `robots.txt`** | Masih jarang atau terbatas |
| **IndexNow Instant Indexing** | **Otomatis saat publish/update** | Sebagian terkunci di versi Pro |
| **404 Monitor + Auto-Block Bot Scanner** | **Terintegrasi** (aman untuk `ads.txt` & `app-ads.txt`) | Banyak yang berbayar atau tanpa filter bot scanner |
| **Deteksi *Orphan Content* & Link Counter** | **Ada di daftar Posts & Pages** | Umumnya fitur berbayar |
| **Migrasi Lintas Plugin** | **7 Sumber sekaligus (Non-Destruktif)** | Terbatas atau butuh ekstensi tambahan |
| **Lisensi Open-Source** | **MIT License** (bebas pakai & modifikasi) | GPL dengan fitur terkunci Pro |

---

## Cara Instalasi (Siap Pakai)

1. Unduh file **`opinikoe-seo.zip`** dari halaman **[GitHub Releases](https://github.com/usman82/opinikoe-seo/releases/latest)** (atau langsung dari repositori ini).
2. Masuk ke Dashboard WordPress: **Plugins > Add New > Upload Plugin**.
3. Pilih `opinikoe-seo.zip`, klik **Install Now**, lalu **Activate**.
4. *(Opsional)* Jika sebelumnya memakai plugin SEO lain, klik banner **Instan Setup: Auto-Import & Nonaktifkan Plugin SEO Lain** atau buka tab **Migrasi Tools**.

---

## Shortcode Bawaan

| Shortcode | Fungsi |
| :--- | :--- |
| `[opinikoe_breadcrumb]` / `[opinikoe_breadcrumbs]` | Menampilkan navigasi breadcrumb visual |
| `[opinikoe_html_sitemap]` | Menampilkan daftar artikel & halaman terstruktur |
| `[opinikoe_share]` | Menampilkan tombol bagikan SVG resmi (WA, Telegram, FB, LinkedIn, X) |

---

## Lisensi & Kontribusi

Dirilis di bawah lisensi **[MIT License](LICENSE)** — bebas digunakan, dimodifikasi, dan dibagikan kembali untuk proyek pribadi maupun komersial.

## Kontributor

- **Usman Arjuna** ([@usman82](https://github.com/usman82)) — Creator & Maintainer

---

Dibuat dengan ❤️ oleh [Opinikoe.id](https://www.opinikoe.id/) & [kolabeli.id](https://kolabeli.id/) — Karya Anak Indonesia untuk Ekosistem WordPress.
