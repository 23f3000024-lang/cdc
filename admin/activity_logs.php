<?php
// ── admin/activity_logs.php ───────────────────────────────────
require_once __DIR__ . '/../includes/auth.php';
requireLogin('admin');
$pdo = getPDO();

$filterUser  = (int)($_GET['user_id']  ?? 0);
$filterQuiz  = (int)($_GET['quiz_id']  ?? 0);
$filterEvent = $_GET['event_type'] ?? '';
$filterPriority = $_GET['priority'] ?? 'important';

$importantEvents = [
    'tab_switch',
    'window_blur',
    'fullscreen_exit',
    'close_attempt',
    'screen_share_stopped',
    'proctor_permission_denied',
    'right_click',
    'clipboard_copy',
    'clipboard_cut',
    'clipboard_paste',
    'key_blocked',
];

$where  = [];
$params = [];
if ($filterUser)  { $where[] = 'al.user_id  = ?'; $params[] = $filterUser;  }
if ($filterQuiz)  { $where[] = 'al.quiz_id  = ?'; $params[] = $filterQuiz;  }
if ($filterEvent) { $where[] = 'al.event_type = ?'; $params[] = $filterEvent; }
elseif ($filterPriority === 'important') {
    $where[] = 'al.event_type IN (' . implode(',', array_fill(0, count($importantEvents), '?')) . ')';
    array_push($params, ...$importantEvents);
} elseif ($filterPriority === 'evidence') {
    $where[] = "EXISTS (
        SELECT 1 FROM snapshots s
        WHERE s.attempt_id = al.attempt_id
          AND s.event_type = al.event_type
        LIMIT 1
    )";
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$logs = $pdo->prepare("
    SELECT al.*, u.name AS student, qz.title AS quiz
    FROM activity_logs al
    JOIN users   u  ON u.id  = al.user_id
    JOIN quizzes qz ON qz.id = al.quiz_id
    $whereSql
    ORDER BY al.ts DESC
    LIMIT 150
");
$logs->execute($params);
$logs = $logs->fetchAll();

$snapshotsByLog = [];
$attemptIds = array_values(array_unique(array_filter(array_column($logs, 'attempt_id'))));
if ($attemptIds) {
    $placeholders = implode(',', array_fill(0, count($attemptIds), '?'));
    $snapStmt = $pdo->prepare("
        SELECT id, attempt_id, event_type, source, image_data, ts
        FROM snapshots
        WHERE attempt_id IN ($placeholders)
          AND event_type IS NOT NULL
        ORDER BY ts DESC
        LIMIT 1000
    ");
    $snapStmt->execute($attemptIds);
    foreach ($snapStmt->fetchAll() as $snap) {
        $key = $snap['attempt_id'] . '|' . $snap['event_type'];
        $snapshotsByLog[$key][] = $snap;
    }
}

$quizzes    = $pdo->query('SELECT id,title FROM quizzes ORDER BY title')->fetchAll();
$students   = $pdo->query("
    SELECT u.id, u.name, u.email, COUNT(al.id) AS log_count
    FROM users u
    LEFT JOIN activity_logs al ON al.user_id = u.id
    WHERE u.role = 'student'
    GROUP BY u.id
    ORDER BY log_count DESC, u.name ASC
")->fetchAll();
$eventTypes = $pdo->query("SELECT DISTINCT event_type FROM activity_logs ORDER BY event_type")->fetchAll(PDO::FETCH_COLUMN);

// Summary counts
$totalLogs = (int)$pdo->query("SELECT COUNT(*) FROM activity_logs")->fetchColumn();
$importantCountStmt = $pdo->prepare('
    SELECT COUNT(*) FROM activity_logs
    WHERE event_type IN (' . implode(',', array_fill(0, count($importantEvents), '?')) . ')
');
$importantCountStmt->execute($importantEvents);
$importantCount = (int)$importantCountStmt->fetchColumn();
$evidenceCount = (int)$pdo->query("SELECT COUNT(*) FROM snapshots WHERE event_type IS NOT NULL")->fetchColumn();
$summary = $pdo->query("
    SELECT event_type, COUNT(*) AS cnt
    FROM activity_logs
    GROUP BY event_type ORDER BY cnt DESC
    LIMIT 8
")->fetchAll();

$pageTitle = 'Activity Logs';
include __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-header__title">Activity Logs</h1>
    <p class="page-header__sub">Suspicious event tracking & anti-cheat audit trail</p>
  </div>
</div>

<div class="admin-metrics mb-lg">
  <div class="admin-metric">
    <span>Total Logs</span>
    <strong><?= $totalLogs ?></strong>
  </div>
  <div class="admin-metric admin-metric--danger">
    <span>Important</span>
    <strong><?= $importantCount ?></strong>
  </div>
  <div class="admin-metric admin-metric--info">
    <span>Evidence Images</span>
    <strong><?= $evidenceCount ?></strong>
  </div>
  <div class="admin-metric">
    <span>Showing</span>
    <strong><?= count($logs) ?></strong>
  </div>
</div>

<?php if ($students): ?>
<div class="student-log-strip mb-lg">
  <?php foreach (array_slice($students, 0, 10) as $student): ?>
    <a class="student-log-chip <?= $filterUser===(int)$student['id'] ? 'active' : '' ?>"
       href="/examportal/admin/activity_logs.php?user_id=<?= $student['id'] ?>&priority=<?= h(urlencode($filterPriority)) ?>">
      <span><?= h($student['name']) ?></span>
      <small><?= (int)$student['log_count'] ?> logs</small>
    </a>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- Filters -->
<div class="card mb-lg">
  <div class="card__body">
    <form method="GET" class="admin-filterbar">
      <select class="form-control" name="priority" style="min-width:180px">
        <option value="important" <?= $filterPriority==='important'?'selected':'' ?>>Important only</option>
        <option value="evidence" <?= $filterPriority==='evidence'?'selected':'' ?>>With evidence</option>
        <option value="all" <?= $filterPriority==='all'?'selected':'' ?>>All audit events</option>
      </select>
      <select class="form-control" name="quiz_id" style="min-width:180px">
        <option value="">All Quizzes</option>
        <?php foreach ($quizzes as $q): ?>
          <option value="<?= $q['id'] ?>" <?= $filterQuiz===$q['id']?'selected':''?>><?= h($q['title']) ?></option>
        <?php endforeach; ?>
      </select>
      <select class="form-control" name="user_id" style="min-width:200px">
        <option value="">All Students</option>
        <?php foreach ($students as $student): ?>
          <option value="<?= $student['id'] ?>" <?= $filterUser===(int)$student['id']?'selected':''?>>
            <?= h($student['name']) ?><?= $student['email'] ? ' — ' . h($student['email']) : '' ?>
          </option>
        <?php endforeach; ?>
      </select>
      <select class="form-control" name="event_type" style="min-width:180px">
        <option value="">All Events</option>
        <?php foreach ($eventTypes as $ev): ?>
          <option value="<?= h($ev) ?>" <?= $filterEvent===$ev?'selected':''?>><?= h($ev) ?></option>
        <?php endforeach; ?>
      </select>
      <button class="btn btn--primary" type="submit">Filter</button>
      <a href="/examportal/admin/activity_logs.php" class="btn btn--outline">Clear</a>
    </form>
    <?php if ($summary): ?>
      <div class="event-chip-row">
        <?php foreach ($summary as $s): ?>
          <a class="event-chip" href="/examportal/admin/activity_logs.php?event_type=<?= urlencode($s['event_type']) ?>&priority=all">
            <?= h($s['event_type']) ?> <span><?= $s['cnt'] ?></span>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</div>

<div class="card log-review">
  <div class="card__header">
    <h2 class="card__title">Log Entries</h2>
    <span class="text-muted" style="font-size:.85rem"><?= count($logs) ?> records</span>
  </div>
  <div class="card__body">
    <?php if (!$logs): ?>
      <p class="text-muted text-center" style="padding:2rem">No log entries found.</p>
    <?php endif; ?>

    <div class="log-list">
      <?php foreach ($logs as $log): ?>
      <?php
        $badgeCls = 'badge--info';
        if (in_array($log['event_type'], ['tab_switch','window_blur','fullscreen_exit','close_attempt','screen_share_stopped'])) $badgeCls = 'badge--danger';
        elseif (in_array($log['event_type'], ['clipboard_copy','clipboard_paste','right_click','key_blocked'])) $badgeCls = 'badge--warning';
        $snapKey = ($log['attempt_id'] ?? '') . '|' . $log['event_type'];
        $evidence = array_slice($snapshotsByLog[$snapKey] ?? [], 0, 2);
      ?>
        <article class="log-entry">
          <div class="log-entry__main">
            <div class="log-entry__top">
              <span class="badge <?= $badgeCls ?>"><?= h($log['event_type']) ?></span>
              <time><?= h(date('d M Y, H:i:s', strtotime($log['ts']))) ?></time>
            </div>
            <h3><?= h($log['student']) ?></h3>
            <p><?= h(mb_strimwidth($log['quiz'], 0, 72, '...')) ?></p>
            <?php if (!empty($log['details'])): ?>
              <div class="log-entry__details"><?= h($log['details']) ?></div>
            <?php endif; ?>
          </div>

          <div class="evidence-grid">
            <?php if ($evidence): ?>
              <?php foreach ($evidence as $snap): ?>
                <a href="<?= h($snap['image_data']) ?>" target="_blank" rel="noopener" class="evidence-card" title="<?= h($snap['source'] . ' · ' . $snap['ts']) ?>">
                  <img src="<?= h($snap['image_data']) ?>" alt="<?= h($snap['source']) ?> evidence">
                  <span><?= h($snap['source']) ?></span>
                </a>
              <?php endforeach; ?>
            <?php else: ?>
              <div class="evidence-empty">No image captured</div>
            <?php endif; ?>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
