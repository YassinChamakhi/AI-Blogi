<?php
session_start();
require_once 'db.php';

if (!isLoggedIn()) {
    header('Location: login.php');
    exit;
}

$userId  = currentUserId();
$isAdmin = isAdmin();

$user = $pdo->prepare("SELECT * FROM users WHERE id = :id");
$user->execute([':id' => $userId]);
$user = $user->fetch();

if (!$user) { header('Location: logout.php'); exit; }

$stmtPosts = $pdo->prepare("SELECT COUNT(*) FROM posts WHERE author_id = :id");
$stmtPosts->execute([':id' => $userId]);
$postCount = (int)$stmtPosts->fetchColumn();

$stmtFavs = $pdo->prepare("SELECT COUNT(*) FROM favorites WHERE user_id = :id");
$stmtFavs->execute([':id' => $userId]);
$favCount = (int)$stmtFavs->fetchColumn();

$stmtViews = $pdo->prepare("SELECT COALESCE(SUM(views),0) FROM posts WHERE author_id = :id");
$stmtViews->execute([':id' => $userId]);
$totalViews = (int)$stmtViews->fetchColumn();

$recentPosts = $pdo->prepare("SELECT id, title, slug, views, created_at FROM posts WHERE author_id = :id ORDER BY created_at DESC LIMIT 5");
$recentPosts->execute([':id' => $userId]);
$recentPosts = $recentPosts->fetchAll();

