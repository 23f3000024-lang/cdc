<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin('admin');
$pdo    = getPDO();
$id     = (int)($_GET['id']      ?? 0);
$quizId = (int)($_GET['quiz_id'] ?? 0);
if ($id) $pdo->prepare('DELETE FROM questions WHERE id=?')->execute([$id]);
header('Location: /examportal/admin/quiz_form.php?id='.$quizId.'&msg=q_deleted');
exit;
