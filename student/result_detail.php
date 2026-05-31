<?php
// ── student/result_detail.php ─────────────────────────────────
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/grading.php';
require_once __DIR__ . '/../includes/media.php';
requireLogin('student');
$pdo    = getPDO();
$uid    = currentUser()['id'];
$quizId = (int)($_GET['quiz_id'] ?? 0);

// Load result
$result = $pdo->prepare('SELECT r.*, qz.title AS quiz, qz.is_active FROM results r JOIN quizzes qz ON qz.id=r.quiz_id WHERE r.user_id=? AND r.quiz_id=?');
$result->execute([$uid, $quizId]);
$result = $result->fetch();
if (!$result) { header('Location: /examportal/student/results.php'); exit; }

$canReviewAnswers = !(bool)$result['is_active'];
$rows = [];

if ($canReviewAnswers) {
    // Load attempt answers with questions and options only after admin deactivates the quiz.
    $rows = $pdo->prepare("
        SELECT q.id AS qid, q.question_text, q.question_image, q.type, q.marks,
               a.answer AS given_answer, a.is_correct, a.awarded_marks
        FROM questions q
        JOIN quiz_attempts qa ON qa.quiz_id=q.quiz_id AND qa.user_id=?
        LEFT JOIN answers a ON a.question_id=q.id AND a.attempt_id=qa.id
        WHERE q.quiz_id=?
        ORDER BY q.order_num, q.id
    ");
    $rows->execute([$uid, $quizId]);
    $rows = $rows->fetchAll();
}

// Rank
$rank = $pdo->prepare("
    SELECT COUNT(*)+1 AS rank_pos FROM results
    WHERE quiz_id=? AND score > (SELECT score FROM results WHERE user_id=? AND quiz_id=?)
");
$rank->execute([$quizId, $uid, $quizId]);
$rank = (int)$rank->fetchColumn();

$pageTitle = 'Result: ' . $result['quiz'];
include __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-header__title">Result Details</h1>
    <p class="page-header__sub"><a href="/examportal/student/results.php">← My Results</a></p>
  </div>
</div>

<!-- Hero score card -->
<div class="result-hero">
  <div class="result-hero__quiz"><?= h($result['quiz']) ?></div>
  <div class="result-hero__score"><?= $result['score'] ?><span style="font-size:2rem;opacity:.5">/<?= $result['total_marks'] ?></span></div>
  <div class="result-hero__percent">
    <?= round($result['percentage'],1) ?>%
    <?php if ($canReviewAnswers): ?> — Rank #<?= $rank ?><?php endif; ?>
  </div>
  <div style="margin-top:1rem">
    <?php
      $pct = round($result['percentage']);
      if ($pct >= 90)      echo '🏆 Outstanding!';
      elseif ($pct >= 75)  echo '🌟 Great job!';
      elseif ($pct >= 60)  echo '✅ Good work!';
      elseif ($pct >= 40)  echo '📚 Keep practising.';
      else                 echo '💪 Don\'t give up!';
    ?>
  </div>
</div>

<?php if (!$canReviewAnswers): ?>
<div class="card">
  <div class="card__header"><h2 class="card__title">Answer Review Locked</h2></div>
  <div class="card__body">
    <p class="text-muted">
      This quiz is still active. Your score is available now, but correct answers and per-question review will be shown after the admin deactivates the quiz.
    </p>
  </div>
</div>
<?php else: ?>
<!-- Answer review -->
<div class="card">
  <div class="card__header"><h2 class="card__title">Answer Review</h2></div>
  <div class="card__body">
    <?php foreach ($rows as $i => $row): ?>
    <?php
      $given = $row['given_answer'] ?? null;
      $grade = $given !== null ? gradeQuestionAnswer($pdo, (int)$row['qid'], (string)$given) : ['is_correct'=>0,'awarded_marks'=>0];
      $isCorrect = (bool)$grade['is_correct'];
      $awarded = (float)$grade['awarded_marks'];
      $optsStmt = $pdo->prepare('SELECT id, option_text, option_image, is_correct FROM options WHERE question_id=? ORDER BY id');
      $optsStmt->execute([$row['qid']]);
      $opts = $optsStmt->fetchAll();
    ?>
    <?php
      $reviewClass = 'answer-review-item';
      if ($given === null) $reviewClass .= ' answer-review-item--empty';
      elseif ($isCorrect) $reviewClass .= ' answer-review-item--correct';
      elseif ($awarded > 0) $reviewClass .= ' answer-review-item--partial';
      else $reviewClass .= ' answer-review-item--wrong';
    ?>
    <div class="<?= h($reviewClass) ?>">
      <div class="answer-review-item__meta">
        Q<?= $i+1 ?> · <?= h($row['type']) ?> · <?= $awarded ?>/<?= $row['marks'] ?> mark<?= $row['marks']!=1?'s':'' ?>
        <?php if ($given===null): ?>
          <span class="badge badge--warning" style="margin-left:6px">Not Answered</span>
        <?php elseif ($isCorrect): ?>
          <span class="badge badge--active" style="margin-left:6px">✓ Correct</span>
        <?php elseif ($awarded > 0): ?>
          <span class="badge badge--amber" style="margin-left:6px">Partial</span>
        <?php else: ?>
          <span class="badge badge--danger" style="margin-left:6px">✗ Incorrect</span>
        <?php endif; ?>
      </div>
      <p class="answer-review-item__question"><?= h($row['question_text']) ?></p>
      <?php if (!empty($row['question_image'])): ?>
        <img class="review-media" src="<?= h(mediaUrl($row['question_image'])) ?>" alt="Question image">
      <?php endif; ?>

      <?php if ($row['type'] === 'numerical'): ?>
        <p>Your answer: <strong><?= h($given ?? '—') ?></strong></p>
        <?php if (!$isCorrect): ?>
          <p class="text-success">Correct answer: <strong><?= h($opts[0]['option_text'] ?? '—') ?></strong></p>
        <?php endif; ?>
      <?php else: ?>
        <?php foreach ($opts as $opt): ?>
          <?php
            $givenIds  = $given ? array_map('trim', explode(',', $given)) : [];
            $wasChosen = in_array((string)$opt['id'], $givenIds);
            $isRight   = (bool)$opt['is_correct'];
            $optionClass = 'review-option';
            if ($wasChosen && $isRight) $optionClass .= ' review-option--chosen-correct';
            elseif ($wasChosen && !$isRight) $optionClass .= ' review-option--chosen-wrong';
            elseif (!$wasChosen && $isRight) $optionClass .= ' review-option--correct';
          ?>
          <div class="<?= h($optionClass) ?>">
            <?= $wasChosen ? '◉' : '○' ?> <?= h($opt['option_text']) ?>
            <?php if (!$wasChosen && $isRight): ?><span class="review-option__note">(correct answer)</span><?php endif; ?>
            <?php if (!empty($opt['option_image'])): ?>
              <img class="review-option-media" src="<?= h(mediaUrl($opt['option_image'])) ?>" alt="Option image">
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
    <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
