<?php
// ── student/dashboard.php ─────────────────────────────────────
require_once __DIR__ . '/../includes/auth.php';
requireLogin('student');
$pdo  = getPDO();
$uid  = currentUser()['id'];

// KPIs
$attempted  = $pdo->prepare('SELECT COUNT(*) FROM results WHERE user_id=?');
$attempted->execute([$uid]); $attempted = (int)$attempted->fetchColumn();

$avgScore   = $pdo->prepare('SELECT AVG(percentage) FROM results WHERE user_id=?');
$avgScore->execute([$uid]); $avgScore = round($avgScore->fetchColumn() ?? 0, 1);

$bestScore  = $pdo->prepare('SELECT MAX(percentage) FROM results WHERE user_id=?');
$bestScore->execute([$uid]); $bestScore = round($bestScore->fetchColumn() ?? 0, 1);

// Available quizzes (active, not yet attempted)
$available = $pdo->prepare("
    SELECT q.*,
           (SELECT COUNT(*) FROM questions WHERE quiz_id=q.id) AS q_count
    FROM quizzes q
    WHERE q.is_active = 1
      AND q.id NOT IN (SELECT quiz_id FROM quiz_attempts WHERE user_id=?)
      AND (q.end_time IS NULL OR q.end_time > NOW())
    ORDER BY q.start_time IS NULL, q.start_time ASC, q.created_at DESC
");
$available->execute([$uid]); $available = $available->fetchAll();

// Recent results
$recent = $pdo->prepare("
    SELECT r.*, qz.title AS quiz
    FROM results r JOIN quizzes qz ON qz.id=r.quiz_id
    WHERE r.user_id=?
    ORDER BY r.submitted_at DESC LIMIT 5
");
$recent->execute([$uid]); $recent = $recent->fetchAll();

// Performance per quiz (for mini analytics)
$perQuiz = $pdo->prepare("
    SELECT qz.title, r.percentage, r.submitted_at
    FROM results r JOIN quizzes qz ON qz.id=r.quiz_id
    WHERE r.user_id=? ORDER BY r.submitted_at ASC LIMIT 10
");
$perQuiz->execute([$uid]); $perQuiz = $perQuiz->fetchAll();

$pageTitle = 'My Dashboard';
include __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-header__title">Hello, <?= h(currentUser()['name']) ?> 👋</h1>
    <p class="page-header__sub">Here's your exam overview</p>
  </div>
  <a href="/examportal/student/quizzes.php" class="btn btn--amber">Browse Quizzes</a>
</div>

<!-- KPIs -->
<div class="stats-grid">
  <div class="stat-card">
    <div class="stat-card__label">Quizzes Taken</div>
    <div class="stat-card__value"><?= $attempted ?></div>
  </div>
  <div class="stat-card">
    <div class="stat-card__label">Average Score</div>
    <div class="stat-card__value"><?= $avgScore ?>%</div>
  </div>
  <div class="stat-card">
    <div class="stat-card__label">Best Score</div>
    <div class="stat-card__value" style="color:var(--success)"><?= $bestScore ?>%</div>
  </div>
  <div class="stat-card">
    <div class="stat-card__label">Available Now</div>
    <div class="stat-card__value" style="color:var(--amber-dim)"><?= count($available) ?></div>
  </div>
</div>

<!-- Performance Chart -->
<?php if (count($perQuiz) > 1): ?>
<div class="card mb-lg">
  <div class="card__header"><h2 class="card__title">Performance Trend</h2></div>
  <div class="card__body">
    <canvas id="perf-chart" height="80"></canvas>
  </div>
</div>
<script>
window.__PERF_DATA = <?= json_encode(array_map(fn($r) => [
  'label' => mb_strimwidth($r['title'],0,20,'…'),
  'value' => round($r['percentage'],1)
], $perQuiz)) ?>;
</script>
<?php endif; ?>

<div style="display:grid;grid-template-columns:1fr 1fr;gap:1.5rem;flex-wrap:wrap">
  <!-- Available Quizzes -->
  <div class="card">
    <div class="card__header">
      <h2 class="card__title">Available Quizzes</h2>
      <a href="/examportal/student/quizzes.php" class="btn btn--outline btn--sm">View All</a>
    </div>
    <div class="card__body">
      <?php if (!$available): ?>
        <p class="text-muted text-center" style="padding:1rem">No new quizzes available right now.</p>
      <?php endif; ?>
      <?php foreach (array_slice($available,0,5) as $q): ?>
      <div style="display:flex;align-items:center;justify-content:space-between;padding:10px 0;border-bottom:1px solid var(--border)">
        <div>
          <div style="font-weight:600"><?= h($q['title']) ?></div>
          <div class="text-muted" style="font-size:.8rem"><?= $q['q_count'] ?> questions · <?= $q['duration'] ?> min</div>
        </div>
        <a href="/examportal/quiz/start.php?id=<?= $q['id'] ?>" class="btn btn--amber btn--sm">Start →</a>
      </div>
      <?php endforeach; ?>
    </div>
  </div>

  <!-- Recent Results -->
  <div class="card">
    <div class="card__header">
      <h2 class="card__title">Recent Results</h2>
      <a href="/examportal/student/results.php" class="btn btn--outline btn--sm">View All</a>
    </div>
    <div class="card__body" style="padding:0">
      <table>
        <thead><tr><th>Quiz</th><th>Score</th><th>%</th></tr></thead>
        <tbody>
          <?php if (!$recent): ?>
            <tr><td colspan="3" class="text-muted text-center" style="padding:2rem">No results yet.</td></tr>
          <?php endif; ?>
          <?php foreach ($recent as $r): ?>
          <tr>
            <td><?= h(mb_strimwidth($r['quiz'],0,30,'…')) ?></td>
            <td><?= $r['score'] ?>/<?= $r['total_marks'] ?></td>
            <td>
              <div class="flex gap-sm" style="align-items:center">
                <div class="progress-wrap" style="width:50px">
                  <div class="progress-bar" style="width:<?= min(100,round($r['percentage'])) ?>%;background:<?= $r['percentage']>=60?'var(--success)':'var(--danger)' ?>"></div>
                </div>
                <?= round($r['percentage'],1) ?>%
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- Chart.js mini -->
<?php if (count($perQuiz) > 1): ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
const ctx = document.getElementById('perf-chart').getContext('2d');
const d = window.__PERF_DATA;
new Chart(ctx, {
  type: 'line',
  data: {
    labels: d.map(r => r.label),
    datasets: [{
      label: 'Score %',
      data: d.map(r => r.value),
      borderColor: '#f5a623',
      backgroundColor: 'rgba(245,166,35,.1)',
      borderWidth: 2.5,
      pointBackgroundColor: '#f5a623',
      tension: 0.35,
      fill: true
    }]
  },
  options: {
    plugins: { legend: { display: false } },
    scales: {
      y: { min: 0, max: 100, ticks: { callback: v => v + '%' }, grid: { color: 'rgba(0,0,0,.05)' } },
      x: { grid: { display: false } }
    }
  }
});
</script>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
