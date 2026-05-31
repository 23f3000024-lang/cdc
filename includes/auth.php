<?php
// ── includes/auth.php ─────────────────────────────────────────

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    session_start();
}

require_once __DIR__ . '/../config/db.php';

// ─────────────────────────────────────────────────────────────
function isLoggedIn(): bool {
    return !empty($_SESSION['user_id']);
}

function requireLogin(string $role = ''): void {
    if (!isLoggedIn()) {
        header('Location: /examportal/index.php?err=login');
        exit;
    }
    if ($role && ($_SESSION['role'] ?? '') !== $role) {
        header('Location: /examportal/index.php?err=access');
        exit;
    }
}

function currentUser(): array {
    return [
        'id'   => $_SESSION['user_id']   ?? 0,
        'name' => $_SESSION['user_name'] ?? '',
        'role' => $_SESSION['role']      ?? '',
    ];
}

// ─────────────────────────────────────────────────────────────
function loginUser(string $email, string $password): array {
    $pdo  = getPDO();
    $stmt = $pdo->prepare('SELECT id, name, email, password, role FROM users WHERE email = ?');
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password'])) {
        return ['ok' => false, 'msg' => 'Invalid email or password.'];
    }

    session_regenerate_id(true);
    $_SESSION['user_id']   = $user['id'];
    $_SESSION['user_name'] = $user['name'];
    $_SESSION['role']      = $user['role'];

    return ['ok' => true, 'role' => $user['role']];
}

function logoutUser(): void {
    $_SESSION = [];
    session_destroy();
    header('Location: /examportal/index.php');
    exit;
}

// ─────────────────────────────────────────────────────────────
// XSS helper
function h(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// CSRF token
function csrfToken(): string {
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function verifyCsrf(string $token): bool {
    return hash_equals($_SESSION['csrf'] ?? '', $token);
}
