<?php
session_start();
require_once '../db.php';
requireAdmin();

// Stats
$totalPosts    = $pdo->query("SELECT COUNT(*) FROM posts")->fetchColumn();
$totalComments = $pdo->query("SELECT COUNT(*) FROM comments")->fetchColumn();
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
        <a href="index.php" class="active">
            <span class="nav-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M3 13h8V3H3z" />
                    <path d="M13 21h8v-8h-8z" />
                    <path d="M13 3h8v6h-8z" />
                    <path d="M3 21h8v-6H3z" />
                </svg>
            </span>
            Dashboard
        </a>
        <a href="create.php">
            <span class="nav-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M12 20h9" />
                    <path d="M16.5 3.5a2.1 2.1 0 013 3L7 19l-4 1 1-4 12.5-12.5z" />
                </svg>
            </span>
            New Post
        </a>
        <a href="../profile.php">
            <span class="nav-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="12" cy="7" r="4" />
                    <path d="M5.5 21a6.5 6.5 0 0113 0" />
                </svg>
            </span>
            My Profile
        </a>
        <a href="../index.php" >
            <span class="nav-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="12" cy="12" r="9" />
                    <path d="M3 12h18" />
                    <path d="M12 3a15 15 0 010 18" />
                    <path d="M12 3a15 15 0 000 18" />
                </svg>
            </span>
            View Blog
        </a>
        <a href="../logout.php" class="logout-link">
            <span class="nav-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4" />
                    <path d="M16 17l5-5-5-5" />
                    <path d="M21 12H9" />
                </svg>
            </span>
            Logout
        </a>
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
            <span class="stat-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M12 20h9" />
                    <path d="M16.5 3.5a2.1 2.1 0 013 3L7 19l-4 1 1-4 12.5-12.5z" />
                </svg>
            </span>
            <div class="stat-info">
                <span class="stat-num"><?= number_format($totalPosts) ?></span>
                <span class="stat-label">Total Posts</span>
            </div>
        </div>
        <div class="stat-card">
            <span class="stat-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12z" />
                    <circle cx="12" cy="12" r="3" />
                </svg>
            </span>
            <div class="stat-info">
                <span class="stat-num"><?= number_format($totalViews) ?></span>
                <span class="stat-label">Total Views</span>
            </div>
        </div>
        <div class="stat-card">
            <span class="stat-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M21 15a4 4 0 01-4 4H7l-4 3V7a4 4 0 014-4h10a4 4 0 014 4z" />
                </svg>
            </span>
            <div class="stat-info">
                <span class="stat-num"><?= number_format($totalComments) ?></span>
                <span class="stat-label">Comments</span>
            </div>
        </div>
        <div class="stat-card <?= $pendingUsers > 0 ? 'stat-alert' : '' ?>">
            <span class="stat-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="12" cy="7" r="4" />
                    <path d="M5.5 21a6.5 6.5 0 0113 0" />
                </svg>
            </span>
            <div class="stat-info">
                <span class="stat-num"><?= number_format($pendingUsers) ?></span>
                <span class="stat-label">Pending Users</span>
            </div>
        </div>
    </div>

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
