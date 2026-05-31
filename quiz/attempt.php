<?php
// ── quiz/attempt.php ──────────────────────────────────────────
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/media.php';
requireLogin('student');
$pdo    = getPDO();
$uid    = currentUser()['id'];
$quizId = (int)($_GET['id'] ?? 0);

// Load quiz
$quiz = $pdo->prepare('SELECT * FROM quizzes WHERE id=? AND is_active=1');
$quiz->execute([$quizId]); $quiz = $quiz->fetch();
if (!$quiz) { header('Location: /examportal/student/quizzes.php'); exit; }

// Load attempt
$attempt = $pdo->prepare('SELECT * FROM quiz_attempts WHERE user_id=? AND quiz_id=?');
$attempt->execute([$uid, $quizId]); $attempt = $attempt->fetch();
if (!$attempt || in_array($attempt['status'],['submitted','auto_submitted'])) {
    header('Location: /examportal/student/result_detail.php?quiz_id='.$quizId); exit;
}

// Compute remaining time from the database clock so MySQL/PHP timezone drift cannot inflate the timer.
$remainingStmt = $pdo->prepare('
    SELECT GREATEST(0, (? * 60) - TIMESTAMPDIFF(SECOND, started_at, NOW()))
    FROM quiz_attempts
    WHERE id=?
');
$remainingStmt->execute([(int)$quiz['duration'], (int)$attempt['id']]);
$remaining = (int)$remainingStmt->fetchColumn();

// Auto-submit if expired
if ($remaining <= 0) {
    header('Location: /examportal/quiz/submit.php?id='.$quizId.'&auto=1');
    exit;
}

// Load questions with shuffled options (shuffle seeded per attempt for consistency)
$questions = $pdo->prepare('SELECT * FROM questions WHERE quiz_id=? ORDER BY order_num, id');
$questions->execute([$quizId]); $questions = $questions->fetchAll();

// Shuffle question order (seeded by attempt id for reproducibility)
srand($attempt['id'] * 31337);
shuffle($questions);

// For each question, shuffle options
foreach ($questions as &$q) {
    $opts = $pdo->prepare('SELECT * FROM options WHERE question_id=? ORDER BY id');
    $opts->execute([$q['id']]); $q['options'] = $opts->fetchAll();
    if ($q['type'] !== 'numerical') shuffle($q['options']);
}
unset($q);

// Load already-answered question IDs
$answered = $pdo->prepare('SELECT question_id, answer FROM answers WHERE attempt_id=?');
$answered->execute([$attempt['id']]); 
$answeredMap = [];
foreach ($answered->fetchAll() as $a) {
    $answeredMap[$a['question_id']] = $a['answer'];
}

$pageTitle  = $quiz['title'];
$bodyClass  = 'quiz-mode';
// Skip normal header/footer – use custom layout
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= h($quiz['title']) ?> — Circuit Design Challange</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,300;0,9..40,400;0,9..40,500;0,9..40,600;0,9..40,700;1,9..40,400&family=Instrument+Serif:ital@0;1&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/examportal/assets/css/main.css">
</head>
<body class="quiz-mode">

<!-- Anti-cheat warning banner -->
<div class="cheat-warning" id="cheat-warning-banner"></div>

<!-- Fullscreen gate (shown before quiz starts) -->
<div id="fullscreen-gate" class="fullscreen-gate" style="position:fixed;inset:0;background:var(--navy);display:flex;align-items:center;justify-content:center;z-index:9998">
  <div style="text-align:center;color:var(--white);max-width:400px;padding:2rem">
    <div style="font-size:4rem;margin-bottom:1rem">⬡</div>
    <h2 style="font-family:var(--font-display);font-size:2rem;margin-bottom:1rem"><?= h($quiz['title']) ?></h2>
    <p style="color:rgba(255,255,255,.6);margin-bottom:2rem">The quiz requires fullscreen, full-screen sharing, and front camera access. Select your entire screen, not a browser tab or app window.</p>
    <button id="enter-fullscreen-btn" class="btn btn--amber btn--lg">Grant Access & Begin</button>
    <p id="proctor-permission-status" style="color:rgba(255,255,255,.55);font-size:.85rem;margin-top:1rem"></p>
  </div>
</div>

<!-- Main quiz content (hidden until fullscreen) -->
<div id="quiz-content" class="hidden">
<main class="page-main">

  <!-- Top bar -->
  <div class="quiz-topbar">
    <div class="quiz-topbar__title"><?= h($quiz['title']) ?></div>
    <div style="display:flex;align-items:center;gap:1rem">
      <span style="font-size:.85rem;color:rgba(255,255,255,.5)"><?= h(currentUser()['name']) ?></span>
      <div class="quiz-timer" id="quiz-timer">--:--</div>
    </div>
  </div>

  <!-- Question navigator -->
  <div class="question-nav" id="q-nav">
    <?php foreach ($questions as $i => $q): ?>
      <button class="q-nav-btn <?= isset($answeredMap[$q['id']]) ? 'answered' : '' ?> <?= $i===0 ? 'current' : '' ?>"
              data-qi="<?= $i ?>"
              onclick="goToQuestion(<?= $i ?>)">
        <?= $i+1 ?>
      </button>
    <?php endforeach; ?>
  </div>

  <!-- Questions (all rendered, toggled by JS) -->
  <form id="quiz-form" method="POST" action="/examportal/quiz/submit.php">
    <input type="hidden" name="quiz_id"    value="<?= $quizId ?>">
    <input type="hidden" name="attempt_id" value="<?= $attempt['id'] ?>">

    <?php foreach ($questions as $i => $q): ?>
    <?php
      $isAnswered = isset($answeredMap[$q['id']]);
      $isLocked = $isAnswered && $q['type'] !== 'mcq_single';
    ?>
    <div class="question-card" id="q-<?= $i ?>" <?= $i > 0 ? 'style="display:none"' : '' ?>>
      <div class="question-card__num">Question <?= $i+1 ?> of <?= count($questions) ?></div>
      <div class="question-card__type-badge"><?= str_replace(['mcq_single','mcq_multiple','numerical'],['Single Choice','Multiple Choice','Numerical'],$q['type']) ?></div>
      <div class="question-card__text"><?= h($q['question_text']) ?></div>
      <?php if (!empty($q['question_image'])): ?>
        <img class="question-media" src="<?= h(mediaUrl($q['question_image'])) ?>" alt="Question image">
      <?php endif; ?>

      <?php if ($q['type'] === 'numerical'): ?>
        <input type="number" step="any"
               class="numerical-input"
               name="answers[<?= $q['id'] ?>]"
               placeholder="Enter your answer…"
               value="<?= h($answeredMap[$q['id']] ?? '') ?>"
               <?= $isLocked ? 'disabled' : '' ?>
               data-qid="<?= $q['id'] ?>"
               data-qi="<?= $i ?>">
        <?php if ($isLocked): ?>
          <p style="margin-top:.75rem;font-size:.85rem;color:var(--amber)">✓ Answer locked: <?= h($answeredMap[$q['id']]) ?></p>
        <?php else: ?>
          <button type="button" class="btn btn--amber mt-md"
                  onclick="lockNumerical(<?= $q['id'] ?>, <?= $i ?>, <?= $attempt['id'] ?>)">
            Lock Answer
          </button>
        <?php endif; ?>

      <?php else: ?>
        <ul class="options-list" id="opts-<?= $q['id'] ?>">
          <?php
            $type      = $q['type'];
            $inputType = ($type === 'mcq_multiple') ? 'checkbox' : 'radio';
            $givenIds  = $isAnswered ? array_map('trim', explode(',', $answeredMap[$q['id']])) : [];
          ?>
          <?php foreach ($q['options'] as $opt): ?>
          <?php
            $checked  = in_array((string)$opt['id'], $givenIds);
            $lockedCls = $isLocked ? ' locked' : '';
            $selCls    = $checked    ? ' selected' : '';
          ?>
          <li class="option-item<?= $lockedCls . $selCls ?>"
              id="opt-<?= $opt['id'] ?>"
              <?= !$isLocked ? 'onclick="selectOption(' . $q['id'] . ',' . $opt['id'] . ',' . $attempt['id'] . ',\'' . $type . '\',' . $i . ')"' : '' ?>>
            <input type="<?= $inputType ?>"
                   name="answers[<?= $q['id'] ?>]<?= $inputType==='checkbox'?'[]':'' ?>"
                   value="<?= $opt['id'] ?>"
                   <?= $checked  ? 'checked' : '' ?>
                   <?= $isLocked ? 'disabled' : '' ?>
                   id="inp-<?= $opt['id'] ?>">
            <label for="inp-<?= $opt['id'] ?>">
              <span><?= h($opt['option_text']) ?></span>
              <?php if (!empty($opt['option_image'])): ?>
                <img class="option-media" src="<?= h(mediaUrl($opt['option_image'])) ?>" alt="Option image">
              <?php endif; ?>
            </label>
          </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>

      <!-- Navigation buttons -->
      <div style="display:flex;justify-content:space-between;margin-top:1.5rem">
        <button type="button" class="btn btn--outline" style="border-color:rgba(255,255,255,.2);color:rgba(255,255,255,.7)"
                <?= $i===0?'disabled':'' ?> onclick="goToQuestion(<?= $i-1 ?>)">← Prev</button>
        <?php if ($i < count($questions)-1): ?>
          <button type="button" class="btn btn--primary" onclick="goToQuestion(<?= $i+1 ?>)">Next →</button>
        <?php else: ?>
          <button type="button" class="btn btn--amber" onclick="confirmSubmit()">Submit Quiz ✓</button>
        <?php endif; ?>
      </div>
    </div>
    <?php endforeach; ?>
  </form>

  <!-- Submit confirmation overlay -->
  <div id="submit-overlay" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.7);z-index:999;display:none;align-items:center;justify-content:center">
    <div style="background:var(--navy-mid);border-radius:var(--r-lg);padding:2rem;max-width:420px;text-align:center;border:1px solid rgba(255,255,255,.15)">
      <div style="font-size:3rem;margin-bottom:1rem">📝</div>
      <h3 style="font-family:var(--font-display);font-size:1.5rem;margin-bottom:.5rem">Submit Quiz?</h3>
      <?php
        $unanswered = count($questions) - count($answeredMap);
      ?>
      <p id="submit-summary" style="color:rgba(255,255,255,.6);margin-bottom:1.5rem">
        <?php if ($unanswered > 0): ?>
          You have <strong style="color:var(--amber)"><?= $unanswered ?></strong> unanswered question<?= $unanswered!==1?'s':'' ?>.
        <?php else: ?>
          All questions answered. Ready to submit!
        <?php endif; ?>
      </p>
      <div class="flex gap-sm" style="justify-content:center">
        <button class="btn btn--amber" onclick="submitQuiz()">Yes, Submit</button>
        <button class="btn btn--outline" style="border-color:rgba(255,255,255,.3);color:rgba(255,255,255,.7)" onclick="hideSubmitOverlay()">Keep Reviewing</button>
      </div>
    </div>
  </div>

