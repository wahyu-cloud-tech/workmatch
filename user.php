<?php
// user.php — CRUD User (admin only)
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
        header('Location: user.php');
        exit;
    }

    $post_action = $_POST['action'] ?? '';

    // DELETE
    if ($post_action === 'delete') {
        $del_id = (int)($_POST['id'] ?? 0);
        if ($del_id === (int)$_SESSION['user_id']) {
            set_flash('error', 'Tidak bisa menghapus akun sendiri.');
        } elseif ($del_id > 0) {
            try {
                $stmt = $pdo->prepare('DELETE FROM user WHERE id = ?');
                $stmt->execute([$del_id]);
                set_flash('success', 'Pengguna berhasil dihapus.');
            } catch (PDOException $e) {
                set_flash('error', 'Gagal menghapus pengguna.');
            }
        }
        header('Location: user.php');
        exit;
    }

    // CREATE / EDIT
    if (in_array($post_action, ['create', 'edit'], true)) {
        $name         = trim($_POST['name'] ?? '');
        $email        = trim($_POST['email'] ?? '');
        $role         = $_POST['role'] ?? '';
        $perusahaan_id= $_POST['perusahaan_id'] !== '' ? (int)$_POST['perusahaan_id'] : null;
        $password     = $_POST['password'] ?? '';
        $edit_id      = (int)($_POST['edit_id'] ?? 0);

        $valid_roles = ['admin', 'admin_perusahaan', 'team_perusahaan'];

        if ($name === '') $errors[] = 'Nama wajib diisi.';
        if ($email === '') $errors[] = 'Email wajib diisi.';
        elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Format email tidak valid.';
        if (!in_array($role, $valid_roles, true)) $errors[] = 'Role tidak valid.';
        if ($post_action === 'create' && $password === '') $errors[] = 'Password wajib diisi saat membuat akun baru.';
        if ($password !== '' && strlen($password) < 6) $errors[] = 'Password minimal 6 karakter.';
        if ($role !== 'admin' && $perusahaan_id === null) $errors[] = 'Perusahaan wajib dipilih untuk role ini.';

        if (empty($errors)) {
            try {
                // Duplicate email check
                if ($post_action === 'create') {
                    $chk = $pdo->prepare('SELECT id FROM user WHERE email = ? LIMIT 1');
                    $chk->execute([$email]);
                } else {
                    $chk = $pdo->prepare('SELECT id FROM user WHERE email = ? AND id != ? LIMIT 1');
                    $chk->execute([$email, $edit_id]);
                }
                if ($chk->fetch()) {
                    $errors[] = 'Email sudah digunakan oleh pengguna lain.';
                }
            } catch (PDOException $e) {
                $errors[] = 'Kesalahan saat memeriksa email.';
            }
        }

        if (empty($errors)) {
            try {
                if ($post_action === 'create') {
                    $hash = password_hash($password, PASSWORD_BCRYPT);
                    $stmt = $pdo->prepare('INSERT INTO user (name, email, password, role, perusahaan_id) VALUES (?,?,?,?,?)');
                    $stmt->execute([$name, $email, $hash, $role, $perusahaan_id]);
                    set_flash('success', 'Pengguna berhasil ditambahkan.');
                } else {
                    if ($password !== '') {
                        $hash = password_hash($password, PASSWORD_BCRYPT);
                        $stmt = $pdo->prepare('UPDATE user SET name=?, email=?, password=?, role=?, perusahaan_id=? WHERE id=?');
                        $stmt->execute([$name, $email, $hash, $role, $perusahaan_id, $edit_id]);
                    } else {
                        $stmt = $pdo->prepare('UPDATE user SET name=?, email=?, role=?, perusahaan_id=? WHERE id=?');
                        $stmt->execute([$name, $email, $role, $perusahaan_id, $edit_id]);
                    }
                    set_flash('success', 'Pengguna berhasil diperbarui.');
                }
                header('Location: user.php');
                exit;
            } catch (PDOException $e) {
                $errors[] = 'Terjadi kesalahan sistem.';
            }
        }

        $action = $post_action === 'create' ? 'create' : 'edit';
        if ($post_action === 'edit') $id = $edit_id;
    }
}

// ── DATA FETCH ─────────────────────────────────────────────────────────────────
$list         = [];
$edit_data    = null;
$perusahaan_list = $pdo->query('SELECT id, nama FROM perusahaan ORDER BY nama')->fetchAll();

