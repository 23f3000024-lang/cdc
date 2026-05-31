<?php
// ── student/quizzes.php ───────────────────────────────────────
require_once __DIR__ . '/../includes/auth.php';
requireLogin('student');
$pdo = getPDO();
$uid = currentUser()['id'];

// All active quizzes with attempt status
$quizzes = $pdo->prepare("
    SELECT q.*,
           (SELECT COUNT(*) FROM questions WHERE quiz_id=q.id) AS q_count,
           (SELECT status FROM quiz_attempts WHERE user_id=? AND quiz_id=q.id LIMIT 1) AS attempt_status,
           (SELECT percentage FROM results WHERE user_id=? AND quiz_id=q.id LIMIT 1) AS my_score
    FROM quizzes q
    WHERE q.is_active = 1
      AND (q.end_time IS NULL OR q.end_time > NOW())
    ORDER BY q.start_time IS NULL, q.start_time ASC
");
$quizzes->execute([$uid, $uid]);
$quizzes = $quizzes->fetchAll();

$pageTitle = 'Available Quizzes';
include __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
  <h1 class="page-header__title">Quizzes</h1>
</div>

<?php if (!$quizzes): ?>
  <div class="card">
    <div class="card__body text-center">
      <p style="font-size:1.1rem;color:var(--text-muted);padding:2rem">No quizzes are available right now. Check back later.</p>
    </div>
  </div>
<?php else: ?>
<div class="quiz-grid">
  <?php foreach ($quizzes as $q): ?>
  <?php
    $done      = in_array($q['attempt_status'], ['submitted','auto_submitted']);
    $inProgress = $q['attempt_status'] === 'in_progress';
    $notStarted = !$q['attempt_status'];
    $tooEarly   = $q['start_time'] && strtotime($q['start_time']) > time();
  ?>
  <div class="quiz-card">
    <div class="quiz-card__title"><?= h($q['title']) ?></div>
    <?php if ($q['description']): ?>
      <p class="text-muted" style="font-size:.88rem"><?= h($q['description']) ?></p>
    <?php endif; ?>
    <div class="quiz-card__meta">
      <span>📝 <?= $q['q_count'] ?> questions</span>
      <span>⏱ <?= $q['duration'] ?> min</span>
      <?php if ($q['start_time']): ?>
        <span>🗓 <?= date('d M, H:i', strtotime($q['start_time'])) ?></span>
      <?php endif; ?>
    </div>
    <?php if ($done): ?>
      <div class="flex" style="align-items:center;gap:8px;margin-top:auto">
        <span class="badge badge--active">✓ Completed — <?= round($q['my_score'],1) ?>%</span>
        <a href="/examportal/student/result_detail.php?quiz_id=<?= $q['id'] ?>" class="btn btn--outline btn--sm">View Result</a>
      </div>
    <?php elseif ($inProgress): ?>
      <div class="quiz-card__footer">
        <a href="/examportal/quiz/attempt.php?id=<?= $q['id'] ?>" class="btn btn--warning" style="background:var(--warning);color:#fff">Resume Quiz →</a>
      </div>
    <?php elseif ($tooEarly): ?>
      <div class="quiz-card__footer">
        <span class="badge badge--warning">Opens <?= date('d M H:i', strtotime($q['start_time'])) ?></span>
      </div>
    <?php else: ?>
      <div class="quiz-card__footer">
        <a href="/examportal/quiz/start.php?id=<?= $q['id'] ?>" class="btn btn--amber">Start Quiz →</a>
      </div>
    <?php endif; ?>
  </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