</main>
</div><!-- #quiz-content -->

<!-- Timer config -->
<script>
window.TIMER_CFG = {
  seconds:   <?= $remaining ?>,
  attemptId: <?= $attempt['id'] ?>,
  formId:    'quiz-form',
  submitUrl: '/examportal/quiz/submit.php?id=<?= $quizId ?>'
};
window.ANTICHEAT_CFG = {
  quizId:    <?= $quizId ?>,
  attemptId: <?= $attempt['id'] ?>,
  logUrl:    '/examportal/quiz/log_activity.php',
  snapshotUrl: '/examportal/quiz/save_snapshot.php',
  requireCamera: true,
  requireFullScreenShare: true
};
</script>
<script src="/examportal/assets/js/anticheat.js"></script>
<script src="/examportal/assets/js/timer.js"></script>
<script>
// ── Quiz UI logic ──────────────────────────────────────────────

let currentQ = 0;
const totalQ = <?= count($questions) ?>;
window.QUIZ_SUBMITTING = false;

function goToQuestion(idx) {
  document.getElementById('q-' + currentQ).style.display = 'none';
  document.querySelectorAll('.q-nav-btn').forEach(b => b.classList.remove('current'));
  currentQ = idx;
  document.getElementById('q-' + idx).style.display = 'block';
  document.querySelectorAll('.q-nav-btn')[idx].classList.add('current');
  window.scrollTo({ top: 0, behavior: 'smooth' });
}

