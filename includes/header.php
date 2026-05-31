<?php
// ── includes/header.php ───────────────────────────────────────
// Usage: include after setting $pageTitle and $bodyClass (optional)
$user = currentUser();
$isAdmin = ($user['role'] === 'admin');
$basePath = '/examportal';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= h($pageTitle ?? 'CDC') ?> — Circuit Design Challange</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,300;0,9..40,400;0,9..40,500;0,9..40,600;0,9..40,700;1,9..40,400&family=Instrument+Serif:ital@0;1&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= $basePath ?>/assets/css/main.css">
</head>
<body class="<?= h(trim(($bodyClass ?? '') . ' role-' . ($isAdmin ? 'admin' : 'student'))) ?>">

<nav class="topnav">
  <a class="topnav__brand" href="<?= $basePath ?>/<?= $isAdmin ? 'admin/dashboard.php' : 'student/dashboard.php' ?>">
    <span class="brand-icon">⚡</span>
    <span>Circuit Design Challange</span>
  </a>
  <ul class="topnav__links">
    <?php if ($isAdmin): ?>
      <li><a href="<?= $basePath ?>/admin/dashboard.php"     <?= str_contains($_SERVER['PHP_SELF'],'dashboard') ? 'class="active"' : '' ?>>Dashboard</a></li>
      <li><a href="<?= $basePath ?>/admin/quizzes.php"       <?= str_contains($_SERVER['PHP_SELF'],'quizzes')   ? 'class="active"' : '' ?>>Quizzes</a></li>
      <li><a href="<?= $basePath ?>/admin/results.php"       <?= str_contains($_SERVER['PHP_SELF'],'results')   ? 'class="active"' : '' ?>>Results</a></li>
      <li><a href="<?= $basePath ?>/admin/activity_logs.php" <?= str_contains($_SERVER['PHP_SELF'],'activity')  ? 'class="active"' : '' ?>>Logs</a></li>
    <?php else: ?>
      <li><a href="<?= $basePath ?>/student/dashboard.php"   <?= str_contains($_SERVER['PHP_SELF'],'dashboard') ? 'class="active"' : '' ?>>Dashboard</a></li>
      <li><a href="<?= $basePath ?>/student/quizzes.php"     <?= str_contains($_SERVER['PHP_SELF'],'quizzes')   ? 'class="active"' : '' ?>>My Quizzes</a></li>
      <li><a href="<?= $basePath ?>/student/results.php"     <?= str_contains($_SERVER['PHP_SELF'],'results')   ? 'class="active"' : '' ?>>My Results</a></li>
    <?php endif; ?>
  </ul>
  <div class="topnav__user">
    <span><?= h($user['name']) ?></span>
    <a href="<?= $basePath ?>/logout.php" class="btn btn--ghost btn--sm">Log out</a>
  </div>
</nav>
<main class="page-main">
