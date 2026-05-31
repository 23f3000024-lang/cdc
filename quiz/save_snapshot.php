<?php
// ── quiz/save_snapshot.php ────────────────────────────────────
header('Content-Type: application/json');
require_once __DIR__ . '/../includes/auth.php';

if (!isLoggedIn()) { http_response_code(401); echo json_encode(['ok'=>false]); exit; }

$pdo = getPDO();
$uid = currentUser()['id'];
$raw = file_get_contents('php://input');
$d   = json_decode($raw, true);

$quizId    = (int)($d['quiz_id']    ?? 0);
$attemptId = (int)($d['attempt_id'] ?? 0);
$image     = $d['image'] ?? '';
$source    = $d['source'] ?? 'camera';
$eventType = trim((string)($d['event_type'] ?? ''));
$details   = trim((string)($d['details'] ?? ''));

if (!$quizId || !$attemptId || !$image) {
    echo json_encode(['ok'=>false,'msg'=>'missing data']); exit;
}
if (!in_array($source, ['camera','screen'], true)) {
    echo json_encode(['ok'=>false,'msg'=>'invalid source']); exit;
}
if ($eventType !== '' && !preg_match('/^[a-zA-Z0-9_:-]{1,80}$/', $eventType)) {
    echo json_encode(['ok'=>false,'msg'=>'invalid event']); exit;
}

// Basic validation: must be a base64 JPEG/PNG data URL
if (!preg_match('/^data:image\/(jpeg|png);base64,/', $image)) {
    echo json_encode(['ok'=>false,'msg'=>'invalid image']); exit;
}

// Limit size. Screen evidence can be larger than camera thumbnails.
if (strlen($image) > 2500000) {
    echo json_encode(['ok'=>false,'msg'=>'image too large']); exit;
}

$attempt = $pdo->prepare('SELECT id FROM quiz_attempts WHERE id=? AND user_id=? AND quiz_id=?');
$attempt->execute([$attemptId, $uid, $quizId]);
if (!$attempt->fetch()) {
    echo json_encode(['ok'=>false,'msg'=>'invalid attempt']); exit;
}

$pdo->prepare('
    INSERT INTO snapshots (user_id,quiz_id,attempt_id,source,event_type,details,image_data)
    VALUES (?,?,?,?,?,?,?)
')->execute([$uid, $quizId, $attemptId, $source, $eventType ?: null, $details ?: null, $image]);

echo json_encode(['ok'=>true]);