// Select MCQ option. Answers stay editable until final submit.
function selectOption(questionId, optionId, attemptId, type, qi) {
  const list = document.getElementById('opts-' + questionId);
  if (!list) return;

  // Already locked?
  if (list.querySelector('.option-item.locked')) return;

  // For single: deselect others
  if (type === 'mcq_single') {
    list.querySelectorAll('.option-item').forEach(el => el.classList.remove('selected'));
    list.querySelectorAll('input').forEach(el => el.checked = false);
  }

  const optEl  = document.getElementById('opt-' + optionId);
  const inpEl  = document.getElementById('inp-' + optionId);
  if (!optEl || !inpEl) return;

  if (type === 'mcq_multiple') {
    optEl.classList.toggle('selected');
    inpEl.checked = !inpEl.checked;
  } else {
    optEl.classList.add('selected');
    inpEl.checked = true;
  }

  document.querySelectorAll('.q-nav-btn')[qi]?.classList.toggle(
    'answered',
    !!list.querySelector('input:checked')
  );
}

// Lock a single MCQ answer
function lockOptionAnswer(questionId, optionId, attemptId, qi) {
  const list = document.getElementById('opts-' + questionId);
  if (!list) return;

  // Collect selected option ids
  const selected = [];
  list.querySelectorAll('input:checked').forEach(inp => selected.push(inp.value));
  if (!selected.length) return;

  // Disable all inputs in this question
  list.querySelectorAll('.option-item').forEach(el => {
    el.classList.add('locked');
    el.onclick = null;
  });
  list.querySelectorAll('input').forEach(el => el.disabled = true);

  // Mark nav
  document.querySelectorAll('.q-nav-btn')[qi].classList.add('answered');

  // AJAX save
  saveAnswer(questionId, selected.join(','), attemptId);
}

