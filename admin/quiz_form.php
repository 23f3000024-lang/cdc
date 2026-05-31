<?php
// ── admin/quiz_form.php ───────────────────────────────────────
require_once __DIR__ . '/../includes/auth.php';
requireLogin('admin');
$pdo = getPDO();

$editId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$quiz   = null;
if ($editId) {
    $quiz = $pdo->prepare('SELECT * FROM quizzes WHERE id = ?');
    $quiz->execute([$editId]);
    $quiz = $quiz->fetch();
    if (!$quiz) { header('Location: /examportal/admin/quizzes.php'); exit; }
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf'] ?? '')) {
        $error = 'CSRF check failed.';
    } else {
        $title      = trim($_POST['title']       ?? '');
        $desc       = trim($_POST['description'] ?? '');
        $duration   = (int)($_POST['duration']   ?? 30);
        $start_time = $_POST['start_time'] ?: null;
        $end_time   = $_POST['end_time']   ?: null;

        if (!$title) {
            $error = 'Title is required.';
        } elseif ($duration < 1) {
            $error = 'Duration must be at least 1 minute.';
        } else {
            if ($editId) {
                $pdo->prepare('UPDATE quizzes SET title=?,description=?,duration=?,start_time=?,end_time=? WHERE id=?')
                    ->execute([$title,$desc,$duration,$start_time,$end_time,$editId]);
                $success = 'Quiz updated.';
                $quiz = $pdo->prepare('SELECT * FROM quizzes WHERE id=?'); $quiz->execute([$editId]); $quiz=$quiz->fetch();
            } else {
                $stmt = $pdo->prepare('INSERT INTO quizzes (title,description,duration,start_time,end_time,created_by) VALUES (?,?,?,?,?,?)');
                $stmt->execute([$title,$desc,$duration,$start_time,$end_time,currentUser()['id']]);
                $newId = $pdo->lastInsertId();
                header('Location: /examportal/admin/quiz_detail.php?id=' . $newId . '&msg=created');
                exit;
            }
        }
    }
}
$csrf = csrfToken();
$pageTitle = $editId ? 'Edit Quiz' : 'New Quiz';
include __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-header__title"><?= $editId ? 'Edit Quiz' : 'Create Quiz' ?></h1>
    <p class="page-header__sub"><a href="/examportal/admin/quizzes.php">← Back to Quizzes</a></p>
  </div>
</div>

<?php if ($error): ?><div class="alert alert--error"><?= h($error) ?></div><?php endif; ?>
<?php if ($success): ?><div class="alert alert--success" data-autohide><?= h($success) ?></div><?php endif; ?>
<?php if (($_GET['msg'] ?? '') === 'duplicated'): ?>
  <div class="alert alert--success" data-autohide>Quiz duplicated. Review the copy, then activate it when ready.</div>
<?php endif; ?>
<?php if (($_GET['msg'] ?? '') === 'q_saved'): ?>
  <div class="alert alert--success" data-autohide>Question saved.</div>
<?php endif; ?>

<div class="card" style="max-width:720px">
  <div class="card__header"><h2 class="card__title">Quiz Details</h2></div>
  <div class="card__body">
    <form method="POST">
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
      <div class="form-group">
        <label>Title *</label>
        <input class="form-control" type="text" name="title"
               value="<?= h($quiz['title'] ?? '') ?>" required placeholder="e.g. Mid-Term Mathematics">
      </div>
      <div class="form-group">
        <label>Description</label>
        <textarea class="form-control" name="description"
                  placeholder="Brief description for students…"><?= h($quiz['description'] ?? '') ?></textarea>
      </div>
      <div class="form-row">
        <div class="form-group">
          <label>Duration (minutes) *</label>
          <input class="form-control" type="number" name="duration" min="1" max="360"
                 value="<?= h($quiz['duration'] ?? '30') ?>" required>
        </div>
        <div class="form-group">
          <label data-tip="Optional: restrict when students can start">&nbsp;</label>
        </div>
      </div>
      <div class="form-row">
        <div class="form-group">
          <label>Start Time (optional)</label>
          <input class="form-control" type="datetime-local" name="start_time"
                 value="<?= h(isset($quiz['start_time']) ? str_replace(' ','T',$quiz['start_time']) : '') ?>">
          <p class="form-hint">Leave blank to allow attempts any time.</p>
        </div>
        <div class="form-group">
          <label>End Time (optional)</label>
          <input class="form-control" type="datetime-local" name="end_time"
                 value="<?= h(isset($quiz['end_time']) ? str_replace(' ','T',$quiz['end_time']) : '') ?>">
        </div>
      </div>
      <div class="flex gap-sm mt-md">
        <button class="btn btn--primary" type="submit"><?= $editId ? 'Save Changes' : 'Create Quiz' ?></button>
        <a href="/examportal/admin/quizzes.php" class="btn btn--outline">Cancel</a>
      </div>
    </form>
  </div>
</div>

