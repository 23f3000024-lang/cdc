<?php
// ── index.php ─────────────────────────────────────────────────
require_once __DIR__ . '/includes/auth.php';

// Already logged in → redirect to dashboard
if (isLoggedIn()) {
    $role = $_SESSION['role'] ?? 'student';
    header('Location: /examportal/' . ($role === 'admin' ? 'admin' : 'student') . '/dashboard.php');
    exit;
}

$error = '';
$success = '';
$tab = 'login';

// Handle query-string messages
$errMap = ['login' => 'Please log in to continue.', 'access' => 'Access denied.'];
if (!empty($_GET['err'])) $error = $errMap[$_GET['err']] ?? 'An error occurred.';

// ── POST: login ───────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {
    if (!verifyCsrf($_POST['csrf'] ?? '')) {
        $error = 'Security token mismatch. Please try again.';
    } else {
        $result = loginUser(trim($_POST['email'] ?? ''), $_POST['password'] ?? '');
        if ($result['ok']) {
            header('Location: /examportal/' . ($result['role'] === 'admin' ? 'admin' : 'student') . '/dashboard.php');
            exit;
        }
        $error = $result['msg'];
    }
    $tab = 'login';
}

// ── POST: register ────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['register'])) {
    $tab = 'register';
    if (!verifyCsrf($_POST['csrf'] ?? '')) {
        $error = 'Security token mismatch.';
    } else {
        $name     = trim($_POST['name']     ?? '');
        $email    = trim($_POST['email']    ?? '');
        $password = $_POST['password']      ?? '';
        $confirm  = $_POST['confirm']       ?? '';

        if (!$name || !$email || !$password) {
            $error = 'All fields are required.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Invalid email address.';
        } elseif (strlen($password) < 8) {
            $error = 'Password must be at least 8 characters.';
        } elseif ($password !== $confirm) {
            $error = 'Passwords do not match.';
        } else {
            $pdo  = getPDO();
            $chk  = $pdo->prepare('SELECT id FROM users WHERE email = ?');
            $chk->execute([$email]);
            if ($chk->fetch()) {
                $error = 'Email is already registered.';
            } else {
                $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
                $ins  = $pdo->prepare('INSERT INTO users (name,email,password,role) VALUES (?,?,?,?)');
                $ins->execute([$name, $email, $hash, 'student']);
                $success = 'Registration successful! You can now log in.';
                $tab = 'login';
            }
        }
    }
}

$csrf = csrfToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>CDC — Circuit Design Challange</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,300;0,9..40,400;0,9..40,500;0,9..40,600;0,9..40,700;1,9..40,400&family=Instrument+Serif:ital@0;1&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/examportal/assets/css/main.css">
<style>
  body.auth-page {
    background: var(--navy);
    min-height: 100vh;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 1rem;
    position: relative;
    overflow: hidden;
  }
  body.auth-page::before {
    content: '';
    position: absolute;
    inset: 0;
    background:
      linear-gradient(90deg, rgba(255,255,255,.06) 1px, transparent 1px) 0 0 / 46px 46px,
      linear-gradient(0deg, rgba(255,255,255,.04) 1px, transparent 1px) 0 0 / 46px 46px,
      radial-gradient(circle at 23px 23px, rgba(245,166,35,.35) 0 2px, transparent 2.5px) 0 0 / 92px 92px,
      radial-gradient(ellipse 60% 50% at 20% 30%, rgba(245,166,35,.12) 0%, transparent 60%),
      radial-gradient(ellipse 40% 40% at 80% 70%, rgba(245,166,35,.08) 0%, transparent 60%);
    pointer-events: none;
  }
  .auth-hero {
    text-align: center;
    color: var(--white);
    margin-bottom: 2rem;
  }
  .auth-hero__logo {
    font-family: var(--font-display);
    font-size: 2.8rem;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: .5rem;
    margin-bottom: .5rem;
  }
  .auth-hero__logo .brand-icon { color: var(--amber); font-size: 3rem; }
  .auth-hero__tagline { color: rgba(255,255,255,.5); font-size: .95rem; }
  .auth-credit {
    position: relative;
    z-index: 1;
    color: rgba(255,255,255,.55);
    font-size: .85rem;
    margin-top: 1rem;
  }
  .auth-credit a { color: var(--amber); text-decoration: none; }
  .auth-credit a:hover { text-decoration: underline; }