// For multiple-select: lock on explicit button press (added dynamically)
document.querySelectorAll('[data-lock-multi]').forEach(btn => {
  btn.addEventListener('click', function() {
    const qid = parseInt(this.dataset.lockMulti);
    const qi  = parseInt(this.dataset.qi);
    const aid = parseInt(this.dataset.aid);
    lockOptionAnswer(qid, null, aid, qi);
  });
});

// Lock numerical answer
function lockNumerical(questionId, qi, attemptId) {
  const inp = document.querySelector('input[data-qid="' + questionId + '"]');
  if (!inp || !inp.value.trim()) { alert('Please enter an answer first.'); return; }
  inp.disabled = true;
  document.querySelectorAll('.q-nav-btn')[qi].classList.add('answered');
  saveAnswer(questionId, inp.value.trim(), attemptId);
  // Show locked message
  const btn = inp.nextElementSibling;
  if (btn) btn.replaceWith(Object.assign(document.createElement('p'), {
    textContent: '✓ Answer locked: ' + inp.value,
    style: 'margin-top:.75rem;font-size:.85rem;color:var(--amber)'
  }));
}

async function saveAnswer(questionId, answer, attemptId) {
  try {
    const res = await fetch('/examportal/quiz/save_answer.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ question_id: questionId, answer, attempt_id: attemptId })
    });
    return res.ok;
  } catch(e) { console.warn('Save failed', e); }
  return false;
}

