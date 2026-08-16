<?php
// panduan.php — Halaman Panduan Penggunaan sistem, role-aware.
require_once 'config.php';
require_auth();

$role     = $_SESSION['user_role'] ?? '';
$is_admin = $role === 'admin';

// ── Alur kerja sistem ──────────────────────────────────────────────────────
$workflow_steps = [
    'Administrator mendaftarkan data Perusahaan mitra ke dalam sistem.',
    'Administrator atau Admin Perusahaan membuat Lowongan pekerjaan, lengkap dengan kuota (jumlah maksimal yang bisa diterima).',
    'Calon pelamar mengajukan lamaran (beserta CV) melalui halaman publik, atau data pelamar ditambahkan manual lewat menu Seleksi.',
    'Administrator, Admin Perusahaan, atau Tim Perusahaan meninjau data pelamar di menu Seleksi dan mengubah status menjadi Diterima atau Ditolak.',
    'Begitu kuota sebuah lowongan penuh, sistem otomatis menolak seluruh pelamar yang masih berstatus Menunggu pada lowongan tersebut — tidak perlu ditolak manual satu satu.',
];

// ── Poin Dashboard ─────────────────────────────────────────────────────────
$dashboard_points = [];
if ($is_admin) {
    $dashboard_points[] = 'Kartu statistik: Total Perusahaan, Total Pengguna, Total Lowongan, Pelamar, Menunggu, dan Diterima — mencakup seluruh sistem.';
} else {
    $dashboard_points[] = 'Kartu statistik: Total Lowongan, Pelamar, Menunggu, dan Diterima — hanya untuk data milik perusahaan Anda sendiri.';
}
$dashboard_points[] = 'Tabel "Pelamar Terbaru" menampilkan 7 pengajuan lamaran paling baru beserta status seleksinya. Klik "Lihat semua" untuk membuka menu Seleksi.';

// ── Konten panduan per menu ────────────────────────────────────────────────
$guide_sections = [
    [
        'id'     => 'dashboard',
        'title'  => 'Dashboard',
        'desc'   => 'Ringkasan statistik dan aktivitas terbaru pada sistem.',
        'points' => $dashboard_points,
        'note'   => null,
        'roles'  => null,
    ],
    [
        'id'     => 'seleksi',
        'title'  => 'Seleksi (Pelamar)',
        'desc'   => 'Kelola data pelamar untuk setiap lowongan — baik yang masuk otomatis dari formulir lamaran publik (dengan CV) maupun yang ditambahkan manual.',
        'points' => [
            'Data yang dicatat per pelamar: Nama, Email, No. HP, Pendidikan, Pesan pengantar, dan Lowongan tujuan.',
            'Status pelamar: Menunggu → diubah menjadi Diterima atau Ditolak oleh pengelola.',
            'Admin Perusahaan dan Tim Perusahaan hanya melihat & memproses pelamar pada lowongan milik perusahaannya sendiri.',
            $is_admin ? 'Hanya Administrator yang dapat menghapus data seleksi secara permanen.' : null,
        ],
        'note'   => 'Aturan kuota otomatis: begitu jumlah pelamar berstatus Diterima mencapai kuota lowongan, seluruh pelamar lain yang masih Menunggu di lowongan tersebut otomatis ditolak sistem.',
        'roles'  => null,
    ],
    [
        'id'     => 'lowongan',
        'title'  => 'Lowongan',
        'desc'   => 'Kelola lowongan pekerjaan yang dibuka untuk perusahaan.',
        'points' => [
            'Data yang diisi: Judul, Lokasi, Deskripsi, dan Kuota (jumlah maksimal pelamar yang bisa diterima).',
            $is_admin ? 'Administrator memilih perusahaan pemilik lowongan secara manual saat membuat/mengedit.' : 'Lowongan yang Anda buat otomatis terikat ke perusahaan Anda sendiri.',
            'Setiap lowongan menampilkan badge jumlah pelamar terhadap kuota, dan otomatis ditandai "Penuh" saat kuota tercapai.',
        ],
        'note'   => null,
        'roles'  => ['admin', 'admin_perusahaan'],
    ],
    [
        'id'     => 'perusahaan',
        'title'  => 'Perusahaan',
        'desc'   => 'Kelola data perusahaan mitra yang terdaftar pada sistem.',
        'points' => [
            'Data yang diisi: Nama, Alamat, Email, dan Telepon.',
            'Nama perusahaan harus unik — sistem menolak pendaftaran dengan nama yang sudah terdaftar.',
        ],
        'note'   => null,
        'roles'  => ['admin'],
    ],
    [
        'id'     => 'pengguna',
        'title'  => 'Pengguna',
        'desc'   => 'Kelola akun dan hak akses pengguna sistem.',
        'points' => [
            'Data yang diisi: Nama, Email, Password (wajib saat membuat akun baru, minimal 6 karakter), Role, dan Perusahaan.',
            'Perusahaan wajib dipilih untuk role Admin Perusahaan dan Tim Perusahaan (tidak berlaku untuk Administrator).',
            'Tiga jenis role: Administrator (akses penuh), Admin Perusahaan (kelola lowongan & seleksi), Tim Perusahaan (proses seleksi saja).',
        ],
        'note'   => null,
        'roles'  => ['admin'],
    ],
];

