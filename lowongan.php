<?php
// lowongan.php — CRUD Lowongan (admin & admin_perusahaan)
require_once 'config.php';
require_role(['admin', 'admin_perusahaan']);

$pdo      = get_db();
$errors   = [];
$action   = $_GET['action'] ?? 'list';
$id       = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$role     = $_SESSION['user_role'];
$pid      = isset($_SESSION['user_perusahaan_id']) ? (int)$_SESSION['user_perusahaan_id'] : 0;
$user_id  = (int)$_SESSION['user_id'];
$is_admin = $role === 'admin';

// Guard: admin_perusahaan wajib punya perusahaan_id
if (!$is_admin && $pid <= 0) {
    session_destroy();
    header('Location: login.php?err=session');
    exit;
}

// ── POST HANDLERS ──────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        set_flash('error', 'Token keamanan tidak valid.');
        header('Location: lowongan.php');
        exit;
    }

    $post_action = $_POST['action'] ?? '';

    // ── DELETE ─────────────────────────────────────────────────────────────────
    if ($post_action === 'delete') {
        $del_id = (int)($_POST['id'] ?? 0);
        if ($del_id <= 0) {
            set_flash('error', 'ID tidak valid.');
            header('Location: lowongan.php');
            exit;
        }
        try {
            if ($is_admin) {
                $stmt = $pdo->prepare('DELETE FROM lowongan WHERE id = ?');
                $stmt->execute([$del_id]);
            } else {
                // Scope check: hanya hapus jika milik perusahaan sendiri
                $stmt = $pdo->prepare('DELETE FROM lowongan WHERE id = ? AND perusahaan_id = ?');
                $stmt->execute([$del_id, $pid]);
            }
            if ($stmt->rowCount() === 0) {
                set_flash('error', 'Data tidak ditemukan atau tidak dalam lingkup Anda.');
            } else {
                set_flash('success', 'Lowongan berhasil dihapus.');
            }
        } catch (PDOException $e) {
            error_log('[lowongan.php] delete: ' . $e->getMessage());
            set_flash('error', 'Gagal menghapus. Pastikan tidak ada pelamar terkait, atau hapus data seleksi terlebih dahulu.');
        }
        header('Location: lowongan.php');
        exit;
    }

    // ── CREATE / EDIT ──────────────────────────────────────────────────────────
    if (in_array($post_action, ['create', 'edit'], true)) {
        $judul        = trim($_POST['judul'] ?? '');
        $lokasi       = trim($_POST['lokasi'] ?? '');
        $deskripsi    = trim($_POST['deskripsi'] ?? '');
        $kuota        = (int)($_POST['kuota'] ?? 0);
        $edit_id      = (int)($_POST['edit_id'] ?? 0);

        // Admin bisa pilih perusahaan, admin_perusahaan terkunci ke pid-nya
        $target_pid   = $is_admin ? (int)($_POST['perusahaan_id'] ?? 0) : $pid;

        if ($judul === '')     $errors[] = 'Judul lowongan wajib diisi.';
        if ($lokasi === '')    $errors[] = 'Lokasi wajib diisi.';
        if ($deskripsi === '') $errors[] = 'Deskripsi wajib diisi.';
        if ($kuota <= 0)       $errors[] = 'Kuota harus lebih dari 0.';
        if ($is_admin && $target_pid <= 0) $errors[] = 'Perusahaan wajib dipilih.';

        if (empty($errors)) {
            try {
                if ($post_action === 'create') {
                    $stmt = $pdo->prepare(
                        'INSERT INTO lowongan (perusahaan_id, created_by, judul, lokasi, deskripsi, kuota)
                         VALUES (?, ?, ?, ?, ?, ?)'
                    );
                    $stmt->execute([$target_pid, $user_id, $judul, $lokasi, $deskripsi, $kuota]);
                    set_flash('success', 'Lowongan berhasil ditambahkan.');
                } else {
                    if ($is_admin) {
                        $stmt = $pdo->prepare(
                            'UPDATE lowongan SET perusahaan_id=?, judul=?, lokasi=?, deskripsi=?, kuota=?
                             WHERE id=?'
                        );
                        $stmt->execute([$target_pid, $judul, $lokasi, $deskripsi, $kuota, $edit_id]);
                    } else {
                        $stmt = $pdo->prepare(
                            'UPDATE lowongan SET judul=?, lokasi=?, deskripsi=?, kuota=?
                             WHERE id=? AND perusahaan_id=?'
                        );
                        $stmt->execute([$judul, $lokasi, $deskripsi, $kuota, $edit_id, $pid]);
                    }
                    if ($stmt->rowCount() === 0) {
                        $errors[] = 'Data tidak ditemukan atau tidak dalam lingkup Anda.';
                    } else {
                        set_flash('success', 'Lowongan berhasil diperbarui.');
                        header('Location: lowongan.php');
                        exit;
                    }
                }
                if (empty($errors)) {
                    header('Location: lowongan.php');
                    exit;
                }
            } catch (PDOException $e) {
                error_log('[lowongan.php] save: ' . $e->getMessage());
                $errors[] = 'Terjadi kesalahan sistem.';
            }
        }

        $action = $post_action === 'create' ? 'create' : 'edit';
        if ($post_action === 'edit') $id = $edit_id;
    }
}

