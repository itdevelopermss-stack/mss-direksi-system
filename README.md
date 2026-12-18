# MSS Direksi

Aplikasi internal **PT Media Solusi Sukses (MSS)** untuk Direktur dan jajaran direksi: tempat approval dan ringkasan data dari semua divisi.

MSS Direksi adalah bagian dari sistem terintegrasi MSS. Setiap aplikasi berjalan di VPS masing-masing, tetapi **login dan hak akses dikelola terpusat** oleh PT MSS SSO Induk (repo `mss-integrated-system`). Di SSO, aplikasi ini didaftarkan sebagai sistem **Direksi** dengan slug `direksi`. Tampilannya memakai template Cuba yang sama dengan `mss-billing`, `mss-finance`, dan `mss-hr`.

> **Status:** kerangka aplikasi. Login SSO, hak akses, dan layout sudah berjalan. Menu baru Dashboard; fitur Direksi (approval terpadu, ringkasan divisi) menyusul.

## Tech Stack

Versi yang terpasang saat ini (lihat `composer.lock` dan `package-lock.json`):

| Bagian | Teknologi | Versi |
|---|---|---|
| Backend | Laravel | 13.45 |
| Bahasa | PHP | **8.4.1 atau lebih baru** (dikembangkan di 8.5) |
| Penghubung | Inertia.js (`inertia-laravel` / `@inertiajs/react`) | 3.8 / 3.11 |
| Frontend | React | 19 |
| Build | Vite (+ laravel-vite-plugin 3, @vitejs/plugin-react 6) | 8 |
| UI | Template Cuba (Bootstrap 5.3 + reactstrap 9), react-feather | |
| Test | PHPUnit | 12 |
| Format kode | Laravel Pint | 1.32 |

## Kebutuhan Sistem

| Software | Versi minimal | Keterangan |
|---|---|---|
| **PHP** | **8.4.1** | Ekstensi standar Laravel plus `pdo_mysql` |
| **Composer** | 2.x | |
| **Node.js** | **20.19** atau **22.12+** | Syarat Vite 8 |
| **Database** | MySQL 8 / MariaDB 10.4+ | |
| **PT MSS SSO Induk** | | Aplikasi `mss-integrated-system` harus berjalan dan bisa dijangkau, karena tidak ada login lokal |

## Instalasi di Laptop (Development)

```bash
git clone <url-repo> mss-direksi-system
cd mss-direksi-system

composer install
cp .env.example .env
php artisan key:generate
```

Buat database kosong (misalnya `direksimssdb`, collation `utf8mb4_unicode_ci`), lalu atur `.env`:

```
DB_CONNECTION=mariadb      # MariaDB (mis. XAMPP). Untuk MySQL 8 pakai: mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=direksimssdb
DB_USERNAME=root
DB_PASSWORD=
```

> Pakai `DB_CONNECTION=mariadb` bila servernya MariaDB. Dengan driver `mysql`, beberapa perintah seperti `php artisan db:show` gagal di MariaDB 10.4.