$role_intros = [
    'admin' => 'Sebagai Administrator, Anda memiliki akses penuh: mengelola data perusahaan, lowongan, proses seleksi di semua perusahaan, dan akun pengguna.',
    'admin_perusahaan' => 'Sebagai Admin Perusahaan, Anda mengelola lowongan milik perusahaan Anda dan menjalankan proses seleksi kandidat untuk lowongan tersebut.',
    'team_perusahaan' => 'Sebagai Tim Perusahaan, Anda membantu menjalankan proses seleksi kandidat untuk lowongan yang sudah dibuat oleh Admin Perusahaan.',
];
$role_intro = $role_intros[$role] ?? null;

$active_nav = 'panduan';
$page_title = 'Panduan Penggunaan';
include 'partials/layout.php';
?>

<!-- Gunakan scroll-behavior smooth agar saat klik menu di kiri, scroll ke kanannya halus -->
<style>
  html { scroll-behavior: smooth; }
</style>

<div class="max-w-6xl mx-auto px-4 py-4">

  <!-- Header Halaman Statis / Clean Dokumentasi -->
  <div class="mb-10 border-b pb-6" style="border-color: var(--accent-lt)">
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
      <div>
        <h1 class="text-3xl font-bold tracking-tight" style="color: var(--text)">Dokumentasi &amp; Panduan</h1>
        <p class="text-sm mt-1" style="color: var(--muted)">
          Panduan resmi standarisasi alur kerja dan operasional fitur <span class="font-semibold" style="color: var(--accent)"><?= e(APP_NAME) ?></span>
        </p>
      </div>
      <div class="flex items-center gap-2 self-start md:self-center px-3 py-1.5 rounded-lg text-xs font-medium" style="background: var(--accent-lt); color: var(--accent-dk)">
        <span class="w-2 h-2 rounded-full" style="background: var(--accent)"></span>
        Role: <?= e(role_label($role)) ?>
      </div>
    </div>
  </div>

  <div class="grid lg:grid-cols-4 gap-10 items-start">

    <!-- KOLOM KIRI: Sticky Navigation Side-Menu -->
    <div class="lg:col-span-1 sticky top-6 hidden lg:block border-r pr-6 space-y-6" style="border-color: var(--accent-lt)">
      <div>
        <p class="text-xs font-bold uppercase tracking-wider mb-3" style="color: var(--muted)">Pendahuluan</p>
        <ul class="space-y-2 text-sm">
          <li>
            <a href="#peran" class="block py-1 font-medium transition-colors hover:text-[var(--accent)]" style="color: var(--text)">
              ✦ Peran Anda
            </a>
          </li>
          <li>
            <a href="#alur-kerja" class="block py-1 font-medium transition-colors hover:text-[var(--accent)]" style="color: var(--text)">
              ✦ Alur Kerja Sistem
            </a>
          </li>
        </ul>
      </div>

      <div>
        <p class="text-xs font-bold uppercase tracking-wider mb-3" style="color: var(--muted)">Panduan Fitur</p>
        <ul class="space-y-2 text-sm">
          <?php foreach ($guide_sections as $section): ?>
            <?php if ($section['roles'] !== null && !in_array($role, $section['roles'], true)) continue; ?>
            <li>
              <a href="#<?= $section['id'] ?>" class="block py-1 text-slate-600 hover:text-[var(--accent)] transition-colors">
                # <?= e($section['title']) ?>
              </a>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>
    </div>

    <!-- KOLOM KANAN: Konten Utama Model Dokumen Panduan -->
    <div class="lg:col-span-3 space-y-12 pb-24">

      <!-- Section: Peran Anda -->
      <?php if ($role_intro): ?>
      <section id="peran" class="scroll-mt-6">
        <div class="p-5 rounded-xl border border-l-4 shadow-sm" style="background: var(--accent-lt); border-color: var(--accent)">
          <h2 class="text-xs font-bold uppercase tracking-wider mb-2" style="color: var(--accent-dk)">Peran Anda Saat Ini</h2>
          <p class="text-sm leading-relaxed font-medium" style="color: var(--text)"><?= e($role_intro) ?></p>
        </div>
      </section>
      <?php endif; ?>

      <!-- Section: Alur Kerja Sistem -->
      <section id="alur-kerja" class="scroll-mt-6 border-b pb-8" style="border-color: var(--accent-lt)">
        <h2 class="text-xl font-bold mb-4 flex items-center gap-2" style="color: var(--text)">
          <span class="text-lg" style="color: var(--accent)">01.</span> Alur Kerja Utama Sistem
        </h2>
        <div class="bg-slate-50 border border-slate-200 rounded-xl p-6">
          <ol class="relative border-l border-slate-200 ml-2.5 space-y-6">
            <?php foreach ($workflow_steps as $i => $step): ?>
            <li class="mb-4 ml-6">
              <span class="absolute flex items-center justify-center w-6 h-6 rounded-full -left-3 ring-4 ring-white font-bold text-xs" style="background: var(--accent-lt); color: var(--accent-dk)">
                <?= $i + 1 ?>
              </span>
              <p class="text-sm font-medium leading-relaxed text-slate-700"><?= e($step) ?></p>
            </li>
            <?php endforeach; ?>
          </ol>
        </div>
      </section>

      <!-- Section Loop: Detail Dokumen Fitur -->
      <section class="space-y-10">
        <h2 class="text-xl font-bold" style="color: var(--text)">
          <span class="text-lg" style="color: var(--accent)">02.</span> Detail Fungsionalitas Modul
        </h2>

        <?php foreach ($guide_sections as $section): ?>
          <?php if ($section['roles'] !== null && !in_array($role, $section['roles'], true)) continue; ?>
          
          <div id="<?= $section['id'] ?>" class="scroll-mt-6 border-b pb-8 last:border-0 last:pb-0" style="border-color: var(--accent-lt)">
            <div class="mb-3">
              <h3 class="text-base font-bold flex items-center gap-2" style="color: var(--text)">
                <span class="w-1.5 h-1.5 rounded-full" style="background: var(--accent)"></span>
                Modul <?= e($section['title']) ?>
              </h3>
              <p class="text-xs mt-0.5" style="color: var(--muted)"><?= e($section['desc']) ?></p>
            </div>

            <?php $points = array_filter($section['points'] ?? []); ?>
            <?php if (!empty($points)): ?>
            <ul class="space-y-2.5 ml-3 my-4">
              <?php foreach ($points as $point): ?>
              <li class="flex items-start gap-2.5 text-xs leading-relaxed text-slate-600">
                <svg class="w-3.5 h-3.5 mt-0.5 shrink-0" style="color: var(--accent)" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"></path>
                </svg>
                <span><?= e($point) ?></span>
              </li>
              <?php endforeach; ?>
            </ul>
            <?php endif; ?>

            <?php if (!empty($section['note'])): ?>
            <div class="mt-4 p-4 rounded-xl text-xs leading-relaxed border bg-amber-50/60 border-amber-200/80 text-amber-800 flex gap-2.5">
              <span class="shrink-0 text-base">⚠️</span>
              <div>
                <span class="font-bold">Mekanisme Sistem:</span> <?= e($section['note']) ?>
              </div>
            </div>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </section>

      <!-- Footer Bantuan Resmi -->
      <footer class="pt-6 border-t flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4" style="border-color: var(--accent-lt)">
        <div>
          <h4 class="text-sm font-bold text-slate-800">Menemui kendala operasional?</h4>
          <p class="text-xs text-slate-500">Hubungi tim IT / Administrator internal instansi Anda untuk eskalasi error teknis.</p>
        </div>
        <button class="px-4 py-2 rounded-xl text-xs font-semibold tracking-wide transition-all shadow-sm border border-slate-200 hover:bg-slate-50 text-slate-700 bg-white">
          Hubungi Helpdesk
        </button>
      </footer>

    </div>
  </div>
</div>

<?php include 'partials/layout_end.php'; ?>
