<?php
// ─────────────────────────────────────────────
//  DATABASE CONFIGURATION — edit these values
// ─────────────────────────────────────────────
define('DB_HOST', 'localhost');
define('DB_NAME', 'blog_cms');
define('DB_USER', 'root');
define('DB_PASS', '');

// App time zone (update to match your locale, e.g. 'Africa/Casablanca')
define('APP_TIMEZONE', 'UTC');

// NVIDIA AI API key 
define('NVIDIA_API_KEY', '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');
define('NVIDIA_TEXT_MODEL', 'meta/llama-3.3-70b-instruct');
define('NVIDIA_TEXT_URL',   'https://integrate.api.nvidia.com/v1/chat/completions');


define('NVIDIA_IMG_MODEL', 'black-forest-labs/flux.1-schnell');
define('NVIDIA_IMG_URL',   'https://ai.api.nvidia.com/v1/genai/black-forest-labs/flux.1-schnell');




// ─────────────────────────────────────────────
//  PDO Connection
// ─────────────────────────────────────────────
try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
} catch (PDOException $e) {
    die(json_encode(['error' => 'Database connection failed: ' . $e->getMessage()]));
}

// Keep PHP and MySQL timestamps in the same zone.
date_default_timezone_set(APP_TIMEZONE);
function mysqlTimezoneOffset(string $tz): string {
    $now = new DateTime('now', new DateTimeZone($tz));
    $offsetSeconds = $now->getOffset();
    $sign = $offsetSeconds >= 0 ? '+' : '-';
    $offsetSeconds = abs($offsetSeconds);
    $hours = str_pad((string)floor($offsetSeconds / 3600), 2, '0', STR_PAD_LEFT);
    $mins  = str_pad((string)floor(($offsetSeconds % 3600) / 60), 2, '0', STR_PAD_LEFT);
    return $sign . $hours . ':' . $mins;
}
$pdo->exec("SET time_zone = '" . mysqlTimezoneOffset(APP_TIMEZONE) . "'");

// ─────────────────────────────────────────────
//  Auto-create tables if they don't exist
// ─────────────────────────────────────────────
$pdo->exec("
    CREATE TABLE IF NOT EXISTS users (
        id         INT AUTO_INCREMENT PRIMARY KEY,
        full_name  VARCHAR(100) NOT NULL,
        email      VARCHAR(150) NOT NULL UNIQUE,
        password   VARCHAR(255) NOT NULL,
        role       ENUM('admin','user') NOT NULL DEFAULT 'user',
        status     ENUM('active','pending','disabled') NOT NULL DEFAULT 'pending',
        avatar     VARCHAR(255) NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    );

    CREATE TABLE IF NOT EXISTS posts (
        id         INT AUTO_INCREMENT PRIMARY KEY,
        title      VARCHAR(255) NOT NULL,
        slug       VARCHAR(255) NOT NULL UNIQUE,
        excerpt    TEXT,
        content    LONGTEXT NOT NULL,
        image      VARCHAR(255),
        category   VARCHAR(100),
        author_id  INT,
        views      INT DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (author_id) REFERENCES users(id)
    );

    CREATE TABLE IF NOT EXISTS comments (
        id         INT AUTO_INCREMENT PRIMARY KEY,
        post_id    INT NOT NULL,
        name       VARCHAR(100) NOT NULL,
        email      VARCHAR(150) NOT NULL,
        message    TEXT NOT NULL,
        approved   TINYINT(1) DEFAULT 1,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE
    );

    CREATE TABLE IF NOT EXISTS favorites (
        id         INT AUTO_INCREMENT PRIMARY KEY,
        user_id    INT NOT NULL,
        post_id    INT NOT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY unique_favorite (user_id, post_id),
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE
    );
");

// ─────────────────────────────────────────────
//  One-time schema updates for existing installs
// ─────────────────────────────────────────────
function columnExists(PDO $pdo, string $table, string $column): bool {
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = :db AND TABLE_NAME = :tbl AND COLUMN_NAME = :col"
    );
    $stmt->execute([':db' => DB_NAME, ':tbl' => $table, ':col' => $column]);
    return (int)$stmt->fetchColumn() > 0;
}