// ── DATA FETCH ─────────────────────────────────────────────────────────────────
$list            = [];
$edit_data       = null;
$perusahaan_list = [];

if ($is_admin) {
    $perusahaan_list = $pdo->query('SELECT id, nama FROM perusahaan ORDER BY nama')->fetchAll();
}

// ── LIST ──────────────────────────────────────────────────────────────────────
if ($action === 'list') {
    $search     = trim($_GET['q'] ?? '');
    $filter_pid = isset($_GET['perusahaan_id']) ? (int)$_GET['perusahaan_id'] : 0;

    $where  = ['1=1'];
    $params = [];

    if (!$is_admin) {
        $where[]  = 'l.perusahaan_id = ?';
        $params[] = $pid;
    } elseif ($filter_pid > 0) {
        $where[]  = 'l.perusahaan_id = ?';
        $params[] = $filter_pid;
    }

    if ($search !== '') {
        $where[]  = '(l.judul LIKE ? OR l.lokasi LIKE ?)';
        $params[] = "%$search%";
        $params[] = "%$search%";
    }

    try {
        $stmt = $pdo->prepare(
            'SELECT l.*,
                    p.nama        AS nama_perusahaan,
                    u.name        AS created_by_name,
                    COUNT(s.id)   AS jumlah_pelamar
             FROM   lowongan     l
             LEFT JOIN perusahaan p ON p.id = l.perusahaan_id
             LEFT JOIN user       u ON u.id = l.created_by
             LEFT JOIN seleksi    s ON s.lowongan_id = l.id
             WHERE  ' . implode(' AND ', $where) . '
             GROUP BY l.id
             ORDER BY l.created_at DESC'
        );
        $stmt->execute($params);
        $list = $stmt->fetchAll();
    } catch (PDOException $e) {
        error_log('[lowongan.php] list: ' . $e->getMessage());
        $list = [];
    }
}

// ── EDIT PREFILL ──────────────────────────────────────────────────────────────
if ($action === 'edit' && $id > 0 && empty($errors)) {
    try {
        if ($is_admin) {
            $stmt = $pdo->prepare('SELECT * FROM lowongan WHERE id = ?');
            $stmt->execute([$id]);
        } else {
            $stmt = $pdo->prepare('SELECT * FROM lowongan WHERE id = ? AND perusahaan_id = ?');
            $stmt->execute([$id, $pid]);
        }
        $edit_data = $stmt->fetch();
    } catch (PDOException $e) {
        $edit_data = null;
    }

    if (!$edit_data) {
        set_flash('error', 'Lowongan tidak ditemukan atau tidak dalam lingkup Anda.');
        header('Location: lowongan.php');
        exit;
    }
}

