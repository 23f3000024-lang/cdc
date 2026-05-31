<?php
// ── admin/dashboard.php ───────────────────────────────────────
require_once __DIR__ . '/../includes/auth.php';
requireLogin('admin');

$pdo = getPDO();

// KPIs
$stats = [];
$stats['students'] = $pdo->query("SELECT COUNT(*) FROM users WHERE role='student'")->fetchColumn();
$stats['quizzes']  = $pdo->query("SELECT COUNT(*) FROM quizzes")->fetchColumn();
$stats['attempts'] = $pdo->query("SELECT COUNT(*) FROM quiz_attempts WHERE status IN ('submitted','auto_submitted')")->fetchColumn();
$stats['flags']    = $pdo->query("SELECT COUNT(*) FROM activity_logs WHERE event_type IN ('tab_switch','window_blur','fullscreen_exit')")->fetchColumn();

// Recent quizzes
$recentQ = $pdo->query("
  SELECT q.id, q.title, q.is_active, q.start_time, q.end_time, q.duration,
         COUNT(DISTINCT qa.id) AS attempts
  FROM quizzes q
  LEFT JOIN quiz_attempts qa ON qa.quiz_id = q.id
  GROUP BY q.id
  ORDER BY q.created_at DESC LIMIT 5
")->fetchAll();

// Recent results
$recentR = $pdo->query("
  SELECT r.score, r.total_marks, r.percentage, u.name AS student, qz.title AS quiz,
         r.submitted_at
  FROM results r
  JOIN users u   ON u.id = r.user_id
  JOIN quizzes qz ON qz.id = r.quiz_id
  ORDER BY r.submitted_at DESC LIMIT 10
")->fetchAll();

// Live attempts
$live = $pdo->query("
  SELECT qa.id, u.name AS student, qz.title AS quiz, qa.started_at
  FROM quiz_attempts qa
  JOIN users u   ON u.id = qa.user_id
  JOIN quizzes qz ON qz.id = qa.quiz_id
  WHERE qa.status = 'in_progress'
  ORDER BY qa.started_at DESC
")->fetchAll();

$pageTitle = 'Admin Dashboard';
include __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-header__title">Dashboard</h1>
    <p class="page-header__sub">Welcome back, <?= h(currentUser()['name']) ?></p>
  </div>
  <a href="/examportal/admin/quiz_form.php" class="btn btn--amber">+ New Quiz</a>
</div>

<!-- KPI Cards -->
<div class="stats-grid">
  <div class="stat-card">
    <div class="stat-card__label">Students</div>
    <div class="stat-card__value"><?= $stats['students'] ?></div>
    <div class="stat-card__sub">Registered accounts</div>
  </div>
  <div class="stat-card">
    <div class="stat-card__label">Quizzes</div>
    <div class="stat-card__value"><?= $stats['quizzes'] ?></div>
    <div class="stat-card__sub">Total created</div>
  </div>
  <div class="stat-card">
    <div class="stat-card__label">Submissions</div>
    <div class="stat-card__value"><?= $stats['attempts'] ?></div>
    <div class="stat-card__sub">Completed attempts</div>
  </div>
  <div class="stat-card">
    <div class="stat-card__label" style="color:var(--danger)">Flags</div>
    <div class="stat-card__value" style="color:var(--danger)"><?= $stats['flags'] ?></div>
    <div class="stat-card__sub">Suspicious events</div>
  </div>
</div>

<!-- Live Attempts -->
<?php if ($live): ?>
<div class="card mb-lg">
  <div class="card__header">
    <h2 class="card__title">🔴 Live Attempts (<?= count($live) ?>)</h2>
  </div>
  <div class="card__body">
    <div class="table-wrap">
      <table>
        <thead><tr><th>Student</th><th>Quiz</th><th>Started</th></tr></thead>
        <tbody>
          <?php foreach ($live as $row): ?>
          <tr>
            <td><?= h($row['student']) ?></td>
            <td><?= h($row['quiz'])    ?></td>
            <td><?= h($row['started_at']) ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
<?php endif; ?>

<div style="display:grid;grid-template-columns:1fr 1fr;gap:1.5rem;flex-wrap:wrap;">
  <!-- Recent Quizzes -->
  <div class="card">
    <div class="card__header">
      <h2 class="card__title">Recent Quizzes</h2>
      <a href="/examportal/admin/quizzes.php" class="btn btn--outline btn--sm">View All</a>
    </div>
    <div class="card__body" style="padding:0">
      <div class="table-wrap">
        <table>
          <thead><tr><th>Title</th><th>Duration</th><th>Attempts</th><th>Status</th></tr></thead>
          <tbody>
            <?php if (!$recentQ): ?>
              <tr><td colspan="4" class="text-muted text-center" style="padding:2rem">No quizzes yet.</td></tr>
            <?php endif; ?>
            <?php foreach ($recentQ as $q): ?>
            <tr>
              <td><a href="/examportal/admin/quiz_detail.php?id=<?= $q['id'] ?>"><?= h($q['title']) ?></a></td>
              <td><?= $q['duration'] ?> min</td>
              <td><?= $q['attempts'] ?></td>
              <td><span class="badge <?= $q['is_active'] ? 'badge--active' : 'badge--inactive' ?>"><?= $q['is_active'] ? 'Active' : 'Inactive' ?></span></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Recent Results -->
  <div class="card">
    <div class="card__header">
      <h2 class="card__title">Recent Results</h2>
      <a href="/examportal/admin/results.php" class="btn btn--outline btn--sm">View All</a>
    </div>
    <div class="card__body" style="padding:0">
      <div class="table-wrap">
        <table>
          <thead><tr><th>Student</th><th>Quiz</th><th>Score</th><th>%</th></tr></thead>
          <tbody>
            <?php if (!$recentR): ?>
              <tr><td colspan="4" class="text-muted text-center" style="padding:2rem">No results yet.</td></tr>
            <?php endif; ?>
            <?php foreach ($recentR as $r): ?>
            <tr>
              <td><?= h($r['student']) ?></td>
              <td><?= h(mb_strimwidth($r['quiz'], 0, 25, '…')) ?></td>
              <td><?= $r['score'] ?>/<?= $r['total_marks'] ?></td>
              <td><?= round($r['percentage'], 1) ?>%</td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
