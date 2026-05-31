<?php
// ── quiz/save_answer.php ──────────────────────────────────────
// JSON endpoint called by quiz JS to auto-save each answer
header('Content-Type: application/json');
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/grading.php';

if (!isLoggedIn()) { echo json_encode(['ok'=>false,'msg'=>'not logged in']); exit; }

$pdo = getPDO();
$uid = currentUser()['id'];

$raw = file_get_contents('php://input');
$data = json_decode($raw, true);

$questionId = (int)($data['question_id'] ?? 0);
$answer     = trim($data['answer']      ?? '');
$attemptId  = (int)($data['attempt_id'] ?? 0);

if (!$questionId || !$attemptId || $answer === '') {
    echo json_encode(['ok'=>false,'msg'=>'missing params']); exit;
}

// Verify attempt belongs to this user and is in_progress
$attempt = $pdo->prepare('SELECT id, quiz_id, status FROM quiz_attempts WHERE id=? AND user_id=?');
$attempt->execute([$attemptId, $uid]);
$attempt = $attempt->fetch();
if (!$attempt || $attempt['status'] !== 'in_progress') {
    echo json_encode(['ok'=>false,'msg'=>'invalid attempt']); exit;
}

// Verify question belongs to this quiz
$q = $pdo->prepare('SELECT id, type, quiz_id FROM questions WHERE id=? AND quiz_id=?');
$q->execute([$questionId, $attempt['quiz_id']]);
$q = $q->fetch();
if (!$q) { echo json_encode(['ok'=>false,'msg'=>'invalid question']); exit; }

$grade = gradeQuestionAnswer($pdo, $questionId, $answer);

// Save answer. In-progress attempts may update until final submission.
try {
    $pdo->prepare('
        INSERT INTO answers (attempt_id,user_id,question_id,answer,is_correct,awarded_marks)
        VALUES (?,?,?,?,?,?)
        ON DUPLICATE KEY UPDATE
            answer=VALUES(answer),
            is_correct=VALUES(is_correct),
            awarded_marks=VALUES(awarded_marks),
            answered_at=NOW()
    ')->execute([$attemptId, $uid, $questionId, $answer, $grade['is_correct'], $grade['awarded_marks']]);
    echo json_encode(['ok'=>true,'correct'=>$grade['is_correct'],'awarded_marks'=>$grade['awarded_marks']]);
} catch (PDOException $e) {
    echo json_encode(['ok'=>false,'msg'=>'db error']);
}
