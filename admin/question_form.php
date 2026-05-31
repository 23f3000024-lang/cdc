<?php
// ── admin/question_form.php ───────────────────────────────────
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/media.php';
requireLogin('admin');
$pdo = getPDO();

$quizId  = (int)($_GET['quiz_id'] ?? $_POST['quiz_id'] ?? 0);
$editId  = (int)($_GET['id'] ?? 0);
$question = null;
$options  = [];

if ($editId) {
    $q = $pdo->prepare('SELECT * FROM questions WHERE id=?');
    $q->execute([$editId]); $question = $q->fetch();
    if (!$question) { header('Location: /examportal/admin/quiz_form.php?id='.$quizId); exit; }
    $quizId = $question['quiz_id'];
    $o = $pdo->prepare('SELECT * FROM options WHERE question_id=? ORDER BY id');
    $o->execute([$editId]); $options = $o->fetchAll();
}

$error   = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf'] ?? '')) { $error = 'CSRF error.'; }
    else {
        $qText   = trim($_POST['question_text'] ?? '');
        $type    = $_POST['type']  ?? 'mcq_single';
        $marks   = (float)($_POST['marks'] ?? 1);
        $qId     = (int)($_POST['question_id'] ?? $editId);
        $quizId  = (int)($_POST['quiz_id'] ?? $quizId);
        $opts    = $_POST['options'] ?? [];
        $correct = array_map('strval', $_POST['correct_options'] ?? []);

        $validTypes = ['mcq_single','mcq_multiple','numerical'];
        if (!$qText)                          $error = 'Question text required.';
        elseif (!in_array($type,$validTypes)) $error = 'Invalid type.';
        elseif ($marks <= 0)                  $error = 'Marks must be greater than zero.';
        elseif ($type === 'numerical' && trim($_POST['numerical_answer'] ?? '') === '') $error = 'Correct numerical answer required.';
        elseif ($type === 'numerical' && !is_numeric(trim($_POST['numerical_answer'] ?? ''))) $error = 'Numerical answer must be a valid number.';
        elseif ($type !== 'numerical') {
            $filledOpts = array_values(array_filter(array_map('trim', $opts), static fn($v) => $v !== ''));
            if (count($filledOpts) < 2) {
                $error = 'Add at least 2 options.';
            } elseif ($type === 'mcq_single' && count($correct) !== 1) {
                $error = 'MCQ single questions need exactly one correct option.';
            } elseif ($type === 'mcq_multiple' && count($correct) < 1) {
                $error = 'MCQ multiple questions need at least one correct option.';
            }
        }

        $currentQuestion = null;
        $oldOptionImages = [];
        $questionImage = '';
        if (!$error) {
            if ($qId) {
                $current = $pdo->prepare('SELECT * FROM questions WHERE id=?');
                $current->execute([$qId]);
                $currentQuestion = $current->fetch();
                $questionImage = $currentQuestion['question_image'] ?? '';

                $oldOpts = $pdo->prepare('SELECT option_image FROM options WHERE question_id=?');
                $oldOpts->execute([$qId]);
                $oldOptionImages = array_filter(array_column($oldOpts->fetchAll(), 'option_image'));
            }

            try {
                if (!empty($_POST['remove_question_image'])) {
                    deleteUploadedMedia($questionImage);
                    $questionImage = '';
                }
                $newQuestionImage = saveUploadedImage('question_image');
                if ($newQuestionImage) {
                    deleteUploadedMedia($questionImage);
                    $questionImage = $newQuestionImage;
                }
            } catch (RuntimeException $e) {
                $error = $e->getMessage();
            }
        }

        if (!$error) {
            if ($qId) {
                // Update
                $pdo->prepare('UPDATE questions SET question_text=?,question_image=?,type=?,marks=? WHERE id=?')
                    ->execute([$qText,$questionImage,$type,$marks,$qId]);
                // Delete old options
                $pdo->prepare('DELETE FROM options WHERE question_id=?')->execute([$qId]);
            } else {
                // Insert
                $maxOrder = $pdo->prepare('SELECT MAX(order_num) FROM questions WHERE quiz_id=?');
                $maxOrder->execute([$quizId]);
                $order = ($maxOrder->fetchColumn() ?? 0) + 1;
                $pdo->prepare('INSERT INTO questions (quiz_id,question_text,question_image,type,marks,order_num) VALUES (?,?,?,?,?,?)')
                    ->execute([$quizId,$qText,$questionImage,$type,$marks,$order]);
                $qId = $pdo->lastInsertId();
            }

            // Insert options
            if ($type === 'numerical') {
                $numAnswer = trim($_POST['numerical_answer'] ?? '0');
                $pdo->prepare('INSERT INTO options (question_id,option_text,option_image,is_correct) VALUES (?,?,NULL,1)')
                    ->execute([$qId, $numAnswer]);
            } else {
                $existingImages = $_POST['existing_option_images'] ?? [];
                $removeImages = array_map('strval', $_POST['remove_option_images'] ?? []);
                $retainedImages = [];
                $ins = $pdo->prepare('INSERT INTO options (question_id,option_text,option_image,is_correct) VALUES (?,?,?,?)');

                foreach ($opts as $idx => $optText) {
                    $optText = trim($optText);
                    if (!$optText) continue;

                    $optionImage = trim($existingImages[$idx] ?? '');
                    if (in_array((string)$idx, $removeImages, true)) {
                        $optionImage = '';
                    }

                    try {
                        $newOptionImage = saveUploadedImage('option_images', (int)$idx);
                        if ($newOptionImage) $optionImage = $newOptionImage;
                    } catch (RuntimeException $e) {
                        $error = $e->getMessage();
                        break;
                    }

                    if ($optionImage) $retainedImages[] = $optionImage;
                    $isCorrect = in_array((string)$idx, $correct, true) ? 1 : 0;
                    $ins->execute([$qId, $optText, $optionImage ?: null, $isCorrect]);
                }

                if (!$error && !empty($oldOptionImages)) {
                    foreach ($oldOptionImages as $oldImage) {
                        if ($oldImage && !in_array($oldImage, $retainedImages, true)) {
                            deleteUploadedMedia($oldImage);
                        }
                    }
                }
            }

            if (!$error) {
                header('Location: /examportal/admin/quiz_form.php?id='.$quizId.'&msg=q_saved');
                exit;
            }
        }
    }
}

