<?php
session_start();
require_once 'db.php';

/* ── Block renderer ──────────────────────────────────── */
function renderBlocks(string $raw): string {
    $blocks = json_decode($raw, true);

    // Not JSON — could be HTML from the new rich-text editor or old plain text
    if (!is_array($blocks)) {
        if (str_contains(ltrim($raw), '<')) {
            // HTML content from the Medium-style editor — render directly.
            // Use HTMLPurifier when available for XSS safety; fall back to a
            // broad-but-safe strip_tags allowlist otherwise.
            $allowed = '<p><br><strong><em><u><s><a><h2><h3><blockquote>'
                     . '<ul><ol><li><hr><figure><img><figcaption>'
                     . '<pre><code><div><iframe>';
            if (class_exists('HTMLPurifier', false)) {
                $config   = HTMLPurifier_Config::createDefault();
                $purifier = new HTMLPurifier($config);
                $clean    = $purifier->purify($raw);
            } else {
                $clean = strip_tags($raw, $allowed);
            }
            return '<div class="post-rich-content">' . $clean . '</div>';
        }
        // Truly plain-text (very old content before any editor)
        return '<div class="legacy-content">' . nl2br(htmlspecialchars($raw)) . '</div>';
    }

    $html = '';
    foreach ($blocks as $block) {
        $type = $block['type'] ?? '';
        switch ($type) {

            case 'paragraph':
                // html field may contain <strong>, <em>, <a> from the selection toolbar
                $content = $block['html'] ?? '';
                // Strip anything that isn't safe inline HTML
                $content = strip_tags($content, '<strong><em><u><a><br><code><s>');
                $html .= '<p>' . $content . '</p>' . "\n";
                break;

            case 'heading':
                $level = in_array((int)($block['level'] ?? 2), [2, 3]) ? (int)$block['level'] : 2;
                $text  = htmlspecialchars($block['text'] ?? '');
                $html .= "<h{$level}>{$text}</h{$level}>\n";
                break;

            case 'image':
                $url     = htmlspecialchars($block['url'] ?? '');
                $caption = htmlspecialchars($block['caption'] ?? '');
                if ($url) {
                    $html .= '<figure class="post-figure">';
                    $html .= "<img src=\"{$url}\" alt=\"{$caption}\" loading=\"lazy\">";
                    if ($caption) $html .= "<figcaption>{$caption}</figcaption>";
                    $html .= "</figure>\n";
                }
                break;

            case 'youtube':
                $id = preg_replace('/[^a-zA-Z0-9_-]/', '', $block['id'] ?? '');
                if ($id) {
                    $html .= '<div class="post-yt-wrap">';
                    $html .= "<iframe src=\"https://www.youtube.com/embed/{$id}\" frameborder=\"0\" allowfullscreen loading=\"lazy\"></iframe>";
                    $html .= "</div>\n";
                }
                break;

            case 'code':
                $lang = htmlspecialchars($block['lang'] ?? 'javascript');
                $code = htmlspecialchars($block['text'] ?? '');
                $html .= "<pre class=\"post-code-block\"><code class=\"language-{$lang}\">{$code}</code></pre>\n";
                break;

            case 'divider':
                $html .= "<hr class=\"post-divider\">\n";
                break;

            case 'legacy':
                $html .= '<div class="legacy-content">' . ($block['html'] ?? '') . "</div>\n";
                break;
        }
    }
    return $html ?: '<p><em>(No content)</em></p>';
}

$slug = $_GET['slug'] ?? '';
if (!$slug) { header('Location: index.php'); exit; }