if ($action === 'list') {
    $search = trim($_GET['q'] ?? '');
    $filter_role = $_GET['role'] ?? '';
    $where = [];
    $params = [];
    if ($search !== '') {
        $where[]  = '(u.name LIKE ? OR u.email LIKE ?)';
        $params[] = "%$search%";
        $params[] = "%$search%";
    }
    if ($filter_role !== '') {
        $where[]  = 'u.role = ?';
        $params[] = $filter_role;
    }
    $sql = 'SELECT u.*, p.nama AS nama_perusahaan FROM user u LEFT JOIN perusahaan p ON p.id = u.perusahaan_id';
    if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
    $sql .= ' ORDER BY u.created_at DESC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $list = $stmt->fetchAll();
}

if ($action === 'edit' && $id > 0 && empty($errors)) {
    $stmt = $pdo->prepare('SELECT * FROM user WHERE id = ?');
    $stmt->execute([$id]);
    $edit_data = $stmt->fetch();
    if (!$edit_data) {
        set_flash('error', 'Pengguna tidak ditemukan.');
        header('Location: user.php');
        exit;
    }
}

if (!empty($errors)) {
    $edit_data = [
        'id'           => (int)($_POST['edit_id'] ?? 0),
        'name'         => $_POST['name'] ?? '',
        'email'        => $_POST['email'] ?? '',
        'role'         => $_POST['role'] ?? '',
        'perusahaan_id'=> $_POST['perusahaan_id'] ?? '',
    ];
}

$page_title = 'Pengguna';
$active_nav = 'user';
$extra_head = '<script>
function togglePaswd(id){ const el=document.getElementById(id); el.type=el.type==="password"?"text":"password"; }
function handleRoleChange(){
  const role=document.getElementById("role").value;
  const wrap=document.getElementById("perusahaan-wrap");
  if(role==="admin"){ wrap.classList.add("opacity-40","pointer-events-none"); document.getElementById("perusahaan_id").value=""; }
  else { wrap.classList.remove("opacity-40","pointer-events-none"); }
}
</script>';
include 'partials/layout.php';
?>