// Pre-fill on validation error
if (!empty($errors) && in_array($action, ['create', 'edit'])) {
    $edit_data = [
        'id'           => (int)($_POST['edit_id'] ?? 0),
        'judul'        => $_POST['judul'] ?? '',
        'lokasi'       => $_POST['lokasi'] ?? '',
        'deskripsi'    => $_POST['deskripsi'] ?? '',
        'kuota'        => $_POST['kuota'] ?? '',
        'perusahaan_id'=> $_POST['perusahaan_id'] ?? '',
    ];
}

$page_title = 'Lowongan';
$active_nav = 'lowongan';
include 'partials/layout.php';
?>

<div class="max-w-7xl mx-auto">

  <!-- Header -->
  <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-8">
    <div>
      <h1 style="font-size:1.75rem;font-weight:800;color:var(--text);margin-bottom:4px">Lowongan</h1>
      <?php if ($action === 'list'): ?>
      <p style="color:var(--muted);font-size:.875rem"><?= count($list) ?> lowongan tersedia</p>
      <?php endif; ?>
    </div>
    <?php if ($action === 'list'): ?>
    <a href="lowongan.php?action=create"
       style="background:var(--accent);color:#fff;font-weight:700;border-radius:12px;padding:10px 20px;font-size:.875rem;text-decoration:none;display:inline-flex;align-items:center;gap:8px;transition:all .15s"
       onmouseover="this.style.background='var(--accent-dk)'" onmouseout="this.style.background='var(--accent)'">
      <svg style="width:16px;height:16px" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/>
      </svg>
      Tambah Lowongan
    </a>
    <?php else: ?>
    <a href="lowongan.php" style="color:var(--muted);font-size:.875rem;text-decoration:none" onmouseover="this.style.color='var(--text)'" onmouseout="this.style.color='var(--muted)'">← Kembali ke daftar</a>
    <?php endif; ?>
  </div>

  <!-- Error box -->
  <?php if (!empty($errors)): ?>
  <div style="background:#fef2f2;border:1px solid #fecaca;border-radius:12px;padding:16px 20px;margin-bottom:24px;color:#b91c1c;font-size:.875rem">
    <?php foreach ($errors as $err): ?><p style="margin:2px 0">• <?= e($err) ?></p><?php endforeach; ?>
  </div>
  <?php endif; ?>

  <?php if ($action === 'list'): ?>

  <!-- ── FILTERS ────────────────────────────────────────────────────────────── -->
  <form method="GET" style="display:flex;flex-wrap:wrap;gap:10px;margin-bottom:24px">
    <input type="hidden" name="action" value="list">
    <input type="text" name="q" value="<?= e($_GET['q'] ?? '') ?>"
      placeholder="Cari judul atau lokasi…"
      style="flex:1;min-width:220px;padding:10px 16px;font-size:.875rem;font-family:inherit">
    <?php if ($is_admin): ?>
    <select name="perusahaan_id" style="padding:10px 16px;font-size:.875rem;font-family:inherit;min-width:160px">
      <option value="">Semua Perusahaan</option>
      <?php foreach ($perusahaan_list as $p): ?>
      <option value="<?= (int)$p['id'] ?>" <?= (int)($_GET['perusahaan_id'] ?? 0) === (int)$p['id'] ? 'selected' : '' ?>>
        <?= e($p['nama']) ?>
      </option>
      <?php endforeach; ?>
    </select>
    <?php endif; ?>
    <button type="submit"
      style="padding:10px 18px;font-size:.875rem;font-weight:600;background:var(--surface2);border:1px solid var(--border);color:var(--text);border-radius:10px;cursor:pointer;font-family:inherit"
      onmouseover="this.style.background='var(--border)'" onmouseout="this.style.background='var(--surface2)'">
      Filter
    </button>
    <?php if (!empty($_GET['q']) || !empty($_GET['perusahaan_id'])): ?>
    <a href="lowongan.php"
      style="padding:10px 18px;font-size:.875rem;background:var(--surface2);border:1px solid var(--border);color:var(--muted);border-radius:10px;text-decoration:none;display:inline-flex;align-items:center">
      Reset
    </a>
    <?php endif; ?>
  </form>

  <!-- ── TABLE ─────────────────────────────────────────────────────────────── -->
  <div style="background:var(--surface);border:1px solid var(--border);border-radius:16px;overflow:hidden;box-shadow:0 1px 4px rgba(26,43,60,.06)">
    <?php if (empty($list)): ?>
    <div style="padding:64px 24px;text-align:center;color:var(--muted);font-size:.875rem">Tidak ada lowongan.</div>
    <?php else: ?>
    <div style="overflow-x:auto">
      <table style="width:100%;border-collapse:collapse;font-size:.875rem">
        <thead>
          <tr style="background:var(--surface2)">
            <th style="text-align:left;font-size:.7rem;font-weight:600;color:var(--muted);padding:12px 24px;text-transform:uppercase;letter-spacing:.06em">Judul</th>
            <?php if ($is_admin): ?>
            <th style="text-align:left;font-size:.7rem;font-weight:600;color:var(--muted);padding:12px 24px;text-transform:uppercase;letter-spacing:.06em">Perusahaan</th>
            <?php endif; ?>
            <th style="text-align:left;font-size:.7rem;font-weight:600;color:var(--muted);padding:12px 24px;text-transform:uppercase;letter-spacing:.06em">Lokasi</th>
            <th style="text-align:left;font-size:.7rem;font-weight:600;color:var(--muted);padding:12px 24px;text-transform:uppercase;letter-spacing:.06em">Kuota</th>
            <th style="text-align:left;font-size:.7rem;font-weight:600;color:var(--muted);padding:12px 24px;text-transform:uppercase;letter-spacing:.06em">Pelamar</th>
            <th style="text-align:left;font-size:.7rem;font-weight:600;color:var(--muted);padding:12px 24px;text-transform:uppercase;letter-spacing:.06em">Dibuat</th>
            <th style="text-align:right;font-size:.7rem;font-weight:600;color:var(--muted);padding:12px 24px;text-transform:uppercase;letter-spacing:.06em">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($list as $lw): ?>
          <?php $full = (int)$lw['jumlah_pelamar'] >= (int)$lw['kuota']; ?>
          <tr style="border-top:1px solid var(--border);transition:background .12s"
            onmouseover="this.style.background='var(--surface2)'" onmouseout="this.style.background=''">
            <td style="padding:14px 24px">
              <div style="font-weight:600;color:var(--text)"><?= e($lw['judul']) ?></div>
              <?php if ($lw['created_by_name']): ?>
              <div style="font-size:.72rem;color:var(--muted)">oleh <?= e($lw['created_by_name']) ?></div>
              <?php endif; ?>
            </td>
            <?php if ($is_admin): ?>
            <td style="padding:14px 24px;color:var(--text);font-size:.875rem"><?= e($lw['nama_perusahaan'] ?? '—') ?></td>
            <?php endif; ?>
            <td style="padding:14px 24px;color:var(--muted);font-size:.875rem"><?= e($lw['lokasi']) ?></td>
            <td style="padding:14px 24px">
              <span style="font-weight:600;color:var(--text)"><?= (int)$lw['kuota'] ?></span>
              <span style="color:var(--muted);font-size:.8rem"> orang</span>
            </td>
            <td style="padding:14px 24px">
              <span style="display:inline-flex;align-items:center;padding:3px 10px;border-radius:99px;font-size:.75rem;font-weight:600;
                <?= $full ? 'background:#fee2e2;color:#991b1b' : 'background:#dbeafe;color:#1d4ed8' ?>">
                <?= (int)$lw['jumlah_pelamar'] ?> / <?= (int)$lw['kuota'] ?>
              </span>
            </td>
            <td style="padding:14px 24px;color:var(--muted);font-size:.78rem">
              <?= e(date('d M Y', strtotime($lw['created_at']))) ?>
            </td>
            <td style="padding:14px 24px;text-align:right">
              <div style="display:flex;align-items:center;justify-content:flex-end;gap:6px">
                <a href="lowongan.php?action=edit&id=<?= (int)$lw['id'] ?>"
                  style="font-size:.78rem;color:var(--accent);font-weight:600;text-decoration:none;padding:4px 10px;border-radius:8px;transition:background .12s"
                  onmouseover="this.style.background='var(--accent-lt)'" onmouseout="this.style.background=''">
                  Edit
                </a>
                <a href="seleksi.php?lowongan_id=<?= (int)$lw['id'] ?>"
                  style="font-size:.78rem;color:var(--muted);font-weight:600;text-decoration:none;padding:4px 10px;border-radius:8px;transition:background .12s"
                  onmouseover="this.style.background='var(--surface2)'" onmouseout="this.style.background=''">
                  Pelamar
                </a>
                <form method="POST" onsubmit="return confirmDelete('<?= e(addslashes($lw['judul'])) ?>')" style="margin:0">
                  <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="id" value="<?= (int)$lw['id'] ?>">
                  <button type="submit"
                    style="font-size:.78rem;color:#dc2626;font-weight:600;background:none;border:none;cursor:pointer;padding:4px 10px;border-radius:8px;font-family:inherit;transition:background .12s"
                    onmouseover="this.style.background='#fee2e2'" onmouseout="this.style.background=''">
                    Hapus
                  </button>
                </form>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>

  <?php else: ?>

  <!-- ── CREATE / EDIT FORM ─────────────────────────────────────────────────── -->
  <div style="max-width:640px;background:var(--surface);border:1px solid var(--border);border-radius:16px;padding:32px;box-shadow:0 1px 4px rgba(26,43,60,.06)">
    <h2 style="font-size:1.25rem;font-weight:800;color:var(--text);margin-bottom:24px">
      <?= $action === 'create' ? 'Tambah Lowongan Baru' : 'Edit Lowongan' ?>
    </h2>

    <form method="POST" action="lowongan.php" novalidate style="display:flex;flex-direction:column;gap:18px">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="<?= $action === 'create' ? 'create' : 'edit' ?>">
      <?php if ($action === 'edit'): ?>
      <input type="hidden" name="edit_id" value="<?= (int)($edit_data['id'] ?? 0) ?>">
      <?php endif; ?>

      <!-- Perusahaan (admin only) -->
      <?php if ($is_admin): ?>
      <div>
        <label style="display:block;font-size:.72rem;font-weight:700;color:var(--muted);text-transform:uppercase;letter-spacing:.07em;margin-bottom:8px">
          Perusahaan <span style="color:#dc2626">*</span>
        </label>
        <select name="perusahaan_id" required style="width:100%;padding:12px 16px;font-size:.875rem;font-family:inherit">
          <option value="">— Pilih Perusahaan —</option>
          <?php foreach ($perusahaan_list as $p): ?>
          <option value="<?= (int)$p['id'] ?>"
            <?= (string)($edit_data['perusahaan_id'] ?? '') === (string)$p['id'] ? 'selected' : '' ?>>
            <?= e($p['nama']) ?>
          </option>
          <?php endforeach; ?>
        </select>
      </div>
      <?php else: ?>
      <!-- admin_perusahaan: tampilkan nama perusahaan (readonly) -->
      <div>
        <label style="display:block;font-size:.72rem;font-weight:700;color:var(--muted);text-transform:uppercase;letter-spacing:.07em;margin-bottom:8px">Perusahaan</label>
        <div style="padding:12px 16px;background:var(--surface2);border:1px solid var(--border);border-radius:10px;font-size:.875rem;color:var(--muted)">
          <?= e($_SESSION['user_perusahaan'] ?? '—') ?>
        </div>
      </div>
      <?php endif; ?>

      <!-- Judul -->
      <div>
        <label style="display:block;font-size:.72rem;font-weight:700;color:var(--muted);text-transform:uppercase;letter-spacing:.07em;margin-bottom:8px">
          Judul Lowongan <span style="color:#dc2626">*</span>
        </label>
        <input type="text" name="judul" value="<?= e($edit_data['judul'] ?? '') ?>" required
          placeholder="Contoh: Backend Engineer"
          style="width:100%;padding:12px 16px;font-size:.875rem;font-family:inherit">
      </div>

      <!-- Lokasi + Kuota (2 kolom) -->
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px">
        <div>
          <label style="display:block;font-size:.72rem;font-weight:700;color:var(--muted);text-transform:uppercase;letter-spacing:.07em;margin-bottom:8px">
            Lokasi <span style="color:#dc2626">*</span>
          </label>
          <input type="text" name="lokasi" value="<?= e($edit_data['lokasi'] ?? '') ?>" required
            placeholder="Jakarta / Remote"
            style="width:100%;padding:12px 16px;font-size:.875rem;font-family:inherit;box-sizing:border-box">
        </div>
        <div>
          <label style="display:block;font-size:.72rem;font-weight:700;color:var(--muted);text-transform:uppercase;letter-spacing:.07em;margin-bottom:8px">
            Kuota <span style="color:#dc2626">*</span>
          </label>
          <input type="number" name="kuota" min="1" max="999"
            value="<?= e($edit_data['kuota'] ?? '5') ?>" required
            placeholder="5"
            style="width:100%;padding:12px 16px;font-size:.875rem;font-family:inherit;box-sizing:border-box">
        </div>
      </div>

      <!-- Deskripsi -->
      <div>
        <label style="display:block;font-size:.72rem;font-weight:700;color:var(--muted);text-transform:uppercase;letter-spacing:.07em;margin-bottom:8px">
          Deskripsi <span style="color:#dc2626">*</span>
        </label>
        <textarea name="deskripsi" rows="6" required
          placeholder="Tulis deskripsi pekerjaan, kualifikasi, dan persyaratan…"
          style="width:100%;padding:12px 16px;font-size:.875rem;font-family:inherit;resize:vertical"><?= e($edit_data['deskripsi'] ?? '') ?></textarea>
      </div>

      <!-- Buttons -->
      <div style="display:flex;gap:12px;padding-top:4px">
        <button type="submit"
          style="flex:1;background:var(--accent);color:#fff;font-weight:700;font-family:inherit;font-size:.9rem;padding:13px;border-radius:12px;border:none;cursor:pointer;transition:all .15s"
          onmouseover="this.style.background='var(--accent-dk)'" onmouseout="this.style.background='var(--accent)'">
          <?= $action === 'create' ? 'Tambahkan Lowongan' : 'Simpan Perubahan' ?>
        </button>
        <a href="lowongan.php"
          style="padding:13px 22px;background:var(--surface2);border:1px solid var(--border);color:var(--muted);border-radius:12px;text-decoration:none;font-size:.875rem;font-weight:500;display:inline-flex;align-items:center;transition:all .15s"
          onmouseover="this.style.background='var(--border)'" onmouseout="this.style.background='var(--surface2)'">
          Batal
        </a>
      </div>
    </form>
  </div>

  <?php endif; ?>

</div>

<?php
$extra_script = '<script>function confirmDelete(n){ return confirm("Hapus lowongan \"" + n + "\"? Semua data seleksi terkait juga akan dihapus."); }</script>';
include 'partials/layout_end.php';
?>