</style>
</head>
<body class="auth-page">

<div class="auth-hero">
  <div class="auth-hero__logo">
    <span class="brand-icon">⚡</span>
    Circuit Design Challange
  </div>
  <p class="auth-hero__tagline">CDC · Secure · Proctored · Reliable</p>
</div>

<div class="auth-card">
  <?php if ($error): ?>
    <div class="alert alert--error" data-autohide="5000"><?= h($error) ?></div>
  <?php endif; ?>
  <?php if ($success): ?>
    <div class="alert alert--success" data-autohide="6000"><?= h($success) ?></div>
  <?php endif; ?>

  <div class="auth-tabs">
    <button class="auth-tab <?= $tab === 'login' ? 'active' : '' ?>"    data-tab-target="tab-login">Sign In</button>
    <button class="auth-tab <?= $tab === 'register' ? 'active' : '' ?>" data-tab-target="tab-register">Register</button>
  </div>

  <!-- LOGIN -->
  <div id="tab-login" <?= $tab !== 'login' ? 'style="display:none"' : '' ?>>
    <form method="POST" action="">
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
      <div class="form-group">
        <label for="login-email">Email</label>
        <input id="login-email" class="form-control" type="email" name="email"
               placeholder="roll@study.iitm.ac.in" required autocomplete="email">
      </div>
      <div class="form-group">
        <label for="login-pass">Password</label>
        <input id="login-pass" class="form-control" type="password" name="password"
               placeholder="••••••••" required autocomplete="current-password">
      </div>
      <button class="btn btn--primary btn--full btn--lg mt-md" type="submit" name="login">
        Sign In →
      </button>
    </form>
    <p class="text-muted text-center mt-md" style="font-size:.85rem;">
      Default admin: <strong>use student id</strong> / <strong>roll@study.iitm.ac.in</strong>
    </p>
  </div>

  <!-- REGISTER -->
  <div id="tab-register" <?= $tab !== 'register' ? 'style="display:none"' : '' ?>>
    <form method="POST" action="">
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
      <div class="form-group">
        <label for="reg-name">Full Name</label>
        <input id="reg-name" class="form-control" type="text" name="name"
               placeholder="Linus Torvalds" required autocomplete="name">
      </div>
      <div class="form-group">
        <label for="reg-email">Email</label>
        <input id="reg-email" class="form-control" type="email" name="email"
               placeholder="you@study.iitm.ac.in" required autocomplete="email">
      </div>
      <div class="form-row">
        <div class="form-group">
          <label for="reg-pass">Password</label>
          <input id="reg-pass" class="form-control" type="password" name="password"
                 placeholder="Min 8 chars" required minlength="8">
        </div>
        <div class="form-group">
          <label for="reg-confirm">Confirm</label>
          <input id="reg-confirm" class="form-control" type="password" name="confirm"
                 placeholder="Repeat password" required>
        </div>
      </div>
      <button class="btn btn--amber btn--full btn--lg mt-md" type="submit" name="register">
        Create Account
      </button>
    </form>
  </div>
</div>

<p class="auth-credit">
  Crafted with ❤️ by <a href="https://krakhilesh.netlify.app/" target="_blank" rel="noopener">akhilesh</a>
</p>

<script>
document.querySelectorAll('.auth-tab').forEach(btn => {
  btn.addEventListener('click', () => {
    document.querySelectorAll('.auth-tab').forEach(b => b.classList.remove('active'));
    btn.classList.add('active');
    document.getElementById('tab-login').style.display    = 'none';
    document.getElementById('tab-register').style.display = 'none';
    document.getElementById(btn.dataset.tabTarget).style.display = 'block';
  });
});
// Auto-hide alerts
document.querySelectorAll('.alert[data-autohide]').forEach(el => {
  setTimeout(() => { el.style.opacity='0'; setTimeout(()=>el.remove(),400); },
    parseInt(el.dataset.autohide)||4000);
});
</script>
</body>
</html>
