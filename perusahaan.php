<?php
// perusahaan.php — CRUD Perusahaan (admin only)
require_once 'config.php';
require_role(['admin']);

$pdo    = get_db();
$errors = [];
$action = $_GET['action'] ?? 'list';
$id     = isset($_GET['id']) ? (int)$_GET['id'] : 0;

// ── POST HANDLERS ──────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        set_flash('error', 'Token keamanan tidak valid.');
        header('Location: perusahaan.php');
        exit;
    }

    $post_action = $_POST['action'] ?? '';

    // DELETE
    if ($post_action === 'delete') {
        $del_id = (int)($_POST['id'] ?? 0);
        if ($del_id > 0) {
            try {
                $stmt = $pdo->prepare('DELETE FROM perusahaan WHERE id = ?');
                $stmt->execute([$del_id]);
                set_flash('success', 'Perusahaan berhasil dihapus.');
            } catch (PDOException $e) {
                set_flash('error', 'Gagal menghapus. Pastikan tidak ada data terkait.');
            }
        }
        header('Location: perusahaan.php');
        exit;
    }

    // CREATE / EDIT
    if (in_array($post_action, ['create', 'edit'], true)) {
        $nama    = trim($_POST['nama'] ?? '');
        $alamat  = trim($_POST['alamat'] ?? '');
        $telepon = trim($_POST['telepon'] ?? '');
        $email   = trim($_POST['email'] ?? '');
        $edit_id = (int)($_POST['edit_id'] ?? 0);

        if ($nama === '') $errors[] = 'Nama perusahaan wajib diisi.';
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Format email tidak valid.';

        if (empty($errors)) {
            try {
                if ($post_action === 'create') {
                    $stmt = $pdo->prepare('INSERT INTO perusahaan (nama, alamat, telepon, email) VALUES (?, ?, ?, ?)');
                    $stmt->execute([$nama, $alamat ?: null, $telepon ?: null, $email ?: null]);
                    set_flash('success', 'Perusahaan berhasil ditambahkan.');
                } else {
                    $stmt = $pdo->prepare('UPDATE perusahaan SET nama=?, alamat=?, telepon=?, email=? WHERE id=?');
                    $stmt->execute([$nama, $alamat ?: null, $telepon ?: null, $email ?: null, $edit_id]);
                    set_flash('success', 'Perusahaan berhasil diperbarui.');
                }
                header('Location: perusahaan.php');
                exit;
            } catch (PDOException $e) {
                if ($e->getCode() === '23000') {
                    $errors[] = 'Nama perusahaan sudah terdaftar.';
                } else {
                    $errors[] = 'Terjadi kesalahan sistem.';
                }
            }
        }

        // Re-show form with errors
        $action = $post_action === 'create' ? 'create' : 'edit';
        if ($post_action === 'edit') $id = $edit_id;
    }
}

// ── DATA FETCH ─────────────────────────────────────────────────────────────────
$list = [];
$edit_data = null;

if ($action === 'list') {
    $search = trim($_GET['q'] ?? '');
    if ($search !== '') {
        $stmt = $pdo->prepare('SELECT * FROM perusahaan WHERE nama LIKE ? OR email LIKE ? ORDER BY nama');
        $stmt->execute(["%$search%", "%$search%"]);
    } else {
        $stmt = $pdo->query('SELECT * FROM perusahaan ORDER BY nama');
    }
    $list = $stmt->fetchAll();
}

if ($action === 'edit' && $id > 0 && empty($errors)) {
    $stmt = $pdo->prepare('SELECT * FROM perusahaan WHERE id = ?');
    $stmt->execute([$id]);
    $edit_data = $stmt->fetch();
    if (!$edit_data) {
        set_flash('error', 'Data perusahaan tidak ditemukan.');
        header('Location: perusahaan.php');
        exit;
    }
}

// Pre-fill on validation error
if (!empty($errors)) {
    $edit_data = [
        'id'      => (int)($_POST['edit_id'] ?? 0),
        'nama'    => $_POST['nama'] ?? '',
        'alamat'  => $_POST['alamat'] ?? '',
        'telepon' => $_POST['telepon'] ?? '',
        'email'   => $_POST['email'] ?? '',
    ];
}

$page_title = 'Perusahaan';
$active_nav = 'perusahaan';
include 'partials/layout.php';
?>

