<?php
// ── quiz/start.php ────────────────────────────────────────────
require_once __DIR__ . '/../includes/auth.php';
requireLogin('student');
$pdo    = getPDO();
$uid    = currentUser()['id'];
$quizId = (int)($_GET['id'] ?? 0);

// Load quiz
$quiz = $pdo->prepare('SELECT * FROM quizzes WHERE id=? AND is_active=1');
$quiz->execute([$quizId]); $quiz = $quiz->fetch();
if (!$quiz) { header('Location: /examportal/student/quizzes.php?err=notfound'); exit; }

// Check time window
$now = time();
if ($quiz['start_time'] && strtotime($quiz['start_time']) > $now) {
    header('Location: /examportal/student/quizzes.php?err=notopen'); exit;
}
if ($quiz['end_time'] && strtotime($quiz['end_time']) < $now) {
    header('Location: /examportal/student/quizzes.php?err=closed'); exit;
}

// Already completed?
$existing = $pdo->prepare('SELECT status FROM quiz_attempts WHERE user_id=? AND quiz_id=?');
$existing->execute([$uid, $quizId]); $existing = $existing->fetch();
if ($existing && in_array($existing['status'], ['submitted','auto_submitted'])) {
    header('Location: /examportal/student/result_detail.php?quiz_id='.$quizId); exit;
}
// Resume in-progress
if ($existing && $existing['status'] === 'in_progress') {
    header('Location: /examportal/quiz/attempt.php?id='.$quizId); exit;
}

// Question count
$qCount = $pdo->prepare('SELECT COUNT(*) FROM questions WHERE quiz_id=?');
$qCount->execute([$quizId]); $qCount = (int)$qCount->fetchColumn();

// POST: create attempt and redirect to quiz
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf'] ?? '')) { die('CSRF error'); }
    // Create attempt record
    $pdo->prepare('INSERT INTO quiz_attempts (user_id,quiz_id,status) VALUES (?,?,?)')
        ->execute([$uid, $quizId, 'in_progress']);
    header('Location: /examportal/quiz/attempt.php?id='.$quizId);
    exit;
}

$csrf      = csrfToken();
$pageTitle = 'Start: ' . $quiz['title'];
include __DIR__ . '/../includes/header.php';
?>

<div style="max-width:640px;margin:0 auto">
  <div class="page-header">
    <div>
      <h1 class="page-header__title"><?= h($quiz['title']) ?></h1>
      <p class="page-header__sub"><a href="/examportal/student/quizzes.php">← Back to Quizzes</a></p>
    </div>
  </div>

  <?php if ($quiz['description']): ?>
    <p style="margin-bottom:1.5rem;color:var(--text-muted)"><?= h($quiz['description']) ?></p>
  <?php endif; ?>

  <!-- Info card -->
  <div class="card mb-lg">
    <div class="card__header"><h2 class="card__title">Before You Begin</h2></div>
    <div class="card__body">
      <div class="stats-grid" style="grid-template-columns:repeat(3,1fr)">
        <div class="stat-card">
          <div class="stat-card__label">Questions</div>
          <div class="stat-card__value"><?= $qCount ?></div>
        </div>
        <div class="stat-card">
          <div class="stat-card__label">Duration</div>
          <div class="stat-card__value"><?= $quiz['duration'] ?></div>
          <div class="stat-card__sub">minutes</div>
        </div>
        <div class="stat-card">
          <div class="stat-card__label">Ends At</div>
          <div class="stat-card__value" style="font-size:1.1rem">
            <?= $quiz['end_time'] ? date('H:i', strtotime($quiz['end_time'])) : 'Open' ?>
          </div>
        </div>
      </div>

      <hr class="divider">

      <h3 style="font-weight:700;margin-bottom:.75rem">📋 Instructions</h3>
      <ul style="padding-left:1.5rem;color:var(--text-muted);font-size:.92rem;line-height:2">
        <li>Once you start, the timer cannot be paused.</li>
        <li>You can change answers while the quiz is running. Your final selected answers are saved on submit.</li>
        <li>The quiz will auto-submit when the timer reaches zero.</li>
        <li>You must grant <strong>front camera</strong> and <strong>entire screen</strong> capture permission before the exam starts.</li>
        <li>Stay in <strong>fullscreen mode</strong> throughout the exam.</li>
        <li>Do <strong>not</strong> switch tabs or minimise the window — this will be flagged.</li>
        <li>Right-click, copy, and paste are disabled during the exam.</li>
        <li>Question order and options will be <strong>randomised</strong>.</li>
      </ul>

      <hr class="divider">

      <form method="POST">
        <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
        <div style="display:flex;align-items:center;gap:1rem;flex-wrap:wrap">
          <label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-size:.9rem">
            <input type="checkbox" id="agree-chk" required>
            I have read the instructions and am ready to begin.
          </label>
        </div>
        <button class="btn btn--amber btn--lg btn--full mt-md" type="submit" id="start-btn" disabled>
          🚀 Start Quiz Now
        </button>
      </form>
    </div>
  </div>
</div>

<script>
document.getElementById('agree-chk').addEventListener('change', function() {
  document.getElementById('start-btn').disabled = !this.checked;
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