// GET: render standalone edit form
$csrf = csrfToken();
$pageTitle = $editId ? 'Edit Question' : 'New Question';
include __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-header__title"><?= $editId ? 'Edit Question' : 'Add Question' ?></h1>
    <p class="page-header__sub"><a href="/examportal/admin/quiz_form.php?id=<?= $quizId ?>">← Back to Quiz</a></p>
  </div>
</div>

<?php if ($error): ?><div class="alert alert--error"><?= h($error) ?></div><?php endif; ?>

<div class="card" style="max-width:720px">
  <div class="card__body">
    <form method="POST" enctype="multipart/form-data" novalidate>
      <input type="hidden" name="csrf"        value="<?= h($csrf) ?>">
      <input type="hidden" name="quiz_id"     value="<?= $quizId ?>">
      <input type="hidden" name="question_id" value="<?= $editId ?>">

      <div class="form-group">
        <label>Question Text *</label>
        <textarea class="form-control" name="question_text"><?= h($question['question_text'] ?? '') ?></textarea>
      </div>
      <div class="form-group">
        <label>Question Image</label>
        <input class="form-control" type="file" name="question_image" accept="image/jpeg,image/png,image/gif,image/webp">
        <?php if (!empty($question['question_image'])): ?>
          <div class="media-preview mt-sm">
            <img src="<?= h(mediaUrl($question['question_image'])) ?>" alt="Question image">
            <label class="flex-center gap-sm" style="justify-content:flex-start;font-size:.85rem">
              <input type="checkbox" name="remove_question_image" value="1"> Remove current image
            </label>
          </div>
        <?php endif; ?>
        <p class="form-hint">Optional JPG, PNG, GIF, or WebP image up to 3 MB.</p>
      </div>
      <div class="form-row">
        <div class="form-group">
          <label>Type *</label>
          <select class="form-control" name="type" id="q-type-select">
            <?php foreach (['mcq_single'=>'MCQ — Single Correct','mcq_multiple'=>'MCQ — Multiple Correct','numerical'=>'Numerical Answer'] as $v=>$l): ?>
              <option value="<?= $v ?>" <?= ($question['type']??'')===$v?'selected':''?>><?= $l ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label>Marks</label>
          <input class="form-control" type="number" name="marks" value="<?= $question['marks']??1 ?>" min="0.5" step="0.5">
        </div>
      </div>

      <div id="options-section">
        <label style="font-size:.85rem;font-weight:700;color:var(--text-muted);text-transform:uppercase;letter-spacing:.04em;">Answer Options</label>
        <div id="options-container" class="mt-sm">
          <?php if ($options && ($question['type']??'')!=='numerical'): ?>
            <?php foreach ($options as $i=>$opt): ?>
            <div class="option-row flex gap-sm mt-sm">
              <input class="form-control" type="text" name="options[]" value="<?= h($opt['option_text']) ?>">
              <input type="hidden" name="existing_option_images[]" value="<?= h($opt['option_image'] ?? '') ?>">
              <input class="form-control option-image-input" type="file" name="option_images[]" accept="image/jpeg,image/png,image/gif,image/webp">
              <label class="flex-center gap-sm" style="flex-shrink:0;font-size:.85rem;white-space:nowrap;">
                <input type="checkbox" name="correct_options[]" value="<?= $i ?>" <?= $opt['is_correct']?'checked':''?>> Correct
              </label>
              <button type="button" class="btn btn--outline btn--sm remove-opt-btn">✕</button>
            </div>
            <?php if (!empty($opt['option_image'])): ?>
              <div class="media-preview option-media-preview">
                <img src="<?= h(mediaUrl($opt['option_image'])) ?>" alt="Option image">
                <label class="flex-center gap-sm" style="justify-content:flex-start;font-size:.85rem">
                  <input type="checkbox" name="remove_option_images[]" value="<?= $i ?>"> Remove image
                </label>
              </div>
            <?php endif; ?>
            <?php endforeach; ?>
          <?php else: ?>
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
          <?php endif; ?>
        </div>
        <button type="button" id="add-option-btn" class="btn btn--outline btn--sm mt-sm">+ Add Option</button>
      </div>

      <div id="numerical-section" class="hidden">
        <div class="form-group">
          <label>Correct Numerical Answer *</label>
          <input class="form-control" type="number" step="any" name="numerical_answer"
                 value="<?= h($options[0]['option_text'] ?? '') ?>" placeholder="e.g. 42">
        </div>
      </div>

      <div class="flex gap-sm mt-md">
        <button class="btn btn--primary" type="submit">Save Question</button>
        <a href="/examportal/admin/quiz_form.php?id=<?= $quizId ?>" class="btn btn--outline">Cancel</a>
      </div>
    </form>
  </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
