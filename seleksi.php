<?php
// seleksi.php — CRUD Seleksi dengan kuota enforcement
require_once 'config.php';
require_auth();

$pdo      = get_db();
$errors   = [];
$action   = $_GET['action'] ?? 'list';
$id       = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$role     = $_SESSION['user_role'];
$pid      = isset($_SESSION['user_perusahaan_id']) ? (int)$_SESSION['user_perusahaan_id'] : 0;
$user_id  = (int)$_SESSION['user_id'];
$is_admin = $role === 'admin';

if (!$is_admin && $pid <= 0) {
    session_destroy();
    header('Location: login.php?err=session');
    exit;
}

// ── HELPER: ambil info kuota lowongan (kuota, jumlah diterima, sisa) ──────────
function get_kuota_info(PDO $pdo, int $lowongan_id): array {
    $stmt = $pdo->prepare(
        'SELECT l.kuota,
                COUNT(CASE WHEN s.status = \'diterima\' THEN 1 END) AS total_diterima
         FROM   lowongan l
         LEFT JOIN seleksi s ON s.lowongan_id = l.id
         WHERE  l.id = ?
         GROUP BY l.id, l.kuota'
    );
    $stmt->execute([$lowongan_id]);
    $row = $stmt->fetch();
    if (!$row) return ['kuota' => 0, 'total_diterima' => 0, 'sisa' => 0, 'penuh' => true];
    $kuota          = (int)$row['kuota'];
    $total_diterima = (int)$row['total_diterima'];
    $sisa           = max(0, $kuota - $total_diterima);
    return [
        'kuota'          => $kuota,
        'total_diterima' => $total_diterima,
        'sisa'           => $sisa,
        'penuh'          => $sisa <= 0,
    ];
}

// ── POST HANDLERS ──────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        set_flash('error', 'Token keamanan tidak valid.');
        header('Location: seleksi.php');
        exit;
    }

    $post_action = $_POST['action'] ?? '';

    // ── UPDATE STATUS ──────────────────────────────────────────────────────────
    if ($post_action === 'update_status') {
        $sel_id     = (int)($_POST['id'] ?? 0);
        $new_status = $_POST['status'] ?? '';
        $valid_st   = ['menunggu', 'diterima', 'ditolak'];

        if (!in_array($new_status, $valid_st, true) || $sel_id <= 0) {
            set_flash('error', 'Data tidak valid.');
            header('Location: seleksi.php');
            exit;
        }

        try {
            // Ambil lowongan_id dari seleksi ini (sekaligus scope check)
            if ($is_admin) {
                $chk = $pdo->prepare('SELECT lowongan_id FROM seleksi WHERE id = ?');
                $chk->execute([$sel_id]);
            } else {
                $chk = $pdo->prepare(
                    'SELECT s.lowongan_id FROM seleksi s
                     JOIN lowongan l ON l.id = s.lowongan_id
                     WHERE s.id = ? AND l.perusahaan_id = ?'
                );
                $chk->execute([$sel_id, $pid]);
            }
            $sel_row = $chk->fetch();

            if (!$sel_row) {
                set_flash('error', 'Data tidak ditemukan atau tidak dalam lingkup Anda.');
                $ref = isset($_POST['ref']) ? '?action=detail&id=' . (int)$_POST['ref'] : '';
                header('Location: seleksi.php' . $ref);
                exit;
            }

            $lowongan_id = (int)$sel_row['lowongan_id'];

            // ── KUOTA ENFORCEMENT (server-side, tidak bisa di-bypass) ──────────
            if ($new_status === 'diterima') {
                $ki = get_kuota_info($pdo, $lowongan_id);
                if ($ki['penuh']) {
                    // Kuota penuh → tolak perubahan, auto-reject semua menunggu
                    $pdo->beginTransaction();
                    // Auto-reject semua yang masih menunggu di lowongan ini
                    $ar = $pdo->prepare(
                        'UPDATE seleksi
                         SET status = \'ditolak\', processed_by = ?
                         WHERE lowongan_id = ? AND status = \'menunggu\''
                    );
                    $ar->execute([$user_id, $lowongan_id]);
                    $pdo->commit();

                    set_flash('error', 'Kuota lowongan sudah penuh. Semua pelamar menunggu otomatis ditolak.');
                    $ref = isset($_POST['ref']) ? '?action=detail&id=' . (int)$_POST['ref'] : '';
                    header('Location: seleksi.php' . $ref);
                    exit;
                }
            }

            // Update status normal
            $stmt = $pdo->prepare(
                'UPDATE seleksi SET status = ?, processed_by = ? WHERE id = ?'
            );
            $stmt->execute([$new_status, $user_id, $sel_id]);

            // ── POST-UPDATE: jika baru saja diterima dan kuota kini penuh → auto-reject menunggu ──
            if ($new_status === 'diterima') {
                $ki = get_kuota_info($pdo, $lowongan_id);
                if ($ki['penuh']) {
                    $pdo->beginTransaction();
                    $ar = $pdo->prepare(
                        'UPDATE seleksi
                         SET status = \'ditolak\', processed_by = ?
                         WHERE lowongan_id = ? AND status = \'menunggu\''
                    );
                    $ar->execute([$user_id, $lowongan_id]);
                    $affected = $ar->rowCount();
                    $pdo->commit();

                    if ($affected > 0) {
                        set_flash('success', 'Status diperbarui. Kuota penuh — ' . $affected . ' pelamar menunggu otomatis ditolak.');
                    } else {
                        set_flash('success', 'Status pelamar berhasil diperbarui.');
                    }
                } else {
                    set_flash('success', 'Status pelamar berhasil diperbarui.');
                }
            } else {
                set_flash('success', 'Status pelamar berhasil diperbarui.');
            }

        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('[seleksi.php] update_status error: ' . $e->getMessage());
            set_flash('error', 'Gagal memperbarui status.');
        }

        $ref = isset($_POST['ref']) ? '?action=detail&id=' . (int)$_POST['ref'] : '';
        header('Location: seleksi.php' . $ref);
        exit;
    }

    // ── DELETE ─────────────────────────────────────────────────────────────────
    if ($post_action === 'delete') {
        $del_id = (int)($_POST['id'] ?? 0);
        if (!$is_admin) {
            set_flash('error', 'Hanya admin yang dapat menghapus data seleksi.');
            header('Location: seleksi.php');
            exit;
        }
        if ($del_id <= 0) {
            set_flash('error', 'ID tidak valid.');
            header('Location: seleksi.php');
            exit;
        }
        try {
            $stmt = $pdo->prepare('DELETE FROM seleksi WHERE id = ?');
            $stmt->execute([$del_id]);
            set_flash('success', 'Data seleksi berhasil dihapus.');
        } catch (PDOException $e) {
            error_log('[seleksi.php] delete error: ' . $e->getMessage());
            set_flash('error', 'Gagal menghapus data.');
        }
        header('Location: seleksi.php');
        exit;
    }

    // ── CREATE ─────────────────────────────────────────────────────────────────
    if ($post_action === 'create') {
        $lowongan_id     = (int)($_POST['lowongan_id'] ?? 0);
        $nama_pelamar    = trim($_POST['nama_pelamar'] ?? '');
        $email_pelamar   = trim($_POST['email_pelamar'] ?? '');
        $no_hp           = trim($_POST['no_hp'] ?? '');
        $pendidikan      = trim($_POST['pendidikan'] ?? '');
        $pesan_pengantar = trim($_POST['pesan_pengantar'] ?? '');
        $status          = $_POST['status'] ?? 'menunggu';

        if ($lowongan_id <= 0)    $errors[] = 'Lowongan wajib dipilih.';
        if ($nama_pelamar === '')  $errors[] = 'Nama pelamar wajib diisi.';
        if ($email_pelamar === '') $errors[] = 'Email pelamar wajib diisi.';
        elseif (!filter_var($email_pelamar, FILTER_VALIDATE_EMAIL)) $errors[] = 'Format email tidak valid.';
        if (!in_array($status, ['menunggu', 'diterima', 'ditolak'], true)) $errors[] = 'Status tidak valid.';

        if (empty($errors) && !$is_admin) {
            $chk = $pdo->prepare('SELECT id FROM lowongan WHERE id = ? AND perusahaan_id = ?');
            $chk->execute([$lowongan_id, $pid]);
            if (!$chk->fetch()) {
                $errors[] = 'Lowongan tidak ditemukan atau tidak dalam lingkup Anda.';
            }
        }

        // Kuota check jika status langsung diterima
        if (empty($errors) && $status === 'diterima') {
            $ki = get_kuota_info($pdo, $lowongan_id);
            if ($ki['penuh']) {
                $errors[] = 'Kuota lowongan sudah penuh. Tidak bisa langsung menerima pelamar baru.';
            }
        }

        if (empty($errors)) {
            try {
                $stmt = $pdo->prepare(
                    'INSERT INTO seleksi
                     (lowongan_id, nama_pelamar, email_pelamar, no_hp, pendidikan, pesan_pengantar, status, processed_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute([
                    $lowongan_id,
                    $nama_pelamar,
                    $email_pelamar,
                    $no_hp       ?: null,
                    $pendidikan  ?: null,
                    $pesan_pengantar,
                    $status,
                    $status !== 'menunggu' ? $user_id : null,
                ]);
                set_flash('success', 'Pelamar berhasil ditambahkan.');
                header('Location: seleksi.php');
                exit;
            } catch (PDOException $e) {
                error_log('[seleksi.php] create error: ' . $e->getMessage());
                $errors[] = 'Terjadi kesalahan sistem.';
            }
        }
        $action = 'create';
    }
}

// ── DATA FETCH ─────────────────────────────────────────────────────────────────
$list          = [];
$detail        = null;
$lowongan_list = [];

try {
    if ($is_admin) {
        $lowongan_list = $pdo->query(
            'SELECT l.id, l.judul, p.nama AS perusahaan
             FROM   lowongan l
             LEFT JOIN perusahaan p ON p.id = l.perusahaan_id
             ORDER BY l.judul'
        )->fetchAll();
    } else {
        $stmt = $pdo->prepare(
            'SELECT l.id, l.judul, p.nama AS perusahaan
             FROM   lowongan l
             LEFT JOIN perusahaan p ON p.id = l.perusahaan_id
             WHERE  l.perusahaan_id = ?
             ORDER BY l.judul'
        );
        $stmt->execute([$pid]);
        $lowongan_list = $stmt->fetchAll();
    }
} catch (PDOException $e) {
    error_log('[seleksi.php] lowongan_list error: ' . $e->getMessage());
    $lowongan_list = [];
}

// ── LIST ──────────────────────────────────────────────────────────────────────
if ($action === 'list') {
    $search        = trim($_GET['q'] ?? '');
    $filter_status = $_GET['status'] ?? '';
    $filter_low    = isset($_GET['lowongan_id']) ? (int)$_GET['lowongan_id'] : 0;

    $params = [];
    $where  = ['1=1'];

    if (!$is_admin) {
        $where[]  = 'l.perusahaan_id = ?';
        $params[] = $pid;
    }
    if ($search !== '') {
        $where[]  = '(s.nama_pelamar LIKE ? OR s.email_pelamar LIKE ?)';
        $params[] = "%$search%";
        $params[] = "%$search%";
    }
    if ($filter_status !== '' && in_array($filter_status, ['menunggu','diterima','ditolak'], true)) {
        $where[]  = 's.status = ?';
        $params[] = $filter_status;
    }
    if ($filter_low > 0) {
        $where[]  = 's.lowongan_id = ?';
        $params[] = $filter_low;
    }

    try {
        // Sertakan kuota & count diterima per row untuk enforce UI
        $stmt = $pdo->prepare(
            'SELECT s.*,
                    l.judul         AS lowongan_judul,
                    l.perusahaan_id,
                    l.kuota         AS lowongan_kuota,
                    p.nama          AS nama_perusahaan,
                    (SELECT COUNT(*) FROM seleksi sx
                     WHERE sx.lowongan_id = s.lowongan_id
                       AND sx.status = \'diterima\') AS total_diterima
             FROM   seleksi s
             JOIN   lowongan l ON l.id = s.lowongan_id
             LEFT JOIN perusahaan p ON p.id = l.perusahaan_id
             WHERE  ' . implode(' AND ', $where) . '
             ORDER BY s.created_at DESC'
        );
        $stmt->execute($params);
        $list = $stmt->fetchAll();
    } catch (PDOException $e) {
        error_log('[seleksi.php] list error: ' . $e->getMessage());
        $list = [];
    }
}

// ── DETAIL ────────────────────────────────────────────────────────────────────
if ($action === 'detail' && $id > 0) {
    $params = [$id];
    $scope  = '';
    if (!$is_admin) {
        $scope    = ' AND l.perusahaan_id = ?';
        $params[] = $pid;
    }

    try {
        $stmt = $pdo->prepare(
            'SELECT s.*,
                    l.judul,
                    l.kuota         AS lowongan_kuota,
                    p.nama          AS perusahaan,
                    l.lokasi,
                    l.deskripsi,
                    l.kuota,
                    l.perusahaan_id,
                    u.name          AS processed_by_name,
                    (SELECT COUNT(*) FROM seleksi sx
                     WHERE sx.lowongan_id = s.lowongan_id
                       AND sx.status = \'diterima\') AS total_diterima
             FROM   seleksi s
             JOIN   lowongan l ON l.id = s.lowongan_id
             LEFT JOIN perusahaan p ON p.id = l.perusahaan_id
             LEFT JOIN user u ON u.id = s.processed_by
             WHERE  s.id = ?' . $scope
        );
        $stmt->execute($params);
        $detail = $stmt->fetch();
    } catch (PDOException $e) {
        error_log('[seleksi.php] detail error: ' . $e->getMessage());
        $detail = null;
    }

    if (!$detail) {
        set_flash('error', 'Data tidak ditemukan atau tidak dalam lingkup Anda.');
        header('Location: seleksi.php');
        exit;
    }

    // Hitung info kuota untuk detail view
    $detail_kuota_info = [
        'kuota'          => (int)$detail['lowongan_kuota'],
        'total_diterima' => (int)$detail['total_diterima'],
        'sisa'           => max(0, (int)$detail['lowongan_kuota'] - (int)$detail['total_diterima']),
        'penuh'          => ((int)$detail['total_diterima'] >= (int)$detail['lowongan_kuota']),
    ];
}

$page_title = 'Seleksi';
$active_nav = 'seleksi';
include 'partials/layout.php';
?>

<div class="max-w-7xl mx-auto">

  <!-- Header -->
  <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-8">
    <div>
      <h1 class="font-display text-3xl font-bold text-[var(--text)] mb-1">Seleksi Pelamar</h1>
      <?php if ($action === 'list'): ?>
      <p class="text-[var(--muted)] text-sm"><?= count($list) ?> pelamar ditemukan</p>
      <?php endif; ?>
    </div>
    <?php if ($action === 'list'): ?>
    <a href="seleksi.php?action=create"
       class="inline-flex items-center gap-2 bg-[var(--accent)] hover:bg-[var(--accent-dk)] text-white font-display font-bold px-5 py-2.5 rounded-xl text-sm transition-all active:scale-[.98]">
      <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/>
      </svg>
      Tambah Pelamar
    </a>
    <?php else: ?>
    <a href="seleksi.php" class="text-[var(--muted)] hover:text-[var(--text)] text-sm transition-colors">← Kembali ke daftar</a>
    <?php endif; ?>
  </div>

  <?php if (!empty($errors)): ?>
  <div class="mb-6 bg-red-50 border border-red-200 rounded-xl px-5 py-4 text-sm text-red-700 space-y-1">
    <?php foreach ($errors as $err): ?><p>• <?= e($err) ?></p><?php endforeach; ?>
  </div>
  <?php endif; ?>

  <?php if ($action === 'list'): ?>
  <!-- ── FILTERS ───────────────────────────────────────────────────────────── -->
  <form method="GET" class="mb-6 flex flex-wrap gap-3">
    <input type="hidden" name="action" value="list">
    <input type="text" name="q" value="<?= e($_GET['q'] ?? '') ?>"
      placeholder="Cari nama atau email pelamar…"
      class="flex-1 min-w-48 card border border-[var(--border)] text-[var(--text)] placeholder-[var(--muted)] rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-lt)] transition-all">
    <select name="status"
     class="bg-white border border-[var(--border)] text-[var(--text)] rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-[var(--accent)] transition-all">
      <option value="">Semua Status</option>
      <option value="menunggu" <?= ($_GET['status'] ?? '') === 'menunggu' ? 'selected' : '' ?>>Menunggu</option>
      <option value="diterima" <?= ($_GET['status'] ?? '') === 'diterima' ? 'selected' : '' ?>>Diterima</option>
      <option value="ditolak"  <?= ($_GET['status'] ?? '') === 'ditolak'  ? 'selected' : '' ?>>Ditolak</option>
    </select>
    <select name="lowongan_id"
     class="bg-white border border-[var(--border)] text-[var(--text)] rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-[var(--accent)] transition-all">
      <option value="">Semua Lowongan</option>
      <?php foreach ($lowongan_list as $lw): ?>
      <option value="<?= (int)$lw['id'] ?>" <?= (int)($_GET['lowongan_id'] ?? 0) === (int)$lw['id'] ? 'selected' : '' ?>>
        <?= e($lw['judul']) ?><?= $is_admin ? ' — ' . e($lw['perusahaan'] ?? '—') : '' ?>
      </option>
      <?php endforeach; ?>
    </select>
    <button type="submit"
      class="bg-[var(--surface2)] hover:bg-[var(--border)] text-[var(--text)] px-4 py-2.5 rounded-xl text-sm transition-colors">
      Filter
    </button>
    <?php if (!empty($_GET['q']) || !empty($_GET['status']) || !empty($_GET['lowongan_id'])): ?>
    <a href="seleksi.php"
      class="bg-[var(--surface2)] hover:bg-[var(--border)] text-[var(--muted)] px-4 py-2.5 rounded-xl text-sm transition-colors">
      Reset
    </a>
    <?php endif; ?>
  </form>

  <!-- ── TABLE ─────────────────────────────────────────────────────────────── -->
  <div class="bg-white border border-[var(--border)] rounded-2xl overflow-hidden">
    <?php if (empty($list)): ?>
    <div class="py-16 text-center text-[var(--muted)] text-sm">Tidak ada data pelamar.</div>
    <?php else: ?>
    <div class="overflow-x-auto">
      <table class="w-full text-sm">
        <thead>
          <tr class="border-b border-[var(--border)]">
            <th class="text-left text-xs font-medium text-[var(--muted)] px-6 py-3 uppercase tracking-wider">Pelamar</th>
            <th class="text-left text-xs font-medium text-[var(--muted)] px-6 py-3 uppercase tracking-wider hidden sm:table-cell">Posisi</th>
            <th class="text-left text-xs font-medium text-[var(--muted)] px-6 py-3 uppercase tracking-wider hidden md:table-cell">Pendidikan</th>
            <th class="text-left text-xs font-medium text-[var(--muted)] px-6 py-3 uppercase tracking-wider">Status</th>
            <th class="text-left text-xs font-medium text-[var(--muted)] px-6 py-3 uppercase tracking-wider hidden lg:table-cell">Tanggal</th>
            <th class="text-right text-xs font-medium text-[var(--muted)] px-6 py-3 uppercase tracking-wider">Aksi</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-[var(--border)]">
          <?php foreach ($list as $s):
            $kuota         = (int)$s['lowongan_kuota'];
            $total_diterima = (int)$s['total_diterima'];
            $kuota_penuh   = $total_diterima >= $kuota;
            // Dropdown dinonaktifkan jika: kuota penuh DAN status bukan 'diterima'
            // (yang sudah diterima tetap bisa diubah ke menunggu/ditolak)
            $is_locked     = $kuota_penuh && $s['status'] !== 'diterima';
          ?>
          <tr class="hover:bg-[var(--surface2)] transition-colors">
            <td class="px-6 py-4">
              <div class="font-medium text-[var(--text)]"><?= e($s['nama_pelamar']) ?></div>
              <div class="text-xs text-[var(--muted)]"><?= e($s['email_pelamar']) ?></div>
              <?php if ($s['no_hp']): ?>
              <div class="text-xs text-[var(--muted)]"><?= e($s['no_hp']) ?></div>
              <?php endif; ?>
            </td>
            <td class="px-6 py-4 hidden sm:table-cell">
              <div class="text-[var(--text)]"><?= e($s['lowongan_judul']) ?></div>
              <?php if ($is_admin): ?>
              <div class="text-xs text-[var(--muted)]"><?= e($s['nama_perusahaan'] ?? '—') ?></div>
              <?php endif; ?>
              <?php if ($kuota_penuh): ?>
              <span class="inline-flex items-center gap-1 mt-1 text-xs font-medium text-rose-600 bg-rose-50 border border-rose-200 rounded-full px-2 py-0.5">
                <svg class="w-3 h-3" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"/></svg>
                Kuota Penuh (<?= $total_diterima ?>/<?= $kuota ?>)
              </span>
              <?php else: ?>
              <span class="inline-flex items-center gap-1 mt-1 text-xs text-[var(--muted)]">
                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                <?= $total_diterima ?>/<?= $kuota ?> diterima
              </span>
              <?php endif; ?>
            </td>
            <td class="px-6 py-4 text-[var(--muted)] hidden md:table-cell">
              <?= e($s['pendidikan'] ?? '—') ?>
            </td>
            <td class="px-6 py-4">
              <?php if ($is_locked): ?>
              <!-- Kuota penuh & status bukan diterima: tampilkan badge saja, tidak bisa diubah -->
              <div class="relative group inline-block">
                <span class="inline-flex items-center gap-1.5 text-xs font-medium rounded-full px-3 py-1 bg-rose-50 text-rose-600 border border-rose-200 cursor-not-allowed">
                  ❌ <?= e(ucfirst($s['status'])) ?>
                </span>
                <!-- Tooltip -->
                <div class="absolute bottom-full left-1/2 -translate-x-1/2 mb-2 hidden group-hover:block z-10 whitespace-nowrap
                            bg-slate-800 text-white text-xs rounded-lg px-3 py-1.5 shadow-lg pointer-events-none">
                  Kuota lowongan sudah penuh
                  <div class="absolute top-full left-1/2 -translate-x-1/2 border-4 border-transparent border-t-slate-800"></div>
                </div>
              </div>
              <?php else: ?>
              <!-- Normal: dropdown aktif -->
              <form method="POST" onchange="this.submit()">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action"     value="update_status">
                <input type="hidden" name="id"         value="<?= (int)$s['id'] ?>">
                <select name="status"
                  class="text-xs font-medium rounded-full px-3 py-1 border-0 outline-none cursor-pointer <?= status_badge($s['status']) ?>"
                  style="appearance:none">
                  <option value="menunggu" <?= $s['status'] === 'menunggu' ? 'selected' : '' ?>>⏳ Menunggu</option>
                  <option value="diterima" <?= $s['status'] === 'diterima' ? 'selected' : '' ?>>✅ Diterima</option>
                  <option value="ditolak"  <?= $s['status'] === 'ditolak'  ? 'selected' : '' ?>>❌ Ditolak</option>
                </select>
              </form>
              <?php endif; ?>
            </td>
            <td class="px-6 py-4 text-[var(--muted)] text-xs hidden lg:table-cell">
              <?= e(date('d M Y', strtotime($s['created_at']))) ?>
            </td>
            <td class="px-6 py-4">
              <div class="flex items-center justify-end gap-2">
                <a href="seleksi.php?action=detail&id=<?= (int)$s['id'] ?>"
                   class="text-xs text-[var(--accent)] hover:text-[var(--accent-dk)] font-medium transition-colors px-2 py-1 rounded-lg hover:bg-[var(--accent-lt)]">
                  Detail
                </a>
                <?php if ($is_admin): ?>
                <form method="POST" onsubmit="return confirmDelete('<?= e(addslashes($s['nama_pelamar'])) ?>')">
                  <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                  <input type="hidden" name="action"     value="delete">
                  <input type="hidden" name="id"         value="<?= (int)$s['id'] ?>">
                  <button type="submit"
                    class="text-xs text-red-600 hover:text-red-700 font-medium transition-colors px-2 py-1 rounded-lg hover:bg-red-50">
                    Hapus
                  </button>
                </form>
                <?php endif; ?>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>

  <?php elseif ($action === 'detail' && $detail): ?>
  <?php
    $ki       = $detail_kuota_info;
    $is_penuh = $ki['penuh'];
    // Bisa ubah status jika: bukan penuh, ATAU sudah diterima (boleh di-undo)
    $can_update = !$is_penuh || $detail['status'] === 'diterima';
  ?>
  <!-- ── DETAIL VIEW ───────────────────────────────────────────────────────── -->
  <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

    <!-- Left: Info Pelamar + Update Status -->
    <div class="lg:col-span-2 space-y-6">
      <div class="bg-white border border-[var(--border)] rounded-2xl p-6">
        <div class="flex items-start justify-between mb-6">
          <div>
            <h2 class="font-display text-xl font-bold text-[var(--text)] mb-1"><?= e($detail['nama_pelamar']) ?></h2>
            <p class="text-[var(--muted)] text-sm"><?= e($detail['email_pelamar']) ?></p>
            <?php if ($detail['no_hp']): ?>
            <p class="text-[var(--muted)] text-sm"><?= e($detail['no_hp']) ?></p>
            <?php endif; ?>
          </div>
          <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium <?= status_badge($detail['status']) ?>">
            <?= e(ucfirst($detail['status'])) ?>
          </span>
        </div>

        <?php if ($detail['pendidikan']): ?>
        <div class="mb-4">
          <p class="text-xs text-[var(--muted)] uppercase tracking-wider mb-1">Pendidikan</p>
          <p class="text-[var(--text)] text-sm"><?= e($detail['pendidikan']) ?></p>
        </div>
        <?php endif; ?>

        <?php if (!empty($detail['cv_file'])): ?>
        <div class="mb-4">
          <p class="text-xs text-[var(--muted)] uppercase tracking-wider mb-2">File CV</p>
          <button type="button"
            onclick="openPdfModal('<?= e(addslashes($detail['cv_file'])) ?>')"
            class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-medium bg-red-50 text-red-600 border border-red-200 hover:bg-rose-500/20 transition-colors cursor-pointer">
            <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20">
              <path fill-rule="evenodd" d="M4 4a2 2 0 012-2h4.586A2 2 0 0112 2.586L15.414 6A2 2 0 0116 7.414V16a2 2 0 01-2 2H6a2 2 0 01-2-2V4zm2 6a1 1 0 011-1h6a1 1 0 110 2H7a1 1 0 01-1-1zm1 3a1 1 0 100 2h6a1 1 0 100-2H7z" clip-rule="evenodd"/>
            </svg>
            Lihat File CV (PDF)
          </button>
        </div>
        <?php endif; ?>

        <div>
          <p class="text-xs text-[var(--muted)] uppercase tracking-wider mb-2">Surat Pengantar</p>
          <div class="bg-[var(--surface2)] rounded-xl px-5 py-4 text-[var(--text)] text-sm leading-relaxed whitespace-pre-wrap">
            <?= $detail['pesan_pengantar'] !== ''
                ? e($detail['pesan_pengantar'])
                : '<span class="text-[var(--muted)] italic">Tidak ada pesan pengantar.</span>' ?>
          </div>
        </div>
      </div>

      <!-- Update Status -->
      <div class="bg-white border border-[var(--border)] rounded-2xl p-6">
        <div class="flex items-center justify-between mb-4">
          <h3 class="font-display font-bold text-[var(--text)]">Perbarui Status</h3>
          <!-- Kuota meter -->
          <div class="text-right">
            <p class="text-xs text-[var(--muted)] mb-1">
              Kuota: <span class="font-semibold <?= $is_penuh ? 'text-rose-600' : 'text-emerald-600' ?>">
                <?= $ki['total_diterima'] ?>/<?= $ki['kuota'] ?>
              </span>
            </p>
            <div class="w-28 h-1.5 bg-[var(--surface2)] rounded-full overflow-hidden">
              <?php $pct = $ki['kuota'] > 0 ? min(100, round($ki['total_diterima'] / $ki['kuota'] * 100)) : 100; ?>
              <div class="h-full rounded-full transition-all <?= $is_penuh ? 'bg-rose-500' : 'bg-emerald-500' ?>"
                   style="width:<?= $pct ?>%"></div>
            </div>
          </div>
        </div>

        <?php if ($is_penuh && $detail['status'] !== 'diterima'): ?>
        <!-- Banner kuota penuh -->
        <div class="mb-4 flex items-start gap-3 bg-rose-50 border border-rose-200 rounded-xl px-4 py-3 text-sm text-rose-700">
          <svg class="w-4 h-4 mt-0.5 shrink-0" fill="currentColor" viewBox="0 0 20 20">
            <path fill-rule="evenodd" d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z" clip-rule="evenodd"/>
          </svg>
          <div>
            <p class="font-semibold">Kuota lowongan sudah penuh</p>
            <p class="text-xs mt-0.5 text-rose-600">
              <?= $ki['total_diterima'] ?> dari <?= $ki['kuota'] ?> posisi telah terisi.
              Status pelamar ini tidak dapat diubah menjadi <em>Diterima</em>.
            </p>
          </div>
        </div>
        <?php endif; ?>

        <?php if ($can_update): ?>
        <form method="POST" class="flex flex-wrap gap-3">
          <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="action"     value="update_status">
          <input type="hidden" name="id"         value="<?= (int)$detail['id'] ?>">
          <input type="hidden" name="ref"        value="<?= (int)$detail['id'] ?>">
          <?php
          $status_btns = [
              'menunggu' => ['⏳', 'Menunggu', 'bg-amber-50 hover:bg-amber-100 text-amber-700 border-amber-200'],
              'diterima' => ['✅', 'Terima',   'bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border-emerald-200'],
              'ditolak'  => ['❌', 'Tolak',    'bg-rose-50 hover:bg-rose-100 text-rose-700 border-rose-200'],
          ];
          foreach ($status_btns as $st => [$icon, $label, $cls]):
            // Tombol "Terima" di-disable jika kuota penuh dan status saat ini bukan diterima
            $btn_disabled = ($st === 'diterima' && $is_penuh && $detail['status'] !== 'diterima');
          ?>
          <button type="submit" name="status" value="<?= $st ?>"
            <?= $btn_disabled ? 'disabled' : '' ?>
            class="flex items-center gap-2 px-4 py-2.5 rounded-xl text-sm font-medium border transition-all
                   <?= $cls ?>
                   <?= $detail['status'] === $st ? 'ring-2 ring-[var(--border)]' : '' ?>
                   <?= $btn_disabled ? 'opacity-40 cursor-not-allowed pointer-events-none' : '' ?>">
            <?= $icon ?> <?= $label ?>
          </button>
          <?php endforeach; ?>
        </form>
        <?php else: ?>
        <!-- Semua tombol dinonaktifkan -->
        <div class="flex flex-wrap gap-3">
          <?php foreach ($status_btns as $st => [$icon, $label, $cls]): ?>
          <button disabled
            class="flex items-center gap-2 px-4 py-2.5 rounded-xl text-sm font-medium border opacity-40 cursor-not-allowed <?= $cls ?>">
            <?= $icon ?> <?= $label ?>
          </button>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <?php if ($detail['processed_by_name']): ?>
        <p class="mt-3 text-xs text-[var(--muted)]">
          Diproses oleh: <?= e($detail['processed_by_name']) ?>
        </p>
        <?php endif; ?>
      </div>
    </div>

    <!-- Right: Info Lowongan -->
    <div class="space-y-4">
      <div class="bg-white border border-[var(--border)] rounded-2xl p-6">
        <h3 class="font-display font-bold text-[var(--text)] mb-4">Info Lowongan</h3>
        <div class="space-y-3">
          <div>
            <p class="text-xs text-[var(--muted)] uppercase tracking-wider mb-0.5">Posisi</p>
            <p class="text-[var(--text)] text-sm font-medium"><?= e($detail['judul']) ?></p>
          </div>
          <div>
            <p class="text-xs text-[var(--muted)] uppercase tracking-wider mb-0.5">Perusahaan</p>
            <p class="text-[var(--text)] text-sm"><?= e($detail['perusahaan'] ?? '—') ?></p>
          </div>
          <div>
            <p class="text-xs text-[var(--muted)] uppercase tracking-wider mb-0.5">Lokasi</p>
            <p class="text-[var(--text)] text-sm"><?= e($detail['lokasi']) ?></p>
          </div>
          <div>
            <p class="text-xs text-[var(--muted)] uppercase tracking-wider mb-0.5">Kuota</p>
            <!-- Progress kuota di sidebar -->
            <div class="flex items-center gap-2">
              <p class="text-[var(--text)] text-sm font-medium <?= $is_penuh ? 'text-rose-600' : '' ?>">
                <?= $ki['total_diterima'] ?>/<?= $ki['kuota'] ?> orang
              </p>
              <?php if ($is_penuh): ?>
              <span class="text-xs bg-rose-100 text-rose-600 border border-rose-200 rounded-full px-2 py-0.5 font-medium">Penuh</span>
              <?php else: ?>
              <span class="text-xs bg-emerald-50 text-emerald-600 border border-emerald-200 rounded-full px-2 py-0.5">Sisa <?= $ki['sisa'] ?></span>
              <?php endif; ?>
            </div>
            <div class="mt-1.5 w-full h-1.5 bg-[var(--surface2)] rounded-full overflow-hidden">
              <div class="h-full rounded-full <?= $is_penuh ? 'bg-rose-500' : 'bg-emerald-500' ?>"
                   style="width:<?= $pct ?>%"></div>
            </div>
          </div>
          <div>
            <p class="text-xs text-[var(--muted)] uppercase tracking-wider mb-0.5">Tanggal Lamaran</p>
            <p class="text-[var(--text)] text-sm"><?= e(date('d M Y, H:i', strtotime($detail['created_at']))) ?></p>
          </div>
        </div>
      </div>

      <div class="bg-white border border-[var(--border)] rounded-2xl p-6">
        <h3 class="font-display font-bold text-[var(--text)] mb-3 text-sm">Deskripsi Lowongan</h3>
        <p class="text-[var(--muted)] text-xs leading-relaxed whitespace-pre-wrap"><?= e($detail['deskripsi']) ?></p>
      </div>
    </div>
  </div>

  <?php elseif ($action === 'create'): ?>
  <!-- ── CREATE FORM ────────────────────────────────────────────────────────── -->
  <div class="max-w-2xl card border border-[var(--border)] rounded-2xl p-6 lg:p-8">
    <h2 class="font-display text-xl font-bold text-[var(--text)] mb-6">Tambah Pelamar</h2>
    <form method="POST" action="seleksi.php" novalidate class="space-y-5">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action"     value="create">

      <div>
        <label class="block text-xs font-medium text-[var(--muted)] uppercase tracking-wider mb-2">
          Lowongan <span class="text-rose-400">*</span>
        </label>
        <select name="lowongan_id" required
          class="w-full bg-[var(--surface2)] border border-[var(--border)] text-[var(--text)] rounded-xl px-4 py-3 text-sm focus:outline-none focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-lt)] transition-all">
          <option value="">— Pilih Lowongan —</option>
          <?php foreach ($lowongan_list as $lw): ?>
          <option value="<?= (int)$lw['id'] ?>" <?= (int)($_POST['lowongan_id'] ?? 0) === (int)$lw['id'] ? 'selected' : '' ?>>
            <?= e($lw['judul']) ?><?= $is_admin ? ' — ' . e($lw['perusahaan'] ?? '—') : '' ?>
          </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
        <div>
          <label class="block text-xs font-medium text-[var(--muted)] uppercase tracking-wider mb-2">
            Nama Pelamar <span class="text-rose-400">*</span>
          </label>
          <input type="text" name="nama_pelamar" value="<?= e($_POST['nama_pelamar'] ?? '') ?>" required
            placeholder="John Doe"
            class="w-full bg-[var(--surface2)] border border-[var(--border)] text-[var(--text)] placeholder-[var(--muted)] rounded-xl px-4 py-3 text-sm focus:outline-none focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-lt)] transition-all">
        </div>
        <div>
          <label class="block text-xs font-medium text-[var(--muted)] uppercase tracking-wider mb-2">
            Email <span class="text-rose-400">*</span>
          </label>
          <input type="email" name="email_pelamar" value="<?= e($_POST['email_pelamar'] ?? '') ?>" required
            placeholder="john@email.com"
            class="w-full bg-[var(--surface2)] border border-[var(--border)] text-[var(--text)] placeholder-[var(--muted)] rounded-xl px-4 py-3 text-sm focus:outline-none focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-lt)] transition-all">
        </div>
        <div>
          <label class="block text-xs font-medium text-[var(--muted)] uppercase tracking-wider mb-2">No. HP</label>
          <input type="text" name="no_hp" value="<?= e($_POST['no_hp'] ?? '') ?>"
            placeholder="08xxxxxxxxxx"
            class="w-full bg-[var(--surface2)] border border-[var(--border)] text-[var(--text)] placeholder-[var(--muted)] rounded-xl px-4 py-3 text-sm focus:outline-none focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-lt)] transition-all">
        </div>
        <div>
          <label class="block text-xs font-medium text-[var(--muted)] uppercase tracking-wider mb-2">Pendidikan</label>
          <select name="pendidikan"
            class="w-full bg-[var(--surface2)] border border-[var(--border)] text-[var(--text)] rounded-xl px-4 py-3 text-sm focus:outline-none focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-lt)] transition-all">
            <option value="">— Pilih —</option>
            <?php foreach (['SMA/SMK','D1','D2','D3','D4','S1','S2','S3'] as $p): ?>
            <option value="<?= $p ?>" <?= ($_POST['pendidikan'] ?? '') === $p ? 'selected' : '' ?>><?= $p ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <div>
        <label class="block text-xs font-medium text-[var(--muted)] uppercase tracking-wider mb-2">Status Awal</label>
        <select name="status"
          class="w-full bg-[var(--surface2)] border border-[var(--border)] text-[var(--text)] rounded-xl px-4 py-3 text-sm focus:outline-none focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-lt)] transition-all">
          <option value="menunggu" <?= ($_POST['status'] ?? 'menunggu') === 'menunggu' ? 'selected' : '' ?>>⏳ Menunggu</option>
          <option value="diterima" <?= ($_POST['status'] ?? '') === 'diterima' ? 'selected' : '' ?>>✅ Diterima</option>
          <option value="ditolak"  <?= ($_POST['status'] ?? '') === 'ditolak'  ? 'selected' : '' ?>>❌ Ditolak</option>
        </select>
      </div>

      <div>
        <label class="block text-xs font-medium text-[var(--muted)] uppercase tracking-wider mb-2">Surat Pengantar / Cover Letter</label>
        <textarea name="pesan_pengantar" rows="5" placeholder="Tuliskan surat pengantar di sini…"
          class="w-full bg-[var(--surface2)] border border-[var(--border)] text-[var(--text)] placeholder-[var(--muted)] rounded-xl px-4 py-3 text-sm focus:outline-none focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-lt)] transition-all resize-y"><?= e($_POST['pesan_pengantar'] ?? '') ?></textarea>
      </div>

      <div class="flex gap-3 pt-2">
        <button type="submit"
          class="flex-1 bg-[var(--accent)] hover:bg-[var(--accent-dk)] text-white font-display font-bold py-3 rounded-xl text-sm transition-all active:scale-[.98]">
          Tambahkan Pelamar
        </button>
        <a href="seleksi.php"
          class="px-5 py-3 bg-[var(--surface2)] hover:bg-[var(--border)] text-[var(--text)] rounded-xl text-sm transition-colors text-center">
          Batal
        </a>
      </div>
    </form>
  </div>
  <?php endif; ?>

</div>

<!-- PDF MODAL -->
<div id="pdf-modal"
  class="fixed inset-0 z-50 hidden"
  style="background:rgba(15,23,42,0.85); backdrop-filter:blur(4px);"
  onclick="closePdfModal(event)">
  <div class="absolute inset-4 sm:inset-6 lg:inset-10 flex flex-col rounded-2xl overflow-hidden shadow-2xl"
       style="background:#1e293b; border:1px solid rgba(255,255,255,0.1);"
       onclick="event.stopPropagation()">
    <div class="flex items-center justify-between px-5 py-3 shrink-0"
         style="border-bottom:1px solid rgba(255,255,255,0.1)">
      <div class="flex items-center gap-2">
        <svg class="w-4 h-4 text-red-400" fill="currentColor" viewBox="0 0 20 20">
          <path fill-rule="evenodd" d="M4 4a2 2 0 012-2h4.586A2 2 0 0112 2.586L15.414 6A2 2 0 0116 7.414V16a2 2 0 01-2 2H6a2 2 0 01-2-2V4zm2 6a1 1 0 011-1h6a1 1 0 110 2H7a1 1 0 01-1-1zm1 3a1 1 0 100 2h6a1 1 0 100-2H7z" clip-rule="evenodd"/>
        </svg>
        <span class="text-sm font-semibold" style="color:#e2e8f0">File CV</span>
      </div>
      <div class="flex items-center gap-2">
        <a id="pdf-download-link" href="#" download
           class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-medium transition-colors"
           style="background:rgba(255,255,255,0.08);color:#94a3b8;border:1px solid rgba(255,255,255,0.1);"
           onmouseover="this.style.background='rgba(255,255,255,0.15)'"
           onmouseout="this.style.background='rgba(255,255,255,0.08)'">
          <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
          </svg>
          Download
        </a>
        <button onclick="closePdfModal()"
          class="w-8 h-8 rounded-lg flex items-center justify-center transition-colors text-sm font-bold"
          style="background:rgba(255,255,255,0.08);color:#94a3b8;border:1px solid rgba(255,255,255,0.1);"
          onmouseover="this.style.background='rgba(220,38,38,0.3)';this.style.color='#fca5a5'"
          onmouseout="this.style.background='rgba(255,255,255,0.08)';this.style.color='#94a3b8'">
          ✕
        </button>
      </div>
    </div>
    <div class="flex-1 relative" style="background:#0f172a">
      <div id="pdf-loading"
           class="absolute inset-0 flex flex-col items-center justify-center gap-3"
           style="color:#64748b">
        <svg class="w-8 h-8 animate-spin" fill="none" viewBox="0 0 24 24">
          <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
          <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/>
        </svg>
        <span class="text-sm">Memuat PDF…</span>
      </div>
      <iframe id="pdf-iframe" src="" class="w-full h-full border-0" style="display:none"
        onload="document.getElementById('pdf-loading').style.display='none'; this.style.display='block'">
      </iframe>
    </div>
  </div>
</div>

<?php
$extra_script = <<<'JS'
<script>
function confirmDelete(n) {
    return confirm('Hapus data pelamar "' + n + '"?');
}
function openPdfModal(url) {
    var modal   = document.getElementById('pdf-modal');
    var iframe  = document.getElementById('pdf-iframe');
    var loading = document.getElementById('pdf-loading');
    var dlLink  = document.getElementById('pdf-download-link');
    iframe.style.display = 'none';
    loading.style.display = 'flex';
    iframe.src = '';
    iframe.src = url;
    dlLink.href = url;
    modal.classList.remove('hidden');
    document.body.style.overflow = 'hidden';
}
function closePdfModal(e) {
    if (e && e.target !== document.getElementById('pdf-modal')) return;
    var modal  = document.getElementById('pdf-modal');
    var iframe = document.getElementById('pdf-iframe');
    modal.classList.add('hidden');
    document.body.style.overflow = '';
    iframe.src = '';
}
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        var modal = document.getElementById('pdf-modal');
        if (!modal.classList.contains('hidden')) {
            document.getElementById('pdf-iframe').src = '';
            modal.classList.add('hidden');
            document.body.style.overflow = '';
        }
    }
});
</script>
JS;

include 'partials/layout_end.php';
?>