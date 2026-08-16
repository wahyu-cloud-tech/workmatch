<?php
require_once 'config.php';
session_bootstrap();

if (!empty($_SESSION['user_id'])) {
    header('Location: dashboard.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $error = 'Permintaan tidak valid. Silakan coba lagi.';
    } else {
        $email    = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        if ($email === '' || $password === '') {
            $error = 'Email dan password wajib diisi.';
        } else {
            try {
                $pdo  = get_db();
                $stmt = $pdo->prepare('SELECT u.*, p.nama AS nama_perusahaan FROM user u LEFT JOIN perusahaan p ON p.id = u.perusahaan_id WHERE u.email = ? LIMIT 1');
                $stmt->execute([$email]);
                $user = $stmt->fetch();
                if ($user && password_verify($password, $user['password'])) {
                    session_regenerate_id(true);
                    $_SESSION['user_id']            = $user['id'];
                    $_SESSION['user_name']          = $user['name'];
                    $_SESSION['user_email']         = $user['email'];
                    $_SESSION['user_role']          = $user['role'];
                    $_SESSION['user_perusahaan_id'] = $user['perusahaan_id'];
                    $_SESSION['user_perusahaan']    = $user['nama_perusahaan'];
                    set_flash('success', 'Selamat datang, ' . $user['name'] . '!');
                    header('Location: dashboard.php');
                    exit;
                } else {
                    $error = 'Email atau password salah.';
                }
            } catch (PDOException $e) {
                $error = 'Terjadi kesalahan sistem. Silakan coba lagi.';
            }
        }
    }
}
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Login — <?= e(APP_NAME) ?></title>
  <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <style>
    :root {
      --bg:      #eef2f7;
      --surface: #ffffff;
      --border:  #cdd6e2;
      --text:    #1a2b3c;
      --muted:   #64788f;
      --accent:  #1d6ef5;
      --accent-dk:#1552cc;
    }
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body {
      font-family: 'Plus Jakarta Sans', sans-serif;
      background: var(--bg);
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 24px;
      position: relative;
    }
    /* Subtle geometric background */
    body::before {
      content: '';
      position: fixed;
      inset: 0;
      background:
        radial-gradient(ellipse 70% 60% at 80% 10%, rgba(29,110,245,.08) 0%, transparent 70%),
        radial-gradient(ellipse 50% 50% at 10% 90%, rgba(29,110,245,.06) 0%, transparent 70%);
      pointer-events: none;
    }
    @keyframes fadeUp { from { opacity:0; transform:translateY(20px); } to { opacity:1; transform:translateY(0); } }
    .fade-up { animation: fadeUp .45s ease both; }
    .delay-1 { animation-delay: .08s; }
    .delay-2 { animation-delay: .16s; }
    .delay-3 { animation-delay: .24s; }
    .card {
      background: var(--surface);
      border: 1px solid var(--border);
      border-radius: 20px;
      box-shadow: 0 2px 8px rgba(26,43,60,.06), 0 16px 48px rgba(26,43,60,.08);
    }
    input {
      width: 100%;
      background: #f5f8fc;
      border: 1.5px solid var(--border);
      color: var(--text);
      border-radius: 12px;
      padding: 12px 16px;
      font-size: .875rem;
      font-family: inherit;
      transition: border-color .15s, box-shadow .15s, background .15s;
    }
    input:focus {
      outline: none;
      border-color: var(--accent);
      box-shadow: 0 0 0 3px rgba(29,110,245,.12);
      background: #fff;
    }
    input::placeholder { color: #9baebe; }
    .btn {
      width: 100%;
      background: var(--accent);
      color: #fff;
      font-weight: 700;
      font-family: inherit;
      font-size: .9rem;
      padding: 13px;
      border-radius: 12px;
      border: none;
      cursor: pointer;
      transition: background .15s, box-shadow .15s, transform .1s;
      letter-spacing: .01em;
    }
    .btn:hover { background: var(--accent-dk); box-shadow: 0 4px 16px rgba(29,110,245,.28); }
    .btn:active { transform: scale(.98); }
    label { display: block; font-size: .72rem; font-weight: 700; color: var(--muted); text-transform: uppercase; letter-spacing: .07em; margin-bottom: 8px; }

    /* ── DARK-TO-LIGHT ENTRY TRANSITION ──────────────────────────────────
       Overlay hitam penuh yang langsung ada saat halaman load (opacity:1),
       lalu fade ke transparan via JS. Berlaku setiap kali halaman dibuka
       atau di-reload — tidak bergantung dari halaman mana user datang.
    ─────────────────────────────────────────────────────────────────────── */
    #entry-overlay {
      position: fixed;
      inset: 0;
      background: #0a0a0f;
      z-index: 9999;
      pointer-events: none; /* tidak blokir interaksi setelah fade selesai */
      opacity: 1;
      transition: opacity 0.6s cubic-bezier(0.4, 0, 0.2, 1);
    }
    #entry-overlay.fade-out {
      opacity: 0;
    }
  </style>
