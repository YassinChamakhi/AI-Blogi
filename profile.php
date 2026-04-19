<?php
session_start();
require_once 'db.php';

if (!isLoggedIn()) {
    header('Location: login.php');
    exit;
}

$userId   = currentUserId();
$isAdmin  = isAdmin();

// Fetch full user record
$user = $pdo->prepare("SELECT * FROM users WHERE id = :id");
$user->execute([':id' => $userId]);
$user = $user->fetch();

if (!$user) { header('Location: logout.php'); exit; }

// Stats
$postCount     = (int)$pdo->prepare("SELECT COUNT(*) FROM posts WHERE author_id = :id")->execute([':id'=>$userId]) ? $pdo->prepare("SELECT COUNT(*) FROM posts WHERE author_id = :id") : null;
$stmtPosts     = $pdo->prepare("SELECT COUNT(*) FROM posts WHERE author_id = :id");
$stmtPosts->execute([':id' => $userId]);
$postCount = (int)$stmtPosts->fetchColumn();

$stmtFavs  = $pdo->prepare("SELECT COUNT(*) FROM favorites WHERE user_id = :id");
$stmtFavs->execute([':id' => $userId]);
$favCount  = (int)$stmtFavs->fetchColumn();

$stmtViews = $pdo->prepare("SELECT COALESCE(SUM(views),0) FROM posts WHERE author_id = :id");
$stmtViews->execute([':id' => $userId]);
$totalViews = (int)$stmtViews->fetchColumn();

// Recent posts by user
$recentPosts = $pdo->prepare("SELECT id, title, slug, views, created_at FROM posts WHERE author_id = :id ORDER BY created_at DESC LIMIT 5");
$recentPosts->execute([':id' => $userId]);
$recentPosts = $recentPosts->fetchAll();

// ── Handle form submissions ──────────────────────────────
$errors   = [];
$success  = [];
$section  = $_POST['section'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // ── Personal Info ──
    if ($section === 'info') {
        $name = trim($_POST['full_name'] ?? '');
        if (!$name) {
            $errors['info'] = 'Name cannot be empty.';
        } elseif (strlen($name) > 100) {
            $errors['info'] = 'Name is too long (max 100 characters).';
        } else {
            $pdo->prepare("UPDATE users SET full_name = :n WHERE id = :id")
                ->execute([':n' => $name, ':id' => $userId]);
            if ($isAdmin) $_SESSION['admin_name'] = $name;
            else          $_SESSION['user_name']  = $name;
            $user['full_name'] = $name;
            $success['info'] = 'Name updated successfully.';
        }
    }

    // ── Email ──
    if ($section === 'email') {
        $newEmail  = trim($_POST['email'] ?? '');
        $password  = $_POST['password_email'] ?? '';
        if (!$newEmail || !filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Please enter a valid email.';
        } elseif (!password_verify($password, $user['password'])) {
            $errors['email'] = 'Current password is incorrect.';
        } else {
            $check = $pdo->prepare("SELECT id FROM users WHERE email = :e AND id != :id");
            $check->execute([':e' => $newEmail, ':id' => $userId]);
            if ($check->fetch()) {
                $errors['email'] = 'That email is already in use.';
            } else {
                $pdo->prepare("UPDATE users SET email = :e WHERE id = :id")
                    ->execute([':e' => $newEmail, ':id' => $userId]);
                $user['email'] = $newEmail;
                $success['email'] = 'Email updated successfully.';
            }
        }
    }

    // ── Password ──
    if ($section === 'password') {
        $current  = $_POST['current_password'] ?? '';
        $new      = $_POST['new_password'] ?? '';
        $confirm  = $_POST['confirm_password'] ?? '';
        if (!$current || !$new || !$confirm) {
            $errors['password'] = 'Please fill in all password fields.';
        } elseif (!password_verify($current, $user['password'])) {
            $errors['password'] = 'Current password is incorrect.';
        } elseif (strlen($new) < 6) {
            $errors['password'] = 'New password must be at least 6 characters.';
        } elseif ($new !== $confirm) {
            $errors['password'] = 'New passwords do not match.';
        } else {
            $hash = password_hash($new, PASSWORD_DEFAULT);
            $pdo->prepare("UPDATE users SET password = :p WHERE id = :id")
                ->execute([':p' => $hash, ':id' => $userId]);
            $user['password'] = $hash;
            $success['password'] = 'Password changed successfully.';
        }
    }
}

