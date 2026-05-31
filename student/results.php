<?php
// ── student/results.php ───────────────────────────────────────
require_once __DIR__ . '/../includes/auth.php';
requireLogin('student');
$pdo = getPDO();
$uid = currentUser()['id'];

$results = $pdo->prepare("
    SELECT r.*, qz.title AS quiz, qz.id AS quiz_id
    FROM results r JOIN quizzes qz ON qz.id=r.quiz_id
    WHERE r.user_id=?
    ORDER BY r.submitted_at DESC
");
$results->execute([$uid]);
$results = $results->fetchAll();

$pageTitle = 'My Results';
include __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
  <h1 class="page-header__title">My Results</h1>
</div>

<div class="card">
  <div class="card__body" style="padding:0">
    <div class="table-wrap">
      <table>
        <thead>
          <tr><th>Quiz</th><th>Score</th><th>Out of</th><th>Percentage</th><th>Submitted</th><th></th></tr>
        </thead>
        <tbody>
          <?php if (!$results): ?>
            <tr><td colspan="6" class="text-muted text-center" style="padding:2.5rem">
              You haven't completed any quizzes yet. <a href="/examportal/student/quizzes.php">Browse quizzes →</a>
            </td></tr>
          <?php endif; ?>
          <?php foreach ($results as $r): ?>
          <tr>
            <td><strong><?= h($r['quiz']) ?></strong></td>
            <td><?= $r['score'] ?></td>
            <td><?= $r['total_marks'] ?></td>
            <td>
              <div class="flex gap-sm" style="align-items:center">
                <div class="progress-wrap" style="width:70px">
                  <div class="progress-bar"
                       style="width:<?= min(100,round($r['percentage'])) ?>%;background:<?= $r['percentage']>=60?'var(--success)':'var(--danger)' ?>"></div>
                </div>
                <strong><?= round($r['percentage'],1) ?>%</strong>
              </div>
            </td>
            <td><?= h($r['submitted_at']) ?></td>
            <td><a href="/examportal/student/result_detail.php?quiz_id=<?= $r['quiz_id'] ?>" class="btn btn--outline btn--sm">Details</a></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
