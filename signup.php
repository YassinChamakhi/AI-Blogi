<?php
session_start();
require_once 'db.php';

if (isAdmin()) { header('Location: admin/index.php'); exit; }
if (isLoggedIn()) { header('Location: admin/create.php'); exit; }

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullName = trim($_POST['full_name'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (!$fullName || !$email || !$password) {
        $error = 'Please fill in all fields.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email.';
    } elseif (strlen($password) < 6) {
        $error = 'Password must be at least 6 characters.';
    } else {
        $check = $pdo->prepare("SELECT id FROM users WHERE email = :e");
        $check->execute([':e' => $email]);
        if ($check->fetch()) {
            $error = 'Email already exists.';
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $pdo->prepare(
                "INSERT INTO users (full_name, email, password, role, status) VALUES (:n, :e, :p, 'user', 'pending')"
            )->execute([':n' => $fullName, ':e' => $email, ':p' => $hash]);
            $success = 'Account created. Waiting for admin approval.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign Up — Blogi</title>
    <link rel="stylesheet" href="assets/style.css">
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@700&family=Source+Serif+4:wght@300;400&display=swap" rel="stylesheet">
</head>
<body class="auth-page">
<div class="auth-box">
    <div class="auth-logo">Blog<span>i</span> Sign Up</div>

    <?php if ($success): ?>
    <div class="auth-hint"><?= htmlspecialchars($success) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
    <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <?php if (!$success): ?>
    <form method="POST" class="admin-form">
        <div class="form-group">
            <label>Full Name</label>
            <input type="text" name="full_name" required autofocus placeholder="Your name"
                   value="<?= htmlspecialchars($_POST['full_name'] ?? '') ?>">
        </div>
        <div class="form-group">
            <label>Email</label>
            <input type="email" name="email" required placeholder="you@example.com"
                   value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
        </div>
        <div class="form-group">
            <label>Password</label>
            <input type="password" name="password" required placeholder="••••••••">
        </div>
        <button type="submit" class="btn" style="width:100%;margin-top:.5rem;">Create Account →</button>
    </form>
    <?php endif; ?>

    <p style="text-align:center;margin-top:1.5rem;font-size:.85rem;">
        <a href="login.php">Already have an account?</a> · <a href="index.php">← Back to Blog</a>
    </p>
</div>
</body>
</html>
