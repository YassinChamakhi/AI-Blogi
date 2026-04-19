<?php
session_start();
require_once 'db.php';

// Pagination
$perPage = 6;
$page    = max(1, (int)($_GET['page'] ?? 1));
$offset  = ($page - 1) * $perPage;

// Category filter
$cat    = $_GET['cat'] ?? '';
$search = trim($_GET['q'] ?? '');

$where  = [];
$params = [];

if ($cat) {
    $where[]  = 'p.category = :cat';
    $params[':cat'] = $cat;
}
if ($search) {
    $where[]       = '(p.title LIKE :q OR p.excerpt LIKE :q2)';
    $params[':q']  = "%$search%";
    $params[':q2'] = "%$search%";
}

$whereSQL = $where ? 'WHERE ' . implode(' AND ', $where) : '';

// Total count
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM posts p $whereSQL");
$countStmt->execute($params);
$total = $countStmt->fetchColumn();
$totalPages = ceil($total / $perPage);

// Fetch posts
$currentId = currentUserId();
$selectFavorite = $currentId ? ", EXISTS(SELECT 1 FROM favorites f WHERE f.post_id = p.id AND f.user_id = :uid) AS is_favorited" : ", 0 AS is_favorited";
$stmt = $pdo->prepare("
    SELECT p.*, u.full_name AS author,
           (SELECT COUNT(*) FROM favorites f WHERE f.post_id = p.id) AS favorite_count
           $selectFavorite
    FROM posts p
    LEFT JOIN users u ON u.id = p.author_id
    $whereSQL
    ORDER BY p.created_at DESC
    LIMIT :limit OFFSET :offset
");
foreach ($params as $k => $v) $stmt->bindValue($k, $v);
if ($currentId) $stmt->bindValue(':uid', $currentId, PDO::PARAM_INT);
$stmt->bindValue(':limit',  $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset,  PDO::PARAM_INT);
$stmt->execute();
$posts = $stmt->fetchAll();

// Categories
$categories = $pdo->query("SELECT DISTINCT category FROM posts WHERE category IS NOT NULL AND category != ''")->fetchAll(PDO::FETCH_COLUMN);

// Latest posts (sidebar)
$latest = $pdo->query("SELECT id, title, slug, created_at FROM posts ORDER BY created_at DESC LIMIT 5")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Blogi — Home</title>
    <link rel="stylesheet" href="assets/style.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@700;900&family=Source+Serif+4:ital,wght@0,300;0,400;1,300&display=swap" rel="stylesheet">
</head>
<body>

<!-- ── HEADER ── -->
<header class="site-header">
    <div class="container header-inner">
        <a href="index.php" class="logo">Blog<span>i</span></a>
        <nav class="main-nav">
            <a href="index.php">Home</a>
            <?php foreach ($categories as $c): ?>
            <a href="?cat=<?= urlencode($c) ?>" class="<?= $cat === $c ? 'active' : '' ?>"><?= htmlspecialchars($c) ?></a>
            <?php endforeach; ?>
        </nav>
        <div class="header-actions">
            <button class="search-toggle" id="searchToggle" aria-label="Search">⌕</button>
            <?php if (isAdmin()): ?>
            <a href="admin/index.php" class="btn btn-sm">Dashboard</a>
            <a href="profile.php" class="btn btn-sm btn-ghost">My Profile</a>
            <a href="logout.php" class="btn btn-sm btn-ghost">Logout</a>
            <?php elseif (isLoggedIn()): ?>
            <a href="admin/create.php" class="btn btn-sm">Write Post</a>
        <a href="profile.php" class="btn btn-sm btn-ghost">My Profile</a>
        <a href="logout.php" class="btn btn-sm btn-ghost">Logout</a>
            <?php else: ?>
            <a href="login.php" class="btn btn-sm btn-ghost">Login</a>
            <a href="signup.php" class="btn btn-sm">Sign Up</a>
            <?php endif; ?>
        </div>
    </div>
    <div class="search-bar" id="searchBar">
        <form action="index.php" method="GET" class="container">
            <input type="text" name="q" placeholder="Search articles…" value="<?= htmlspecialchars($search) ?>" autofocus>
            <button type="submit">Search</button>
        </form>
    </div>
</header>

<!-- ── HERO ── -->
<?php if (!$search && !$cat && $page === 1 && !empty($posts)): $hero = $posts[0]; ?>
<section class="hero">
    <div class="container hero-inner">
        <div class="hero-meta">
            <span class="tag"><?= htmlspecialchars($hero['category'] ?? 'Article') ?></span>
            <span class="hero-date"><?= date('F j, Y', strtotime($hero['created_at'])) ?></span>
        </div>
        <h1 class="hero-title">
            <a href="post.php?slug=<?= urlencode($hero['slug']) ?>"><?= htmlspecialchars($hero['title']) ?></a>
        </h1>
        <p class="hero-excerpt"><?= htmlspecialchars($hero['excerpt'] ?? '') ?></p>
        <div class="hero-footer">
            <span class="author-badge">By <?= htmlspecialchars($hero['author'] ?? 'Admin') ?></span>
            <a href="post.php?slug=<?= urlencode($hero['slug']) ?>" class="btn">Read Article →</a>
        </div>
    </div>
</section>
<?php endif; ?>

<!-- ── MAIN ── -->
<main class="container main-layout">
    <section class="posts-section">

        <?php if ($search): ?>
        <p class="search-info">Results for "<strong><?= htmlspecialchars($search) ?></strong>" — <?= $total ?> found</p>
        <?php endif; ?>

        <?php if (empty($posts)): ?>
        <div class="empty-state">
            <span>📭</span>
            <p>No articles found.</p>
            <a href="index.php" class="btn">Back to Home</a>
        </div>
        <?php else: ?>

        <div class="posts-grid">
            <?php foreach (($search || $cat || $page > 1 ? $posts : array_slice($posts, 1)) as $post): ?>
            <article class="post-card" data-aos>
                <div class="card-img-wrap">
                    <?php if ($post['image']): ?>
                    <img src="<?= htmlspecialchars($post['image']) ?>" alt="<?= htmlspecialchars($post['title']) ?>" loading="lazy">
                    <?php else: ?>
                    <div class="card-img-placeholder"><?= mb_substr($post['title'], 0, 1) ?></div>
                    <?php endif; ?>
                    <span class="card-category"><?= htmlspecialchars($post['category'] ?? '') ?></span>
                </div>
                <div class="card-body">
                    <time class="card-date"><?= timeAgo($post['created_at']) ?></time>
                    <h2 class="card-title">
                        <a href="post.php?slug=<?= urlencode($post['slug']) ?>"><?= htmlspecialchars($post['title']) ?></a>
                    </h2>
                    <p class="card-excerpt"><?= htmlspecialchars(mb_substr($post['excerpt'] ?? '', 0, 120)) ?>…</p>
                    <div class="card-footer">
                        <span class="card-author">By <?= htmlspecialchars($post['author'] ?? 'Admin') ?></span>
                        <div class="card-meta">
                            <span class="card-views">👁 <?= number_format($post['views']) ?></span>
                            <span class="card-favorites">♥ <?= number_format($post['favorite_count']) ?></span>
                            <?php if (isLoggedIn()): ?>
                            <form method="POST" action="favorite.php" class="favorite-form">
                                <input type="hidden" name="post_id" value="<?= $post['id'] ?>">
                                <input type="hidden" name="return" value="<?= htmlspecialchars($_SERVER['REQUEST_URI']) ?>">
                                <button type="submit" class="favorite-btn <?= $post['is_favorited'] ? 'active' : '' ?>" aria-label="Toggle favorite">
                                    <?= $post['is_favorited'] ? '♥' : '♡' ?>
                                </button>
                            </form>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </article>
            <?php endforeach; ?>
        </div>

        <!-- Pagination -->
        <?php if ($totalPages > 1): ?>
        <nav class="pagination">
            <?php if ($page > 1): ?>
            <a href="?page=<?= $page - 1 ?>&cat=<?= urlencode($cat) ?>&q=<?= urlencode($search) ?>" class="page-btn">← Prev</a>
            <?php endif; ?>
            <?php for ($i = 1; $i <= $totalPages; $i++): ?>
            <a href="?page=<?= $i ?>&cat=<?= urlencode($cat) ?>&q=<?= urlencode($search) ?>"
               class="page-btn <?= $i === $page ? 'active' : '' ?>"><?= $i ?></a>
            <?php endfor; ?>
            <?php if ($page < $totalPages): ?>
            <a href="?page=<?= $page + 1 ?>&cat=<?= urlencode($cat) ?>&q=<?= urlencode($search) ?>" class="page-btn">Next →</a>
            <?php endif; ?>
        </nav>
        <?php endif; ?>
        <?php endif; ?>

    </section>

    <!-- ── SIDEBAR ── -->
    <aside class="sidebar">
        <div class="widget">
            <h3 class="widget-title">Latest Posts</h3>
            <ul class="latest-list">
                <?php foreach ($latest as $lp): ?>
                <li>
                    <a href="post.php?slug=<?= urlencode($lp['slug']) ?>"><?= htmlspecialchars($lp['title']) ?></a>
                    <time><?= timeAgo($lp['created_at']) ?></time>
                </li>
                <?php endforeach; ?>
            </ul>
        </div>
        <div class="widget">
            <h3 class="widget-title">Categories</h3>
            <div class="tag-cloud">
                <?php foreach ($categories as $c): ?>
                <a href="?cat=<?= urlencode($c) ?>" class="tag <?= $cat === $c ? 'active' : '' ?>"><?= htmlspecialchars($c) ?></a>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="widget newsletter">
            <h3 class="widget-title">Newsletter</h3>
            <p>Get the latest articles straight to your inbox.</p>
            <div class="newsletter-form">
                <input type="email" placeholder="your@email.com">
                <button class="btn">Subscribe</button>
            </div>
        </div>
    </aside>
</main>

<footer class="site-footer">
    <div class="container footer-inner">
        <span class="logo">Blog<span>i</span></span>
        <p>© <?= date('Y') ?> Blogi. Built with PHP, CSS &amp; JS.</p>
    </div>
</footer>

<script src="assets/script.js"></script>
</body>
</html>
''