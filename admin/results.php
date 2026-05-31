<?php
// ── admin/results.php ─────────────────────────────────────────
require_once __DIR__ . '/../includes/auth.php';
requireLogin('admin');
$pdo = getPDO();

$filterQuiz = (int)($_GET['quiz_id'] ?? 0);
$quizzes    = $pdo->query('SELECT id,title FROM quizzes ORDER BY title')->fetchAll();

$where  = $filterQuiz ? 'WHERE r.quiz_id=' . $filterQuiz : '';
$results = $pdo->query("
  SELECT r.*, u.name AS student, qz.title AS quiz
  FROM results r
  JOIN users u   ON u.id  = r.user_id
  JOIN quizzes qz ON qz.id = r.quiz_id
  $where
  ORDER BY r.submitted_at DESC
")->fetchAll();

$pageTitle = 'All Results';
include __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
  <h1 class="page-header__title">Results</h1>
  <form method="GET" class="flex gap-sm">
    <select class="form-control" name="quiz_id" style="min-width:200px">
      <option value="">All Quizzes</option>
      <?php foreach ($quizzes as $q): ?>
        <option value="<?= $q['id'] ?>" <?= $filterQuiz===$q['id']?'selected':''?>><?= h($q['title']) ?></option>
      <?php endforeach; ?>
    </select>
    <button class="btn btn--primary" type="submit">Filter</button>
  </form>
</div>

<div class="card">
  <div class="card__body" style="padding:0">
    <div class="table-wrap">
      <table>
        <thead><tr><th>Student</th><th>Quiz</th><th>Score</th><th>Total</th><th>%</th><th>Submitted</th></tr></thead>
        <tbody>
          <?php if (!$results): ?><tr><td colspan="6" class="text-muted text-center" style="padding:2rem">No results found.</td></tr><?php endif; ?>
          <?php foreach ($results as $r): ?>
          <tr>
            <td><?= h($r['student']) ?></td>
            <td><?= h($r['quiz'])    ?></td>
            <td><?= $r['score']      ?></td>
            <td><?= $r['total_marks'] ?></td>
            <td><?= round($r['percentage'],1) ?>%</td>
            <td><?= h($r['submitted_at']) ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
