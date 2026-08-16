# WorkMatch

Sistem manajemen rekrutmen berbasis web menggunakan PHP Native + MySQL. Memungkinkan perusahaan mengelola lowongan kerja, menerima lamaran beserta CV, dan melakukan proses seleksi kandidat — semuanya dalam satu platform terpadu.

---

## Daftar Isi

- [Fitur Utama](#fitur-utama)
- [Struktur Proyek](#struktur-proyek)
- [Prasyarat](#prasyarat)
- [Instalasi](#instalasi)
- [Konfigurasi Database](#konfigurasi-database)
- [Cara Penggunaan](#cara-penggunaan)
  - [Login ke Sistem](#login-ke-sistem)
  - [Navigasi Sidebar](#navigasi-sidebar)
  - [Toggle Sidebar (Mobile)](#toggle-sidebar-mobile)
  - [Dashboard](#dashboard)
  - [Manajemen Lowongan](#manajemen-lowongan)
  - [Proses Seleksi](#proses-seleksi)
  - [Manajemen Perusahaan](#manajemen-perusahaan)
  - [Manajemen Pengguna](#manajemen-pengguna)
  - [Halaman Publik (Lamaran)](#halaman-publik-lamaran)
- [Peran Pengguna (Role)](#peran-pengguna-role)
- [Keamanan](#keamanan)
- [Troubleshooting](#troubleshooting)

---

## Fitur Utama

| Fitur | Deskripsi |
|---|---|
| **Multi-role Auth** | Admin, Admin Perusahaan, Tim Perusahaan |
| **Dashboard Statistik** | Ringkasan data real-time per role |
| **Manajemen Lowongan** | CRUD lowongan kerja per perusahaan |
| **Seleksi Kandidat** | Review lamaran, download CV, ubah status |
| **Upload CV** | Validasi PDF, maks 5 MB, disimpan aman |
| **Halaman Publik** | Pelamar bisa apply tanpa login |
| **Sidebar Toggle** | Responsive — collapse/expand di semua ukuran layar |
| **Flash Message** | Notifikasi sukses/gagal otomatis hilang (4 detik) |
| **CSRF Protection** | Semua form POST dilindungi token CSRF |

---

## Struktur Proyek

```
workmatch/
├── config.php              # Konfigurasi DB, session, helper functions
├── index.php               # Halaman publik: daftar lowongan + form lamaran
├── login.php               # Halaman login
├── logout.php              # Handler logout (POST + CSRF)
├── dashboard.php           # Dashboard statistik (protected)
├── lowongan.php            # Manajemen lowongan (protected)
├── panduan.php             # Halaman Panduan
├── seleksi.php             # Manajemen seleksi/pelamar (protected)
├── perusahaan.php          # Manajemen perusahaan (admin only)
├── user.php                # Manajemen pengguna (admin only)
├── .htaccess               # Security: disable directory listing
├── assets/
│   ├── app.js              # JavaScript pendukung (interaksi UI)
│   └── loader.php          # Page loader overlay (spinner)
├── partials/
│   ├── layout.php          # Shared header + sidebar + nav
│   └── layout_end.php      # Shared footer + closing tags
└── uploads/
    └── cv/
        ├── .htaccess       # Blokir eksekusi PHP di folder upload
        └── *.pdf           # File CV pelamar
```

---

## Prasyarat

- PHP **8.1+** (wajib — menggunakan `match`, named args, `enum`-style)
- MySQL **5.7+** atau MariaDB **10.4+**
- Web server Apache (dengan `mod_rewrite`) atau Nginx
- Ekstensi PHP: `pdo`, `pdo_mysql`, `fileinfo`, `session`

---

## Instalasi

### 1. Clone / Upload File

```bash
# Taruh semua file di document root web server
cp -r workmatch/ /var/www/html/workmatch
```

Atau upload via FTP/cPanel ke folder publik hosting.

### 2. Buat Database

```sql
CREATE DATABASE workmatch CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'workmatch'@'localhost' IDENTIFIED BY 'password_kuat_anda';
GRANT ALL PRIVILEGES ON workmatch.* TO 'workmatch'@'localhost';
FLUSH PRIVILEGES;
```

### 3. Import Schema

Import file SQL (struktur tabel) ke database yang sudah dibuat:

```bash
mysql -u workmatch -p workmatch < schema.sql
```

### 4. Pastikan Permission Folder Upload

```bash
chmod 755 uploads/
chmod 755 uploads/cv/
# Web server (www-data/apache) harus bisa write ke folder ini
chown -R www-data:www-data uploads/
```

---

## Konfigurasi Database

Edit file `config.php` sesuai environment Anda:

```php
// config.php
define('DB_HOST', 'localhost');   // Host database
define('DB_PORT', '3306');        // Port MySQL
define('DB_NAME', 'workmatch');   // Nama database
define('DB_USER', 'workmatch');   // Username database
define('DB_PASS', 'isi_password_anda'); // Password database — GANTI INI
define('DB_CHARSET', 'utf8mb4');
```

> **Penting:** Jangan commit `config.php` dengan password asli ke repository publik. Pertimbangkan menggunakan environment variable atau file `.env` yang di-exclude dari Git.

Jika menggunakan HTTPS (production), aktifkan flag secure pada cookie session:

```php
// Di config.php, fungsi session_bootstrap()
'secure' => true,  // Ubah dari false ke true jika sudah pakai HTTPS
```

---

## Cara Penggunaan

### Login ke Sistem

1. Buka browser, akses `http://domain-anda/workmatch/login.php`
2. Masukkan **Email** dan **Password**
3. Klik tombol **Masuk**
4. Jika berhasil, Anda akan diarahkan ke **Dashboard**

Jika sudah login, mengakses `login.php` secara langsung akan redirect otomatis ke Dashboard.

---

### Navigasi Sidebar

Sidebar terletak di **sisi kiri** layar dan berisi semua menu navigasi utama.

Menu yang tampil **berbeda per role**:

| Menu | Admin | Admin Perusahaan | Tim Perusahaan |
|---|:---:|:---:|:---:|
| Dashboard | ✅ | ✅ | ✅ |
| Seleksi | ✅ | ✅ | ✅ |
| Lowongan | ✅ | ✅ | ❌ |
| Perusahaan | ✅ | ❌ | ❌ |
| Pengguna | ✅ | ❌ | ❌ |

Di bagian **bawah sidebar** terdapat:
- Nama pengguna yang sedang login
- Label role (Administrator / Admin Perusahaan / Tim Perusahaan)
- Tombol **Keluar** (logout)

---

### Toggle Sidebar (Mobile)

Sidebar memiliki perilaku **responsive** yang berbeda di desktop dan mobile:

#### Desktop (layar ≥ 1024px / `lg`)
- Sidebar **selalu tampil** di kiri, tidak bisa disembunyikan
- Konten utama otomatis memiliki padding kiri `pl-64` agar tidak tertimpa sidebar

#### Mobile / Tablet (layar < 1024px)
- Sidebar **tersembunyi** secara default (di-translate ke kiri layar)
- Muncul **header bar** di atas halaman yang berisi:
  - **☰ (hamburger button)** — di kiri — untuk membuka sidebar
  - Nama aplikasi di tengah

**Cara membuka sidebar di mobile:**
1. Tap ikon ☰ (tiga garis horizontal) di pojok kiri atas
2. Sidebar akan muncul dari kiri dengan animasi slide-in
3. Overlay gelap semi-transparan muncul di belakang sidebar

**Cara menutup sidebar di mobile:**
- Tap **di luar sidebar** (area overlay gelap), atau
- Pilih salah satu menu navigasi (sidebar otomatis tertutup)

> Fungsi toggle ini dikendalikan oleh JavaScript di `partials/layout.php` melalui fungsi `openSidebar()` dan `closeSidebar()`.

---

### Dashboard

Halaman pertama setelah login. Menampilkan ringkasan statistik sesuai role:

**Admin (lihat semua data):**
- Total Perusahaan
- Total Lowongan
- Total Pelamar
- Total Diterima & Menunggu
- Total Pengguna
- Tabel aktivitas lamaran terbaru (7 data)

**Admin Perusahaan / Tim Perusahaan (data perusahaan sendiri):**
- Total Lowongan milik perusahaan
- Total Pelamar untuk lowongan perusahaan
- Total Diterima & Menunggu
- Tabel aktivitas lamaran terbaru perusahaan

---

### Manajemen Lowongan

**Akses:** Menu **Lowongan** → tersedia untuk role `admin` dan `admin_perusahaan`

**Fitur yang tersedia:**

| Aksi | Keterangan |
|---|---|
| **Lihat Daftar** | Tampilkan semua lowongan (admin: semua perusahaan; admin_perusahaan: milik sendiri) |
| **Tambah Lowongan** | Form buat lowongan baru: judul, deskripsi, lokasi, kuota, deadline |
| **Edit Lowongan** | Ubah detail lowongan yang sudah ada |
| **Hapus Lowongan** | Hapus lowongan (konfirmasi diperlukan) |

**Cara menambah lowongan:**
1. Klik tombol **+ Tambah Lowongan**
2. Isi form: Judul Posisi, Deskripsi, Lokasi, Kuota, Deadline
3. Klik **Simpan**

---

### Proses Seleksi

**Akses:** Menu **Seleksi** → tersedia untuk semua role yang sudah login

**Fitur yang tersedia:**

| Aksi | Keterangan |
|---|---|
| **Lihat Pelamar** | Daftar semua lamaran masuk |
| **Filter Status** | Filter: Semua / Menunggu / Diterima / Ditolak |
| **Download CV** | Unduh file CV pelamar dalam format PDF |
| **Ubah Status** | Set status lamaran: Diterima / Ditolak / Menunggu |
| **Lihat Detail** | Buka detail lengkap pelamar |

**Alur proses seleksi:**
1. Buka menu **Seleksi**
2. Gunakan filter untuk melihat pelamar dengan status **Menunggu**
3. Klik nama pelamar untuk melihat detail
4. Download CV jika perlu review lebih lanjut
5. Ubah status menjadi **Diterima** atau **Ditolak**
6. Status tersimpan dan pelamar akan masuk kategori yang sesuai

**Badge status:**
- 🟡 **Menunggu** — belum diproses
- 🟢 **Diterima** — kandidat lolos seleksi
- 🔴 **Ditolak** — kandidat tidak lolos

---

### Manajemen Perusahaan

**Akses:** Menu **Perusahaan** → hanya `admin`

**Fitur yang tersedia:**
- Lihat daftar semua perusahaan terdaftar
- Tambah perusahaan baru (nama, alamat, info kontak)
- Edit data perusahaan
- Hapus perusahaan

---

### Manajemen Pengguna

**Akses:** Menu **Pengguna** → hanya `admin`

**Fitur yang tersedia:**
- Lihat semua user sistem
- Tambah user baru (nama, email, password, role, perusahaan)
- Edit user
- Hapus user

**Saat membuat user baru:**
- Pilih **Role** yang sesuai
- Untuk role `admin_perusahaan` atau `tim_perusahaan`, wajib pilih **Perusahaan** yang ditangani
- Password akan di-hash otomatis menggunakan `password_hash()` (bcrypt)

---

### Halaman Publik (Lamaran)

**URL:** `http://domain-anda/workmatch/` atau `index.php`

Halaman ini **tidak memerlukan login** — dapat diakses siapa saja.

**Fitur:**
- Melihat daftar lowongan yang tersedia
- Mencari lowongan berdasarkan judul, lokasi, atau nama perusahaan
- Filter lowongan per perusahaan
- Mengisi form lamaran dan upload CV (PDF, maks 5 MB)

**Cara melamar:**
1. Buka halaman utama
2. Cari lowongan yang diminati (gunakan kolom pencarian atau filter perusahaan)
3. Klik tombol **Lamar** pada lowongan yang dipilih
4. Isi form: Nama lengkap, Email, Nomor telepon, Pesan/Cover letter
5. Upload file CV (format PDF, maksimal 5 MB)
6. Klik **Kirim Lamaran**
7. Lamaran tersimpan dan masuk ke sistem seleksi dengan status **Menunggu**

---

## Peran Pengguna (Role)

| Role | Label | Akses |
|---|---|---|
| `admin` | Administrator | Akses penuh ke seluruh sistem |
| `admin_perusahaan` | Admin Perusahaan | Kelola lowongan & seleksi perusahaan sendiri |
| `tim_perusahaan` | Tim Perusahaan | Hanya melihat seleksi (read-focused) |

---

## Keamanan

Sistem ini menerapkan beberapa lapisan keamanan:

- **SQL Injection** → semua query menggunakan PDO Prepared Statement
- **XSS** → semua output di-escape dengan fungsi `e()` (`htmlspecialchars`)
- **CSRF** → semua form POST dilindungi token CSRF (`csrf_token()` / `csrf_verify()`)
- **Session Hijacking** → `session_regenerate_id(true)` dipanggil saat login
- **Upload Keamanan** → validasi MIME type + ekstensi + ukuran; folder upload diblokir eksekusi PHP via `.htaccess`
- **Cookie HttpOnly** → session cookie tidak bisa diakses JavaScript
- **Directory Listing** → dinonaktifkan via `.htaccess`

---

## Troubleshooting

**Tidak bisa login:**
- Pastikan database aktif dan kredensial di `config.php` benar
- Cek tabel `user` sudah terisi (import schema + data awal)

**Upload CV gagal:**
- Pastikan folder `uploads/cv/` ada dan web server punya izin write
- Cek ukuran file < 5 MB dan format PDF

**Sidebar tidak muncul di mobile:**
- Pastikan JavaScript aktif di browser
- Buka browser console (F12) untuk cek error JS

**Error 500:**
- Aktifkan error reporting sementara untuk debug:
  ```php
  // Tambahkan di atas config.php (HANYA saat development, hapus di production)
  ini_set('display_errors', 1);
  error_reporting(E_ALL);
  ```

**Session cepat expire:**
- Cek konfigurasi `session.gc_maxlifetime` di `php.ini`
- Atau set eksplisit di `config.php` sebelum `session_start()`

