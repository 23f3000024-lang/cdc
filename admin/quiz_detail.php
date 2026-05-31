<?php
// ── admin/quiz_detail.php ─────────────────────────────────────
require_once __DIR__ . '/../includes/auth.php';
requireLogin('admin');
$pdo    = getPDO();
$quizId = (int)($_GET['id'] ?? 0);

$quiz = $pdo->prepare('SELECT * FROM quizzes WHERE id=?');
$quiz->execute([$quizId]); $quiz = $quiz->fetch();
if (!$quiz) { header('Location: /examportal/admin/quizzes.php'); exit; }

// Results with rank
$results = $pdo->prepare("
  SELECT r.*, u.name AS student, u.email,
         (SELECT COUNT(*) FROM activity_logs al WHERE al.user_id=r.user_id AND al.quiz_id=r.quiz_id
          AND al.event_type IN ('tab_switch','window_blur','fullscreen_exit')) AS flag_count
  FROM results r JOIN users u ON u.id=r.user_id
  WHERE r.quiz_id=? ORDER BY r.score DESC, r.submitted_at ASC
");
$results->execute([$quizId]); $results = $results->fetchAll();

// Compute ranks
$rank = 1;
foreach ($results as &$row) { $row['rank'] = $rank++; }
unset($row);

// Export CSV
if (isset($_GET['export'])) {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="results_quiz_'.$quizId.'.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Rank','Student','Email','Score','Total','Percentage','Flags','Submitted At']);
    foreach ($results as $r) {
        fputcsv($out, [$r['rank'],$r['student'],$r['email'],$r['score'],$r['total_marks'],round($r['percentage'],2),$r['flag_count'],$r['submitted_at']]);
    }
    fclose($out); exit;
}

$pageTitle = 'Quiz: ' . $quiz['title'];
include __DIR__ . '/../includes/header.php';
?>

<?php if (isset($_GET['msg']) && $_GET['msg']==='created'): ?>
  <div class="alert alert--success" data-autohide>Quiz created successfully! Add questions below.</div>
<?php endif; ?>

<div class="page-header">
  <div>
    <h1 class="page-header__title"><?= h($quiz['title']) ?></h1>
    <p class="page-header__sub"><a href="/examportal/admin/quizzes.php">← Quizzes</a></p>
  </div>
  <div class="flex gap-sm">
    <a href="/examportal/admin/quiz_form.php?id=<?= $quizId ?>" class="btn btn--outline">Edit Quiz</a>
    <a href="/examportal/admin/quiz_detail.php?id=<?= $quizId ?>&export=1" class="btn btn--primary">↓ Export CSV</a>
  </div>
</div>

<!-- Quiz meta -->
<div class="stats-grid mb-lg">
  <div class="stat-card">
    <div class="stat-card__label">Status</div>
    <div style="margin-top:6px">
      <span class="badge <?= $quiz['is_active'] ? 'badge--active' : 'badge--inactive' ?>" style="font-size:.95rem">
        <?= $quiz['is_active'] ? 'Active' : 'Inactive' ?>
      </span>
    </div>
  </div>
  <div class="stat-card">
    <div class="stat-card__label">Duration</div>
    <div class="stat-card__value"><?= $quiz['duration'] ?></div>
    <div class="stat-card__sub">minutes</div>
  </div>
  <div class="stat-card">
    <div class="stat-card__label">Submissions</div>
    <div class="stat-card__value"><?= count($results) ?></div>
  </div>
  <div class="stat-card">
    <div class="stat-card__label">Avg Score</div>
    <div class="stat-card__value">
      <?= count($results) ? round(array_sum(array_column($results,'percentage'))/count($results),1) . '%' : '—' ?>
    </div>
  </div>
</div>

<!-- Leaderboard -->
<div class="card">
  <div class="card__header">
    <h2 class="card__title">Leaderboard</h2>
    <span class="text-muted" style="font-size:.85rem"><?= count($results) ?> submissions</span>
  </div>
  <div class="card__body" style="padding:0">
    <div class="table-wrap">
      <table>
        <thead>
          <tr><th>Rank</th><th>Student</th><th>Email</th><th>Score</th><th>Total</th><th>%</th><th>Flags</th><th>Submitted</th></tr>
        </thead>
        <tbody>
          <?php if (!$results): ?>
            <tr><td colspan="8" class="text-muted text-center" style="padding:2rem">No submissions yet.</td></tr>
          <?php endif; ?>
          <?php foreach ($results as $r): ?>
          <tr>
            <td><?php
              $medal = ['🥇','🥈','🥉'];
              echo isset($medal[$r['rank']-1]) ? $medal[$r['rank']-1] : '#'.$r['rank'];
            ?></td>
            <td><?= h($r['student']) ?></td>
            <td><?= h($r['email'])   ?></td>
            <td><?= $r['score']      ?></td>
            <td><?= $r['total_marks'] ?></td>
            <td>
              <div style="display:flex;align-items:center;gap:8px;">
                <div class="progress-wrap" style="width:60px">
                  <div class="progress-bar" style="width:<?= min(100,round($r['percentage'])) ?>%"></div>
                </div>
                <span><?= round($r['percentage'],1) ?>%</span>
              </div>
            </td>
            <td>
              <?php if ($r['flag_count'] > 0): ?>
                <a href="/examportal/admin/activity_logs.php?user_id=<?= $r['user_id'] ?>&quiz_id=<?= $quizId ?>">
                  <span class="badge badge--danger">⚑ <?= $r['flag_count'] ?></span>
                </a>
              <?php else: ?>
                <span class="badge badge--active">✓ Clean</span>
              <?php endif; ?>
            </td>
            <td><?= h($r['submitted_at']) ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
