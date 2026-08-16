</main><!-- end main -->
</div><!-- end wrapper -->

<script src="assets/app.js"></script>
<script>
function openSidebar() {
  document.getElementById('sidebar').classList.remove('-translate-x-full');
  document.getElementById('sidebar-overlay').classList.remove('hidden');
}
function closeSidebar() {
  document.getElementById('sidebar').classList.add('-translate-x-full');
  document.getElementById('sidebar-overlay').classList.add('hidden');
}
</script>
<?php if (isset($extra_script)) echo $extra_script; ?>
</body>
</html>