<div class="max-w-7xl mx-auto">
  <!-- Header -->
  <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-8">
    <div>
      <h1 class="font-display text-3xl font-bold text-[var(--text)] mb-1">Perusahaan</h1>
      <p class="text-[var(--muted)] text-sm"><?= count($list) ?> perusahaan terdaftar</p>
    </div>
    <?php if ($action === 'list'): ?>
    <a href="perusahaan.php?action=create"
       class="inline-flex items-center gap-2 bg-[var(--accent)] hover:bg-[var(--accent-dk)] text-white font-display font-bold px-5 py-2.5 rounded-xl text-sm transition-all active:scale-[.98]">
      <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/>
      </svg>
      Tambah Perusahaan
    </a>
    <?php else: ?>
    <a href="perusahaan.php" class="inline-flex items-center gap-2 text-[var(--muted)] hover:text-[var(--text)] text-sm transition-colors">
      ← Kembali ke daftar
    </a>
    <?php endif; ?>
  </div>

  <?php if (!empty($errors)): ?>
  <div class="mb-6 bg-red-50 border border-red-200 rounded-xl px-5 py-4 text-sm text-red-700 space-y-1">
    <?php foreach ($errors as $err): ?><p>• <?= e($err) ?></p><?php endforeach; ?>
  </div>
  <?php endif; ?>

  <?php if ($action === 'list'): ?>
  <!-- Search -->
  <form method="GET" class="mb-6 flex gap-3">
    <input type="hidden" name="action" value="list">
    <input type="text" name="q" value="<?= e($_GET['q'] ?? '') ?>" placeholder="Cari nama atau email perusahaan…"
      class="flex-1 card border border-[var(--border)] text-[var(--text)] placeholder-[var(--muted)] rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-lt)] transition-all">
    <button type="submit" class="bg-[var(--surface2)] hover:bg-[var(--border)] text-[var(--text)] px-4 py-2.5 rounded-xl text-sm transition-colors">Cari</button>
    <?php if (!empty($_GET['q'])): ?>
    <a href="perusahaan.php" class="bg-[var(--surface2)] hover:bg-[var(--border)] text-[var(--muted)] px-4 py-2.5 rounded-xl text-sm transition-colors">Reset</a>
    <?php endif; ?>
  </form>

  <!-- Table -->
  <div class="bg-white border border-[var(--border)] rounded-2xl border border-[var(--border)] rounded-2xl overflow-hidden">
    <?php if (empty($list)): ?>
    <div class="py-16 text-center text-[var(--muted)] text-sm">Tidak ada data perusahaan<?= !empty($_GET['q']) ? ' yang cocok' : '' ?>.</div>
    <?php else: ?>
    <div class="overflow-x-auto">
      <table class="w-full text-sm">
        <thead>
          <tr class="border-b border-[var(--border)]">
            <th class="text-left text-xs font-medium text-[var(--muted)] px-6 py-3 uppercase tracking-wider">#</th>
            <th class="text-left text-xs font-medium text-[var(--muted)] px-6 py-3 uppercase tracking-wider">Nama</th>
            <th class="text-left text-xs font-medium text-[var(--muted)] px-6 py-3 uppercase tracking-wider hidden sm:table-cell">Lokasi</th>
            <th class="text-left text-xs font-medium text-[var(--muted)] px-6 py-3 uppercase tracking-wider hidden md:table-cell">Kontak</th>
            <th class="text-left text-xs font-medium text-[var(--muted)] px-6 py-3 uppercase tracking-wider hidden lg:table-cell">Terdaftar</th>
            <th class="text-right text-xs font-medium text-[var(--muted)] px-6 py-3 uppercase tracking-wider">Aksi</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-[var(--border)]">
          <?php foreach ($list as $i => $p): ?>
          <tr class="hover:bg-[var(--surface2)] transition-colors">
            <td class="px-6 py-4 text-[var(--muted)] text-xs"><?= $i + 1 ?></td>
            <td class="px-6 py-4">
              <div class="font-medium text-[var(--text)]"><?= e($p['nama']) ?></div>
              <div class="text-xs text-[var(--muted)] sm:hidden"><?= e($p['alamat'] ?? '—') ?></div>
            </td>
            <td class="px-6 py-4 text-[var(--muted)] hidden sm:table-cell"><?= e($p['alamat'] ?? '—') ?></td>
            <td class="px-6 py-4 hidden md:table-cell">
              <div class="text-[var(--text)] text-xs"><?= e($p['email'] ?? '—') ?></div>
              <div class="text-[var(--muted)] text-xs"><?= e($p['telepon'] ?? '') ?></div>
            </td>
            <td class="px-6 py-4 text-[var(--muted)] text-xs hidden lg:table-cell">
              <?= e(date('d M Y', strtotime($p['created_at']))) ?>
            </td>
            <td class="px-6 py-4">
              <div class="flex items-center justify-end gap-2">
                <a href="perusahaan.php?action=edit&id=<?= $p['id'] ?>"
                   class="text-xs text-[var(--accent)] hover:text-[var(--accent-dk)] font-medium transition-colors px-2 py-1 rounded-lg hover:bg-[var(--accent)]/10">Edit</a>
                <form method="POST" onsubmit="return confirmDelete('<?= e(addslashes($p['nama'])) ?>')">
                  <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="id" value="<?= $p['id'] ?>">
                  <button type="submit" class="text-xs text-red-600 hover:text-red-700 font-medium transition-colors px-2 py-1 rounded-lg hover:bg-red-50">Hapus</button>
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
  <!-- CREATE / EDIT FORM -->
  <div class="max-w-xl card border border-[var(--border)] rounded-2xl p-6 lg:p-8">
    <h2 class="font-display text-xl font-bold text-[var(--text)] mb-6">
      <?= $action === 'create' ? 'Tambah Perusahaan Baru' : 'Edit Perusahaan' ?>
    </h2>
    <form method="POST" action="perusahaan.php" novalidate class="space-y-5">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="<?= $action === 'create' ? 'create' : 'edit' ?>">
      <?php if ($action === 'edit'): ?>
      <input type="hidden" name="edit_id" value="<?= (int)($edit_data['id'] ?? 0) ?>">
      <?php endif; ?>

      <?php
      $fields = [
          ['name' => 'nama',    'label' => 'Nama Perusahaan', 'type' => 'text', 'required' => true,  'placeholder' => 'TechCorp Indonesia'],
          ['name' => 'alamat',  'label' => 'Alamat / Kota',   'type' => 'text', 'required' => false, 'placeholder' => 'Jakarta'],
          ['name' => 'telepon', 'label' => 'Telepon',         'type' => 'text', 'required' => false, 'placeholder' => '021-1234567'],
          ['name' => 'email',   'label' => 'Email Kontak',    'type' => 'email','required' => false, 'placeholder' => 'info@perusahaan.com'],
      ];
      foreach ($fields as $f):
          $val = e($edit_data[$f['name']] ?? '');
      ?>
      <div>
        <label class="block text-xs font-medium text-[var(--muted)] uppercase tracking-wider mb-2">
          <?= e($f['label']) ?><?= $f['required'] ? ' <span class="text-rose-400">*</span>' : '' ?>
        </label>
        <input type="<?= $f['type'] ?>" name="<?= $f['name'] ?>" value="<?= $val ?>"
          placeholder="<?= e($f['placeholder']) ?>"
          <?= $f['required'] ? 'required' : '' ?>
          class="w-full bg-[var(--surface2)] border border-[var(--border)] text-[var(--text)] placeholder-[var(--muted)] rounded-xl px-4 py-3 text-sm focus:outline-none focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-lt)] transition-all">
      </div>
      <?php endforeach; ?>

      <div class="flex gap-3 pt-2">
        <button type="submit"
          class="flex-1 bg-[var(--accent)] hover:bg-[var(--accent-dk)] text-white font-display font-bold py-3 rounded-xl text-sm transition-all active:scale-[.98]">
          <?= $action === 'create' ? 'Tambahkan' : 'Simpan Perubahan' ?>
        </button>
        <a href="perusahaan.php"
           class="px-5 py-3 bg-[var(--surface2)] hover:bg-[var(--border)] text-[var(--text)] rounded-xl text-sm transition-colors text-center">
          Batal
        </a>
      </div>
    </form>
  </div>
  <?php endif; ?>
</div>

<?php
$extra_script = '<script>function confirmDelete(n){ return confirm("Hapus perusahaan \"" + n + "\"? Tindakan ini tidak dapat dibatalkan."); }</script>';
include 'partials/layout_end.php';
?>
