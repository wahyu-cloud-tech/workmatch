<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once 'config.php';
require_once 'assets/loader.php';
session_bootstrap();

$pdo    = get_db();
$errors = [];
$success = false;

// ── KONSTANTA UPLOAD ────────────────────────────────────────────────────────────
define('CV_UPLOAD_DIR', __DIR__ . '/uploads/cv/');
define('CV_MAX_SIZE',   5 * 1024 * 1024); // 5 MB
define('CV_ALLOWED_MIME', ['application/pdf']);
define('CV_ALLOWED_EXT',  ['pdf']);

// Pastikan folder ada
if (!is_dir(CV_UPLOAD_DIR)) {
    @mkdir(CV_UPLOAD_DIR, 0755, true);
    @file_put_contents(
        CV_UPLOAD_DIR . '.htaccess',
        "Options -ExecCGI\nAddHandler cgi-script .php .pl .py .rb\n<Files *>\n  SetHandler none\n</Files>\n"
    );
}

// ── LOAD DATA PUBLIK ────────────────────────────────────────────────────────────
$perusahaan_list = $pdo->query(
    'SELECT p.id, p.nama, p.alamat,
            COUNT(l.id) AS jumlah_lowongan
     FROM perusahaan p
     LEFT JOIN lowongan l ON l.perusahaan_id = p.id
     GROUP BY p.id
     ORDER BY p.nama'
)->fetchAll();

// FIX A: Search menggunakan p.nama (relasi) bukan l.perusahaan (kolom lama)
$filter_pid  = isset($_GET['perusahaan_id']) ? (int)$_GET['perusahaan_id'] : 0;
$search_q    = trim($_GET['q'] ?? '');
$params_low  = [];
$where_low   = ['1=1'];

if ($filter_pid > 0) {
    $where_low[] = 'l.perusahaan_id = ?';
    $params_low[] = $filter_pid;
}
if ($search_q !== '') {
    // FIX A: gunakan p.nama bukan l.perusahaan agar konsisten dengan data relasi
    $where_low[] = '(l.judul LIKE ? OR l.lokasi LIKE ? OR p.nama LIKE ?)';
    $params_low[] = "%$search_q%";
    $params_low[] = "%$search_q%";
    $params_low[] = "%$search_q%";
}

$stmt_low = $pdo->prepare(
    'SELECT l.*, p.nama AS nama_perusahaan, p.alamat AS kota_perusahaan,
            (SELECT COUNT(*) FROM seleksi s WHERE s.lowongan_id = l.id AND s.status = "diterima") AS sudah_diterima
     FROM lowongan l
     LEFT JOIN perusahaan p ON p.id = l.perusahaan_id
     WHERE ' . implode(' AND ', $where_low) . '
     ORDER BY l.created_at DESC'
);
$stmt_low->execute($params_low);
$lowongan_list = $stmt_low->fetchAll();

// Lowongan terpilih untuk form (jika ?apply=id)
$apply_id   = isset($_GET['apply']) ? (int)$_GET['apply'] : 0;
$apply_data = null;
if ($apply_id > 0) {
    $stmt = $pdo->prepare(
        'SELECT l.*, p.nama AS nama_perusahaan
         FROM lowongan l
         LEFT JOIN perusahaan p ON p.id = l.perusahaan_id
         WHERE l.id = ?'
    );
    $stmt->execute([$apply_id]);
    $apply_data = $stmt->fetch();
}

// ── POST: SUBMIT LAMARAN ────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $errors[] = 'Token keamanan tidak valid. Muat ulang halaman dan coba lagi.';
    } else {
        $lowongan_id     = (int)($_POST['lowongan_id'] ?? 0);
        $nama_pelamar    = trim($_POST['nama_pelamar'] ?? '');
        $email_pelamar   = trim($_POST['email_pelamar'] ?? '');
        $no_hp           = trim($_POST['no_hp'] ?? '');
        $pendidikan      = trim($_POST['pendidikan'] ?? '');
        $pesan_pengantar = trim($_POST['pesan_pengantar'] ?? '');

        // Validasi field teks
        if ($lowongan_id <= 0)     $errors[] = 'Pilih lowongan terlebih dahulu.';
        if ($nama_pelamar === '')   $errors[] = 'Nama lengkap wajib diisi.';
        if ($email_pelamar === '')  $errors[] = 'Email wajib diisi.';
        elseif (!filter_var($email_pelamar, FILTER_VALIDATE_EMAIL)) $errors[] = 'Format email tidak valid.';
        if ($no_hp === '')          $errors[] = 'Nomor HP wajib diisi.';
        if ($pendidikan === '')     $errors[] = 'Pendidikan terakhir wajib dipilih.';
        if ($pesan_pengantar === '') $errors[] = 'Surat pengantar wajib diisi.';

        // FIX B: Inisialisasi $ext di scope atas agar tidak undefined
        $cv_path = null;
        $ext     = '';
        $file    = $_FILES['cv_file'] ?? null;

        if (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) {
            $errors[] = 'File CV (PDF) wajib diunggah.';
        } elseif ($file['error'] !== UPLOAD_ERR_OK) {
            $upload_errors = [
                UPLOAD_ERR_INI_SIZE   => 'File terlalu besar (melebihi batas server).',
                UPLOAD_ERR_FORM_SIZE  => 'File terlalu besar.',
                UPLOAD_ERR_PARTIAL    => 'Upload tidak lengkap. Coba lagi.',
                UPLOAD_ERR_NO_TMP_DIR => 'Folder sementara tidak tersedia.',
                UPLOAD_ERR_CANT_WRITE => 'Gagal menyimpan file.',
                UPLOAD_ERR_EXTENSION  => 'Upload dibatalkan oleh ekstensi server.',
            ];
            $errors[] = $upload_errors[$file['error']] ?? 'Terjadi kesalahan upload.';
        } else {
            if ($file['size'] > CV_MAX_SIZE) {
                $errors[] = 'Ukuran file CV maksimal 5 MB.';
            }
            // FIX B: $ext di-set di sini, tapi sudah diinisialisasi di atas
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, CV_ALLOWED_EXT, true)) {
                $errors[] = 'File harus berformat PDF.';
            }
            if (function_exists('finfo_open')) {
                $finfo     = finfo_open(FILEINFO_MIME_TYPE);
                $real_mime = finfo_file($finfo, $file['tmp_name']);
                finfo_close($finfo);
                if (!in_array($real_mime, CV_ALLOWED_MIME, true)) {
                    $errors[] = 'File harus berformat PDF yang valid.';
                }
            }
        }

        // Cek lowongan masih ada + kuota
        if (empty($errors)) {
            $stmt = $pdo->prepare(
                'SELECT l.*, (SELECT COUNT(*) FROM seleksi s WHERE s.lowongan_id = l.id AND s.status = "diterima") AS sudah_diterima
                 FROM lowongan l WHERE l.id = ?'
            );
            $stmt->execute([$lowongan_id]);
            $lowongan_check = $stmt->fetch();

            if (!$lowongan_check) {
                $errors[] = 'Lowongan tidak ditemukan.';
            } elseif ((int)$lowongan_check['sudah_diterima'] >= (int)$lowongan_check['kuota']) {
                $errors[] = 'Mohon maaf, kuota untuk posisi ini sudah penuh.';
            }
        }

        // Cek duplikasi email per lowongan
        if (empty($errors)) {
            $stmt = $pdo->prepare('SELECT id FROM seleksi WHERE lowongan_id = ? AND email_pelamar = ? LIMIT 1');
            $stmt->execute([$lowongan_id, $email_pelamar]);
            if ($stmt->fetch()) {
                $errors[] = 'Email Anda sudah terdaftar untuk lowongan ini.';
            }
        }

        // Simpan file & data ke DB
        if (empty($errors)) {
            // FIX B: $ext pasti sudah valid di sini karena lolos validasi atas
            $safe_name = sprintf(
                '%s_%s_%d.%s',
                date('Ymd_His'),
                bin2hex(random_bytes(6)),
                $lowongan_id,
                $ext
            );
            $dest = CV_UPLOAD_DIR . $safe_name;

            if (!move_uploaded_file($file['tmp_name'], $dest)) {
                $errors[] = 'Gagal menyimpan file CV. Silakan coba lagi.';
            } else {
                try {
                    $stmt = $pdo->prepare(
                        'INSERT INTO seleksi
                         (lowongan_id, nama_pelamar, email_pelamar, no_hp, pendidikan, pesan_pengantar, cv_file, status)
                         VALUES (?, ?, ?, ?, ?, ?, ?, "menunggu")'
                    );
                    $stmt->execute([
                        $lowongan_id, $nama_pelamar, $email_pelamar,
                        $no_hp, $pendidikan, $pesan_pengantar,
                        'uploads/cv/' . $safe_name,
                    ]);
                    $success  = true;
                    $apply_id = 0;
                    $apply_data = null;

                    // FIX C: Re-execute dengan prepared statement yang sama, bukan query baru
                    $stmt_low->execute($params_low);
                    $lowongan_list = $stmt_low->fetchAll();

                } catch (PDOException $e) {
                    @unlink($dest); // rollback file jika DB gagal
                    $errors[] = 'Terjadi kesalahan sistem. Silakan coba lagi.';
                }
            }
        }
    }

    // Jika error, kembalikan ke form dengan data lowongan terpilih
    if (!empty($errors) && !$success) {
        $apply_id = (int)($_POST['lowongan_id'] ?? 0);
        if ($apply_id > 0) {
            $stmt = $pdo->prepare(
                'SELECT l.*, p.nama AS nama_perusahaan
                 FROM lowongan l
                 LEFT JOIN perusahaan p ON p.id = l.perusahaan_id
                 WHERE l.id = ?'
            );
            $stmt->execute([$apply_id]);
            $apply_data = $stmt->fetch();
        }
    }
}

