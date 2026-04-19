<?php
session_start();
require_once 'db.php';

if (isAdmin()) { header('Location: admin/index.php'); exit; }
if (isLoggedIn()) { header('Location: admin/create.php'); exit; }

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (!$email || !$password) {
        $error = 'Please fill in all fields.';
    } else {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE email = :e");
        $stmt->execute([':e' => $email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            if ($user['status'] !== 'active') {
                $error = $user['status'] === 'pending'
                    ? 'Your account is awaiting admin approval.'
                    : 'Your account has been disabled.';
            } elseif ($user['role'] === 'admin') {
                $_SESSION['admin_id']   = $user['id'];
                $_SESSION['admin_name'] = $user['full_name'];
                header('Location: admin/index.php');
                exit;
            } else {
                $_SESSION['user_id']   = $user['id'];
                $_SESSION['user_name'] = $user['full_name'];
                $_SESSION['user_role'] = $user['role'];
                header('Location: index.php');
                exit;
            }
        } else {
            $error = 'Invalid email or password.';
        }
    }
}

// ── Auto-create default admin on first run ──────────────────────────────────
$count = $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
if ($count === 0) {
    $hash = password_hash('admin123', PASSWORD_DEFAULT);
    $pdo->prepare("INSERT INTO users (full_name, email, password, role, status) VALUES ('Admin', 'admin@example.com', :h, 'admin', 'active')")
        ->execute([':h' => $hash]);
    $hint = true;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login — Blogi</title>
    <link rel="stylesheet" href="assets/style.css">
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@700&family=Source+Serif+4:wght@300;400&display=swap" rel="stylesheet">
</head>
<body class="auth-page">
<div class="auth-box">
    <div class="auth-logo">Blog<span>i</span> Login</div>

    <?php if (!empty($hint)): ?>
    <div class="auth-hint">
        🔑 Default credentials created:<br>
        <strong>admin@example.com</strong> / <strong>admin123</strong> — change after login!
    </div>
    <?php endif; ?>

    <?php if ($error): ?>
    <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="POST" class="admin-form">
        <div class="form-group">
            <label>Email</label>
            <input type="email" name="email" required autofocus placeholder="admin@example.com"
                   value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
        </div>
        <div class="form-group">
            <label>Password</label>
            <input type="password" name="password" required placeholder="••••••••">
        </div>
        <button type="submit" class="btn" style="width:100%;margin-top:.5rem;">Login →</button>
    </form>
    <p style="text-align:center;margin-top:1.5rem;font-size:.85rem;">
        <a href="signup.php">Create an account</a> · <a href="index.php">← Back to Blog</a>
    </p>
</div>
</body>
</html>