Isi juga `SSO_SECRET` di `.env` (lihat [Login lewat PT MSS SSO](#login-lewat-pt-mss-sso)), lalu lanjutkan:

```bash
php artisan migrate

npm install
npm run build                 # atau npm run dev saat mengubah file React
php artisan serve --port=8009
```

Buka `http://localhost:8009`. Port 8009 harus sama dengan callback URL sistem Direksi di SSO, dan tidak bentrok dengan aplikasi lain:

| Aplikasi | Port lokal |
|---|---|
| SSO Induk | 8000 |
| HR | 8001 |
| Billing | 8003 |
| Finance | 8004 |
| Marketing | 8005 |
| NOC | 8006 |
| Purchasing | 8007 |
| Technical | 8008 |
| **Direksi** | **8009** |

### Setelah `git pull` (update dari teman)

```bash
composer install
npm install
php artisan migrate
npm run build                 # atau npm run dev
```

## Login lewat PT MSS SSO

MSS Direksi **tidak punya login password sendiri**. Halaman `/login` hanya berisi tombol "Masuk dengan PT MSS SSO". Alurnya Authorization Code Flow:

1. User membuka Direksi dari launcher SSO (atau menekan tombol di `/login`, yang mengarah ke `{SSO_URL}/launch/direksi`).
2. SSO mengarahkan kembali ke `/sso/callback?code=...` (kode sekali pakai, berlaku 60 detik).
3. Direksi menukar kode itu secara server-to-server lewat `POST {SSO_URL}/api/sso/exchange` dengan `system_slug` dan `secret`.
4. Dari claims SSO, user lokal dibuat atau diperbarui (nama, email, divisi, role, permissions), lalu login.

Role dan permission disimpan ulang **setiap kali login**. Perubahan role di SSO baru berlaku saat user login berikutnya.

Logout mengembalikan user ke launcher SSO, sehingga sesi SSO tetap aktif untuk membuka aplikasi lain. Menu profil juga punya tautan "Aplikasi Lain" ke launcher.

### Mendaftarkan Direksi di SSO Induk (sekali per lingkungan)

Selama `SSO_SECRET` kosong, halaman login menampilkan "Konfigurasi PT MSS SSO belum lengkap" dan tombol masuk dinonaktifkan. Login ke SSO Induk sebagai IT admin, lalu:

1. **Admin › Systems › Tambah**: name `Direksi`, slug `direksi`, callback URL `http://localhost:8009/sso/callback` (di server: `https://<domain-direksi>/sso/callback`), delivery mode **Authorization Code**, aktif.
2. **Admin › Systems › Edit (Direksi)**: salin nilai **Secret** (48 karakter, dibuat otomatis) ke `SSO_SECRET` di `.env` Direksi, lalu jalankan `php artisan config:clear`.
3. **Admin › Roles**: buat role untuk sistem Direksi beserta permission-nya (lihat [Hak Akses](#hak-akses)).
4. **Admin › System Access**: beri user akses ke sistem Direksi dengan role yang sesuai. Tanpa ini, Direksi tidak muncul di launcher user.

Bila secret dirotasi (tombol **Rotate** di SSO), perbarui juga `SSO_SECRET` di Direksi. Kalau tidak, login gagal dengan pesan "Autentikasi SSO gagal".

## Hak Akses

Permission diatur per role di SSO Induk dan dikirim lewat claims `permissions`. Daftarnya ada di [app/Support/HakAkses.php](app/Support/HakAkses.php); tambahkan permission baru di sana saat fitur Direksi dibangun.

| Permission | Untuk |
|---|---|
| `*` | Semua akses (Super Admin) |
| `dashboard.view` | Dashboard |

Contoh role:

| Role | Permission |
|---|---|
| Super Admin | `["*"]` |
| Direktur | `["dashboard.view"]` |

Cara kerjanya:

- Setiap route dijaga middleware `can:<permission>`. `Gate::before` di `AppServiceProvider` membaca permission dari kolom `users.permissions`. User tanpa izin mendapat **403**.
- Menu di sidebar disembunyikan bila user tidak punya permission lihat-nya (hanya tampilan; server tetap memeriksa).
- Login ditolak bila role user tidak punya satu pun permission Direksi.
- Setelah login, user diarahkan ke halaman pertama yang boleh diakses (urutannya di `HakAkses::halamanAwal()`).

## Konfigurasi `.env`

| Variabel | Keterangan |
|---|---|
| `APP_URL` | Alamat lengkap aplikasi. Lokal: `http://localhost:8009`. **Di server wajib `https://…`** |
| `APP_ENV` / `APP_DEBUG` | Server: `production` dan `false` |
| `DB_*` | Koneksi database (lihat Instalasi) |
| `SSO_URL` | Alamat SSO Induk, tanpa `/` di akhir. Lokal: `http://localhost:8000` |
| `SSO_SYSTEM_SLUG` | Slug sistem Direksi di SSO (default `direksi`) |
| `SSO_SECRET` | Secret sistem Direksi dari SSO Induk. **Rahasia: jangan di-commit** |
| `SSO_TIMEOUT` | Batas waktu permintaan ke SSO, dalam detik (default 10) |

## Menjalankan Test

```bash
php artisan test --compact
```

Test memakai SQLite in-memory (lihat `phpunit.xml`), jadi tidak menyentuh database lokal. Panggilan ke SSO dipalsukan dengan `Http::fake()`. Jalankan `npm run build` sekali sebelum test pertama, karena halaman Inertia membutuhkan manifest Vite.

Sebelum push, jalankan juga:

```bash
vendor/bin/pint --dirty
npm run build
```

## Alur Kerja Git

Mengikuti SOP tim yang sama dengan `mss-billing` (`docs/SOP_Git_Workflow.md` di repo billing):

- Kerjakan tugas di branch `feature/<nama>`, `bugfix/<nama>`, atau `hotfix/<nama>`, lalu gabungkan ke `main` lewat Pull Request.
- Format commit `<tipe>: <deskripsi>` dengan tipe `feat`, `fix`, `refactor`, `style`, `docs`, `chore`, `test`.
- Jangan commit `.env`, secret, atau data asli.

## Deploy ke Server

Belum ada skrip deploy. Langkah minimal di server:

```bash
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan config:cache && php artisan route:cache && php artisan view:cache
```

Pastikan `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` memakai `https://`, `SSO_URL` mengarah ke SSO Induk production, dan callback URL Direksi di SSO sudah memakai domain server.

## Struktur Folder

```
app/
  Http/Controllers/
    SsoController.php        # redirect ke SSO, callback, tukar kode, sinkron user & hak akses
    AuthController.php       # halaman login (tombol SSO) dan logout ke launcher SSO
    HalamanController.php    # halaman menu (baru Dashboard)
  Http/Middleware/
    HandleInertiaRequests.php  # props bersama: user, permissions, link launcher SSO
  Support/HakAkses.php       # daftar permission & halaman awal setelah login
resources/
  js/
    Layouts/                 # AppLayout, Header, Sidebar, MobileNav (navbar bawah HP)
    Components/              # PageHeader, Icon, ToastHost, PasangAplikasi (banner PWA), ui (StatCard, Avatar, EmptyState)
    lib/menu.js              # daftar menu sidebar & permission-nya
    Pages/                   # Auth/Login, Dashboard
  css/app.css                # gaya khusus Direksi (halaman login, kartu dashboard)
  views/app.blade.php        # root view Inertia, memuat CSS Cuba
public/cuba/                 # aset template Cuba (salinan dari mss-billing)
public/manifest.webmanifest  # aplikasi terpasang (PWA), bersama sw.js, offline.html, dan pwa/ (ikon)
tests/Feature/               # test login SSO, hak akses menu & banner pasang aplikasi
```

Menambah menu baru: tambahkan permission di `HakAkses.php`, route dengan middleware `can:` di `routes/web.php`, method di `HalamanController`, halaman di `resources/js/Pages/`, dan item di `resources/js/lib/menu.js`.

## Aplikasi Terpasang (PWA)

Setelah login, banner **Pasang MSS Direksi** tampil sampai ditutup. Pada login berikutnya banner tampil lagi selama aplikasi belum terpasang. Dialog instal browser hanya bekerja di `https://` atau `localhost`.

## Tampilan (Template Cuba)

`public/cuba` adalah salinan dari `mss-billing/public/cuba` agar tampilan semua aplikasi MSS seragam:

- `cuba/css/app.css`: template Cuba (Bootstrap 5.3).
- `cuba/css/mss.css`: lapisan gaya bersama MSS (sidebar halus, navbar bawah HP, tabel jadi kartu di HP, kartu statistik, dark mode).

Bila `mss.css` diubah di salah satu aplikasi, salin juga ke aplikasi MSS lain supaya tetap identik. Gaya yang hanya dipakai Direksi ditaruh di `resources/css/app.css`.
