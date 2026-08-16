<?php
if (defined('LOADER_PLUGIN')) return;
define('LOADER_PLUGIN', true);

// pastikan cuma jalan di web
if (php_sapi_name() === 'cli') return;

// inject langsung (tanpa buffer)
echo '
<style>
#page-loader {
  position: fixed;
  inset: 0;
  background: #0a0a0f;
  display: flex;
  align-items: center;
  justify-content: center;
  z-index: 9999;
  transition: opacity .4s ease, visibility .4s;
}
#page-loader.hide { opacity:0; visibility:hidden; }

.spinner {
  width:50px;height:50px;
  border:3px solid rgba(245,158,11,.2);
  border-top:3px solid #f59e0b;
  border-radius:50%;
  animation:spin 1s linear infinite;
}
@keyframes spin { to { transform: rotate(360deg); } }
</style>

<div id="page-loader">
  <div class="spinner"></div>
</div>

<script>
window.addEventListener("load", function(){
  var l = document.getElementById("page-loader");
  setTimeout(function(){
    if(l) l.classList.add("hide");
  }, 300);
});
</script>
';