</head>
<body>

<!-- ── ENTRY OVERLAY ────────────────────────────────────────────────────────
     Diletakkan di sini (awal body) supaya browser render div hitam ini
     di frame pertama, sebelum konten putih apapun muncul.
     Script inline di bawahnya langsung trigger fade-out.
──────────────────────────────────────────────────────────────────────────── -->
<div id="entry-overlay" aria-hidden="true"></div>
<script>
  (function () {
    var ov = document.getElementById('entry-overlay');
    /*
     * Double requestAnimationFrame:
     * - rAF pertama : browser schedule paint berikutnya
     * - rAF kedua   : browser sudah commit frame, overlay hitam sudah terlihat
     * Baru di sini kita trigger .fade-out sehingga transisi selalu smooth,
     * bahkan saat reload paksa (Ctrl+Shift+R) sekalipun.
     */
    requestAnimationFrame(function () {
      requestAnimationFrame(function () {
        ov.classList.add('fade-out');
        /* Hapus dari DOM setelah animasi selesai agar tidak ganggu layout */
        ov.addEventListener('transitionend', function () {
          if (ov.parentNode) ov.parentNode.removeChild(ov);
        }, { once: true });
      });
    });
  }());
</script>

<div style="width:100%;max-width:420px;position:relative">

  <!-- Logo -->
  <div class="fade-up" style="text-align:center;margin-bottom:32px">
    <div style="display:inline-flex;align-items:center;gap:0;margin-bottom:10px">
      <div style="">
        <svg
          class="svg-icon w-8 h-8"
          style="vertical-align: middle; fill: var(--ink); overflow: hidden;"
          viewBox="0 0 1024 1024"
          xmlns="http://www.w3.org/2000/svg"
        >
          <path fill="#000000" d="M596.992 613.888c0-2.048 0-4.096-0.512-6.144 0.512-20.48-12.8-39.424-32.768-45.056-7.168-3.072-15.36-5.12-23.552-5.12h-112.64l8.704-155.136h161.792c20.48 0 37.376-16.384 37.376-37.376 0-20.48-16.896-37.376-37.376-37.376H440.32l1.024-18.432c2.56-41.984-29.696-77.824-71.68-80.384s-77.824 29.696-80.384 71.68l-15.872 284.672c-1.024 22.528 7.68 43.008 22.016 57.856 10.24 15.872 27.648 26.624 48.128 26.624h145.92L445.44 880.128c-5.12 25.088 10.752 49.152 35.328 54.784s49.152-10.752 54.784-35.328L590.848 640c4.096-7.68 6.144-16.896 6.144-26.112z" />
          <path fill="#000000" d="M409.6 683.008h-171.52l-10.24-74.752c13.824-6.656 22.016-21.504 19.968-37.376l-28.672-209.92c-2.56-19.968-20.992-33.792-40.96-31.232-19.968 2.56-33.792 20.992-31.232 40.96l28.672 209.92c1.536 13.312 10.24 23.552 21.504 28.16l10.24 74.24c-11.776 2.048-20.48 11.776-20.48 24.064 0 13.312 10.752 24.064 24.064 24.064h54.272v83.456h83.968V731.648H409.6c13.312 0 24.576-10.752 24.576-24.064s-11.264-24.576-24.576-24.576zM349.696 899.072h-18.432V818.176h-43.008v81.408h-20.992c-37.888 0-68.608 22.016-68.608 49.152h219.136c0.512-27.648-30.208-49.664-68.096-49.664zM482.816 470.528h152.576v428.032h-38.4v44.544h138.752v-44.544h-40.96V470.528h132.096v-52.224h-344.064zM911.36 170.496c-7.168-2.56-15.872 3.072-19.456 13.312l-73.728 196.608h-170.496c-7.68 0-14.336 6.144-14.336 14.336 0 7.68 6.144 14.336 14.336 14.336h175.616c7.168 2.048 15.36-3.584 18.944-13.312l75.776-201.728c3.072-10.24 0.512-20.48-6.656-23.552zM396.288 210.944c47.616 0 86.016-36.352 86.016-81.408s-38.4-81.408-86.016-81.408-86.016 36.352-86.016 81.408 38.4 81.408 86.016 81.408z" />
        </svg>
      </div>
      <span style="font-size:1.5rem;font-weight:800;color:var(--text)"><?= e(APP_NAME) ?></span>
    </div>
    <p style="color:var(--muted);font-size:.875rem">Platform rekrutmen modern</p>
  </div>

  <!-- Card -->
  <div class="card fade-up delay-1" style="padding:36px">
    <h1 style="font-size:1.35rem;font-weight:800;color:var(--text);margin-bottom:4px">Masuk ke akun</h1>
    <p style="color:var(--muted);font-size:.875rem;margin-bottom:28px">Masukkan kredensial Anda untuk melanjutkan</p>

    <?php if ($error !== ''): ?>
    <div class="fade-up" style="display:flex;align-items:flex-start;gap:10px;background:#fff0f0;border:1.5px solid #fca5a5;color:#991b1b;font-size:.85rem;border-radius:12px;padding:12px 14px;margin-bottom:20px">
      <svg style="width:16px;height:16px;margin-top:1px;flex-shrink:0" fill="currentColor" viewBox="0 0 20 20">
        <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z" clip-rule="evenodd"/>
      </svg>
      <?= e($error) ?>
    </div>
    <?php endif; ?>

    <form method="POST" action="" novalidate>
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

      <div class="fade-up delay-2" style="margin-bottom:18px">
        <label for="email">Email</label>
        <input type="email" name="email" id="email" autocomplete="email" required
          value="<?= e($_POST['email'] ?? '') ?>" placeholder="admin@example.com">
      </div>

      <div class="fade-up delay-3" style="margin-bottom:28px">
        <label for="password">Password</label>
        <div style="position:relative">
          <input type="password" name="password" id="password" autocomplete="current-password" required
            placeholder="••••••••" style="padding-right:44px">
          <button type="button" onclick="togglePassword()" style="position:absolute;right:12px;top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;color:var(--muted);padding:4px;transition:color .15s" onmouseover="this.style.color='var(--text)'" onmouseout="this.style.color='var(--muted)'">
            <svg id="eye-icon" style="width:16px;height:16px" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
            </svg>
          </button>
        </div>
      </div>

      <button type="submit" class="btn">Masuk</button>
    </form>
    <a>admin@example.com</a>
    <br
    <a>akses123</a>
  </div>

  <p style="text-align:center;color:var(--muted);font-size:.72rem;margin-top:20px"><?= e(APP_NAME) ?> v<?= e(APP_VERSION) ?></p>
</div>

<script>
function togglePassword() {
  const input = document.getElementById('password');
  const icon  = document.getElementById('eye-icon');
  if (input.type === 'password') {
    input.type = 'text';
    icon.innerHTML = '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"/>';
  } else {
    input.type = 'password';
    icon.innerHTML = '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>';
  }
}
document.getElementById('email').focus();
</script>
</body>
</html>