// Fetch post
$currentId = currentUserId();
$selectFavorite = $currentId ? ", EXISTS(SELECT 1 FROM favorites f WHERE f.post_id = p.id AND f.user_id = :uid) AS is_favorited" : ", 0 AS is_favorited";
$stmt = $pdo->prepare("
    SELECT p.*, u.full_name AS author,
           (SELECT COUNT(*) FROM favorites f WHERE f.post_id = p.id) AS favorite_count
           $selectFavorite
    FROM posts p
    LEFT JOIN users u ON u.id = p.author_id
    WHERE p.slug = :slug
");
$stmt->bindValue(':slug', $slug);
if ($currentId) $stmt->bindValue(':uid', $currentId, PDO::PARAM_INT);
$stmt->execute();
$post = $stmt->fetch();

if (!$post) { http_response_code(404); die('Post not found.'); }

$canEdit = isAdmin() || (isLoggedIn() && currentUserId() === (int)$post['author_id']);
$userInitial = isLoggedIn()
    ? mb_strtoupper(mb_substr(currentUserName() ?? 'U', 0, 1))
    : '';

// Increment views once per user or session
$sessionId = session_id();
$viewerId  = currentUserId();
$viewerIp  = $_SERVER['REMOTE_ADDR'] ?? null;
$viewIncremented = false;

if ($viewerId) {
    $stmt = $pdo->prepare("
        INSERT IGNORE INTO post_views (post_id, user_id, session_id, ip_address)
        VALUES (:pid, :uid, :sid, :ip)
    ");
    $stmt->execute([':pid' => $post['id'], ':uid' => $viewerId, ':sid' => $sessionId, ':ip' => $viewerIp]);
    if ($stmt->rowCount() === 1) {
        $pdo->prepare("UPDATE posts SET views = views + 1 WHERE id = :id")->execute([':id' => $post['id']]);
        $viewIncremented = true;
    }
} else {
    $stmt = $pdo->prepare("
        INSERT IGNORE INTO post_views (post_id, user_id, session_id, ip_address)
        VALUES (:pid, NULL, :sid, :ip)
    ");
    $stmt->execute([':pid' => $post['id'], ':sid' => $sessionId, ':ip' => $viewerIp]);
    if ($stmt->rowCount() === 1) {
        $pdo->prepare("UPDATE posts SET views = views + 1 WHERE id = :id")->execute([':id' => $post['id']]);
        $viewIncremented = true;
    }
}

if ($viewIncremented) {
    $post['views'] = (int)$post['views'] + 1;
}

// Handle comment submission
$commentError   = '';
$commentSuccess = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name    = trim($_POST['name']    ?? '');
    $email   = trim($_POST['email']   ?? '');
    $message = trim($_POST['message'] ?? '');

    if (!$name || !$email || !$message) {
        $commentError = 'All fields are required.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $commentError = 'Please enter a valid email.';
    } else {
        $pdo->prepare("
            INSERT INTO comments (post_id, name, email, message, approved)
            VALUES (:pid, :name, :email, :message, 1)
        ")->execute([':pid' => $post['id'], ':name' => $name, ':email' => $email, ':message' => $message]);
        $commentSuccess = 'Your comment has been posted. Thank you!';
    }
}

// Fetch comments
$comments = $pdo->prepare("
    SELECT * FROM comments WHERE post_id = :pid ORDER BY created_at ASC
");
$comments->execute([':pid' => $post['id']]);
$comments = $comments->fetchAll();

// Related posts
$related = $pdo->prepare("
    SELECT id, title, slug, created_at, category FROM posts
    WHERE category = :cat AND id != :id
    ORDER BY created_at DESC LIMIT 3
");
$related->execute([':cat' => $post['category'], ':id' => $post['id']]);
$related = $related->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($post['title']) ?> — Blogi</title>
    <meta name="description" content="<?= htmlspecialchars($post['excerpt'] ?? '') ?>">
    <link rel="stylesheet" href="assets/style.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@700;900&family=Source+Serif+4:ital,wght@0,300;0,400;1,300&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/themes/prism-tomorrow.min.css">
</head>
<body class="single-post">

<header class="site-header">
    <div class="container header-inner">
        <a href="index.php" class="logo">Blog<span>i</span></a>
        <nav class="main-nav">
            <a href="index.php">← All Posts</a>
        </nav>
                <div class="header-actions">
                        <?php if ($canEdit): ?>
                        <a href="admin/edit.php?id=<?= $post['id'] ?>" class="nav-write" aria-label="Edit">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M12 20h9"/>
                                <path d="M16.5 3.5a2.1 2.1 0 013 3L7 19l-4 1 1-4 12.5-12.5z"/>
                            </svg>
                            <span>Edit</span>
                        </a>
                        <?php elseif (isLoggedIn()): ?>
                        <a href="admin/create.php" class="nav-write" aria-label="Write">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M12 20h9"/>
                                <path d="M16.5 3.5a2.1 2.1 0 013 3L7 19l-4 1 1-4 12.5-12.5z"/>
                            </svg>
                            <span>Write</span>
                        </a>
                        <?php endif; ?>
                        <?php if (isLoggedIn()): ?>
                        <button class="nav-icon-btn" type="button" aria-label="Notifications">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M18 8a6 6 0 10-12 0c0 7-3 7-3 7h18s-3 0-3-7"/>
                                <path d="M13.73 21a2 2 0 01-3.46 0"/>
                            </svg>
                        </button>
                        <a href="profile.php" class="nav-avatar" aria-label="Profile">
                            <?= htmlspecialchars($userInitial) ?>
                        </a>
                        <a href="logout.php" class="nav-logout">Logout</a>
                        <?php endif; ?>
                </div>
    </div>
</header>

<!-- Reading progress bar -->
<div class="reading-progress" id="readingProgress"></div>

<main class="container post-layout">
    <article class="post-article">

        <!-- Post header -->
        <header class="post-header">
            <div class="post-meta">
                <?php if ($post['category']): ?>
                <a href="index.php?cat=<?= urlencode($post['category']) ?>" class="tag"><?= htmlspecialchars($post['category']) ?></a>
                <?php endif; ?>
                <time datetime="<?= $post['created_at'] ?>"><?= date('F j, Y', strtotime($post['created_at'])) ?></time>
                <span>·</span>
                <span><?= number_format($post['views']) ?> views</span>
            </div>
            <h1 class="post-title"><?= htmlspecialchars($post['title']) ?></h1>
            <?php if ($post['excerpt']): ?>
            <p class="post-excerpt"><?= htmlspecialchars($post['excerpt']) ?></p>
            <?php endif; ?>
            <div class="post-author-row">
                <div class="author-avatar"><?= mb_substr($post['author'] ?? 'A', 0, 1) ?></div>
                <div>
                    <strong><?= htmlspecialchars($post['author'] ?? 'Admin') ?></strong>
                    <span>Published <?= timeAgo($post['created_at']) ?></span>
                </div>
                <div class="post-favorite">
                    <span class="favorite-count">♥ <?= number_format($post['favorite_count']) ?></span>
                    <?php if (isLoggedIn()): ?>
                    <form method="POST" action="favorite.php" class="favorite-form">
                        <input type="hidden" name="post_id" value="<?= $post['id'] ?>">
                        <input type="hidden" name="return" value="<?= htmlspecialchars($_SERVER['REQUEST_URI']) ?>">
                        <button type="submit" class="favorite-btn <?= $post['is_favorited'] ? 'active' : '' ?>" aria-label="Toggle favorite">
                            <?= $post['is_favorited'] ? '♥' : '♡' ?>
                        </button>
                    </form>
                    <?php else: ?>
                    <span class="favorite-login">Login to favorite</span>
                    <?php endif; ?>
                </div>
                <div class="share-btns">
                    <button class="share-btn" onclick="sharePost('twitter')">𝕏</button>
                    <button class="share-btn" onclick="sharePost('linkedin')">in</button>
                    <button class="share-btn" id="copyLink" onclick="copyLink()">⎘</button>
                </div>
            </div>
        </header>

        <!-- Featured image -->
        <?php if ($post['image']): ?>
        <div class="post-image">
            <img src="<?= htmlspecialchars(imageUrl($post['image'])) ?>" alt="<?= htmlspecialchars($post['title']) ?>">
        </div>
        <?php endif; ?>

        <!-- Content -->
        <div class="post-content" id="postContent">
            <?= renderBlocks($post['content']) ?>
        </div>

        <!-- Tags / category -->
        <div class="post-tags">
            <?php if ($post['category']): ?>
            <a href="index.php?cat=<?= urlencode($post['category']) ?>" class="tag"><?= htmlspecialchars($post['category']) ?></a>
            <?php endif; ?>
        </div>

    </article>

    <!-- ── COMMENTS ── -->
    <section class="comments-section">
        <h2 class="section-title">Comments (<?= count($comments) ?>)</h2>

        <?php if (empty($comments)): ?>
        <p class="no-comments">No comments yet. Be the first!</p>
        <?php else: ?>
        <div class="comments-list">
            <?php foreach ($comments as $c): ?>
            <div class="comment">
                <div class="comment-avatar"><?= mb_strtoupper(mb_substr($c['name'], 0, 1)) ?></div>
                <div class="comment-body">
                    <div class="comment-meta">
                        <strong><?= htmlspecialchars($c['name']) ?></strong>
                        <time><?= timeAgo($c['created_at']) ?></time>
                    </div>
                    <p><?= nl2br(htmlspecialchars($c['message'])) ?></p>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <!-- Comment form -->
        <div class="comment-form-wrap">
            <h3>Leave a Comment</h3>
            <?php if ($commentError): ?>
            <div class="alert alert-error"><?= htmlspecialchars($commentError) ?></div>
            <?php endif; ?>
            <?php if ($commentSuccess): ?>
            <div class="alert alert-success"><?= htmlspecialchars($commentSuccess) ?></div>
            <?php else: ?>
            <form method="POST" class="comment-form" id="commentForm">
                <div class="form-row">
                    <div class="form-group">
                        <label>Name *</label>
                        <input type="text" name="name" required placeholder="Your name">
                    </div>
                    <div class="form-group">
                        <label>Email *</label>
                        <input type="email" name="email" required placeholder="your@email.com">
                    </div>
                </div>
                <div class="form-group">
                    <label>Message *</label>
                    <textarea name="message" rows="5" required placeholder="Share your thoughts…"></textarea>
                </div>
                <button type="submit" class="btn">Post Comment</button>
            </form>
            <?php endif; ?>
        </div>
    </section>

    <!-- ── RELATED ── -->
    <?php if (!empty($related)): ?>
    <section class="related-section">
        <h2 class="section-title">Related Articles</h2>
        <div class="related-grid">
            <?php foreach ($related as $r): ?>
            <a href="post.php?slug=<?= urlencode($r['slug']) ?>" class="related-card">
                <span class="tag"><?= htmlspecialchars($r['category']) ?></span>
                <h4><?= htmlspecialchars($r['title']) ?></h4>
                <time><?= timeAgo($r['created_at']) ?></time>
            </a>
            <?php endforeach; ?>
        </div>
    </section>
    <?php endif; ?>

</main>

<footer class="site-footer">
    <div class="container footer-inner">
        <span class="logo">Blog<span>i</span></span>
        <p>© <?= date('Y') ?> Blogi. Built with PHP, CSS &amp; JS.</p>
    </div>
</footer>

<script src="assets/script.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/prism.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/plugins/autoloader/prism-autoloader.min.js"></script>
</body>
</html>