$errors  = [];
$success = [];
$section = $_POST['section'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if ($section === 'avatar') {
        $deleteAvatar = isset($_POST['delete_avatar']);
        $avatarPath = $user['avatar'] ?? '';
        if ($deleteAvatar) {
            if ($avatarPath && !preg_match('~^https?://~i', $avatarPath)) {
                $fullPath = __DIR__ . '/' . ltrim($avatarPath, '/');
                if (is_file($fullPath)) unlink($fullPath);
            }
            $pdo->prepare("UPDATE users SET avatar = NULL WHERE id = :id")->execute([':id' => $userId]);
            $user['avatar'] = null;
            $success['avatar'] = 'Photo removed.';
        } elseif (!empty($_FILES['avatar_file']['name'])) {
            if (($_FILES['avatar_file']['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
                $errors['avatar'] = 'Upload failed.';
            } elseif ($_FILES['avatar_file']['size'] > 10* 1024 * 1024) {
                $errors['avatar'] = 'Max 10MB.';
            } else {
                $allowed = ['image/jpeg'=>'jpg','image/png'=>'png','image/gif'=>'gif','image/webp'=>'webp'];
                $finfo   = finfo_open(FILEINFO_MIME_TYPE);
                $mime    = $finfo ? finfo_file($finfo, $_FILES['avatar_file']['tmp_name']) : '';
                if ($finfo) finfo_close($finfo);
                if (!isset($allowed[$mime])) {
                    $errors['avatar'] = 'Invalid type. Use JPG, PNG, GIF, or WEBP.';
                } else {
                    $dir  = __DIR__ . '/uploads/avatars';
                    if (!is_dir($dir)) mkdir($dir, 0755, true);
                    $name = 'av_' . bin2hex(random_bytes(12)) . '.' . $allowed[$mime];
                    if (!move_uploaded_file($_FILES['avatar_file']['tmp_name'], "$dir/$name")) {
                        $errors['avatar'] = 'Could not save photo.';
                    } else {
                        if ($avatarPath && !preg_match('~^https?://~i', $avatarPath)) {
                            $old = __DIR__ . '/' . ltrim($avatarPath, '/');
                            if (is_file($old)) unlink($old);
                        }
                        $avatarPath = 'uploads/avatars/' . $name;
                        $pdo->prepare("UPDATE users SET avatar = :a WHERE id = :id")->execute([':a' => $avatarPath, ':id' => $userId]);
                        $user['avatar'] = $avatarPath;
                        $success['avatar'] = 'Photo updated.';
                    }
                }
            }
        } else {
            $errors['avatar'] = 'Choose an image.';
        }
    }

    if ($section === 'info') {
    $name  = trim($_POST['full_name'] ?? '');
    $about = trim($_POST['about'] ?? '');
    if (!$name) $errors['info'] = 'Name cannot be empty.';
    elseif (strlen($name) > 100) $errors['info'] = 'Max 100 characters.';
    else {
        $pdo->prepare("UPDATE users SET full_name = :n, about = :ab WHERE id = :id")
            ->execute([':n' => $name, ':ab' => $about, ':id' => $userId]);
        if ($isAdmin) $_SESSION['admin_name'] = $name;
        else          $_SESSION['user_name']  = $name;
        $user['full_name'] = $name;
        $user['about']     = $about;
        $success['info'] = 'Profile updated.';
    }
}

    if ($section === 'email') {
        $newEmail = trim($_POST['email'] ?? '');
        $password = $_POST['password_email'] ?? '';
        if (!$newEmail || !filter_var($newEmail, FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Enter a valid email.';
        elseif (!password_verify($password, $user['password'])) $errors['email'] = 'Wrong current password.';
        else {
            $check = $pdo->prepare("SELECT id FROM users WHERE email = :e AND id != :id");
            $check->execute([':e' => $newEmail, ':id' => $userId]);
            if ($check->fetch()) $errors['email'] = 'Email already in use.';
            else {
                $pdo->prepare("UPDATE users SET email = :e WHERE id = :id")->execute([':e' => $newEmail, ':id' => $userId]);
                $user['email'] = $newEmail;
                $success['email'] = 'Email updated.';
            }
        }
    }

    if ($section === 'password') {
        $current = $_POST['current_password'] ?? '';
        $new     = $_POST['new_password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';
        if (!$current || !$new || !$confirm) $errors['password'] = 'Fill in all fields.';
        elseif (!password_verify($current, $user['password'])) $errors['password'] = 'Wrong current password.';
        elseif (strlen($new) < 6) $errors['password'] = 'Min. 6 characters.';
        elseif ($new !== $confirm) $errors['password'] = 'Passwords do not match.';
        else {
            $hash = password_hash($new, PASSWORD_DEFAULT);
            $pdo->prepare("UPDATE users SET password = :p WHERE id = :id")->execute([':p' => $hash, ':id' => $userId]);
            $user['password'] = $hash;
            $success['password'] = 'Password changed.';
        }
    }
}

$initials    = mb_strtoupper(mb_substr($user['full_name'], 0, 1));
$avatarUrl   = imageUrl($user['avatar'] ?? '');
$hasAvatar   = $avatarUrl !== '';
$memberSince = date('M Y', strtotime($user['created_at']));

/* Which tab to show after POST */
$activeTab = 'info';
if (!empty($errors['password']) || !empty($success['password'])) $activeTab = 'security';
if (!empty($errors['email'])    || !empty($success['email']))    $activeTab = 'security';
if (!empty($recentPosts) && $section === 'posts') $activeTab = 'posts';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>My Profile — Blogi</title>
<link rel="stylesheet" href="assets/style.css">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,700;0,900;1,700&family=DM+Sans:wght@300;400;500&display=swap" rel="stylesheet">
<style>
:root {
    --profile-accent: var(--accent);
    --profile-ink:    var(--ink);
    --profile-white:  #ffffff;
    --profile-paper:  #faf8f4;
    --profile-border: rgba(14,14,14,.09);
    --profile-mid:    rgba(14,14,14,.45);
}

/* ── page shell ── */
.profile-page {
    min-height: 100vh;
    background: var(--profile-paper);
}

/* ── HERO BAND ── */
.profile-hero {
    background: var(--profile-ink);
    position: relative;
    overflow: hidden;
    padding: 3.5rem 0 0;
}
.profile-hero::before {
    content: '';
    position: absolute;
    inset: 0;
    background:
        radial-gradient(ellipse 55% 80% at 95% 100%, rgba(200,75,30,.35) 0%, transparent 65%),
        radial-gradient(ellipse 40% 60% at 5%  10%,  rgba(255,255,255,.04) 0%, transparent 60%);
    pointer-events: none;
}

.hero-inner {
    max-width: 900px;
    margin: 0 auto;
    padding: 0 2rem;
    display: flex;
    align-items: flex-end;
    gap: 2rem;
    position: relative;
    z-index: 1;
}

/* avatar */
.hero-avatar-wrap { position: relative; flex-shrink: 0; }
.hero-avatar {
    width: 96px; height: 96px;
    border-radius: 50%;
    border: 3px solid rgba(255,255,255,.15);
    overflow: hidden;
    background: var(--accent);
    display: flex; align-items: center; justify-content: center;
    font-family: 'Playfair Display', Georgia, serif;
    font-size: 2.4rem;
    font-weight: 900;
    color: #fff;
    cursor: pointer;
    position: relative;
}
.hero-avatar img { width: 100%; height: 100%; object-fit: cover; }
.avatar-overlay {
    position: absolute; inset: 0;
    background: rgba(0,0,0,.55);
    display: flex; align-items: center; justify-content: center;
    opacity: 0;
    transition: opacity .2s;
    border-radius: 50%;
    color: #fff;
    font-size: .7rem;
    letter-spacing: .06em;
    text-transform: uppercase;
    font-family: 'DM Sans', sans-serif;
    font-weight: 500;
    flex-direction: column;
    gap: 3px;
}
.hero-avatar:hover .avatar-overlay { opacity: 1; }
.avatar-overlay svg { width: 18px; height: 18px; }

/* identity */
.hero-identity { flex: 1; padding-bottom: 1.25rem; }
.hero-name {
    font-family: 'Playfair Display', Georgia, serif;
    font-size: 1.9rem;
    font-weight: 900;
    color: #fff;
    line-height: 1.1;
}
.hero-meta {
    display: flex;
    align-items: center;
    gap: 1rem;
    margin-top: .5rem;
}
.hero-role {
    font-family: 'DM Sans', sans-serif;
    font-size: .72rem;
    letter-spacing: .12em;
    text-transform: uppercase;
    background: var(--accent);
    color: #fff;
    padding: .2rem .65rem;
    border-radius: 20px;
    font-weight: 500;
}
.hero-since {
    font-family: 'DM Sans', sans-serif;
    font-size: .8rem;
    color: rgba(255,255,255,.38);
}


/* stats row */
.hero-stats {
    display: flex;
    gap: 0;
    border-top: 1px solid rgba(255,255,255,.08);
    margin-top: 1.75rem;
}
.hstat {
    flex: 1;
    padding: 1rem 1.5rem;
    border-right: 1px solid rgba(255,255,255,.08);
    text-align: center;
}
.hstat:last-child { border-right: none; }
.hstat-num {
    font-family: 'Playfair Display', Georgia, serif;
    font-size: 1.6rem;
    font-weight: 900;
    color: #fff;
    line-height: 1;
    display: block;
}
.hstat-label {
    font-family: 'DM Sans', sans-serif;
    font-size: .65rem;
    letter-spacing: .1em;
    text-transform: uppercase;
    color: rgba(255,255,255,.32);
    margin-top: .3rem;
    display: block;
}

/* ── TAB BAR ── */
.profile-tabs {
    background: var(--profile-ink);
    border-bottom: 1px solid rgba(255,255,255,.08);
    position: sticky;
    top: 0;
    z-index: 30;
}
.tabs-inner {
    max-width: 900px;
    margin: 0 auto;
    padding: 0 2rem;
    display: flex;
    gap: 0;
}
.tab-btn {
    font-family: 'DM Sans', sans-serif;
    font-size: .82rem;
    font-weight: 500;
    color: rgba(255,255,255,.38);
    padding: .9rem 1.25rem;
    border: none;
    background: transparent;
    cursor: pointer;
    position: relative;
    transition: color .18s;
    letter-spacing: .02em;
    white-space: nowrap;
}
.tab-btn::after {
    content: '';
    position: absolute;
    bottom: 0; left: 0; right: 0;
    height: 2px;
    background: var(--accent);
    transform: scaleX(0);
    transition: transform .2s;
}
.tab-btn:hover { color: rgba(255,255,255,.7); }
.tab-btn.active { color: #fff; }
.tab-btn.active::after { transform: scaleX(1); }

/* ── CONTENT AREA ── */
.profile-body {
    max-width: 900px;
    margin: 0 auto;
    padding: 2.5rem 2rem 5rem;
}
.tab-panel { display: none; }
.tab-panel.active { display: block; }

/* ── SECTION CARDS ── */
.pcard {
    background: var(--profile-white);
    border: 1px solid var(--profile-border);
    border-radius: 14px;
    overflow: hidden;
    margin-bottom: 1.25rem;
}
.pcard-head {
    padding: 1.2rem 1.75rem;
    border-bottom: 1px solid var(--profile-border);
    display: flex;
    align-items: center;
    gap: .85rem;
}
.pcard-icon {
    width: 34px; height: 34px;
    border-radius: 8px;
    background: var(--profile-ink);
    color: #fff;
    display: flex; align-items: center; justify-content: center;
    flex-shrink: 0;
}
.pcard-icon svg { width: 16px; height: 16px; }
.pcard-title {
    font-family: 'Playfair Display', Georgia, serif;
    font-size: 1rem;
    font-weight: 700;
    color: var(--profile-ink);
}
.pcard-body { padding: 1.75rem; }

/* ── FORM ── */
.pform { display: flex; flex-direction: column; gap: 1rem; }
.pform-row { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; }
.pform-group { display: flex; flex-direction: column; gap: .35rem; }
.pform-group label {
    font-family: 'DM Sans', sans-serif;
    font-size: .7rem;
    letter-spacing: .09em;
    text-transform: uppercase;
    font-weight: 500;
    color: var(--profile-mid);
}
.pform-group input {
    width: 100%;
    padding: .7rem 1rem;
    border: 1.5px solid var(--profile-border);
    border-radius: 9px;
    font-family: 'DM Sans', sans-serif;
    font-size: .92rem;
    color: var(--profile-ink);
    background: var(--profile-paper);
    transition: border .18s, box-shadow .18s;
    outline: none;
    -webkit-appearance: none;
}
.pform-group input:focus {
    border-color: var(--accent);
    box-shadow: 0 0 0 3px rgba(200,75,30,.1);
    background: #fff;
}
.pform-group input[readonly] {
    background: #f0ede8;
    color: var(--profile-mid);
    cursor: not-allowed;
    border-style: dashed;
}
.pform-hint {
    font-family: 'DM Sans', sans-serif;
    font-size: .75rem;
    color: var(--profile-mid);
}

.pform-footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    padding-top: 1.25rem;
    border-top: 1px solid var(--profile-border);
}

/* ── ALERT INLINE ── */
.palert {
    flex: 1;
    padding: .55rem .9rem;
    border-radius: 8px;
    font-family: 'DM Sans', sans-serif;
    font-size: .82rem;
    display: flex;
    align-items: center;
    gap: .5rem;
}
.palert-success { background: #f0fdf4; color: #15803d; border: 1px solid #bbf7d0; }
.palert-error   { background: #fff5f5; color: #c0392b; border: 1px solid #fecaca; }

/* ── PRIMARY BUTTON ── */
.pbtn {
    font-family: 'DM Sans', sans-serif;
    font-size: .85rem;
    font-weight: 500;
    padding: .65rem 1.5rem;
    border-radius: 9px;
    border: none;
    cursor: pointer;
    transition: all .18s;
    white-space: nowrap;
    letter-spacing: .01em;
}
.pbtn-primary { background: var(--accent); color: #fff; }
.pbtn-primary:hover { background: var(--ink); }
.pbtn-ghost {
    background: transparent;
    color: var(--profile-mid);
    border: 1.5px solid var(--profile-border);
}
.pbtn-ghost:hover { border-color: var(--ink); color: var(--ink); }

/* ── PASSWORD STRENGTH ── */
.pw-bar {
    height: 3px;
    border-radius: 2px;
    background: var(--profile-border);
    margin-top: .5rem;
    overflow: hidden;
}
.pw-fill {
    height: 100%;
    border-radius: 2px;
    width: 0%;
    transition: width .3s, background .3s;
}
.pw-hint {
    font-family: 'DM Sans', sans-serif;
    font-size: .73rem;
    margin-top: .25rem;
    display: block;
    min-height: 1rem;
}

/* ── AVATAR UPLOAD in panel ── */
.avatar-upload-area {
    display: flex;
    align-items: center;
    gap: 1.5rem;
}
.avatar-upload-preview {
    width: 72px; height: 72px;
    border-radius: 50%;
    background: var(--accent);
    display: flex; align-items: center; justify-content: center;
    font-family: 'Playfair Display', Georgia, serif;
    font-size: 1.6rem; font-weight: 900; color: #fff;
    overflow: hidden; flex-shrink: 0;
    border: 2px solid var(--profile-border);
}
.avatar-upload-preview img { width: 100%; height: 100%; object-fit: cover; }
.avatar-upload-actions { flex: 1; display: flex; flex-direction: column; gap: .6rem; }
.avatar-file-label {
    display: inline-flex;
    align-items: center;
    gap: .5rem;
    padding: .6rem 1.1rem;
    background: var(--profile-ink);
    color: #fff;
    border-radius: 9px;
    cursor: pointer;
    font-family: 'DM Sans', sans-serif;
    font-size: .83rem;
    font-weight: 500;
    width: fit-content;
    transition: background .18s;
}
.avatar-file-label:hover { background: var(--accent); }
.avatar-file-label input { display: none; }
.avatar-file-label svg { width: 15px; height: 15px; }

/* ── RECENT POSTS LIST ── */
.rposts { display: flex; flex-direction: column; gap: .65rem; }
.rpost {
    display: flex;
    align-items: center;
    gap: 1rem;
    padding: .9rem 1rem;
    border: 1px solid var(--profile-border);
    border-radius: 10px;
    background: var(--profile-paper);
    transition: border-color .18s, background .18s;
}
.rpost:hover { border-color: var(--accent); background: #fff; }
.rpost-num {
    font-family: 'Playfair Display', Georgia, serif;
    font-size: 1.2rem;
    font-weight: 900;
    color: var(--profile-border);
    width: 28px;
    text-align: right;
    flex-shrink: 0;
}
.rpost:hover .rpost-num { color: var(--accent); }
.rpost-info { flex: 1; min-width: 0; }
.rpost-title {
    font-family: 'DM Sans', sans-serif;
    font-size: .9rem;
    font-weight: 500;
    color: var(--profile-ink);
    text-decoration: none;
    display: block;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.rpost-title:hover { color: var(--accent); }
.rpost-date {
    font-family: 'DM Sans', sans-serif;
    font-size: .72rem;
    color: var(--profile-mid);
    margin-top: .18rem;
}
.rpost-views {
    font-family: 'DM Sans', sans-serif;
    font-size: .75rem;
    color: var(--profile-mid);
    flex-shrink: 0;
    display: flex;
    align-items: center;
    gap: .3rem;
}
.rpost-views svg { width: 13px; height: 13px; }

/* ── AVATAR UPLOAD modal-ish ── */
#avatarModal {
    display: none;
    position: fixed; inset: 0;
    background: rgba(14,14,14,.6);
    z-index: 999;
    align-items: center;
    justify-content: center;
}
#avatarModal.open { display: flex; }
.modal-card {
    background: #fff;
    border-radius: 16px;
    padding: 2rem;
    width: 100%;
    max-width: 400px;
    margin: 1rem;
}
.modal-title {
    font-family: 'Playfair Display', Georgia, serif;
    font-size: 1.2rem;
    font-weight: 700;
    color: var(--profile-ink);
    margin-bottom: 1.25rem;
}
.modal-close {
    float: right;
    background: none;
    border: none;
    cursor: pointer;
    color: var(--profile-mid);
    font-size: 1.2rem;
    line-height: 1;
    margin-top: -.2rem;
}

@media (max-width: 640px) {
    .pform-row { grid-template-columns: 1fr; }
    .hero-inner { flex-direction: column; align-items: flex-start; gap: 1rem; }
    .hstat { padding: .75rem .5rem; }
    .hstat-num { font-size: 1.2rem; }
}
/* ── About editor ── */
.about-toolbar {
    display: flex;
    align-items: center;
    gap: 2px;
    background: var(--profile-paper);
    border: 1.5px solid var(--profile-border);
    border-bottom: none;
    border-radius: 9px 9px 0 0;
    padding: 6px 8px;
}
.about-tool {
    background: none;
    border: none;
    width: 28px; height: 28px;
    border-radius: 6px;
    cursor: pointer;
    display: flex; align-items: center; justify-content: center;
    font-family: 'DM Sans', sans-serif;
    font-size: .85rem;
    color: var(--profile-mid);
    transition: all .15s;
}
.about-tool:hover { background: rgba(14,14,14,.07); color: var(--profile-ink); }
.about-tool-sep { width: 1px; height: 16px; background: var(--profile-border); margin: 0 4px; }
.about-editor {
    min-height: 160px;
    border: 1.5px solid var(--profile-border);
    border-radius: 0 0 9px 9px;
    padding: .85rem 1rem;
    font-family: 'DM Sans', sans-serif;
    font-size: .92rem;
    line-height: 1.7;
    color: var(--profile-ink);
    background: #fff;
    outline: none;
    transition: border .18s, box-shadow .18s;
}
.about-editor:focus {
    border-color: var(--accent);
    box-shadow: 0 0 0 3px rgba(200,75,30,.1);
}
.about-editor:empty::before {
    content: 'Write something about yourself…';
    color: #ccc;
    pointer-events: none;
}
</style>
</head>
<body class="profile-page">

<?php include 'includes/navbar.php'; ?>
<!-- ── HERO ── -->
<div class="profile-hero">
    <div class="hero-inner">
        <!-- Avatar (click to open upload modal) -->
        <div class="hero-avatar-wrap">
            <div class="hero-avatar" onclick="document.getElementById('avatarModal').classList.add('open')">
                <?php if ($hasAvatar): ?>
                <img src="<?= htmlspecialchars($avatarUrl) ?>" alt="<?= htmlspecialchars($user['full_name']) ?>">
                <?php else: ?>
                <?= htmlspecialchars($initials) ?>
                <?php endif; ?>
                <div class="avatar-overlay">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                    Change
                </div>
            </div>
        </div>

        <!-- Identity -->
        <div class="hero-identity">
            <div class="hero-name"><?= htmlspecialchars($user['full_name']) ?></div>
            <div class="hero-meta">
                <span class="hero-role"><?= htmlspecialchars(ucfirst($user['role'])) ?></span>
                <span class="hero-since">Since <?= $memberSince ?></span>
            </div>
        </div>
    </div>

    <!-- Stats -->
    <div class="hero-stats" style="max-width:900px;margin:1.75rem auto 0;padding:0 2rem;">
        <div class="hero-stats" style="margin:0;padding:0;border-top:1px solid rgba(255,255,255,.08);width:100%">
            <div class="hstat">
                <span class="hstat-num"><?= number_format($postCount) ?></span>
                <span class="hstat-label">Posts</span>
            </div>
            <div class="hstat">
                <span class="hstat-num"><?= number_format($totalViews) ?></span>
                <span class="hstat-label">Total Views</span>
            </div>
            <div class="hstat">
                <span class="hstat-num"><?= number_format($favCount) ?></span>
                <span class="hstat-label">Favorites</span>
            </div>
        </div>
    </div>
</div>

<!-- ── TAB BAR ── -->
<div class="profile-tabs">
    <div class="tabs-inner">
        <button class="tab-btn <?= $activeTab === 'info' ? 'active' : '' ?>" onclick="showTab('info')">Profile</button>
        <button class="tab-btn <?= $activeTab === 'security' ? 'active' : '' ?>" onclick="showTab('security')">Security</button>
        <button class="tab-btn <?= (!empty($recentPosts) && $activeTab === 'posts') ? 'active' : '' ?>" onclick="showTab('posts')">My Posts</button>
    </div>
</div>

<!-- ── BODY ── -->
<div class="profile-body">

    <!-- ── PROFILE TAB ── -->
    <div id="tab-info" class="tab-panel <?= $activeTab === 'info' ? 'active' : '' ?>">

        <!-- Name -->
        <div class="pcard">
            <div class="pcard-head">
                <div class="pcard-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                </div>
                <span class="pcard-title">Display Name</span>
            </div>
            <div class="pcard-body">
                <form method="POST" class="pform">
                    <input type="hidden" name="section" value="info">
                    <div class="pform-group">
                        <label>Full Name</label>
                        <input type="text" name="full_name" maxlength="100" required
                               value="<?= htmlspecialchars($user['full_name']) ?>"
                               placeholder="Your name">
                    </div>
                    <div class="pform-group">
                        <label>Email <span style="font-size:.65rem;text-transform:none;letter-spacing:0">(change in Security tab)</span></label>
                        <input type="email" value="<?= htmlspecialchars($user['email']) ?>" readonly>
                    </div>

                    <!-- About -->
                    <div class="pform-group">
                        <label>About</label>
                        <p style="font-family:'DM Sans',sans-serif;font-size:.8rem;color:var(--profile-mid);margin-bottom:.5rem;line-height:1.5">
                            Tell the world about yourself — your history, work experience, accomplishments, interests, and dreams.
                        </p>
                        <div class="about-toolbar">
                            <button type="button" class="about-tool" onclick="aboutFmt('bold')" title="Bold"><b>B</b></button>
                            <button type="button" class="about-tool" onclick="aboutFmt('italic')" title="Italic"><i>i</i></button>
                            <button type="button" class="about-tool" onclick="aboutFmt('underline')" title="Underline"><u>U</u></button>
                            <div class="about-tool-sep"></div>
                            <button type="button" class="about-tool" onclick="aboutLink()" title="Link">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M10 13a5 5 0 007.54.54l3-3a5 5 0 00-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 00-7.54-.54l-3 3a5 5 0 007.07 7.07l1.71-1.71"/></svg>
                            </button>
                            <button type="button" class="about-tool" onclick="aboutFmt('insertUnorderedList')" title="List">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/></svg>
                            </button>
                        </div>
                        <div id="aboutEditor"
                             contenteditable="true"
                             class="about-editor"><?= $user['about'] ?? '' ?></div>
                        <input type="hidden" name="about" id="aboutHidden">
                    </div>
                    <div class="pform-footer">
                        <?php if (isset($success['info'])): ?>
                        <div class="palert palert-success">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
                            <?= htmlspecialchars($success['info']) ?>
                        </div>
                        <?php elseif (isset($errors['info'])): ?>
                        <div class="palert palert-error"><?= htmlspecialchars($errors['info']) ?></div>
                        <?php else: ?><span></span><?php endif; ?>
                        <button type="submit" class="pbtn pbtn-primary">Save</button>
                    </div>
                </form>
            </div>
        </div>

    </div>

    <!-- ── SECURITY TAB ── -->
    <div id="tab-security" class="tab-panel <?= $activeTab === 'security' ? 'active' : '' ?>">

        <!-- Email -->
        <div class="pcard">
            <div class="pcard-head">
                <div class="pcard-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
                </div>
                <span class="pcard-title">Change Email</span>
            </div>
            <div class="pcard-body">
                <form method="POST" class="pform">
                    <input type="hidden" name="section" value="email">
                    <div class="pform-row">
                        <div class="pform-group">
                            <label>New Email</label>
                            <input type="email" name="email" required placeholder="new@email.com"
                                   value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
                        </div>
                        <div class="pform-group">
                            <label>Current Password</label>
                            <input type="password" name="password_email" required placeholder="••••••••">
                        </div>
                    </div>
                    <div class="pform-footer">
                        <?php if (isset($success['email'])): ?>
                        <div class="palert palert-success">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
                            <?= htmlspecialchars($success['email']) ?>
                        </div>
                        <?php elseif (isset($errors['email'])): ?>
                        <div class="palert palert-error"><?= htmlspecialchars($errors['email']) ?></div>
                        <?php else: ?><span></span><?php endif; ?>
                        <button type="submit" class="pbtn pbtn-primary">Update Email</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Password -->
        <div class="pcard">
            <div class="pcard-head">
                <div class="pcard-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0110 0v4"/></svg>
                </div>
                <span class="pcard-title">Change Password</span>
            </div>
            <div class="pcard-body">
                <form method="POST" class="pform">
                    <input type="hidden" name="section" value="password">
                    <div class="pform-group">
                        <label>Current Password</label>
                        <input type="password" name="current_password" required placeholder="••••••••">
                    </div>
                    <div class="pform-row">
                        <div class="pform-group">
                            <label>New Password</label>
                            <input type="password" name="new_password" id="newPw" required placeholder="Min. 6 chars" minlength="6">
                            <div class="pw-bar"><div class="pw-fill" id="pwFill"></div></div>
                            <span class="pw-hint" id="pwHint"></span>
                        </div>
                        <div class="pform-group">
                            <label>Confirm New Password</label>
                            <input type="password" name="confirm_password" id="confirmPw" required placeholder="Repeat">
                            <span class="pw-hint" id="matchHint"></span>
                        </div>
                    </div>
                    <div class="pform-footer">
                        <?php if (isset($success['password'])): ?>
                        <div class="palert palert-success">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
                            <?= htmlspecialchars($success['password']) ?>
                        </div>
                        <?php elseif (isset($errors['password'])): ?>
                        <div class="palert palert-error"><?= htmlspecialchars($errors['password']) ?></div>
                        <?php else: ?><span></span><?php endif; ?>
                        <button type="submit" class="pbtn pbtn-primary">Change Password</button>
                    </div>
                </form>
            </div>
        </div>

    </div>

    <!-- ── POSTS TAB ── -->
    <div id="tab-posts" class="tab-panel <?= $activeTab === 'posts' ? 'active' : '' ?>">
        <?php if (empty($recentPosts)): ?>
        <div class="pcard">
            <div class="pcard-body" style="text-align:center;padding:3rem;color:var(--profile-mid)">
                <div style="font-size:2rem;margin-bottom:.75rem">✍️</div>
                <div style="font-family:'DM Sans',sans-serif;font-size:.9rem">You haven't published any posts yet.</div>
                <a href="write.php" class="pbtn pbtn-primary" style="display:inline-block;margin-top:1.25rem;text-decoration:none">Write your first post</a>
            </div>
        </div>
        <?php else: ?>
        <div class="pcard">
            <div class="pcard-head">
                <div class="pcard-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 013 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>
                </div>
                <span class="pcard-title">Recent Posts</span>
                <a href="admin/index.php" class="pbtn pbtn-ghost" style="margin-left:auto;padding:.4rem .9rem;font-size:.75rem;text-decoration:none">All posts</a>
            </div>
            <div class="pcard-body">
                <div class="rposts">
                    <?php foreach ($recentPosts as $i => $rp): ?>
                    <div class="rpost">
                        <span class="rpost-num"><?= str_pad($i + 1, 2, '0', STR_PAD_LEFT) ?></span>
                        <div class="rpost-info">
                            <a href="post.php?slug=<?= urlencode($rp['slug']) ?>" class="rpost-title"><?= htmlspecialchars($rp['title']) ?></a>
                            <span class="rpost-date"><?= date('M j, Y', strtotime($rp['created_at'])) ?></span>
                        </div>
                        <span class="rpost-views">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                            <?= number_format($rp['views']) ?>
                        </span>
                        <a href="admin/edit.php?id=<?= $rp['id'] ?>" class="pbtn pbtn-ghost" style="padding:.4rem .85rem;font-size:.75rem;text-decoration:none">Edit</a>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>

</div><!-- /.profile-body -->

<!-- ── AVATAR MODAL ── -->
<div id="avatarModal">
    <div class="modal-card">
        <div class="modal-title">
            Profile Photo
            <button class="modal-close" onclick="document.getElementById('avatarModal').classList.remove('open')">✕</button>
        </div>

        <form method="POST" enctype="multipart/form-data" class="pform">
            <input type="hidden" name="section" value="avatar">
            <div class="avatar-upload-area">
                <div class="avatar-upload-preview" id="modalPreview">
                    <?php if ($hasAvatar): ?>
                    <img src="<?= htmlspecialchars($avatarUrl) ?>" id="modalImg" alt="">
                    <?php else: ?>
                    <span id="modalInitial"><?= htmlspecialchars($initials) ?></span>
                    <?php endif; ?>
                </div>
                <div class="avatar-upload-actions">
                    <label class="avatar-file-label">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                        Choose photo
                        <input type="file" name="avatar_file" id="avatarFileInput" accept="image/*">
                    </label>
                    <span class="pform-hint">JPG, PNG, WEBP — max 10MB</span>
                    <?php if ($hasAvatar): ?>
                    <button type="submit" name="delete_avatar" value="1" class="pbtn pbtn-ghost" style="font-size:.78rem;padding:.45rem .9rem;color:#c0392b;border-color:#fecaca">Remove photo</button>
                    <?php endif; ?>
                </div>
            </div>
            <?php if (isset($errors['avatar'])): ?>
            <div class="palert palert-error"><?= htmlspecialchars($errors['avatar']) ?></div>
            <?php elseif (isset($success['avatar'])): ?>
            <div class="palert palert-success"><?= htmlspecialchars($success['avatar']) ?></div>
            <?php endif; ?>
            <div class="pform-footer" style="padding-top:.85rem">
                <span></span>
                <button type="submit" class="pbtn pbtn-primary">Save Photo</button>
            </div>
        </form>
    </div>
</div>

<footer class="site-footer">
    <div class="container footer-inner">
        <span class="logo">Blog<span>i</span></span>
        <p>© <?= date('Y') ?> Blogi.</p>
    </div>
</footer>

<script>
function aboutFmt(cmd) {
    document.getElementById('aboutEditor').focus();
    document.execCommand(cmd, false, null);
}
function aboutLink() {
    const url = prompt('Enter URL:');
    if (url) { document.getElementById('aboutEditor').focus(); document.execCommand('createLink', false, url); }
}
// Sync editor to hidden input before form submit
document.querySelector('form input[name="full_name"]')
    ?.closest('form')
    ?.addEventListener('submit', () => {
        document.getElementById('aboutHidden').value =
            document.getElementById('aboutEditor').innerHTML;
    });
function showTab(name) {
    document.querySelectorAll('.tab-panel').forEach(p => p.classList.remove('active'));
    document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
    document.getElementById('tab-' + name).classList.add('active');
    event.currentTarget.classList.add('active');
}

/* close modal on backdrop click */
document.getElementById('avatarModal').addEventListener('click', function(e) {
    if (e.target === this) this.classList.remove('open');
});

/* avatar live preview */
document.getElementById('avatarFileInput')?.addEventListener('change', function() {
    const file = this.files[0]; if (!file) return;
    const reader = new FileReader();
    reader.onload = e => {
        const prev = document.getElementById('modalPreview');
        prev.innerHTML = '<img src="'+e.target.result+'" style="width:100%;height:100%;object-fit:cover">';
    };
    reader.readAsDataURL(file);
});

/* password strength */
const newPw     = document.getElementById('newPw');
const confirmPw = document.getElementById('confirmPw');
const fill      = document.getElementById('pwFill');
const pwHint    = document.getElementById('pwHint');
const matchHint = document.getElementById('matchHint');

const levels = [
    { max:5,  color:'#e24b4a', label:'Too short' },
    { max:7,  color:'#f97316', label:'Weak' },
    { max:10, color:'#eab308', label:'Fair' },
    { max:14, color:'#22c55e', label:'Strong' },
    { max:Infinity, color:'#15803d', label:'Very strong' },
];
function strength(pw) {
    let s = pw.length;
    if (/[A-Z]/.test(pw)) s+=2;
    if (/[0-9]/.test(pw)) s+=2;
    if (/[^A-Za-z0-9]/.test(pw)) s+=3;
    return s;
}
newPw?.addEventListener('input', () => {
    const pw  = newPw.value;
    const s   = strength(pw);
    const lvl = levels.find(l => s <= l.max);
    const pct = Math.min(100, (s/18)*100);
    if (fill) { fill.style.width = pw.length ? pct+'%' : '0%'; fill.style.background = lvl.color; }
    if (pwHint) { pwHint.textContent = pw.length ? lvl.label : ''; pwHint.style.color = lvl.color; }
    checkMatch();
});
confirmPw?.addEventListener('input', checkMatch);
function checkMatch() {
    if (!matchHint || !confirmPw.value) { if(matchHint) matchHint.textContent=''; return; }
    matchHint.textContent = newPw.value === confirmPw.value ? '✓ Passwords match' : '✗ Does not match';
    matchHint.style.color = newPw.value === confirmPw.value ? '#22c55e' : '#e24b4a';
}

/* open avatar modal if upload error */
<?php if (isset($errors['avatar']) || isset($success['avatar'])): ?>
document.getElementById('avatarModal').classList.add('open');
<?php endif; ?>
</script>
</body>
</html>