$initials = mb_strtoupper(mb_substr($user['full_name'], 0, 1));
$memberSince = date('F Y', strtotime($user['created_at']));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile — Blogi</title>
    <link rel="stylesheet" href="assets/style.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@700;900&family=Source+Serif+4:ital,wght@0,300;0,400;1,300&display=swap" rel="stylesheet">
    <style>
        /* ── Profile page layout ── */
        .profile-wrap {
            max-width: 1100px;
            margin: 0 auto;
            padding: 3rem 1.5rem 5rem;
            display: grid;
            grid-template-columns: 300px 1fr;
            gap: 2.5rem;
            align-items: start;
        }

        /* ── Left sidebar card ── */
        .profile-card {
            background: var(--ink);
            border-radius: 16px;
            padding: 2.5rem 2rem;
            color: #fff;
            position: sticky;
            top: 84px;
            overflow: hidden;
        }
        .profile-card::before {
            content: '';
            position: absolute;
            inset: 0;
            background:
                radial-gradient(400px 300px at 110% 110%, rgba(200,75,30,.45), transparent 65%),
                radial-gradient(300px 250px at -20% -10%, rgba(255,255,255,.06), transparent 65%);
            pointer-events: none;
        }
        .profile-avatar {
            width: 88px; height: 88px;
            border-radius: 50%;
            background: var(--accent);
            display: flex; align-items: center; justify-content: center;
            font-family: var(--f-display);
            font-size: 2.2rem;
            font-weight: 900;
            color: #fff;
            margin: 0 auto 1.5rem;
            border: 3px solid rgba(255,255,255,.15);
            position: relative;
            z-index: 1;
        }
        .profile-name {
            font-family: var(--f-display);
            font-size: 1.4rem;
            text-align: center;
            line-height: 1.2;
            position: relative; z-index: 1;
        }
        .profile-role {
            text-align: center;
            font-size: .78rem;
            letter-spacing: .1em;
            text-transform: uppercase;
            color: var(--accent);
            margin-top: .35rem;
            position: relative; z-index: 1;
        }
        .profile-since {
            text-align: center;
            font-size: .8rem;
            color: rgba(255,255,255,.45);
            margin-top: .3rem;
            position: relative; z-index: 1;
        }
        .profile-stats {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1px;
            margin-top: 2rem;
            background: rgba(255,255,255,.1);
            border-radius: 10px;
            overflow: hidden;
            position: relative; z-index: 1;
        }
        .pstat {
            background: rgba(255,255,255,.05);
            padding: 1rem .75rem;
            text-align: center;
        }
        .pstat:nth-child(3) { grid-column: 1 / -1; }
        .pstat-num {
            font-family: var(--f-display);
            font-size: 1.6rem;
            font-weight: 900;
            display: block;
            line-height: 1;
        }
        .pstat-label {
            font-size: .72rem;
            letter-spacing: .06em;
            text-transform: uppercase;
            color: rgba(255,255,255,.45);
            margin-top: .3rem;
            display: block;
        }
        .profile-nav {
            margin-top: 2rem;
            display: flex;
            flex-direction: column;
            gap: .25rem;
            position: relative; z-index: 1;
        }
        .profile-nav a {
            display: flex;
            align-items: center;
            gap: .75rem;
            padding: .65rem .75rem;
            border-radius: 8px;
            color: rgba(255,255,255,.6);
            font-size: .85rem;
            text-decoration: none;
            transition: all .18s;
            border: 1px solid transparent;
        }
        .profile-nav a:hover {
            background: rgba(255,255,255,.07);
            color: #fff;
            text-decoration: none;
        }
        .profile-nav a.danger:hover {
            background: rgba(200,75,30,.2);
            color: #ff9980;
            border-color: rgba(200,75,30,.3);
        }
        .pnav-icon { font-size: 1rem; width: 20px; text-align: center; }

        /* ── Right: settings panels ── */
        .profile-right { display: flex; flex-direction: column; gap: 1.75rem; }

        .settings-panel {
            background: #fff;
            border: 1px solid var(--border);
            border-radius: 14px;
            overflow: hidden;
            box-shadow: var(--shadow-sm);
        }
        .settings-panel-head {
            padding: 1.4rem 1.75rem;
            border-bottom: 1px solid var(--border);
            display: flex;
            align-items: center;
            gap: .85rem;
            background: var(--paper);
        }
        .settings-panel-head h2 {
            font-family: var(--f-display);
            font-size: 1.1rem;
            font-weight: 700;
        }
        .settings-panel-head .panel-icon {
            width: 36px; height: 36px;
            border-radius: 9px;
            background: var(--ink);
            color: #fff;
            display: flex; align-items: center; justify-content: center;
            font-size: 1rem;
            flex-shrink: 0;
        }
        .settings-panel-body { padding: 1.75rem; }

        /* Form controls */
        .profile-form .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1rem;
        }
        .profile-form .form-group {
            display: flex;
            flex-direction: column;
            gap: .4rem;
        }
        .profile-form label {
            font-size: .78rem;
            letter-spacing: .06em;
            text-transform: uppercase;
            font-weight: 700;
            color: var(--mid);
        }
        .profile-form input {
            width: 100%;
            padding: .7rem .95rem;
            border: 1.5px solid var(--border);
            border-radius: 8px;
            font-family: var(--f-body);
            font-size: .95rem;
            color: var(--ink);
            background: var(--paper);
            transition: border .18s, box-shadow .18s;
            outline: none;
        }
        .profile-form input:focus {
            border-color: var(--ink);
            box-shadow: 0 0 0 3px rgba(14,14,14,.07);
            background: #fff;
        }
        .profile-form input[readonly] {
            background: #f5f3ef;
            color: var(--mid);
            cursor: not-allowed;
        }
        .profile-form .form-hint {
            font-size: .78rem;
            color: var(--mid);
            margin-top: .2rem;
        }
        .profile-form .form-footer {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-top: 1.4rem;
            padding-top: 1.2rem;
            border-top: 1px solid var(--border);
            gap: 1rem;
        }
        .profile-form .form-footer .alert {
            margin: 0;
            padding: .55rem .9rem;
            font-size: .85rem;
            flex: 1;
        }

        /* Password strength indicator */
        .pw-strength-bar {
            height: 3px;
            border-radius: 2px;
            background: var(--border);
            margin-top: .5rem;
            overflow: hidden;
        }
        .pw-strength-fill {
            height: 100%;
            border-radius: 2px;
            width: 0%;
            transition: width .3s, background .3s;
        }

        /* Recent posts in card */
        .recent-posts-list { display: flex; flex-direction: column; gap: .75rem; }
        .rpost-item {
            display: flex;
            align-items: center;
            gap: 1rem;
            padding: .75rem;
            border-radius: 8px;
            background: var(--paper);
            border: 1px solid var(--border);
            transition: border-color .18s;
        }
        .rpost-item:hover { border-color: var(--ink); }
        .rpost-title {
            flex: 1;
            font-size: .9rem;
            font-weight: 500;
            color: var(--ink);
            text-decoration: none;
            line-height: 1.3;
        }
        .rpost-title:hover { color: var(--accent); text-decoration: none; }
        .rpost-meta {
            display: flex;
            flex-direction: column;
            align-items: flex-end;
            gap: .2rem;
            flex-shrink: 0;
        }
        .rpost-views { font-size: .75rem; color: var(--mid); }
        .rpost-date  { font-size: .72rem; color: var(--mid); }

        /* alert overrides */
        .alert { border-radius: 7px; padding: .65rem 1rem; font-size: .88rem; }
        .alert-success { background: #f0fdf4; color: var(--success); border: 1px solid #bbf7d0; }
        .alert-error   { background: #fef2f2; color: var(--error); border: 1px solid #fecaca; }

        /* btn overrides */
        .btn { display: inline-flex; align-items: center; gap: .4rem; padding: .6rem 1.25rem; border-radius: 7px; cursor: pointer; font-family: var(--f-body); font-size: .88rem; font-weight: 600; border: none; transition: all .18s; white-space: nowrap; }
        .btn-primary { background: var(--ink); color: #fff; }
        .btn-primary:hover { background: var(--accent); }
        .btn-ghost { background: transparent; color: var(--mid); border: 1.5px solid var(--border); }
        .btn-ghost:hover { border-color: var(--ink); color: var(--ink); }

        @media (max-width: 768px) {
            .profile-wrap { grid-template-columns: 1fr; }
            .profile-card { position: static; }
            .profile-form .form-row { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>

<!-- ── Header ── -->
<header class="site-header">
    <div class="container header-inner">
        <a href="index.php" class="logo">Blog<span>i</span></a>
        <nav class="main-nav">
            <a href="index.php">← All Posts</a>
            <?php if ($isAdmin): ?>
            <a href="admin/index.php">Dashboard</a>
            <?php else: ?>
            <a href="admin/create.php">Write Post</a>
            <?php endif; ?>
        </nav>
        <div class="header-actions">
            <a href="logout.php" class="btn btn-sm btn-ghost">Logout</a>
        </div>
    </div>
</header>

<div class="profile-wrap">

    <!-- ── Left sidebar ── -->
    <aside class="profile-card">
        <div class="profile-avatar"><?= htmlspecialchars($initials) ?></div>
        <div class="profile-name"><?= htmlspecialchars($user['full_name']) ?></div>
        <div class="profile-role"><?= htmlspecialchars(ucfirst($user['role'])) ?></div>
        <div class="profile-since">Member since <?= $memberSince ?></div>

        <div class="profile-stats">
            <div class="pstat">
                <span class="pstat-num"><?= number_format($postCount) ?></span>
                <span class="pstat-label">Posts</span>
            </div>
            <div class="pstat">
                <span class="pstat-num"><?= number_format($favCount) ?></span>
                <span class="pstat-label">Favorites</span>
            </div>
            <div class="pstat">
                <span class="pstat-num"><?= number_format($totalViews) ?></span>
                <span class="pstat-label">Total Views</span>
            </div>
        </div>

        <nav class="profile-nav">
            <?php if ($isAdmin): ?>
            <a href="admin/index.php"><span class="pnav-icon">📊</span> Dashboard</a>
            <?php endif; ?>
            <a href="admin/create.php"><span class="pnav-icon">✏️</span> Write Post</a>
            <a href="index.php"><span class="pnav-icon">🌐</span> View Blog</a>
            <a href="logout.php" class="danger"><span class="pnav-icon">🚪</span> Logout</a>
        </nav>
    </aside>

    <!-- ── Right panels ── -->
    <div class="profile-right">

        <!-- ── Personal Info ── -->
        <div class="settings-panel">
            <div class="settings-panel-head">
                <div class="panel-icon">👤</div>
                <div>
                    <h2>Personal Information</h2>
                </div>
            </div>
            <div class="settings-panel-body">
                <form method="POST" class="profile-form">
                    <input type="hidden" name="section" value="info">
                    <div class="form-group">
                        <label>Display Name</label>
                        <input type="text" name="full_name" maxlength="100" required
                               value="<?= htmlspecialchars($user['full_name']) ?>"
                               placeholder="Your full name">
                    </div>
                    <div class="form-group" style="margin-top:1rem">
                        <label>Email address</label>
                        <input type="email" value="<?= htmlspecialchars($user['email']) ?>" readonly>
                        <span class="form-hint">Change your email in the Security section below.</span>
                    </div>
                    <div class="form-footer">
                        <?php if (isset($success['info'])): ?>
                        <div class="alert alert-success">✓ <?= htmlspecialchars($success['info']) ?></div>
                        <?php elseif (isset($errors['info'])): ?>
                        <div class="alert alert-error">⚠ <?= htmlspecialchars($errors['info']) ?></div>
                        <?php else: ?><span></span><?php endif; ?>
                        <button type="submit" class="btn btn-primary">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- ── Email ── -->
        <div class="settings-panel">
            <div class="settings-panel-head">
                <div class="panel-icon">✉️</div>
                <div>
                    <h2>Change Email</h2>
                </div>
            </div>
            <div class="settings-panel-body">
                <form method="POST" class="profile-form">
                    <input type="hidden" name="section" value="email">
                    <div class="form-row">
                        <div class="form-group">
                            <label>New Email Address</label>
                            <input type="email" name="email" required
                                   placeholder="new@email.com"
                                   value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
                        </div>
                        <div class="form-group">
                            <label>Confirm with Password</label>
                            <input type="password" name="password_email" required placeholder="Your current password">
                        </div>
                    </div>
                    <div class="form-footer">
                        <?php if (isset($success['email'])): ?>
                        <div class="alert alert-success">✓ <?= htmlspecialchars($success['email']) ?></div>
                        <?php elseif (isset($errors['email'])): ?>
                        <div class="alert alert-error">⚠ <?= htmlspecialchars($errors['email']) ?></div>
                        <?php else: ?><span></span><?php endif; ?>
                        <button type="submit" class="btn btn-primary">Update Email</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- ── Password ── -->
        <div class="settings-panel">
            <div class="settings-panel-head">
                <div class="panel-icon">🔒</div>
                <div>
                    <h2>Change Password</h2>
                </div>
            </div>
            <div class="settings-panel-body">
                <form method="POST" class="profile-form" id="pwForm">
                    <input type="hidden" name="section" value="password">
                    <div class="form-group">
                        <label>Current Password</label>
                        <input type="password" name="current_password" required placeholder="••••••••">
                    </div>
                    <div class="form-row" style="margin-top:1rem">
                        <div class="form-group">
                            <label>New Password</label>
                            <input type="password" name="new_password" id="newPw" required
                                   placeholder="Min. 6 characters" minlength="6">
                            <div class="pw-strength-bar"><div class="pw-strength-fill" id="pwStrength"></div></div>
                            <span class="form-hint" id="pwHint"></span>
                        </div>
                        <div class="form-group">
                            <label>Confirm New Password</label>
                            <input type="password" name="confirm_password" id="confirmPw" required placeholder="Repeat new password">
                            <span class="form-hint" id="matchHint"></span>
                        </div>
                    </div>
                    <div class="form-footer">
                        <?php if (isset($success['password'])): ?>
                        <div class="alert alert-success">✓ <?= htmlspecialchars($success['password']) ?></div>
                        <?php elseif (isset($errors['password'])): ?>
                        <div class="alert alert-error">⚠ <?= htmlspecialchars($errors['password']) ?></div>
                        <?php else: ?><span></span><?php endif; ?>
                        <button type="submit" class="btn btn-primary">Change Password</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- ── Recent Posts ── -->
        <?php if (!empty($recentPosts)): ?>
        <div class="settings-panel">
            <div class="settings-panel-head">
                <div class="panel-icon">📝</div>
                <div>
                    <h2>Your Recent Posts</h2>
                </div>
            </div>
            <div class="settings-panel-body">
                <div class="recent-posts-list">
                    <?php foreach ($recentPosts as $rp): ?>
                    <div class="rpost-item">
                        <a href="post.php?slug=<?= urlencode($rp['slug']) ?>" class="rpost-title"><?= htmlspecialchars($rp['title']) ?></a>
                        <div class="rpost-meta">
                            <span class="rpost-views">👁 <?= number_format($rp['views']) ?></span>
                            <span class="rpost-date"><?= date('M j, Y', strtotime($rp['created_at'])) ?></span>
                        </div>
                        <a href="admin/edit.php?id=<?= $rp['id'] ?>" class="btn btn-ghost" style="padding:.4rem .75rem;font-size:.78rem;">Edit</a>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <?php endif; ?>

    </div><!-- /.profile-right -->
</div><!-- /.profile-wrap -->

<footer class="site-footer">
    <div class="container footer-inner">
        <span class="logo">Blog<span>i</span></span>
        <p>© <?= date('Y') ?> Blogi. Built with PHP, CSS &amp; JS.</p>
    </div>
</footer>

<script>
/* ── Password strength indicator ── */
const newPw     = document.getElementById('newPw');
const confirmPw = document.getElementById('confirmPw');
const fill      = document.getElementById('pwStrength');
const pwHint    = document.getElementById('pwHint');
const matchHint = document.getElementById('matchHint');

const levels = [
    { max: 5,  color: '#ef4444', label: 'Too short' },
    { max: 7,  color: '#f97316', label: 'Weak' },
    { max: 10, color: '#eab308', label: 'Fair' },
    { max: 14, color: '#22c55e', label: 'Strong' },
    { max: Infinity, color: '#15803d', label: 'Very strong' },
];

function measureStrength(pw) {
    let score = pw.length;
    if (/[A-Z]/.test(pw)) score += 2;
    if (/[0-9]/.test(pw)) score += 2;
    if (/[^A-Za-z0-9]/.test(pw)) score += 3;
    return score;
}

newPw?.addEventListener('input', () => {
    const pw  = newPw.value;
    const s   = measureStrength(pw);
    const lvl = levels.find(l => s <= l.max) || levels[levels.length - 1];
    const pct = Math.min(100, (s / 18) * 100);
    fill.style.width      = pw.length ? pct + '%' : '0%';
    fill.style.background = lvl.color;
    pwHint.textContent    = pw.length ? lvl.label : '';
    pwHint.style.color    = lvl.color;
    checkMatch();
});

confirmPw?.addEventListener('input', checkMatch);

function checkMatch() {
    if (!confirmPw.value) { matchHint.textContent = ''; return; }
    if (newPw.value === confirmPw.value) {
        matchHint.textContent = '✓ Passwords match';
        matchHint.style.color = '#22c55e';
    } else {
        matchHint.textContent = '✗ Passwords do not match';
        matchHint.style.color = '#ef4444';
    }
}
</script>
</body>
</html>