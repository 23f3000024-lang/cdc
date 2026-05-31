<?php
// ── quiz/log_activity.php ─────────────────────────────────────
// Receives anti-cheat events from browser JS
header('Content-Type: application/json');
require_once __DIR__ . '/../includes/auth.php';

if (!isLoggedIn()) { http_response_code(401); echo json_encode(['ok'=>false]); exit; }

$pdo = getPDO();
$uid = currentUser()['id'];
$raw = file_get_contents('php://input');
$d   = json_decode($raw, true);

$quizId    = (int)($d['quiz_id']    ?? 0);
$attemptId = (int)($d['attempt_id'] ?? null);
$event     = preg_replace('/[^a-z0-9_]/', '_', strtolower($d['event_type'] ?? ''));
$details   = mb_substr(strip_tags($d['details'] ?? ''), 0, 500);

if (!$quizId || !$event) { echo json_encode(['ok'=>false,'msg'=>'invalid']); exit; }

// Verify quiz exists
$ok = $pdo->prepare('SELECT id FROM quizzes WHERE id=?');
$ok->execute([$quizId]);
if (!$ok->fetch()) { echo json_encode(['ok'=>false]); exit; }

$pdo->prepare('INSERT INTO activity_logs (user_id,quiz_id,attempt_id,event_type,details) VALUES (?,?,?,?,?)')
    ->execute([$uid, $quizId, $attemptId ?: null, $event, $details]);

echo json_encode(['ok'=>true]);
