<?php
// partials/layout.php
if (!isset($active_nav)) $active_nav = '';
if (!isset($page_title)) $page_title = APP_NAME;
$flash = get_flash();
$role  = $_SESSION['user_role'] ?? '';
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title><?= e($page_title) ?> — <?= e(APP_NAME) ?></title>
  <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <style>
    :root {
      --bg:        #eef2f7;
      --surface:   #ffffff;
      --surface2:  #e4eaf2;
      --border:    #cdd6e2;
      --text:      #1a2b3c;
      --muted:     #64788f;
      --accent:    #1d6ef5;
      --accent-lt: #dbeafe;
      --accent-dk: #1552cc;
    }
    body { font-family: 'Plus Jakarta Sans', sans-serif; background: var(--bg); color: var(--text); }
    ::-webkit-scrollbar { width: 5px; }
    ::-webkit-scrollbar-track { background: var(--surface2); }
    ::-webkit-scrollbar-thumb { background: var(--border); border-radius: 99px; }
    @keyframes fadeUp { from { opacity:0; transform:translateY(10px); } to { opacity:1; transform:translateY(0); } }
    .animate-fadeup { animation: fadeUp .3s ease both; }
    @keyframes slideIn { from { opacity:0; transform:translateX(-8px); } to { opacity:1; transform:translateX(0); } }
    .toast-enter { animation: slideIn .3s ease both; }
    .nav-link { transition: all .15s ease; }
    .nav-active { background: var(--accent-lt); color: var(--accent); font-weight: 600; }
    .sidebar { background: var(--surface); border-right: 1px solid var(--border); transition: transform .3s ease; }
    .card { background: var(--surface); border: 1px solid var(--border); border-radius: 16px; box-shadow: 0 1px 4px rgba(26,43,60,.06); }
    input, select, textarea { background: var(--surface2); border: 1px solid var(--border); color: var(--text); border-radius: 10px; transition: border-color .15s, box-shadow .15s; }
    input:focus, select:focus, textarea:focus { outline: none; border-color: var(--accent); box-shadow: 0 0 0 3px rgba(29,110,245,.12); background: #fff; }
  </style>
  <?php if (isset($extra_head)) echo $extra_head; ?>
</head>
<body class="min-h-screen">

<div id="sidebar-overlay" class="fixed inset-0 bg-slate-700/30 backdrop-blur-sm z-20 hidden lg:hidden" onclick="closeSidebar()"></div>

<aside id="sidebar" class="sidebar fixed top-0 left-0 h-full w-64 z-30 flex flex-col -translate-x-full lg:translate-x-0">
  <div class="flex items-center gap-0 px-6 py-5" style="border-bottom:1px solid var(--border)">
      <div class="w-8 h-8 rounded-lg flex items-center justify-center" > 
        <svg 
          class="svg-icon w-7 h-7" 
          style="vertical-align: middle; fill: var(--ink); overflow: hidden;" 
          viewBox="0 0 1024 1024" 
          xmlns="http://www.w3.org/2000/svg"
        >
          <path fill="#000000"  d="M596.992 613.888c0-2.048 0-4.096-0.512-6.144 0.512-20.48-12.8-39.424-32.768-45.056-7.168-3.072-15.36-5.12-23.552-5.12h-112.64l8.704-155.136h161.792c20.48 0 37.376-16.384 37.376-37.376 0-20.48-16.896-37.376-37.376-37.376H440.32l1.024-18.432c2.56-41.984-29.696-77.824-71.68-80.384s-77.824 29.696-80.384 71.68l-15.872 284.672c-1.024 22.528 7.68 43.008 22.016 57.856 10.24 15.872 27.648 26.624 48.128 26.624h145.92L445.44 880.128c-5.12 25.088 10.752 49.152 35.328 54.784s49.152-10.752 54.784-35.328L590.848 640c4.096-7.68 6.144-16.896 6.144-26.112z" />
          <path fill="#000000"  d="M409.6 683.008h-171.52l-10.24-74.752c13.824-6.656 22.016-21.504 19.968-37.376l-28.672-209.92c-2.56-19.968-20.992-33.792-40.96-31.232-19.968 2.56-33.792 20.992-31.232 40.96l28.672 209.92c1.536 13.312 10.24 23.552 21.504 28.16l10.24 74.24c-11.776 2.048-20.48 11.776-20.48 24.064 0 13.312 10.752 24.064 24.064 24.064h54.272v83.456h83.968V731.648H409.6c13.312 0 24.576-10.752 24.576-24.064s-11.264-24.576-24.576-24.576zM349.696 899.072h-18.432V818.176h-43.008v81.408h-20.992c-37.888 0-68.608 22.016-68.608 49.152h219.136c0.512-27.648-30.208-49.664-68.096-49.664zM482.816 470.528h152.576v428.032h-38.4v44.544h138.752v-44.544h-40.96V470.528h132.096v-52.224h-344.064zM911.36 170.496c-7.168-2.56-15.872 3.072-19.456 13.312l-73.728 196.608h-170.496c-7.68 0-14.336 6.144-14.336 14.336 0 7.68 6.144 14.336 14.336 14.336h175.616c7.168 2.048 15.36-3.584 18.944-13.312l75.776-201.728c3.072-10.24 0.512-20.48-6.656-23.552zM396.288 210.944c47.616 0 86.016-36.352 86.016-81.408s-38.4-81.408-86.016-81.408-86.016 36.352-86.016 81.408 38.4 81.408 86.016 81.408z" />
        </svg>
      </div>
    <span style="font-weight:800;color:var(--text);font-size:1.1rem"><?= e(APP_NAME) ?></span>
  </div>

  <nav class="flex-1 px-3 py-4 space-y-1 overflow-y-auto">
    <p class="text-xs font-semibold uppercase tracking-widest px-3 mb-3" style="color:var(--muted)">Menu</p>

    <a href="dashboard.php" class="nav-link flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium <?= $active_nav==='dashboard'?'nav-active':'' ?>" style="<?= $active_nav!=='dashboard'?'color:var(--muted)':'' ?>">
      <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
      Dashboard
    </a>
    <a href="seleksi.php" class="nav-link flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium <?= $active_nav==='seleksi'?'nav-active':'' ?>" style="<?= $active_nav!=='seleksi'?'color:var(--muted)':'' ?>">
      <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/></svg>
      Seleksi
    </a>    
    <?php if (in_array($role, ['admin', 'admin_perusahaan'])): ?>
    <a href="lowongan.php" class="nav-link flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium <?= $active_nav==='lowongan'?'nav-active':'' ?>" style="<?= $active_nav!=='lowongan'?'color:var(--muted)':'' ?>">
      <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
      Lowongan
    </a>
    <?php endif; ?>
    <?php if ($role === 'admin'): ?>
    <a href="perusahaan.php" class="nav-link flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium <?= $active_nav==='perusahaan'?'nav-active':'' ?>" style="<?= $active_nav!=='perusahaan'?'color:var(--muted)':'' ?>">
      <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
      Perusahaan
    </a>
    <a href="user.php" class="nav-link flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium <?= $active_nav==='user'?'nav-active':'' ?>" style="<?= $active_nav!=='user'?'color:var(--muted)':'' ?>">
      <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
      Pengguna
    </a>
    <?php endif; ?>
  </nav>

  <div class="px-3 py-4" style="border-top:1px solid var(--border)">
    <div class="flex items-center gap-3 px-3 py-2.5 rounded-xl mb-2" style="background:var(--surface2)">
      <div class="w-8 h-8 rounded-full flex items-center justify-center shrink-0" style="background:var(--accent-lt)">
        <span class="text-xs font-bold" style="color:var(--accent)"><?= strtoupper(substr($_SESSION['user_name'] ?? 'U', 0, 1)) ?></span>
      </div>
      <div class="min-w-0">
        <p class="text-sm font-semibold truncate" style="color:var(--text)"><?= e($_SESSION['user_name'] ?? '') ?></p>
        <p class="text-xs truncate" style="color:var(--muted)"><?= e(role_label($role)) ?></p>
      </div>
    </div>

    <a href="panduan.php" class="nav-link flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium mb-1 <?= $active_nav==='panduan'?'nav-active':'' ?>" style="<?= $active_nav!=='panduan'?'color:var(--muted)':'' ?>">
      <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
      Panduan Penggunaan
    </a>

    <form method="POST" action="logout.php">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <button type="submit" class="w-full flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition-all" style="color:#dc2626" onmouseover="this.style.background='#fee2e2'" onmouseout="this.style.background='transparent'">
        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
        Keluar
      </button>
    </form>
  </div>
</aside>

<div class="lg:pl-64 min-h-screen flex flex-col">
  <header class="lg:hidden sticky top-0 z-10 flex items-center justify-between px-4 py-3" style="background:var(--surface);border-bottom:1px solid var(--border)">
    <button onclick="openSidebar()" class="p-2 rounded-lg transition-all" style="color:var(--muted)" onmouseover="this.style.background='var(--surface2)'" onmouseout="this.style.background='transparent'">
      <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
    </button>
    <span style="font-weight:700;color:var(--text)"><?= e(APP_NAME) ?></span>
    <a href="panduan.php" aria-label="Panduan Penggunaan" class="p-2 rounded-lg transition-all" style="color:var(--muted)" onmouseover="this.style.background='var(--surface2)'" onmouseout="this.style.background='transparent'">
      <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
    </a>
  </header>

  <?php if ($flash): ?>
  <div id="flash-msg" class="toast-enter fixed top-4 right-4 z-50 max-w-sm flex items-start gap-3 px-4 py-3 rounded-xl text-sm shadow-lg"
    style="<?= $flash['type']==='success'?'background:#d1fae5;border:1px solid #6ee7b7;color:#065f46':'background:#fee2e2;border:1px solid #fca5a5;color:#991b1b' ?>">
    <svg class="w-4 h-4 mt-0.5 shrink-0" fill="currentColor" viewBox="0 0 20 20">
      <?php if ($flash['type']==='success'): ?>
      <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
      <?php else: ?>
      <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z" clip-rule="evenodd"/>
      <?php endif; ?>
    </svg>
    <span><?= e($flash['message']) ?></span>
    <button onclick="document.getElementById('flash-msg').remove()" class="ml-auto -mr-1 opacity-50 hover:opacity-100">✕</button>
  </div>
  <script>setTimeout(() => { const f = document.getElementById('flash-msg'); if(f) f.remove(); }, 4000);</script>
  <?php endif; ?>

  <main class="flex-1 p-4 sm:p-6 lg:p-8 animate-fadeup">
