<?php
// ── includes/footer.php ───────────────────────────────────────
?>
</main>
<footer class="page-footer">
  <p>Circuit Design Challange (CDC) &copy; <?= date('Y') ?> — Crafted with ❤️ by <a href="https://krakhilesh.netlify.app/" target="_blank" rel="noopener">akhilesh</a></p>
</footer>
<script src="/examportal/assets/js/main.js"></script>
<?php if (!empty($extraScripts)):
    foreach ($extraScripts as $s): ?>
<script src="/examportal/<?= h($s) ?>"></script>
<?php endforeach; endif; ?>
</body>
</html>
