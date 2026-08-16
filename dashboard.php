<?php
require_once 'config.php';
require_auth();

$pdo  = get_db();
$role = $_SESSION['user_role'];
$pid  = isset($_SESSION['user_perusahaan_id']) ? (int)$_SESSION['user_perusahaan_id'] : 0;

if ($role !== 'admin' && $pid <= 0) {
    session_destroy();
    header('Location: login.php?err=session');
    exit;
}

$stats  = [];
$recent = [];

try {
    if ($role === 'admin') {
        $stats = $pdo->query('
            SELECT
                (SELECT COUNT(*) FROM perusahaan)                        AS total_perusahaan,
                (SELECT COUNT(*) FROM lowongan)                          AS total_lowongan,
                (SELECT COUNT(*) FROM seleksi)                           AS total_pelamar,
                (SELECT COUNT(*) FROM seleksi WHERE status = "diterima") AS total_diterima,
                (SELECT COUNT(*) FROM seleksi WHERE status = "menunggu") AS total_menunggu,
                (SELECT COUNT(*) FROM user)                              AS total_user
        ')->fetch();

        $recent = $pdo->query('
            SELECT s.*, l.judul, p.nama AS nama_perusahaan
            FROM   seleksi s
            JOIN   lowongan l ON l.id = s.lowongan_id
            LEFT JOIN perusahaan p ON p.id = l.perusahaan_id
            ORDER BY s.created_at DESC LIMIT 7
        ')->fetchAll();
    } else {
        $stmt = $pdo->prepare('
            SELECT
                (SELECT COUNT(*) FROM lowongan WHERE perusahaan_id = ?)                               AS total_lowongan,
                (SELECT COUNT(*) FROM seleksi s JOIN lowongan l ON l.id = s.lowongan_id WHERE l.perusahaan_id = ?)  AS total_pelamar,
                (SELECT COUNT(*) FROM seleksi s JOIN lowongan l ON l.id = s.lowongan_id WHERE l.perusahaan_id = ? AND s.status = "diterima") AS total_diterima,
                (SELECT COUNT(*) FROM seleksi s JOIN lowongan l ON l.id = s.lowongan_id WHERE l.perusahaan_id = ? AND s.status = "menunggu") AS total_menunggu
        ');
        $stmt->execute([$pid, $pid, $pid, $pid]);
        $stats = $stmt->fetch();
        $stats['total_perusahaan'] = null;
        $stats['total_user']       = null;

        $stmt2 = $pdo->prepare('
            SELECT s.*, l.judul, p.nama AS nama_perusahaan
            FROM   seleksi s
            JOIN   lowongan l ON l.id = s.lowongan_id
            LEFT JOIN perusahaan p ON p.id = l.perusahaan_id
            WHERE  l.perusahaan_id = ?
            ORDER BY s.created_at DESC LIMIT 7
        ');
        $stmt2->execute([$pid]);
        $recent = $stmt2->fetchAll();
    }
} catch (PDOException $e) {
    error_log('[dashboard.php] DB error: ' . $e->getMessage());
    $stats  = [];
    $recent = [];
}

$page_title = 'Dashboard';
$active_nav = 'dashboard';
include 'partials/layout.php';
?>

<div class="max-w-7xl mx-auto">

  <!-- Header -->
  <div class="mb-8">
    <h1 style="font-size:1.75rem;font-weight:800;color:var(--text);margin-bottom:4px">Dashboard</h1>
    <p style="color:var(--muted);font-size:.875rem">
      Selamat datang, <span style="color:var(--accent);font-weight:600"><?= e($_SESSION['user_name']) ?></span>
      — <?= e(role_label($role)) ?>
    </p>
  </div>

  <!-- Stats Grid -->
  <?php
  $stat_cards = [];
  if ($role === 'admin') {
      $stat_cards[] = ['label'=>'Perusahaan','value'=>$stats['total_perusahaan']??0,'icon'=>'M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4','color'=>'#f59e0b','bg'=>'#fef3c7'];
      $stat_cards[] = ['label'=>'Total User','value'=>$stats['total_user']??0,'icon'=>'M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z','color'=>'#7c3aed','bg'=>'#ede9fe'];
  }
  $stat_cards[] = ['label'=>'Total Lowongan','value'=>$stats['total_lowongan']??0,'icon'=>'M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m4 6h.01M5 20h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z','color'=>'#0284c7','bg'=>'#e0f2fe'];
  $stat_cards[] = ['label'=>'Pelamar','value'=>$stats['total_pelamar']??0,'icon'=>'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z','color'=>'#059669','bg'=>'#d1fae5'];
  $stat_cards[] = ['label'=>'Menunggu','value'=>$stats['total_menunggu']??0,'icon'=>'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z','color'=>'#d97706','bg'=>'#fef3c7'];
  $stat_cards[] = ['label'=>'Diterima','value'=>$stats['total_diterima']??0,'icon'=>'M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z','color'=>'#16a34a','bg'=>'#dcfce7'];
  $col_count = $role === 'admin' ? '4' : '3';
  ?>

  <div style="display:grid;grid-template-columns:repeat(2,1fr);gap:16px;margin-bottom:32px" class="lg:grid-cols-<?= $col_count ?>">
    <?php foreach ($stat_cards as $c): ?>
    <div class="card" style="padding:20px;transition:box-shadow .2s,transform .2s" onmouseover="this.style.transform='translateY(-2px)';this.style.boxShadow='0 6px 24px rgba(26,43,60,.10)'" onmouseout="this.style.transform='';this.style.boxShadow=''">
      <div style="width:40px;height:40px;border-radius:12px;background:<?= $c['bg'] ?>;display:flex;align-items:center;justify-content:center;margin-bottom:16px">
        <svg style="width:20px;height:20px;color:<?= $c['color'] ?>" fill="none" stroke="<?= $c['color'] ?>" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="<?= $c['icon'] ?>"/>
        </svg>
      </div>
      <p style="font-size:1.875rem;font-weight:800;color:var(--text);line-height:1"><?= number_format((int)$c['value']) ?></p>
      <p style="font-size:.75rem;color:var(--muted);font-weight:600;margin-top:4px"><?= e($c['label']) ?></p>
    </div>
    <?php endforeach; ?>
  </div>

  <!-- Recent Seleksi -->
  <div class="card" style="overflow:hidden">
    <div style="display:flex;align-items:center;justify-content:space-between;padding:16px 24px;border-bottom:1px solid var(--border)">
      <h2 style="font-weight:700;color:var(--text)">Pelamar Terbaru</h2>
      <a href="seleksi.php" style="font-size:.75rem;color:var(--accent);font-weight:600;text-decoration:none" onmouseover="this.style.textDecoration='underline'" onmouseout="this.style.textDecoration='none'">Lihat semua →</a>
    </div>

    <?php if (empty($recent)): ?>
    <div style="padding:48px 24px;text-align:center;color:var(--muted);font-size:.875rem">Belum ada data pelamar.</div>
    <?php else: ?>
    <div style="overflow-x:auto">
      <table style="width:100%;font-size:.875rem;border-collapse:collapse">
        <thead>
          <tr style="background:var(--surface2)">
            <th style="text-align:left;font-size:.7rem;font-weight:600;color:var(--muted);padding:12px 24px;text-transform:uppercase;letter-spacing:.05em">Pelamar</th>
            <th class="hidden sm:table-cell" style="text-align:left;font-size:.7rem;font-weight:600;color:var(--muted);padding:12px 24px;text-transform:uppercase;letter-spacing:.05em">Posisi</th>
            <th class="hidden md:table-cell" style="text-align:left;font-size:.7rem;font-weight:600;color:var(--muted);padding:12px 24px;text-transform:uppercase;letter-spacing:.05em">Tanggal</th>
            <th style="text-align:left;font-size:.7rem;font-weight:600;color:var(--muted);padding:12px 24px;text-transform:uppercase;letter-spacing:.05em">Status</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($recent as $r): ?>
          <tr style="border-top:1px solid var(--border);transition:background .15s" onmouseover="this.style.background='var(--surface2)'" onmouseout="this.style.background=''">
            <td style="padding:14px 24px">
              <div style="font-weight:600;color:var(--text)"><?= e($r['nama_pelamar']) ?></div>
              <div style="font-size:.75rem;color:var(--muted)"><?= e($r['email_pelamar']) ?></div>
            </td>
            <td class="hidden sm:table-cell" style="padding:14px 24px">
              <div style="color:var(--text)"><?= e($r['judul']) ?></div>
              <div style="font-size:.75rem;color:var(--muted)"><?= e($r['nama_perusahaan'] ?? '—') ?></div>
            </td>
            <td class="hidden md:table-cell" style="padding:14px 24px;font-size:.75rem;color:var(--muted)">
              <?= e(date('d M Y', strtotime($r['created_at']))) ?>
            </td>
            <td style="padding:14px 24px">
              <?php
              $st = $r['status'];
              $badge_style = match($st) {
                'diterima' => 'background:#d1fae5;color:#065f46',
                'menunggu' => 'background:#fef3c7;color:#92400e',
                default    => 'background:#fee2e2;color:#991b1b',
              };
              ?>
              <span style="<?= $badge_style ?>;display:inline-flex;align-items:center;padding:2px 10px;border-radius:99px;font-size:.72rem;font-weight:600">
                <?= e(ucfirst($st)) ?>
              </span>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>

</div>

<?php include 'partials/layout_end.php'; ?>
