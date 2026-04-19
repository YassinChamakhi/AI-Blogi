<?php
session_start();
require_once '../db.php';
requireAdmin();

// Stats
$totalPosts    = $pdo->query("SELECT COUNT(*) FROM posts")->fetchColumn();
$totalComments = $pdo->query("SELECT COUNT(*) FROM comments")->fetchColumn();
$pendingComments = $pdo->query("SELECT COUNT(*) FROM comments WHERE approved = 0")->fetchColumn();
$totalViews    = $pdo->query("SELECT SUM(views) FROM posts")->fetchColumn() ?? 0;
$pendingUsers  = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'user' AND status = 'pending'")->fetchColumn();

// Recent posts
$posts = $pdo->query("
    SELECT p.*, u.full_name AS author,
           (SELECT COUNT(*) FROM comments c WHERE c.post_id = p.id) AS comment_count
    FROM posts p
    LEFT JOIN users u ON u.id = p.author_id
    ORDER BY p.created_at DESC
    LIMIT 20
")->fetchAll();

// Approve / delete comment actions
if (isset($_GET['approve_comment'])) {
    $pdo->prepare("UPDATE comments SET approved = 1 WHERE id = :id")->execute([':id' => (int)$_GET['approve_comment']]);
    header('Location: index.php'); exit;
}
if (isset($_GET['delete_comment'])) {
    $pdo->prepare("DELETE FROM comments WHERE id = :id")->execute([':id' => (int)$_GET['delete_comment']]);
    header('Location: index.php'); exit;
}
if (isset($_GET['delete_post'])) {
    $pdo->prepare("DELETE FROM posts WHERE id = :id")->execute([':id' => (int)$_GET['delete_post']]);
    header('Location: index.php?msg=deleted'); exit;
}
if (isset($_GET['approve_user'])) {
    $pdo->prepare("UPDATE users SET status = 'active' WHERE id = :id AND role = 'user'")
        ->execute([':id' => (int)$_GET['approve_user']]);
    header('Location: index.php#users'); exit;
}
if (isset($_GET['disable_user'])) {
    $pdo->prepare("UPDATE users SET status = 'disabled' WHERE id = :id AND role = 'user'")
        ->execute([':id' => (int)$_GET['disable_user']]);
    header('Location: index.php#users'); exit;
}
if (isset($_GET['enable_user'])) {
    $pdo->prepare("UPDATE users SET status = 'active' WHERE id = :id AND role = 'user'")
        ->execute([':id' => (int)$_GET['enable_user']]);
    header('Location: index.php#users'); exit;
}

$pendingList = $pdo->query("
    SELECT c.*, p.title AS post_title, p.slug FROM comments c
    JOIN posts p ON p.id = c.post_id
    WHERE c.approved = 0 ORDER BY c.created_at DESC
")->fetchAll();

$users = $pdo->query("
    SELECT u.*, (SELECT COUNT(*) FROM posts p WHERE p.author_id = u.id) AS post_count
    FROM users u
    WHERE u.role = 'user'
    ORDER BY u.created_at DESC
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard — Blogi Admin</title>
    <link rel="stylesheet" href="../assets/style.css">
    <link rel="stylesheet" href="../assets/admin.css">
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@700&family=Source+Serif+4:wght@300;400&display=swap" rel="stylesheet">
</head>
<body class="admin-body">

<aside class="admin-sidebar">
    <div class="sidebar-logo">Blog<span>i</span></div>
    <nav class="sidebar-nav">
        <a href="index.php" class="active">📊 Dashboard</a>
        <a href="create.php">✏️ New Post</a>
        <a href="../profile.php">👤 My Profile</a>
        <a href="../index.php" target="_blank">🌐 View Blog</a>
        <a href="../logout.php" class="logout-link">🚪 Logout</a>
    </nav>
    <div class="sidebar-user">
        <div class="user-avatar"><?= mb_strtoupper(mb_substr($_SESSION['admin_name'], 0, 1)) ?></div>
        <span><?= htmlspecialchars($_SESSION['admin_name']) ?></span>
    </div>
</aside>

<div class="admin-main">
    <div class="admin-topbar">
        <h1>Dashboard</h1>
        <a href="create.php" class="btn">+ New Post</a>
    </div>

    <?php if (isset($_GET['msg'])): ?>
    <div class="alert alert-<?= $_GET['msg'] === 'deleted' ? 'error' : 'success' ?>">
        <?= $_GET['msg'] === 'deleted' ? 'Post deleted.' : 'Post saved successfully!' ?>
    </div>
    <?php endif; ?>

    <!-- Stats -->
    <div class="stats-grid">
        <div class="stat-card">
            <span class="stat-icon">📝</span>
            <div class="stat-info">
                <span class="stat-num"><?= number_format($totalPosts) ?></span>
                <span class="stat-label">Total Posts</span>
            </div>
        </div>
        <div class="stat-card">
            <span class="stat-icon">👁</span>
            <div class="stat-info">
                <span class="stat-num"><?= number_format($totalViews) ?></span>
                <span class="stat-label">Total Views</span>
            </div>
        </div>
        <div class="stat-card">
            <span class="stat-icon">💬</span>
            <div class="stat-info">
                <span class="stat-num"><?= number_format($totalComments) ?></span>
                <span class="stat-label">Comments</span>
            </div>
        </div>
        <div class="stat-card <?= $pendingComments > 0 ? 'stat-alert' : '' ?>">
            <span class="stat-icon">⏳</span>
            <div class="stat-info">
                <span class="stat-num"><?= number_format($pendingComments) ?></span>
                <span class="stat-label">Pending</span>
            </div>
        </div>
        <div class="stat-card <?= $pendingUsers > 0 ? 'stat-alert' : '' ?>">
            <span class="stat-icon">👤</span>
            <div class="stat-info">
                <span class="stat-num"><?= number_format($pendingUsers) ?></span>
                <span class="stat-label">Pending Users</span>
            </div>
        </div>
    </div>

    <!-- Pending comments -->
    <?php if (!empty($pendingList)): ?>
    <section class="admin-section">
        <h2>Pending Comments (<?= count($pendingList) ?>)</h2>
        <div class="pending-list">
            <?php foreach ($pendingList as $c): ?>
            <div class="pending-item">
                <div class="pending-meta">
                    <strong><?= htmlspecialchars($c['name']) ?></strong>
                    <span><?= htmlspecialchars($c['email']) ?></span>
                    <span>on <a href="../post.php?slug=<?= urlencode($c['slug']) ?>" target="_blank"><?= htmlspecialchars($c['post_title']) ?></a></span>
                    <time><?= timeAgo($c['created_at']) ?></time>
                </div>
                <p><?= nl2br(htmlspecialchars(mb_substr($c['message'], 0, 200))) ?></p>
                <div class="pending-actions">
                    <a href="?approve_comment=<?= $c['id'] ?>" class="btn btn-sm btn-success">✓ Approve</a>
                    <a href="?delete_comment=<?= $c['id'] ?>" class="btn btn-sm btn-danger"
                       onclick="return confirm('Delete this comment?')">✕ Delete</a>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </section>
    <?php endif; ?>

    <!-- Users management -->
    <section class="admin-section" id="users">
        <h2>Users</h2>
        <?php if (empty($users)): ?>
        <p class="no-comments">No user accounts yet.</p>
        <?php else: ?>
        <div class="table-wrap">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Status</th>
                        <th>Posts</th>
                        <th>Joined</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $u): ?>
                    <tr>
                        <td><?= htmlspecialchars($u['full_name']) ?></td>
                        <td><?= htmlspecialchars($u['email']) ?></td>
                        <td><?= htmlspecialchars($u['status']) ?></td>
                        <td><?= number_format($u['post_count']) ?></td>
                        <td><?= date('M j, Y', strtotime($u['created_at'])) ?></td>
                        <td class="table-actions">
                            <?php if ($u['status'] === 'pending'): ?>
                            <a href="?approve_user=<?= $u['id'] ?>#users" class="btn btn-sm btn-success">Approve</a>
                            <?php endif; ?>
                            <?php if ($u['status'] === 'disabled'): ?>
                            <a href="?enable_user=<?= $u['id'] ?>#users" class="btn btn-sm">Enable</a>
                            <?php else: ?>
                            <a href="?disable_user=<?= $u['id'] ?>#users" class="btn btn-sm btn-danger"
                               onclick="return confirm('Disable this user?')">Disable</a>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </section>

    <!-- Posts table -->
    <section class="admin-section">
        <h2>All Posts</h2>
        <div class="table-wrap">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Title</th>
                        <th>Category</th>
                        <th>Author</th>
                        <th>Views</th>
                        <th>Comments</th>
                        <th>Date</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($posts as $p): ?>
                    <tr>
                        <td><a href="../post.php?slug=<?= urlencode($p['slug']) ?>" target="_blank"><?= htmlspecialchars(mb_substr($p['title'], 0, 50)) ?></a></td>
                        <td><span class="tag tag-sm"><?= htmlspecialchars($p['category'] ?? '—') ?></span></td>
                        <td><?= htmlspecialchars($p['author'] ?? 'Admin') ?></td>
                        <td><?= number_format($p['views']) ?></td>
                        <td><?= $p['comment_count'] ?></td>
                        <td><?= date('M j, Y', strtotime($p['created_at'])) ?></td>
                        <td class="table-actions">
                            <a href="edit.php?id=<?= $p['id'] ?>" class="btn btn-sm">Edit</a>
                            <a href="?delete_post=<?= $p['id'] ?>" class="btn btn-sm btn-danger"
                               onclick="return confirm('Delete this post permanently?')">Delete</a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>

<script src="../assets/script.js"></script>
</body>
</html>