if (!columnExists($pdo, 'users', 'email')) {
    $pdo->exec("ALTER TABLE users ADD COLUMN email VARCHAR(150) NULL");
    $pdo->exec("UPDATE users SET email = CONCAT(id, '@example.com') WHERE email IS NULL OR email = ''");
    $pdo->exec("ALTER TABLE users MODIFY email VARCHAR(150) NOT NULL");
    $pdo->exec("ALTER TABLE users ADD UNIQUE KEY users_email_unique (email)");
}
if (!columnExists($pdo, 'users', 'full_name')) {
    $pdo->exec("ALTER TABLE users ADD COLUMN full_name VARCHAR(100) NULL");
    if (columnExists($pdo, 'users', 'username')) {
        $pdo->exec("UPDATE users SET full_name = username WHERE full_name IS NULL OR full_name = ''");
    } else {
        $pdo->exec("UPDATE users SET full_name = 'User' WHERE full_name IS NULL OR full_name = ''");
    }
    $pdo->exec("ALTER TABLE users MODIFY full_name VARCHAR(100) NOT NULL");
}
if (columnExists($pdo, 'users', 'username')) {
    $pdo->exec("ALTER TABLE users DROP COLUMN username");
}
if (!columnExists($pdo, 'users', 'role')) {
    $pdo->exec("ALTER TABLE users ADD COLUMN role ENUM('admin','user') NOT NULL DEFAULT 'user'");
}
if (!columnExists($pdo, 'users', 'status')) {
    $pdo->exec("ALTER TABLE users ADD COLUMN status ENUM('active','pending','disabled') NOT NULL DEFAULT 'pending'");
}
if (!columnExists($pdo, 'users', 'avatar')) {
    $pdo->exec("ALTER TABLE users ADD COLUMN avatar VARCHAR(255) NULL");
}
$pdo->exec("UPDATE users SET role = 'admin', status = 'active' WHERE role = 'admin'");

$pdo->exec("CREATE TABLE IF NOT EXISTS favorites (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    user_id    INT NOT NULL,
    post_id    INT NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_favorite (user_id, post_id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE
)");

$pdo->exec("CREATE TABLE IF NOT EXISTS post_views (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    post_id    INT NOT NULL,
    user_id    INT NULL,
    session_id VARCHAR(128) NOT NULL,
    ip_address VARCHAR(45) NULL,
    viewed_at  DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_view_user (post_id, user_id),
    UNIQUE KEY unique_view_session (post_id, session_id),
    FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE
)");

$pdo->exec("UPDATE comments SET approved = 1 WHERE approved = 0");

// ─────────────────────────────────────────────
//  Helper functions
// ─────────────────────────────────────────────
function slugify(string $text): string {
    $text = mb_strtolower(trim($text));
    $text = preg_replace('/[^\w\s-]/u', '', $text);
    $text = preg_replace('/[\s_-]+/', '-', $text);
    return trim($text, '-');
}

function timeAgo(string $datetime): string {
    $diff = time() - strtotime($datetime);
    if ($diff < 0) $diff = 0;
    if ($diff < 60)      return $diff . 's ago';
    if ($diff < 3600)    return floor($diff / 60) . 'm ago';
    if ($diff < 86400)   return floor($diff / 3600) . 'h ago';
    if ($diff < 604800)  return floor($diff / 86400) . 'd ago';
    return date('M j, Y', strtotime($datetime));
}

function isLoggedIn(): bool {
    return isset($_SESSION['admin_id']) || isset($_SESSION['user_id']);
}

function currentUserId(): ?int {
    if (isset($_SESSION['admin_id'])) return (int)$_SESSION['admin_id'];
    if (isset($_SESSION['user_id'])) return (int)$_SESSION['user_id'];
    return null;
}

function currentUserName(): ?string {
    if (isset($_SESSION['admin_name'])) return (string)$_SESSION['admin_name'];
    if (isset($_SESSION['user_name'])) return (string)$_SESSION['user_name'];
    return null;
}

function isAdmin(): bool {
    return isset($_SESSION['admin_id']);
}

function requireUser(): void {
    if (!isLoggedIn()) {
        header('Location: /login.php');
        exit;
    }
}

function requireAdmin(): void {
    if (!isAdmin()) {
        header('Location: /login.php');
        exit;
    }
}

function appBaseUrl(): string {
    $https  = $_SERVER['HTTPS'] ?? '';
    $scheme = ($https && $https !== 'off') ? 'https' : 'http';
    $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $script = $_SERVER['SCRIPT_NAME'] ?? '';
    $dir    = rtrim(str_replace('\\', '/', dirname($script)), '/');
    if (substr($dir, -6) === '/admin') $dir = substr($dir, 0, -6);
    return $scheme . '://' . $host . $dir;
}

function imageUrl(?string $path): string {
    $path = trim((string)$path);
    if ($path === '') return '';
    if (preg_match('~^https?://~i', $path)) return $path;
    $base = appBaseUrl();
    if ($path[0] === '/') return $base . $path;
    return $base . '/' . ltrim($path, '/');
}