// Helper: sisa kuota
function sisa_kuota(array $row): int {
    return max(0, (int)$row['kuota'] - (int)$row['sudah_diterima']);
}
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Cari Pekerjaan — <?= e(APP_NAME) ?></title>
  <meta name="description" content="Temukan lowongan kerja terbaik dan lamar langsung di <?= e(APP_NAME) ?>">
  <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Syne:wght@400;600;700;800&family=DM+Sans:ital,opsz,wght@0,9..40,300;0,9..40,400;0,9..40,500;1,9..40,300&display=swap" rel="stylesheet">
  <style>
    :root {
      --gold: #f59e0b;
      --gold-light: #fcd34d;
      --ink: #0a0a0f;
      --ink-2: #111118;
      --surface: #16161f;
      --surface-2: #1e1e2a;
      --border: rgba(255,255,255,.07);
      --border-hover: rgba(245,158,11,.3);
      --text-muted: #6b6b80;
      --text-dim: #9898b0;
    }
    * { box-sizing: border-box; }
    html { scroll-behavior: smooth; }
    body {
      font-family: 'DM Sans', sans-serif;
      background: var(--ink);
      color: #e8e8f0;
      min-height: 100vh;
    }
    .font-display { font-family: 'Syne', sans-serif; }

    body::before {
      content: '';
      position: fixed; inset: 0; pointer-events: none; z-index: 100;
      opacity: .03;
      background-image: url("data:image/svg+xml,%3Csvg viewBox='0 0 256 256' xmlns='http://www.w3.org/2000/svg'%3E%3Cfilter id='n'%3E%3CfeTurbulence type='fractalNoise' baseFrequency='0.85' numOctaves='4' stitchTiles='stitch'/%3E%3C/filter%3E%3Crect width='100%25' height='100%25' filter='url(%23n)'/%3E%3C/svg%3E");
      background-size: 180px;
    }

    .hero-bg { position: absolute; inset: 0; overflow: hidden; z-index: 0; }
    .orb {
      position: absolute; border-radius: 50%; filter: blur(80px);
      animation: drift 12s ease-in-out infinite alternate;
    }
    .orb-1 { width: 600px; height: 600px; background: rgba(245,158,11,.07); top: -200px; right: -100px; }
    .orb-2 { width: 400px; height: 400px; background: rgba(245,158,11,.04); bottom: -100px; left: -50px; animation-delay: -6s; }
    @keyframes drift {
      from { transform: translate(0,0) scale(1); }
      to   { transform: translate(40px,30px) scale(1.08); }
    }

    .job-card {
      background: var(--surface);
      border: 1px solid var(--border);
      border-radius: 16px;
      transition: border-color .2s ease, transform .2s ease, box-shadow .2s ease;
      cursor: pointer;
    }
    .job-card:hover {
      border-color: var(--border-hover);
      transform: translateY(-2px);
      box-shadow: 0 20px 60px -12px rgba(0,0,0,.6), 0 0 0 1px rgba(245,158,11,.1);
    }
    .job-card.selected {
      border-color: var(--gold);
      box-shadow: 0 0 0 1px var(--gold), 0 20px 60px -12px rgba(245,158,11,.15);
    }

    .input-field {
      width: 100%;
      background: var(--surface-2);
      border: 1px solid var(--border);
      color: #e8e8f0;
      border-radius: 12px;
      padding: 14px 16px;
      font-size: 14px;
      font-family: 'DM Sans', sans-serif;
      transition: border-color .15s ease, box-shadow .15s ease;
      outline: none;
    }
    .input-field::placeholder { color: var(--text-muted); }
    .input-field:focus {
      border-color: rgba(245,158,11,.5);
      box-shadow: 0 0 0 3px rgba(245,158,11,.08);
    }
    textarea.input-field { resize: vertical; min-height: 120px; }

    .drop-zone {
      border: 2px dashed var(--border);
      border-radius: 14px;
      padding: 32px 24px;
      text-align: center;
      transition: all .2s ease;
      cursor: pointer;
      background: var(--surface-2);
    }
    .drop-zone.drag-over,
    .drop-zone:hover { border-color: rgba(245,158,11,.5); background: rgba(245,158,11,.04); }
    .drop-zone.has-file { border-color: rgba(245,158,11,.6); background: rgba(245,158,11,.06); }

    @keyframes slideUp {
      from { opacity: 0; transform: translateY(24px); }
      to   { opacity: 1; transform: translateY(0); }
    }
    .animate-up { animation: slideUp .5s ease both; }
    .delay-1 { animation-delay: .08s; }
    .delay-2 { animation-delay: .16s; }
    .delay-3 { animation-delay: .24s; }
    .delay-4 { animation-delay: .32s; }

    ::-webkit-scrollbar { width: 4px; }
    ::-webkit-scrollbar-track { background: var(--ink); }
    ::-webkit-scrollbar-thumb { background: #2e2e3a; border-radius: 99px; }

    .modal-backdrop {
      position: fixed; inset: 0; z-index: 50;
      background: rgba(0,0,0,.7);
      backdrop-filter: blur(6px);
      display: flex; align-items: center; justify-content: center;
      padding: 16px;
      opacity: 0;
      pointer-events: none;
      transition: opacity .25s ease;
    }
    .modal-backdrop.open { opacity: 1; pointer-events: all; }
    .modal-box {
      background: var(--surface);
      border: 1px solid var(--border);
      border-radius: 20px;
      width: 100%; max-width: 600px;
      max-height: 90vh;
      overflow-y: auto;
      transform: scale(.96) translateY(12px);
      transition: transform .25s ease;
    }
    .modal-backdrop.open .modal-box { transform: scale(1) translateY(0); }

    .step-dot {
      width: 8px; height: 8px; border-radius: 50%;
      background: var(--border);
      transition: all .3s ease;
    }
    .step-dot.active { background: var(--gold); box-shadow: 0 0 8px rgba(245,158,11,.4); }
    .step-dot.done   { background: var(--gold); }

    .chip {
      display: inline-flex; align-items: center; gap: 4px;
      padding: 3px 10px; border-radius: 99px;
      font-size: 11px; font-weight: 500; letter-spacing: .02em;
    }
    .chip-gold  { background: rgba(245,158,11,.1);  color: var(--gold); border: 1px solid rgba(245,158,11,.2); }
    .chip-blue  { background: rgba(96,165,250,.1);  color: #60a5fa;     border: 1px solid rgba(96,165,250,.15); }
    .chip-green { background: rgba(52,211,153,.1);  color: #34d399;     border: 1px solid rgba(52,211,153,.15); }

    /* Prevent body scroll when modal open */
    body.modal-open { overflow: hidden; }
  </style>
</head>
<body>

<!-- ══ NAVBAR ═══════════════════════════════════════════════════════════════════ -->
<nav class="sticky top-0 z-40 border-b" style="background:rgba(10,10,15,.85); backdrop-filter:blur(16px); border-color:var(--border)">
  <div class="max-w-7xl mx-auto px-5 sm:px-8 flex items-center justify-between h-16">
    <a href="index.php" class="flex items-center gap-0">
      <!-- style="background:var(--gold)" -->
      <div class="w-8 h-8 rounded-lg flex items-center justify-center" > 
        <svg 
          class="svg-icon w-7 h-7" 
          style="vertical-align: middle; fill: var(--ink); overflow: hidden;" 
          viewBox="0 0 1024 1024" 
          xmlns="http://www.w3.org/2000/svg"
        >
          <path fill="#ffffff"  d="M596.992 613.888c0-2.048 0-4.096-0.512-6.144 0.512-20.48-12.8-39.424-32.768-45.056-7.168-3.072-15.36-5.12-23.552-5.12h-112.64l8.704-155.136h161.792c20.48 0 37.376-16.384 37.376-37.376 0-20.48-16.896-37.376-37.376-37.376H440.32l1.024-18.432c2.56-41.984-29.696-77.824-71.68-80.384s-77.824 29.696-80.384 71.68l-15.872 284.672c-1.024 22.528 7.68 43.008 22.016 57.856 10.24 15.872 27.648 26.624 48.128 26.624h145.92L445.44 880.128c-5.12 25.088 10.752 49.152 35.328 54.784s49.152-10.752 54.784-35.328L590.848 640c4.096-7.68 6.144-16.896 6.144-26.112z" />
          <path fill="#ffffff"  d="M409.6 683.008h-171.52l-10.24-74.752c13.824-6.656 22.016-21.504 19.968-37.376l-28.672-209.92c-2.56-19.968-20.992-33.792-40.96-31.232-19.968 2.56-33.792 20.992-31.232 40.96l28.672 209.92c1.536 13.312 10.24 23.552 21.504 28.16l10.24 74.24c-11.776 2.048-20.48 11.776-20.48 24.064 0 13.312 10.752 24.064 24.064 24.064h54.272v83.456h83.968V731.648H409.6c13.312 0 24.576-10.752 24.576-24.064s-11.264-24.576-24.576-24.576zM349.696 899.072h-18.432V818.176h-43.008v81.408h-20.992c-37.888 0-68.608 22.016-68.608 49.152h219.136c0.512-27.648-30.208-49.664-68.096-49.664zM482.816 470.528h152.576v428.032h-38.4v44.544h138.752v-44.544h-40.96V470.528h132.096v-52.224h-344.064zM911.36 170.496c-7.168-2.56-15.872 3.072-19.456 13.312l-73.728 196.608h-170.496c-7.68 0-14.336 6.144-14.336 14.336 0 7.68 6.144 14.336 14.336 14.336h175.616c7.168 2.048 15.36-3.584 18.944-13.312l75.776-201.728c3.072-10.24 0.512-20.48-6.656-23.552zM396.288 210.944c47.616 0 86.016-36.352 86.016-81.408s-38.4-81.408-86.016-81.408-86.016 36.352-86.016 81.408 38.4 81.408 86.016 81.408z" />
        </svg>
      </div>
      <span class="font-display font-bold text-lg text-white"><?= e(APP_NAME) ?></span>
    </a>
    <div class="flex items-center gap-3">
      <a href="#lowongan"    class="hidden sm:block text-sm" style="color:var(--text-dim)">Lowongan</a>
      <a href="#cara-daftar" class="hidden sm:block text-sm" style="color:var(--text-dim)">Cara Daftar</a>
      <a href="login.php"
         class="text-sm font-medium px-4 py-2 rounded-xl transition-all"
         style="background:rgba(245,158,11,.1); color:var(--gold); border:1px solid rgba(245,158,11,.2)">
        Login Admin
      </a>
    </div>
  </div>
</nav>
<!-- ══ HERO ══════════════════════════════════════════════════════════════════════ -->
<section class="relative overflow-hidden pt-20 pb-24 px-5 sm:px-8">
  <div class="hero-bg">
    <div class="orb orb-1"></div>
    <div class="orb orb-2"></div>
  </div>
  <div class="relative z-10 max-w-4xl mx-auto text-center">
    <div class="inline-flex items-center gap-2 px-4 py-2 rounded-full mb-8 animate-up chip chip-gold">
      <span class="w-1.5 h-1.5 rounded-full bg-amber-400 animate-pulse"></span>
      <?= count($lowongan_list) ?> lowongan tersedia sekarang
    </div>
    <h1 class="font-display font-bold text-white mb-6 animate-up delay-1 leading-[1.1]"
        style="font-size: clamp(2.2rem, 6vw, 4rem)">
      Temukan Karir<br>
      <span style="color:var(--gold)">Impian Anda</span>
    </h1>
    <p class="text-lg mb-10 animate-up delay-2 max-w-xl mx-auto leading-relaxed" style="color:var(--text-dim)">
      Bergabung dengan perusahaan-perusahaan terbaik. Lamar langsung tanpa perlu membuat akun.
    </p>

    <!-- Search bar -->
    <form method="GET" action="#lowongan" class="animate-up delay-3 flex flex-col sm:flex-row gap-3 max-w-2xl mx-auto">
      <!-- <div class="relative flex-1">
        <svg class="absolute left-4 top-1/2 -translate-y-1/2 w-4 h-4" style="color:var(--text-muted)" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
        </svg>
        <input type="text" name="q" value="<?= e($search_q) ?>" placeholder="Cari posisi atau perusahaan…" class="input-field pl-11">
      </div> -->
      <select name="perusahaan_id" class="input-field sm:w-52">
        <option value="">Semua Perusahaan</option>
        <?php foreach ($perusahaan_list as $p): ?>
        <option value="<?= $p['id'] ?>" <?= $filter_pid === (int)$p['id'] ? 'selected' : '' ?>>
          <?= e($p['nama']) ?>
        </option>
        <?php endforeach; ?>
      </select>
      <button type="submit"
        class="font-display font-bold px-6 py-3.5 rounded-xl text-sm transition-all active:scale-[.97] shrink-0"
        style="background:var(--gold); color:var(--ink)">
        Cari
      </button>
    </form>
  </div>
</section>

<!-- ══ CARA DAFTAR ════════════════════════════════════════════════════════════ -->
<section id="cara-daftar" class="py-16 px-5 sm:px-8 border-t" style="border-color:var(--border)">
  <div class="max-w-5xl mx-auto">
    <p class="font-display font-bold text-white text-center mb-10 text-2xl">Cara Melamar</p>
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-6">
      <?php
      $steps = [
        ['no'=>'01','title'=>'Pilih Lowongan','desc'=>'Telusuri daftar lowongan dan klik posisi yang sesuai dengan keahlian Anda.','icon'=>'M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z'],
        ['no'=>'02','title'=>'Isi Formulir','desc'=>'Lengkapi data diri, nomor kontak, pendidikan, dan tulis surat pengantar Anda.','icon'=>'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2'],
        ['no'=>'03','title'=>'Unggah CV','desc'=>'Upload file CV Anda dalam format PDF (maks. 5 MB) lalu kirim lamaran.','icon'=>'M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12'],
      ];
      foreach ($steps as $step):
      ?>
      <div class="flex flex-col items-center text-center p-6 rounded-2xl" style="background:var(--surface); border:1px solid var(--border)">
        <div class="w-14 h-14 rounded-2xl flex items-center justify-center mb-4" style="background:rgba(245,158,11,.1)">
          <svg class="w-6 h-6" style="color:var(--gold)" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="<?= $step['icon'] ?>"/>
          </svg>
        </div>
        <span class="font-display font-bold text-4xl mb-2" style="color:rgba(245,158,11,.15)"><?= $step['no'] ?></span>
        <h3 class="font-display font-bold text-white text-lg mb-2"><?= $step['title'] ?></h3>
        <p class="text-sm leading-relaxed" style="color:var(--text-dim)"><?= $step['desc'] ?></p>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- ══ SUCCESS MESSAGE ════════════════════════════════════════════════════════ -->
<?php if ($success): ?>
<div id="success-banner" class="max-w-3xl mx-auto px-5 sm:px-8 mb-4">
  <div class="flex items-start gap-4 p-5 rounded-2xl" style="background:rgba(52,211,153,.08); border:1px solid rgba(52,211,153,.25)">
    <div class="w-10 h-10 rounded-xl flex items-center justify-center shrink-0" style="background:rgba(52,211,153,.15)">
      <svg class="w-5 h-5 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
      </svg>
    </div>
    <div class="flex-1">
      <p class="font-display font-bold text-emerald-300 text-lg mb-1">Lamaran Berhasil Dikirim! 🎉</p>
      <p class="text-sm text-emerald-400/80">Tim rekrutmen akan meninjau lamaran Anda dan menghubungi melalui email atau nomor HP yang Anda cantumkan. Harap bersabar, proses seleksi membutuhkan waktu.</p>
    </div>
    <button onclick="document.getElementById('success-banner').remove()" class="text-emerald-500 hover:text-emerald-300 transition-colors shrink-0">✕</button>
  </div>
</div>
<?php endif; ?>

<!-- ══ DAFTAR LOWONGAN ════════════════════════════════════════════════════════ -->
<section id="lowongan" class="py-12 px-5 sm:px-8">
  <div class="max-w-7xl mx-auto">
    <div class="flex items-center justify-between mb-8">
      <div>
        <h2 class="font-display font-bold text-white text-2xl mb-1">
          <?= ($search_q || $filter_pid) ? 'Hasil Pencarian' : 'Semua Lowongan' ?>
        </h2>
        <p class="text-sm" style="color:var(--text-muted)">
          <?= count($lowongan_list) ?> posisi tersedia
          <?php if ($search_q): ?> untuk "<strong class="text-white"><?= e($search_q) ?></strong>"<?php endif; ?>
          <?php
            if ($filter_pid) {
              $fp = array_filter($perusahaan_list, fn($p) => (int)$p['id'] === $filter_pid);
              if ($fp) echo ' di <strong class="text-white">' . e(reset($fp)['nama']) . '</strong>';
            }
          ?>
        </p>
      </div>
      <?php if ($search_q || $filter_pid): ?>
      <a href="index.php#lowongan" class="text-sm transition-colors hover:text-white" style="color:var(--text-muted)">← Reset filter</a>
      <?php endif; ?>
    </div>

    <?php if (empty($lowongan_list)): ?>
    <div class="py-20 text-center rounded-2xl" style="background:var(--surface); border:1px solid var(--border)">
      <div class="text-5xl mb-4">🔍</div>
      <p class="font-display font-bold text-white text-xl mb-2">Tidak ada lowongan ditemukan</p>
      <p class="text-sm" style="color:var(--text-muted)">Coba ubah kata kunci atau filter pencarian Anda</p>
    </div>
    <?php else: ?>
    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-5">
      <?php foreach ($lowongan_list as $low):
        $sisa   = sisa_kuota($low);
        $penuh  = $sisa <= 0;
        $persen = $low['kuota'] > 0 ? min(100, round(($low['sudah_diterima'] / $low['kuota']) * 100)) : 0;
        // FIX D: Encode data dengan json_encode + htmlspecialchars untuk onclick attr
        $modal_data_attr = htmlspecialchars(json_encode([
          'judul'      => $low['judul'],
          'perusahaan' => $low['nama_perusahaan'] ?? $low['perusahaan'],
          'lokasi'     => $low['lokasi'],
          'deskripsi'  => mb_substr(strip_tags($low['deskripsi']), 0, 300),
          'kuota'      => $low['kuota'],
          'sisa'       => $sisa,
        ]), ENT_QUOTES);
      ?>
      <div class="job-card p-6 <?= (int)$apply_id === (int)$low['id'] ? 'selected' : '' ?> <?= $penuh ? 'opacity-60' : '' ?>"
           <?= !$penuh ? 'onclick="openApplyModal(' . (int)$low['id'] . ', ' . $modal_data_attr . ')"' : '' ?>>

        <div class="flex items-start justify-between mb-4">
          <div class="w-11 h-11 rounded-xl flex items-center justify-center font-display font-bold text-lg shrink-0"
               style="background:rgba(245,158,11,.1); color:var(--gold)">
            <?= e(strtoupper(mb_substr($low['nama_perusahaan'] ?? $low['perusahaan'], 0, 1))) ?>
          </div>
          <?php if ($penuh): ?>
          <span class="chip" style="background:rgba(239,68,68,.1); color:#f87171; border:1px solid rgba(239,68,68,.15)">Kuota Penuh</span>
          <?php else: ?>
          <span class="chip chip-green"><?= (int)$sisa ?> sisa kuota</span>
          <?php endif; ?>
        </div>

        <h3 class="font-display font-bold text-white text-lg mb-1 leading-tight"><?= e($low['judul']) ?></h3>
        <p class="text-sm mb-3" style="color:var(--text-dim)"><?= e($low['nama_perusahaan'] ?? $low['perusahaan']) ?></p>

        <div class="flex flex-wrap gap-2 mb-4">
          <span class="chip chip-blue">
            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/>
            </svg>
            <?= e($low['lokasi']) ?>
          </span>
          <span class="chip chip-gold">
            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
            </svg>
            <?= (int)$low['kuota'] ?> posisi
          </span>
        </div>

        <p class="text-sm leading-relaxed mb-5 line-clamp-3" style="color:var(--text-muted)">
          <?= e(mb_substr(strip_tags($low['deskripsi']), 0, 140)) ?>…
        </p>

        <div class="mb-4">
          <div class="flex justify-between text-xs mb-1.5" style="color:var(--text-muted)">
            <span><?= (int)$low['sudah_diterima'] ?> diterima</span>
            <span><?= (int)$persen ?>%</span>
          </div>
          <div class="h-1.5 rounded-full overflow-hidden" style="background:rgba(255,255,255,.06)">
            <div class="h-full rounded-full transition-all" style="width:<?= (int)$persen ?>%; background:<?= $persen >= 80 ? '#f87171' : 'var(--gold)' ?>"></div>
          </div>
        </div>

        <?php if (!$penuh): ?>
        <button class="w-full py-2.5 rounded-xl font-display font-bold text-sm transition-all active:scale-[.98]"
                style="background:rgba(245,158,11,.1); color:var(--gold); border:1px solid rgba(245,158,11,.2)">
          Lamar Sekarang →
        </button>
        <?php else: ?>
        <div class="w-full py-2.5 rounded-xl text-sm text-center" style="background:rgba(255,255,255,.03); color:var(--text-muted)">
          Kuota sudah penuh
        </div>
        <?php endif; ?>

        <p class="text-xs mt-3 text-center" style="color:var(--text-muted)">
          Diposting <?= e(date('d M Y', strtotime($low['created_at']))) ?>
        </p>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>
</section>

<!-- ══ MODAL LAMARAN ══════════════════════════════════════════════════════════ -->
<div id="apply-modal" class="modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="modal-title-text">
  <div class="modal-box" id="modal-box">
    <!-- Modal Header -->
    <div class="flex items-start justify-between p-6 border-b" style="border-color:var(--border)">
      <div>
        <p class="text-xs font-medium uppercase tracking-widest mb-1" style="color:var(--gold)">Formulir Lamaran</p>
        <h2 id="modal-title-text" class="font-display font-bold text-white text-xl">—</h2>
        <p class="text-sm mt-0.5" id="modal-subtitle" style="color:var(--text-dim)">—</p>
      </div>
      <button onclick="closeApplyModal()" aria-label="Tutup modal"
              class="p-2 rounded-lg transition-colors hover:bg-white/5 ml-4 shrink-0" style="color:var(--text-muted)">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
        </svg>
      </button>
    </div>

    <!-- Info row -->
    <div id="modal-meta" class="flex flex-wrap gap-3 px-6 py-4 border-b" style="border-color:var(--border); background:rgba(245,158,11,.03)"></div>

    <!-- Errors (server-side) -->
    <?php if (!empty($errors)): ?>
    <div id="server-errors" class="mx-6 mt-5 p-4 rounded-xl text-sm space-y-1"
         style="background:rgba(239,68,68,.08); border:1px solid rgba(239,68,68,.2); color:#fca5a5">
      <?php foreach ($errors as $err): ?><p>• <?= e($err) ?></p><?php endforeach; ?>
    </div>
    <?php endif; ?>

    <!-- Form -->
    <form method="POST" enctype="multipart/form-data" id="apply-form" novalidate class="p-6 space-y-5">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="lowongan_id" id="form-lowongan-id" value="<?= (int)$apply_id ?>">

      <!-- Step indicators -->
      <div class="flex items-center gap-2 justify-center mb-2">
        <div class="step-dot active" id="dot-1"></div>
        <div class="h-px w-8" style="background:var(--border)"></div>
        <div class="step-dot" id="dot-2"></div>
        <div class="h-px w-8" style="background:var(--border)"></div>
        <div class="step-dot" id="dot-3"></div>
      </div>

      <!-- Step 1: Data Diri -->
      <div id="step-1">
        <p class="font-display font-bold text-white text-sm uppercase tracking-wider mb-4">1 — Data Diri</p>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div class="sm:col-span-2">
            <label class="block text-xs font-medium mb-2 uppercase tracking-wider" style="color:var(--text-dim)">
              Nama Lengkap <span style="color:#f87171">*</span>
            </label>
            <input type="text" name="nama_pelamar" id="f-nama" placeholder="John Doe" required
              value="<?= e($_POST['nama_pelamar'] ?? '') ?>" class="input-field">
          </div>
          <div>
            <label class="block text-xs font-medium mb-2 uppercase tracking-wider" style="color:var(--text-dim)">
              Email <span style="color:#f87171">*</span>
            </label>
            <input type="email" name="email_pelamar" id="f-email" placeholder="john@email.com" required
              value="<?= e($_POST['email_pelamar'] ?? '') ?>" class="input-field">
          </div>
          <div>
            <label class="block text-xs font-medium mb-2 uppercase tracking-wider" style="color:var(--text-dim)">
              No. HP <span style="color:#f87171">*</span>
            </label>
            <input type="tel" name="no_hp" id="f-hp" placeholder="08xxxxxxxxxx" required
              value="<?= e($_POST['no_hp'] ?? '') ?>" class="input-field">
          </div>
          <div class="sm:col-span-2">
            <label class="block text-xs font-medium mb-2 uppercase tracking-wider" style="color:var(--text-dim)">
              Pendidikan Terakhir <span style="color:#f87171">*</span>
            </label>
            <select name="pendidikan" id="f-pendidikan" required class="input-field">
              <option value="">— Pilih jenjang —</option>
              <?php foreach (['SMA/SMK','D1','D2','D3','D4','S1','S2','S3'] as $p): ?>
              <option value="<?= $p ?>" <?= ($_POST['pendidikan'] ?? '') === $p ? 'selected' : '' ?>><?= $p ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <button type="button" onclick="goStep(2)"
          class="mt-6 w-full py-3 rounded-xl font-display font-bold text-sm transition-all active:scale-[.98]"
          style="background:var(--gold); color:var(--ink)">
          Lanjutkan →
        </button>
      </div>

      <!-- Step 2: Surat Pengantar -->
      <div id="step-2" class="hidden">
        <p class="font-display font-bold text-white text-sm uppercase tracking-wider mb-4">2 — Surat Pengantar</p>
        <div>
          <label class="block text-xs font-medium mb-2 uppercase tracking-wider" style="color:var(--text-dim)">
            Cover Letter / Pesan Pengantar <span style="color:#f87171">*</span>
          </label>
          <textarea name="pesan_pengantar" id="f-pesan" rows="7" required
            placeholder="Ceritakan tentang diri Anda, motivasi melamar posisi ini, dan apa yang bisa Anda kontribusikan…"
            class="input-field"><?= e($_POST['pesan_pengantar'] ?? '') ?></textarea>
          <p class="text-xs mt-2" style="color:var(--text-muted)">
            Tips: Sebutkan pengalaman relevan, skills, dan antusiasme Anda terhadap posisi ini.
          </p>
        </div>
        <div class="flex gap-3 mt-6">
          <button type="button" onclick="goStep(1)"
            class="px-5 py-3 rounded-xl text-sm transition-colors font-medium"
            style="background:rgba(255,255,255,.05); color:var(--text-dim)">← Kembali</button>
          <button type="button" onclick="goStep(3)"
            class="flex-1 py-3 rounded-xl font-display font-bold text-sm transition-all active:scale-[.98]"
            style="background:var(--gold); color:var(--ink)">Lanjutkan →</button>
        </div>
      </div>

      <!-- Step 3: Upload CV -->
      <div id="step-3" class="hidden">
        <p class="font-display font-bold text-white text-sm uppercase tracking-wider mb-4">3 — Upload CV</p>

        <input type="file" name="cv_file" id="cv-input" accept=".pdf,application/pdf" class="hidden">

        <div id="drop-zone" class="drop-zone" role="button" tabindex="0"
             onclick="document.getElementById('cv-input').click()"
             onkeydown="if(event.key==='Enter'||event.key===' ')document.getElementById('cv-input').click()">
          <div id="dz-default">
            <div class="w-14 h-14 rounded-2xl flex items-center justify-center mx-auto mb-4" style="background:rgba(245,158,11,.08)">
              <svg class="w-7 h-7" style="color:var(--gold)" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.6" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"/>
              </svg>
            </div>
            <p class="font-display font-bold text-white mb-1">Klik atau seret file PDF ke sini</p>
            <p class="text-sm" style="color:var(--text-muted)">Format PDF · Maksimal 5 MB</p>
          </div>
          <div id="dz-preview" class="hidden">
            <div class="flex items-center gap-4">
              <div class="w-12 h-12 rounded-xl flex items-center justify-center shrink-0" style="background:rgba(239,68,68,.1)">
                <svg class="w-6 h-6 text-red-400" fill="currentColor" viewBox="0 0 20 20">
                  <path fill-rule="evenodd" d="M4 4a2 2 0 012-2h4.586A2 2 0 0112 2.586L15.414 6A2 2 0 0116 7.414V16a2 2 0 01-2 2H6a2 2 0 01-2-2V4zm2 6a1 1 0 011-1h6a1 1 0 110 2H7a1 1 0 01-1-1zm1 3a1 1 0 100 2h6a1 1 0 100-2H7z" clip-rule="evenodd"/>
                </svg>
              </div>
              <div class="text-left">
                <p id="file-name" class="font-medium text-white text-sm truncate max-w-48">—</p>
                <p id="file-size" class="text-xs mt-0.5" style="color:var(--text-muted)">—</p>
              </div>
              <button type="button" onclick="clearFile(event)"
                class="ml-auto p-1.5 rounded-lg transition-colors hover:bg-white/10 shrink-0" style="color:var(--text-muted)">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                </svg>
              </button>
            </div>
          </div>
        </div>

        <div id="file-error" class="hidden mt-3 text-sm" style="color:#f87171"></div>

        <div class="flex gap-3 mt-6">
          <button type="button" onclick="goStep(2)"
            class="px-5 py-3 rounded-xl text-sm transition-colors font-medium"
            style="background:rgba(255,255,255,.05); color:var(--text-dim)">← Kembali</button>
          <button type="submit" id="submit-btn"
            class="flex-1 py-3 rounded-xl font-display font-bold text-sm transition-all active:scale-[.98] flex items-center justify-center gap-2"
            style="background:var(--gold); color:var(--ink)">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/>
            </svg>
            Kirim Lamaran
          </button>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- ══ FOOTER ════════════════════════════════════════════════════════════════ -->
<footer class="border-t mt-16 py-10 px-5 sm:px-8 text-center" style="border-color:var(--border)">
  <div class="flex items-center justify-center gap-0 mb-3">
      <!-- style="background:var(--gold)" -->
      <div class="w-8 h-8 rounded-lg flex items-center justify-center" > 
        <svg 
          class="svg-icon w-7 h-7" 
          style="vertical-align: middle; fill: var(--ink); overflow: hidden;" 
          viewBox="0 0 1024 1024" 
          xmlns="http://www.w3.org/2000/svg"
        >
          <path fill="#ffffff"  d="M596.992 613.888c0-2.048 0-4.096-0.512-6.144 0.512-20.48-12.8-39.424-32.768-45.056-7.168-3.072-15.36-5.12-23.552-5.12h-112.64l8.704-155.136h161.792c20.48 0 37.376-16.384 37.376-37.376 0-20.48-16.896-37.376-37.376-37.376H440.32l1.024-18.432c2.56-41.984-29.696-77.824-71.68-80.384s-77.824 29.696-80.384 71.68l-15.872 284.672c-1.024 22.528 7.68 43.008 22.016 57.856 10.24 15.872 27.648 26.624 48.128 26.624h145.92L445.44 880.128c-5.12 25.088 10.752 49.152 35.328 54.784s49.152-10.752 54.784-35.328L590.848 640c4.096-7.68 6.144-16.896 6.144-26.112z" />
          <path fill="#ffffff"  d="M409.6 683.008h-171.52l-10.24-74.752c13.824-6.656 22.016-21.504 19.968-37.376l-28.672-209.92c-2.56-19.968-20.992-33.792-40.96-31.232-19.968 2.56-33.792 20.992-31.232 40.96l28.672 209.92c1.536 13.312 10.24 23.552 21.504 28.16l10.24 74.24c-11.776 2.048-20.48 11.776-20.48 24.064 0 13.312 10.752 24.064 24.064 24.064h54.272v83.456h83.968V731.648H409.6c13.312 0 24.576-10.752 24.576-24.064s-11.264-24.576-24.576-24.576zM349.696 899.072h-18.432V818.176h-43.008v81.408h-20.992c-37.888 0-68.608 22.016-68.608 49.152h219.136c0.512-27.648-30.208-49.664-68.096-49.664zM482.816 470.528h152.576v428.032h-38.4v44.544h138.752v-44.544h-40.96V470.528h132.096v-52.224h-344.064zM911.36 170.496c-7.168-2.56-15.872 3.072-19.456 13.312l-73.728 196.608h-170.496c-7.68 0-14.336 6.144-14.336 14.336 0 7.68 6.144 14.336 14.336 14.336h175.616c7.168 2.048 15.36-3.584 18.944-13.312l75.776-201.728c3.072-10.24 0.512-20.48-6.656-23.552zM396.288 210.944c47.616 0 86.016-36.352 86.016-81.408s-38.4-81.408-86.016-81.408-86.016 36.352-86.016 81.408 38.4 81.408 86.016 81.408z" />
        </svg>
      </div>
    <span class="font-display font-bold text-white"><?= e(APP_NAME) ?></span>
  </div>
  <p class="text-sm" style="color:var(--text-muted)">Platform rekrutmen — <?= date('Y') ?></p>
</footer>
<!-- ══ JAVASCRIPT (INLINED — zero external dependency) ════════════════════════ -->
<script>
(function () {
  'use strict';

  // ── Data lowongan dari server ──────────────────────────────────────────────
  const LOWONGAN_DATA = <?= json_encode(
    array_map(fn($l) => [
      'id'         => (int)$l['id'],
      'judul'      => $l['judul'],
      'perusahaan' => $l['nama_perusahaan'] ?? $l['perusahaan'],
      'lokasi'     => $l['lokasi'],
      'deskripsi'  => mb_substr(strip_tags($l['deskripsi']), 0, 300),
      'kuota'      => (int)$l['kuota'],
      'sisa'       => sisa_kuota($l),
    ], $lowongan_list),
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE
  ) ?>;

  // ── DOM refs ──────────────────────────────────────────────────────────────
  const modal        = document.getElementById('apply-modal');
  const modalBox     = document.getElementById('modal-box');
  const modalTitle   = document.getElementById('modal-title-text');
  const modalSub     = document.getElementById('modal-subtitle');
  const modalMeta    = document.getElementById('modal-meta');
  const formLowId    = document.getElementById('form-lowongan-id');
  const cvInput      = document.getElementById('cv-input');
  const dropZone     = document.getElementById('drop-zone');
  const dzDefault    = document.getElementById('dz-default');
  const dzPreview    = document.getElementById('dz-preview');
  const fileNameEl   = document.getElementById('file-name');
  const fileSizeEl   = document.getElementById('file-size');
  const fileErrorEl  = document.getElementById('file-error');
  const submitBtn    = document.getElementById('submit-btn');
  const applyForm    = document.getElementById('apply-form');

  let currentStep = 1;

  // ── Modal open/close ──────────────────────────────────────────────────────
  window.openApplyModal = function (id, data, skipAnimation) {
    if (!data) {
      const found = LOWONGAN_DATA.find(l => l.id === id);
      if (!found) return;
      data = found;
    }

    // Populate header
    modalTitle.textContent = data.judul  || '—';
    modalSub.textContent   = data.perusahaan || '—';
    formLowId.value        = id;

    // Populate meta chips
    modalMeta.innerHTML = `
      <span class="chip chip-blue">
        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
            d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/>
        </svg>
        ${escHtml(data.lokasi)}
      </span>
      <span class="chip chip-gold">${data.kuota} posisi total</span>
      <span class="chip chip-green">${data.sisa} sisa kuota</span>
    `;

    // Highlight card
    document.querySelectorAll('.job-card').forEach(c => c.classList.remove('selected'));
    const targetCard = document.querySelector(`.job-card[onclick*="openApplyModal(${id},"]`);
    if (targetCard) targetCard.classList.add('selected');

    // Reset to step 1 unless reopening after error
    goStep(1, true);

    modal.classList.add('open');
    document.body.classList.add('modal-open');
    trapFocus(modalBox);
  };

  window.closeApplyModal = function () {
    modal.classList.remove('open');
    document.body.classList.remove('modal-open');
    document.querySelectorAll('.job-card').forEach(c => c.classList.remove('selected'));
  };

  // Close on backdrop click (not on box click)
  window.handleModalBackdropClick = function (e) {
    if (e.target === modal) closeApplyModal();
  };
  modal.addEventListener('click', function(e) {
    if (e.target === modal) closeApplyModal();
  });

  // Close on Escape
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && modal.classList.contains('open')) closeApplyModal();
  });

  // ── Step navigation ───────────────────────────────────────────────────────
  window.goStep = function (n, silent) {
    // Client-side validation before advancing
    if (!silent && n > currentStep) {
      if (currentStep === 1 && !validateStep1()) return;
      if (currentStep === 2 && !validateStep2()) return;
    }

    [1, 2, 3].forEach(i => {
      const el  = document.getElementById('step-' + i);
      const dot = document.getElementById('dot-' + i);
      if (!el || !dot) return;

      el.classList.toggle('hidden', i !== n);
      dot.classList.remove('active', 'done');
      if (i < n)  dot.classList.add('done');
      if (i === n) dot.classList.add('active');
    });

    currentStep = n;
    // Scroll modal to top on step change
    if (modalBox) modalBox.scrollTop = 0;
  };

  // ── Client-side validation ────────────────────────────────────────────────
  function validateStep1() {
    const nama  = document.getElementById('f-nama');
    const email = document.getElementById('f-email');
    const hp    = document.getElementById('f-hp');
    const pend  = document.getElementById('f-pendidikan');

    let ok = true;
    [nama, email, hp, pend].forEach(el => el && el.style.removeProperty('border-color'));

    if (!nama.value.trim())  { mark(nama);  ok = false; }
    if (!email.value.trim() || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.value)) { mark(email); ok = false; }
    if (!hp.value.trim())    { mark(hp);    ok = false; }
    if (!pend.value)         { mark(pend);  ok = false; }

    return ok;
  }

  function validateStep2() {
    const pesan = document.getElementById('f-pesan');
    if (!pesan.value.trim()) { mark(pesan); return false; }
    return true;
  }

  function mark(el) {
    el.style.borderColor = '#f87171';
    el.focus();
    el.addEventListener('input', function onInput() {
      el.style.removeProperty('border-color');
      el.removeEventListener('input', onInput);
    }, { once: true });
  }

  // ── File upload ───────────────────────────────────────────────────────────
  const MAX_SIZE = 5 * 1024 * 1024; // 5 MB

  cvInput && cvInput.addEventListener('change', function () {
    handleFile(this.files[0]);
  });

  // Drag & drop
  if (dropZone) {
    dropZone.addEventListener('dragover', function (e) {
      e.preventDefault();
      this.classList.add('drag-over');
    });
    dropZone.addEventListener('dragleave', function () {
      this.classList.remove('drag-over');
    });
    dropZone.addEventListener('drop', function (e) {
      e.preventDefault();
      this.classList.remove('drag-over');
      const f = e.dataTransfer.files[0];
      if (f) {
        // Transfer to real input so it's included in form submit
        const dt = new DataTransfer();
        dt.items.add(f);
        cvInput.files = dt.files;
        handleFile(f);
      }
    });
  }

  function handleFile(file) {
    if (!file) return;
    hideFileError();

    const ext = file.name.split('.').pop().toLowerCase();
    if (ext !== 'pdf' || file.type !== 'application/pdf') {
      showFileError('File harus berformat PDF.');
      clearFileUI();
      return;
    }
    if (file.size > MAX_SIZE) {
      showFileError('Ukuran file maksimal 5 MB.');
      clearFileUI();
      return;
    }

    // Show preview
    fileNameEl.textContent = file.name;
    fileSizeEl.textContent = formatBytes(file.size);
    dzDefault.classList.add('hidden');
    dzPreview.classList.remove('hidden');
    dropZone.classList.add('has-file');
  }

  window.clearFile = function (e) {
    e.stopPropagation();
    clearFileUI();
    cvInput.value = '';
    hideFileError();
  };

  function clearFileUI() {
    dzDefault.classList.remove('hidden');
    dzPreview.classList.add('hidden');
    dropZone.classList.remove('has-file');
  }

  function showFileError(msg) {
    fileErrorEl.textContent = msg;
    fileErrorEl.classList.remove('hidden');
  }
  function hideFileError() {
    fileErrorEl.classList.add('hidden');
  }

  function formatBytes(b) {
    if (b < 1024)      return b + ' B';
    if (b < 1048576)   return (b / 1024).toFixed(1) + ' KB';
    return (b / 1048576).toFixed(2) + ' MB';
  }

  // ── Form submit guard ─────────────────────────────────────────────────────
  applyForm && applyForm.addEventListener('submit', function (e) {
    // Must be on step 3
    if (currentStep !== 3) { e.preventDefault(); return; }

    // Must have file
    if (!cvInput.files || !cvInput.files[0]) {
      e.preventDefault();
      showFileError('File CV wajib diunggah.');
      return;
    }

    // Disable button to prevent double-submit
    submitBtn.disabled = true;
    submitBtn.innerHTML = `
      <svg class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24">
        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"></path>
      </svg>
      Mengirim…
    `;
  });

  // ── Focus trap ────────────────────────────────────────────────────────────
  function trapFocus(el) {
    const focusable = el.querySelectorAll(
      'a[href],button:not([disabled]),input,select,textarea,[tabindex]:not([tabindex="-1"])'
    );
    if (!focusable.length) return;
    focusable[0].focus();
  }

  // ── XSS-safe HTML escape for JS ───────────────────────────────────────────
  function escHtml(str) {
    return String(str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  // ── Auto-open modal after server-side error or ?apply=id ─────────────────
  <?php if (($apply_id > 0 && $apply_data) || !empty($errors)): ?>
  document.addEventListener('DOMContentLoaded', function () {
    const lid = <?= (int)$apply_id ?>;
    const found = LOWONGAN_DATA.find(l => l.id === lid);
    if (found) {
      openApplyModal(found.id, found, true);
      <?php if (!empty($errors)): ?>
      // If errors exist, open at step where the first error likely is
      goStep(<?= in_array(true, array_map(fn($e) => str_contains($e, 'CV') || str_contains($e, 'file'), $errors)) ? 3 : (in_array(true, array_map(fn($e) => str_contains($e, 'pengantar'), $errors)) ? 2 : 1) ?>);
      <?php endif; ?>
    }
  });
  <?php endif; ?>

})();
</script>
</body>
</html>