<?php if ($editId): ?>
<!-- Question management section on edit page -->
<?php
$questions = $pdo->prepare('SELECT * FROM questions WHERE quiz_id = ? ORDER BY order_num, id');
$questions->execute([$editId]);
$questions = $questions->fetchAll();
?>
<div class="card mt-lg">
  <div class="card__header">
    <h2 class="card__title">Questions (<?= count($questions) ?>)</h2>
    <button class="btn btn--amber btn--sm" data-open-modal="add-question-modal">+ Add Question</button>
  </div>
  <div class="card__body" style="padding:0">
    <?php if (!$questions): ?>
      <p class="text-muted text-center" style="padding:2rem">No questions yet. Add your first question.</p>
    <?php endif; ?>
    <div class="table-wrap">
      <table>
        <thead><tr><th>#</th><th>Question</th><th>Type</th><th>Marks</th><th>Options</th><th>Actions</th></tr></thead>
        <tbody>
          <?php foreach ($questions as $i => $q): ?>
          <?php
            $opts = $pdo->prepare('SELECT * FROM options WHERE question_id = ?');
            $opts->execute([$q['id']]); $opts = $opts->fetchAll();
          ?>
          <tr>
            <td><?= $i + 1 ?></td>
            <td><?= h(mb_strimwidth($q['question_text'],0,80,'…')) ?></td>
            <td><span class="badge badge--info"><?= h($q['type']) ?></span></td>
            <td><?= $q['marks'] ?></td>
            <td><?= count($opts) ?></td>
            <td>
              <a href="/examportal/admin/question_form.php?id=<?= $q['id'] ?>&quiz_id=<?= $editId ?>"
                 class="btn btn--outline btn--sm">Edit</a>
              <a href="/examportal/admin/delete_question.php?id=<?= $q['id'] ?>&quiz_id=<?= $editId ?>"
                 class="btn btn--danger btn--sm"
                 data-confirm="Delete this question?">Del</a>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- Add Question Modal -->
<div class="modal-backdrop" id="add-question-modal">
  <div class="modal">
    <div class="modal__header">
      <h3 class="modal__title">Add Question</h3>
      <button class="modal__close" data-close-modal="add-question-modal">×</button>
    </div>
    <form method="POST" action="/examportal/admin/question_form.php" enctype="multipart/form-data" novalidate>
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
      <input type="hidden" name="quiz_id" value="<?= $editId ?>">

      <div class="form-group">
        <label>Question Text *</label>
        <textarea class="form-control" name="question_text" placeholder="Enter the question…"></textarea>
      </div>
      <div class="form-group">
        <label>Question Image</label>
        <input class="form-control" type="file" name="question_image" accept="image/jpeg,image/png,image/gif,image/webp">
        <p class="form-hint">Optional JPG, PNG, GIF, or WebP image up to 3 MB.</p>
      </div>
      <div class="form-row">
        <div class="form-group">
          <label>Type *</label>
          <select class="form-control" name="type" id="q-type-select">
            <option value="mcq_single">MCQ — Single Correct</option>
            <option value="mcq_multiple">MCQ — Multiple Correct</option>
            <option value="numerical">Numerical Answer</option>
          </select>
        </div>
        <div class="form-group">
          <label>Marks</label>
          <input class="form-control" type="number" name="marks" value="1" min="0.5" step="0.5">
        </div>
      </div>

      <!-- Options section -->
      <div id="options-section">
        <label style="font-size:.85rem;font-weight:700;color:var(--text-muted);text-transform:uppercase;letter-spacing:.04em;">
          Answer Options
        </label>
        <div id="options-container" class="mt-sm">
          <?php for ($i=0;$i<4;$i++): ?>
          <div class="option-row flex gap-sm mt-sm">
            <input class="form-control" type="text" name="options[]" placeholder="Option <?= $i+1 ?>">
            <input type="hidden" name="existing_option_images[]" value="">
            <input class="form-control option-image-input" type="file" name="option_images[]" accept="image/jpeg,image/png,image/gif,image/webp">
            <label class="flex-center gap-sm" style="flex-shrink:0;font-size:.85rem;white-space:nowrap;">
              <input type="checkbox" name="correct_options[]" value="<?= $i ?>"> Correct
            </label>
            <button type="button" class="btn btn--outline btn--sm remove-opt-btn">✕</button>
          </div>
          <?php endfor; ?>
        </div>
        <button type="button" id="add-option-btn" class="btn btn--outline btn--sm mt-sm">+ Add Option</button>
        <p class="form-hint mt-sm">Check ✓ all correct answers. For MCQ-Single, check exactly one.</p>
      </div>

      <!-- Numerical section -->
      <div id="numerical-section" class="hidden">
        <div class="form-group">
          <label>Correct Numerical Answer *</label>
          <input class="form-control" type="number" step="any" name="numerical_answer" placeholder="e.g. 42 or 3.14">
        </div>
      </div>

      <div class="flex gap-sm mt-md">
        <button class="btn btn--primary" type="submit">Save Question</button>
        <button type="button" class="btn btn--outline" data-close-modal="add-question-modal">Cancel</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