<div class="max-w-7xl mx-auto">
  <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-8">
    <div>
      <h1 class="font-display text-3xl font-bold text-[var(--text)] mb-1">Pengguna</h1>
      <?php if ($action === 'list'): ?>
      <p class="text-[var(--muted)] text-sm"><?= count($list) ?> akun terdaftar</p>
      <?php endif; ?>
    </div>
    <?php if ($action === 'list'): ?>
    <a href="user.php?action=create"
       class="inline-flex items-center gap-2 bg-[var(--accent)] hover:bg-[var(--accent-dk)] text-white font-display font-bold px-5 py-2.5 rounded-xl text-sm transition-all active:scale-[.98]">
      <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/>
      </svg>
      Tambah Pengguna
    </a>
    <?php else: ?>
    <a href="user.php" class="text-[var(--muted)] hover:text-[var(--text)] text-sm transition-colors">← Kembali</a>
    <?php endif; ?>
  </div>

  <?php if (!empty($errors)): ?>
  <div class="mb-6 bg-red-50 border border-red-200 rounded-xl px-5 py-4 text-sm text-red-700 space-y-1">
    <?php foreach ($errors as $err): ?><p>• <?= e($err) ?></p><?php endforeach; ?>
  </div>
  <?php endif; ?>

  <?php if ($action === 'list'): ?>
  <!-- Filters -->
  <form method="GET" class="mb-6 flex flex-wrap gap-3">
    <input type="hidden" name="action" value="list">
    <input type="text" name="q" value="<?= e($_GET['q'] ?? '') ?>" placeholder="Cari nama atau email…"
      class="flex-1 min-w-48 card border border-[var(--border)] text-[var(--text)] placeholder-[var(--muted)] rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-lt)] transition-all">
    <select name="role"
     class="bg-white border border-[var(--border)] rounded-2xl border border-[var(--border)] text-[var(--text)] rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-[var(--accent)] transition-all">
      <option value="">Semua Role</option>
      <option value="admin" <?= ($_GET['role'] ?? '') === 'admin' ? 'selected' : '' ?>>Administrator</option>
      <option value="admin_perusahaan" <?= ($_GET['role'] ?? '') === 'admin_perusahaan' ? 'selected' : '' ?>>Admin Perusahaan</option>
      <option value="team_perusahaan" <?= ($_GET['role'] ?? '') === 'team_perusahaan' ? 'selected' : '' ?>>Tim Perusahaan</option>
    </select>
    <button type="submit" class="bg-[var(--surface2)] hover:bg-[var(--border)] text-[var(--text)] px-4 py-2.5 rounded-xl text-sm transition-colors">Filter</button>
    <?php if (!empty($_GET['q']) || !empty($_GET['role'])): ?>
    <a href="user.php" class="bg-[var(--surface2)] hover:bg-[var(--border)] text-[var(--muted)] px-4 py-2.5 rounded-xl text-sm transition-colors">Reset</a>
    <?php endif; ?>
  </form>

  <!-- Table -->
  <div class="bg-white border border-[var(--border)] rounded-2xl border border-[var(--border)] rounded-2xl overflow-hidden">
    <?php if (empty($list)): ?>
    <div class="py-16 text-center text-[var(--muted)] text-sm">Tidak ada pengguna yang ditemukan.</div>
    <?php else: ?>
    <div class="overflow-x-auto">
      <table class="w-full text-sm">
        <thead>
          <tr class="border-b border-[var(--border)]">
            <th class="text-left text-xs font-medium text-[var(--muted)] px-6 py-3 uppercase tracking-wider">Nama</th>
            <th class="text-left text-xs font-medium text-[var(--muted)] px-6 py-3 uppercase tracking-wider hidden sm:table-cell">Email</th>
            <th class="text-left text-xs font-medium text-[var(--muted)] px-6 py-3 uppercase tracking-wider">Role</th>
            <th class="text-left text-xs font-medium text-[var(--muted)] px-6 py-3 uppercase tracking-wider hidden md:table-cell">Perusahaan</th>
            <th class="text-left text-xs font-medium text-[var(--muted)] px-6 py-3 uppercase tracking-wider hidden lg:table-cell">Bergabung</th>
            <th class="text-right text-xs font-medium text-[var(--muted)] px-6 py-3 uppercase tracking-wider">Aksi</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-[var(--border)]">
          <?php foreach ($list as $u): ?>
          <tr class="hover:bg-[var(--surface2)] transition-colors <?= $u['id'] === $_SESSION['user_id'] ? 'bg-[var(--accent)]/3' : '' ?>">
            <td class="px-6 py-4">
              <div class="flex items-center gap-3">
                <div class="w-8 h-8 bg-[var(--border)] rounded-full flex items-center justify-center shrink-0 text-xs font-bold text-[var(--text)]">
                  <?= strtoupper(substr($u['name'], 0, 1)) ?>
                </div>
                <div>
                  <div class="font-medium text-[var(--text)]">
                    <?= e($u['name']) ?>
                    <?php if ($u['id'] === $_SESSION['user_id']): ?>
                    <span class="ml-1 text-xs text-[var(--accent)]/70">(Anda)</span>
                    <?php endif; ?>
                  </div>
                  <div class="text-xs text-[var(--muted)] sm:hidden"><?= e($u['email']) ?></div>
                </div>
              </div>
            </td>
            <td class="px-6 py-4 text-[var(--muted)] hidden sm:table-cell"><?= e($u['email']) ?></td>
            <td class="px-6 py-4">
              <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?= role_badge($u['role']) ?>">
                <?= e(role_label($u['role'])) ?>
              </span>
            </td>
            <td class="px-6 py-4 text-[var(--muted)] hidden md:table-cell text-sm"><?= e($u['nama_perusahaan'] ?? '—') ?></td>
            <td class="px-6 py-4 text-[var(--muted)] text-xs hidden lg:table-cell"><?= e(date('d M Y', strtotime($u['created_at']))) ?></td>
            <td class="px-6 py-4">
              <div class="flex items-center justify-end gap-2">
                <a href="user.php?action=edit&id=<?= $u['id'] ?>"
                   class="text-xs text-[var(--accent)] hover:text-[var(--accent-dk)] font-medium transition-colors px-2 py-1 rounded-lg hover:bg-[var(--accent)]/10">Edit</a>
                <?php if ($u['id'] !== $_SESSION['user_id']): ?>
                <form method="POST" onsubmit="return confirmDelete('<?= e(addslashes($u['name'])) ?>')">
                  <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="id" value="<?= $u['id'] ?>">
                  <button type="submit" class="text-xs text-red-600 hover:text-red-700 font-medium transition-colors px-2 py-1 rounded-lg hover:bg-red-50">Hapus</button>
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

  <?php else: ?>
  <!-- FORM -->
  <div class="max-w-xl card border border-[var(--border)] rounded-2xl p-6 lg:p-8">
    <h2 class="font-display text-xl font-bold text-[var(--text)] mb-6">
      <?= $action === 'create' ? 'Tambah Pengguna' : 'Edit Pengguna' ?>
    </h2>
    <form method="POST" action="user.php" novalidate class="space-y-5">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="<?= $action === 'create' ? 'create' : 'edit' ?>">
      <?php if ($action === 'edit'): ?>
      <input type="hidden" name="edit_id" value="<?= (int)($edit_data['id'] ?? 0) ?>">
      <?php endif; ?>

      <!-- Name -->
      <div>
        <label class="block text-xs font-medium text-[var(--muted)] uppercase tracking-wider mb-2">Nama Lengkap <span class="text-rose-400">*</span></label>
        <input type="text" name="name" value="<?= e($edit_data['name'] ?? '') ?>" required
          placeholder="John Doe"
          class="w-full bg-[var(--surface2)] border border-[var(--border)] text-[var(--text)] placeholder-[var(--muted)] rounded-xl px-4 py-3 text-sm focus:outline-none focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-lt)] transition-all">
      </div>

      <!-- Email -->
      <div>
        <label class="block text-xs font-medium text-[var(--muted)] uppercase tracking-wider mb-2">Email <span class="text-rose-400">*</span></label>
        <input type="email" name="email" value="<?= e($edit_data['email'] ?? '') ?>" required
          placeholder="john@example.com"
          class="w-full bg-[var(--surface2)] border border-[var(--border)] text-[var(--text)] placeholder-[var(--muted)] rounded-xl px-4 py-3 text-sm focus:outline-none focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-lt)] transition-all">
      </div>

      <!-- Role -->
      <div>
        <label class="block text-xs font-medium text-[var(--muted)] uppercase tracking-wider mb-2">Role <span class="text-rose-400">*</span></label>
        <select name="role" id="role" required onchange="handleRoleChange()"
          class="w-full bg-[var(--surface2)] border border-[var(--border)] text-[var(--text)] rounded-xl px-4 py-3 text-sm focus:outline-none focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-lt)] transition-all">
          <option value="">— Pilih Role —</option>
          <?php foreach (['admin' => 'Administrator', 'admin_perusahaan' => 'Admin Perusahaan', 'team_perusahaan' => 'Tim Perusahaan'] as $v => $l): ?>
          <option value="<?= $v ?>" <?= ($edit_data['role'] ?? '') === $v ? 'selected' : '' ?>><?= e($l) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <!-- Perusahaan -->
      <div id="perusahaan-wrap" class="transition-all">
        <label class="block text-xs font-medium text-[var(--muted)] uppercase tracking-wider mb-2">Perusahaan</label>
        <select name="perusahaan_id" id="perusahaan_id"
          class="w-full bg-[var(--surface2)] border border-[var(--border)] text-[var(--text)] rounded-xl px-4 py-3 text-sm focus:outline-none focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-lt)] transition-all">
          <option value="">— Tidak ada —</option>
          <?php foreach ($perusahaan_list as $p): ?>
          <option value="<?= $p['id'] ?>" <?= (string)($edit_data['perusahaan_id'] ?? '') === (string)$p['id'] ? 'selected' : '' ?>><?= e($p['nama']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <!-- Password -->
      <div>
        <label class="block text-xs font-medium text-[var(--muted)] uppercase tracking-wider mb-2">
          Password<?= $action === 'edit' ? ' <span class="text-[var(--muted)] normal-case font-normal">(kosongkan jika tidak diubah)</span>' : ' <span class="text-rose-400">*</span>' ?>
        </label>
        <div class="relative">
          <input type="password" name="password" id="pw"
            placeholder="<?= $action === 'edit' ? '••••••••' : 'Min. 6 karakter' ?>"
            class="w-full bg-[var(--surface2)] border border-[var(--border)] text-[var(--text)] placeholder-[var(--muted)] rounded-xl px-4 py-3 pr-12 text-sm focus:outline-none focus:border-[var(--accent)] focus:ring-2 focus:ring-[var(--accent-lt)] transition-all">
          <button type="button" onclick="togglePaswd('pw')" class="absolute right-3 top-1/2 -translate-y-1/2 text-[var(--muted)] hover:text-[var(--text)] p-1 transition-colors">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
            </svg>
          </button>
        </div>
      </div>

      <div class="flex gap-3 pt-2">
        <button type="submit" class="flex-1 bg-[var(--accent)] hover:bg-[var(--accent-dk)] text-white font-display font-bold py-3 rounded-xl text-sm transition-all active:scale-[.98]">
          <?= $action === 'create' ? 'Tambahkan' : 'Simpan Perubahan' ?>
        </button>
        <a href="user.php" class="px-5 py-3 bg-[var(--surface2)] hover:bg-[var(--border)] text-[var(--text)] rounded-xl text-sm transition-colors text-center">Batal</a>
      </div>
    </form>
  </div>
  <?php endif; ?>
</div>

<?php
$extra_script = '<script>
function confirmDelete(n){ return confirm("Hapus pengguna \"" + n + "\"?"); }
document.addEventListener("DOMContentLoaded", function(){ if(typeof handleRoleChange==="function") handleRoleChange(); });
</script>';
include 'partials/layout_end.php';
?>
