/**
 * assets/app.js — WorkMatch shared JS
 * Handles: sidebar toggle, flash auto-dismiss, confirm dialogs, table row click
 */

(function () {
  'use strict';

  // ── SIDEBAR ──────────────────────────────────────────────────────────────────
  window.openSidebar = function () {
    const s = document.getElementById('sidebar');
    const o = document.getElementById('sidebar-overlay');
    if (s) s.classList.remove('-translate-x-full');
    if (o) o.classList.remove('hidden');
  };

  window.closeSidebar = function () {
    const s = document.getElementById('sidebar');
    const o = document.getElementById('sidebar-overlay');
    if (s) s.classList.add('-translate-x-full');
    if (o) o.classList.add('hidden');
  };

  // Close sidebar on Escape
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') window.closeSidebar();
  });

  // ── FLASH AUTO-DISMISS ────────────────────────────────────────────────────────
  function autoDismissFlash() {
    const flash = document.getElementById('flash-msg');
    if (flash) {
      setTimeout(function () {
        flash.style.transition = 'opacity .4s ease';
        flash.style.opacity = '0';
        setTimeout(function () { flash.remove(); }, 400);
      }, 3500);
    }
  }
  autoDismissFlash();

  // ── CONFIRM DELETE helper (global) ────────────────────────────────────────────
  window.confirmDelete = function (name) {
    return confirm('Hapus "' + name + '"?\nTindakan ini tidak dapat dibatalkan.');
  };

  // ── CLICKABLE TABLE ROWS ──────────────────────────────────────────────────────
  // Any <tr data-href="url"> becomes clickable
  document.addEventListener('click', function (e) {
    const row = e.target.closest('tr[data-href]');
    if (row && !e.target.closest('a, button, form, select, input')) {
      window.location.href = row.dataset.href;
    }
  });

  // Add pointer cursor to clickable rows
  document.querySelectorAll('tr[data-href]').forEach(function (row) {
    row.style.cursor = 'pointer';
  });

  // ── ROLE ↔ PERUSAHAAN TOGGLE (user form) ─────────────────────────────────────
  window.handleRoleChange = function () {
    const role = document.getElementById('role');
    const wrap = document.getElementById('perusahaan-wrap');
    const sel  = document.getElementById('perusahaan_id');
    if (!role || !wrap) return;
    if (role.value === 'admin') {
      wrap.classList.add('opacity-40', 'pointer-events-none');
      if (sel) sel.value = '';
    } else {
      wrap.classList.remove('opacity-40', 'pointer-events-none');
    }
  };

  // Init on load
  if (typeof window.handleRoleChange === 'function') {
    window.handleRoleChange();
  }

  // ── PASSWORD TOGGLE ───────────────────────────────────────────────────────────
  window.togglePaswd = function (id) {
    const el = document.getElementById(id);
    if (!el) return;
    el.type = el.type === 'password' ? 'text' : 'password';
  };

  // ── STATUS SELECT HIGHLIGHT ───────────────────────────────────────────────────
  // Re-apply color classes when inline status dropdown changes
  document.querySelectorAll('select[name="status"]').forEach(function (sel) {
    sel.addEventListener('change', function () {
      const map = {
        menunggu: 'bg-amber-100 text-amber-700',
        diterima: 'bg-emerald-100 text-emerald-700',
        ditolak:  'bg-rose-100 text-rose-700',
      };
      Object.values(map).forEach(function (cls) {
        cls.split(' ').forEach(function (c) { sel.classList.remove(c); });
      });
      const classes = map[sel.value] || 'bg-gray-100 text-gray-700';
      classes.split(' ').forEach(function (c) { sel.classList.add(c); });
    });
  });

})();
