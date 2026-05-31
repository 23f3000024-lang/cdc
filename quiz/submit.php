<?php
// ── quiz/submit.php ───────────────────────────────────────────
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/grading.php';
requireLogin('student');
$pdo = getPDO();
$uid = currentUser()['id'];

$quizId    = (int)($_GET['id']   ?? $_POST['quiz_id']    ?? 0);
$attemptId = (int)($_POST['attempt_id'] ?? 0);
$autoSub   = isset($_GET['auto']) || isset($_POST['auto_submit']);

// Load attempt
$attempt = $pdo->prepare('SELECT * FROM quiz_attempts WHERE user_id=? AND quiz_id=?');
$attempt->execute([$uid, $quizId]);
$attempt = $attempt->fetch();
if (!$attempt || in_array($attempt['status'],['submitted','auto_submitted'])) {
    header('Location: /examportal/student/result_detail.php?quiz_id='.$quizId);
    exit;
}

$attemptId = $attempt['id'];

// Save any answers that were selected/typed but not explicitly locked before submit.
if (!empty($_POST['answers']) && is_array($_POST['answers'])) {
    $questionTypes = $pdo->prepare('SELECT id, type FROM questions WHERE quiz_id=?');
    $questionTypes->execute([$quizId]);
    $validQuestions = [];
    foreach ($questionTypes->fetchAll() as $row) {
        $validQuestions[(int)$row['id']] = $row['type'];
    }

    $saveStmt = $pdo->prepare('
        INSERT INTO answers (attempt_id,user_id,question_id,answer,is_correct,awarded_marks)
        VALUES (?,?,?,?,?,?)
        ON DUPLICATE KEY UPDATE
            answer=VALUES(answer),
            is_correct=VALUES(is_correct),
            awarded_marks=VALUES(awarded_marks),
            answered_at=NOW()
    ');

    foreach ($_POST['answers'] as $questionId => $answerValue) {
        $questionId = (int)$questionId;
        if (!isset($validQuestions[$questionId])) continue;

        if (is_array($answerValue)) {
            $answer = implode(',', array_filter(array_map('trim', $answerValue), static fn($v) => $v !== ''));
        } else {
            $answer = trim((string)$answerValue);
        }
        if ($answer === '') continue;

        $grade = gradeQuestionAnswer($pdo, $questionId, $answer);
        $saveStmt->execute([$attemptId, $uid, $questionId, $answer, $grade['is_correct'], $grade['awarded_marks']]);
    }
}

// ── Mark attempt as submitted ─────────────────────────────────
$status = $autoSub ? 'auto_submitted' : 'submitted';
$pdo->prepare('UPDATE quiz_attempts SET status=?, submitted_at=NOW() WHERE id=?')
    ->execute([$status, $attemptId]);

// ── Compute score ─────────────────────────────────────────────
$questions = $pdo->prepare('SELECT id, marks FROM questions WHERE quiz_id=?');
$questions->execute([$quizId]); $questions = $questions->fetchAll();

$totalMarks = array_sum(array_column($questions,'marks'));
$score      = 0;

foreach ($questions as $q) {
    $ans = $pdo->prepare('SELECT answer FROM answers WHERE attempt_id=? AND question_id=?');
    $ans->execute([$attemptId, $q['id']]);
    $ans = $ans->fetch();
    if ($ans) {
        $grade = gradeQuestionAnswer($pdo, (int)$q['id'], (string)$ans['answer']);
        $score += $grade['awarded_marks'];
        $pdo->prepare('UPDATE answers SET is_correct=?, awarded_marks=? WHERE attempt_id=? AND question_id=?')
            ->execute([$grade['is_correct'], $grade['awarded_marks'], $attemptId, $q['id']]);
    }
}

$percentage = $totalMarks > 0 ? round(($score / $totalMarks) * 100, 2) : 0;

// ── Save result ───────────────────────────────────────────────
// UPSERT in case of double submit
$pdo->prepare('
    INSERT INTO results (user_id, quiz_id, attempt_id, score, total_marks, percentage)
    VALUES (?,?,?,?,?,?)
    ON DUPLICATE KEY UPDATE score=VALUES(score), total_marks=VALUES(total_marks),
                            percentage=VALUES(percentage), submitted_at=NOW()
')->execute([$uid, $quizId, $attemptId, $score, $totalMarks, $percentage]);

// ── Redirect to result ────────────────────────────────────────
header('Location: /examportal/student/result_detail.php?quiz_id='.$quizId);
exit;
