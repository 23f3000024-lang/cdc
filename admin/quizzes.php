<?php
// ── admin/quizzes.php ─────────────────────────────────────────
require_once __DIR__ . '/../includes/auth.php';
requireLogin('admin');
$pdo = getPDO();

// Toggle active
if (isset($_GET['toggle']) && is_numeric($_GET['toggle'])) {
    $stmt = $pdo->prepare('UPDATE quizzes SET is_active = NOT is_active WHERE id = ?');
    $stmt->execute([(int)$_GET['toggle']]);
    header('Location: /examportal/admin/quizzes.php?msg=toggled');
    exit;
}
// Delete
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $pdo->prepare('DELETE FROM quizzes WHERE id = ?')->execute([(int)$_GET['delete']]);
    header('Location: /examportal/admin/quizzes.php?msg=deleted');
    exit;
}

// Duplicate quiz with questions and options. Copies media references and keeps the copy inactive.
if (isset($_GET['duplicate']) && is_numeric($_GET['duplicate'])) {
    $sourceId = (int)$_GET['duplicate'];
    $quiz = $pdo->prepare('SELECT * FROM quizzes WHERE id = ?');
    $quiz->execute([$sourceId]);
    $quiz = $quiz->fetch();

    if ($quiz) {
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('
                INSERT INTO quizzes (title, description, start_time, end_time, duration, is_active, created_by)
                VALUES (?, ?, ?, ?, ?, 0, ?)
            ');
            $stmt->execute([
                $quiz['title'] . ' (Copy)',
                $quiz['description'],
                $quiz['start_time'],
                $quiz['end_time'],
                $quiz['duration'],
                currentUser()['id'],
            ]);
            $newQuizId = (int)$pdo->lastInsertId();

            $questions = $pdo->prepare('SELECT * FROM questions WHERE quiz_id=? ORDER BY order_num, id');
            $questions->execute([$sourceId]);
            $questionIns = $pdo->prepare('
                INSERT INTO questions (quiz_id, question_text, question_image, type, marks, order_num)
                VALUES (?, ?, ?, ?, ?, ?)
            ');
            $optionSel = $pdo->prepare('SELECT * FROM options WHERE question_id=? ORDER BY id');
            $optionIns = $pdo->prepare('
                INSERT INTO options (question_id, option_text, option_image, is_correct)
                VALUES (?, ?, ?, ?)
            ');

            foreach ($questions->fetchAll() as $question) {
                $questionIns->execute([
                    $newQuizId,
                    $question['question_text'],
                    $question['question_image'],
                    $question['type'],
                    $question['marks'],
                    $question['order_num'],
                ]);
                $newQuestionId = (int)$pdo->lastInsertId();

                $optionSel->execute([$question['id']]);
                foreach ($optionSel->fetchAll() as $option) {
                    $optionIns->execute([
                        $newQuestionId,
                        $option['option_text'],
                        $option['option_image'],
                        $option['is_correct'],
                    ]);
                }
            }

            $pdo->commit();
            header('Location: /examportal/admin/quiz_form.php?id=' . $newQuizId . '&msg=duplicated');
            exit;
        } catch (Throwable $e) {
            $pdo->rollBack();
            header('Location: /examportal/admin/quizzes.php?msg=duplicate_failed');
            exit;
        }
    }
}

$quizzes = $pdo->query("
  SELECT q.*, u.name AS creator,
         COUNT(DISTINCT qst.id) AS q_count,
         COUNT(DISTINCT qa.id)  AS attempts
  FROM quizzes q
  LEFT JOIN users u            ON u.id  = q.created_by
  LEFT JOIN questions qst      ON qst.quiz_id = q.id
  LEFT JOIN quiz_attempts qa   ON qa.quiz_id  = q.id
  GROUP BY q.id
  ORDER BY q.created_at DESC
")->fetchAll();

$pageTitle = 'Manage Quizzes';
include __DIR__ . '/../includes/header.php';
?>

<?php if (isset($_GET['msg'])): ?>
  <div class="alert alert--success" data-autohide>
    <?php
      $messages = [
        'deleted' => 'Quiz deleted.',
        'toggled' => 'Quiz status updated.',
        'duplicate_failed' => 'Could not duplicate quiz.',
      ];
      echo h($messages[$_GET['msg']] ?? 'Quiz updated.');
    ?>
  </div>
<?php endif; ?>

<div class="page-header">
  <div>
    <h1 class="page-header__title">Quizzes</h1>
    <p class="page-header__sub"><?= count($quizzes) ?> total</p>
  </div>
  <a href="/examportal/admin/quiz_form.php" class="btn btn--amber">+ New Quiz</a>
</div>

<div class="card">
  <div class="card__body" style="padding:0">
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Title</th>
            <th>Questions</th>
            <th>Duration</th>
            <th>Start Time</th>
            <th>End Time</th>
            <th>Attempts</th>
            <th>Status</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$quizzes): ?>
            <tr><td colspan="8" class="text-muted text-center" style="padding:2.5rem">
              No quizzes yet. <a href="/examportal/admin/quiz_form.php">Create one →</a>
            </td></tr>
          <?php endif; ?>
          <?php foreach ($quizzes as $q): ?>
          <tr>
            <td>
              <strong><a href="/examportal/admin/quiz_detail.php?id=<?= $q['id'] ?>"><?= h($q['title']) ?></a></strong>
              <?php if ($q['description']): ?>
                <div class="text-muted" style="font-size:.8rem"><?= h(mb_strimwidth($q['description'],0,60,'…')) ?></div>
              <?php endif; ?>
            </td>
            <td><?= $q['q_count'] ?></td>
            <td><?= $q['duration'] ?> min</td>
            <td><?= $q['start_time'] ? h($q['start_time']) : '—' ?></td>
            <td><?= $q['end_time']   ? h($q['end_time'])   : '—' ?></td>
            <td><?= $q['attempts'] ?></td>
            <td>
              <span class="badge <?= $q['is_active'] ? 'badge--active' : 'badge--inactive' ?>">
                <?= $q['is_active'] ? 'Active' : 'Inactive' ?>
              </span>
            </td>
            <td>
              <div class="flex gap-sm">
                <a href="/examportal/admin/quiz_form.php?id=<?= $q['id'] ?>"
                   class="btn btn--outline btn--sm">Edit</a>
                <a href="/examportal/admin/quizzes.php?duplicate=<?= $q['id'] ?>"
                   class="btn btn--outline btn--sm"
                   data-confirm="Duplicate this quiz with all questions and options?">
                  Duplicate
                </a>
                <a href="/examportal/admin/quizzes.php?toggle=<?= $q['id'] ?>"
                   class="btn btn--sm <?= $q['is_active'] ? 'btn--warning' : 'btn--success' ?>"
                   style="<?= $q['is_active'] ? 'background:var(--warning);color:#fff;' : '' ?>">
                  <?= $q['is_active'] ? 'Deactivate' : 'Activate' ?>
                </a>
                <a href="/examportal/admin/quizzes.php?delete=<?= $q['id'] ?>"
                   class="btn btn--danger btn--sm"
                   data-confirm="Delete this quiz and all its questions? This cannot be undone.">
                  Delete
                </a>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