async function savePendingAnswers() {
  const attemptId = <?= $attempt['id'] ?>;
  const saves = [];

  document.querySelectorAll('.options-list').forEach(list => {
    if (list.querySelector('.option-item.locked')) return;

    const selected = Array.from(list.querySelectorAll('input:checked')).map(inp => inp.value);
    if (!selected.length) return;

    const questionId = parseInt(list.id.replace('opts-', ''), 10);
    const card = list.closest('.question-card');
    const qi = card ? parseInt(card.id.replace('q-', ''), 10) : 0;
    document.querySelectorAll('.q-nav-btn')[qi]?.classList.add('answered');
    saves.push(saveAnswer(questionId, selected.join(','), attemptId));
  });

  document.querySelectorAll('.numerical-input').forEach(inp => {
    if (inp.disabled || !inp.value.trim()) return;

    const questionId = parseInt(inp.dataset.qid, 10);
    const qi = parseInt(inp.dataset.qi, 10);
    document.querySelectorAll('.q-nav-btn')[qi]?.classList.add('answered');
    saves.push(saveAnswer(questionId, inp.value.trim(), attemptId));
  });

  if (saves.length) await Promise.allSettled(saves);
}

async function submitQuiz(autoSubmit = false) {
  window.QUIZ_SUBMITTING = true;
  await savePendingAnswers();
  if (autoSubmit) {
    const hiddenFlag = document.createElement('input');
    hiddenFlag.type = 'hidden';
    hiddenFlag.name = 'auto_submit';
    hiddenFlag.value = '1';
    document.getElementById('quiz-form')?.appendChild(hiddenFlag);
  }
  document.getElementById('quiz-form')?.submit();
}

function confirmSubmit() {
  const answered = new Set();
  document.querySelectorAll('.q-nav-btn.answered').forEach((btn, idx) => answered.add(idx));
  document.querySelectorAll('.options-list').forEach(list => {
    if (list.querySelector('input:checked')) {
      const card = list.closest('.question-card');
      if (card) answered.add(parseInt(card.id.replace('q-', ''), 10));
    }
  });
  document.querySelectorAll('.numerical-input').forEach(inp => {
    if (inp.value.trim()) answered.add(parseInt(inp.dataset.qi, 10));
  });

  const unanswered = Math.max(0, totalQ - answered.size);
  const summary = document.getElementById('submit-summary');
  if (summary) {
    summary.innerHTML = unanswered > 0
      ? `You have <strong style="color:var(--amber)">${unanswered}</strong> unanswered question${unanswered !== 1 ? 's' : ''}.`
      : 'All questions answered. Ready to submit!';
  }
  const overlay = document.getElementById('submit-overlay');
  overlay.style.display = 'flex';
}
function hideSubmitOverlay() {
  document.getElementById('submit-overlay').style.display = 'none';
}

// Add lock buttons for multiple-choice after page load
document.querySelectorAll('.options-list').forEach(list => {
  const qid = list.id.replace('opts-','');
  if (!list.querySelector('.locked')) {
    // Check if it's a multiple select question
    const firstInp = list.querySelector('input[type="checkbox"]');
    if (firstInp) {
      const qi = firstInp.closest('.question-card')?.id.replace('q-','');
      const aid = <?= $attempt['id'] ?>;
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'btn btn--amber mt-md';
      btn.textContent = 'Lock Answers';
      btn.addEventListener('click', () => lockOptionAnswer(parseInt(qid), null, aid, parseInt(qi)));
      list.closest('.question-card')?.querySelector('.options-list')?.after(btn);
    }
  }
});
</script>
</body>
</html>
