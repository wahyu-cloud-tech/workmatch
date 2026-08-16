<?php

define('DB_HOST', 'localhost');
define('DB_PORT', '3306');
define('DB_NAME', 'workmatch');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

define('APP_NAME', 'WorkMatch');
define('APP_VERSION', '1.0.0');

// Session bootstrap - call once at top of every page
function session_bootstrap(): void {
    if (session_status() === PHP_SESSION_NONE) {
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => false, // set true if HTTPS
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}

// PDO singleton
function get_db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            DB_HOST, DB_PORT, DB_NAME, DB_CHARSET
        );
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        } catch (PDOException $e) {
            http_response_code(500);
            die(json_encode(['error' => 'Database connection failed.']));
        }
    }
    return $pdo;
}

// Auth guard - redirect if not logged in
function require_auth(): void {
    session_bootstrap();
    if (empty($_SESSION['user_id'])) {
        header('Location: login.php');
        exit;
    }
}

// Role guard
function require_role(array $allowed_roles): void {
    require_auth();
    if (!in_array($_SESSION['user_role'] ?? '', $allowed_roles, true)) {
        header('Location: dashboard.php?err=forbidden');
        exit;
    }
}

// Escape output
function e(mixed $val): string {
    return htmlspecialchars((string)($val ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// CSRF token generate & verify
function csrf_token(): string {
    session_bootstrap();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_verify(): bool {
    $token = $_POST['csrf_token'] ?? '';
    return !empty($token) && hash_equals($_SESSION['csrf_token'] ?? '', $token);
}

// Flash message helpers
function set_flash(string $type, string $message): void {
    session_bootstrap();
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function get_flash(): ?array {
    if (!empty($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

// Role label
function role_label(string $role): string {
    return match($role) {
        'admin'            => 'Administrator',
        'admin_perusahaan' => 'Admin Perusahaan',
        'team_perusahaan'  => 'Tim Perusahaan',
        default            => $role,
    };
}

// Role badge color
function role_badge(string $role): string {
    return match($role) {
        'admin'            => 'bg-rose-100 text-rose-700',
        'admin_perusahaan' => 'bg-amber-100 text-amber-700',
        'team_perusahaan'  => 'bg-sky-100 text-sky-700',
        default            => 'bg-gray-100 text-gray-700',
    };
}

// Status badge color for seleksi
function status_badge(string $status): string {
    return match($status) {
        'diterima' => 'bg-emerald-100 text-emerald-700',
        'ditolak'  => 'bg-rose-100 text-rose-700',
        'menunggu' => 'bg-amber-100 text-amber-700',
        default    => 'bg-gray-100 text-gray-700',
    };
}
