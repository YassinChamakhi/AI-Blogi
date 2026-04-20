<?php
$navPrefix = rtrim(preg_replace('~/admin$~', '', dirname($_SERVER['SCRIPT_NAME'])), '/');
$navPrefix = $navPrefix === '' ? '' : $navPrefix;

if (!function_exists('navUrl')) {
    function navUrl(string $path): string {
        global $navPrefix;
        return $navPrefix . '/' . ltrim($path, '/');
    }
}

if (!isset($_navCats)) {
    $_navCats = [];
    if (isset($pdo)) {
        $_navCats = $pdo->query(
            "SELECT DISTINCT category FROM posts WHERE category IS NOT NULL AND category != '' ORDER BY category"
        )->fetchAll(PDO::FETCH_COLUMN);
    }
}

if (!isset($showSearch)) {
  $showSearch = false;
}

$userInitial = isLoggedIn()
    ? mb_strtoupper(mb_substr(currentUserName() ?? 'U', 0, 1))
    : '';
?>

<header class="site-header">
    <div class="container header-inner">
        <a href="<?= navUrl('index.php') ?>" class="logo">Blog<span>i</span></a>
        <nav class="main-nav">
            <a href="<?= navUrl('index.php') ?>">Home</a>
            <?php foreach ($_navCats as $_c): ?>
            <a href="<?= navUrl('index.php') ?>?cat=<?= urlencode($_c) ?>"><?= htmlspecialchars($_c) ?></a>
            <?php endforeach; ?>
        </nav>
        <div class="header-actions">
          <?php if ($showSearch): ?>
          <button class="search-toggle" id="searchToggle" aria-label="Search">⌕</button>
          <?php endif; ?>
            <?php if (isLoggedIn()): ?>
            <a href="<?= navUrl('admin/create.php') ?>" class="nav-write" aria-label="Write">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M12 20h9"/>
                <path d="M16.5 3.5a2.1 2.1 0 013 3L7 19l-4 1 1-4 12.5-12.5z"/>
              </svg>
              <span>Write</span>
            </a>
            <?php if (isAdmin()): ?>
            <a href="<?= navUrl('admin/index.php') ?>" class="nav-write nav-admin-write" aria-label="Dashboard" title="Dashboard">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <rect x="3" y="3" width="7" height="7" rx="1" />
                <rect x="14" y="3" width="7" height="7" rx="1" />
                <rect x="14" y="14" width="7" height="7" rx="1" />
                <rect x="3" y="14" width="7" height="7" rx="1" />
              </svg>
              <span>Dashboard</span>
            </a>
            <?php endif; ?>
            <button class="nav-icon-btn" type="button" aria-label="Notifications">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M18 8a6 6 0 10-12 0c0 7-3 7-3 7h18s-3 0-3-7"/>
                <path d="M13.73 21a2 2 0 01-3.46 0"/>
              </svg>
            </button>
            <a href="<?= navUrl('profile.php') ?>" class="nav-avatar" aria-label="Profile">
              <?= htmlspecialchars($userInitial) ?>
            </a>
            <a href="<?= navUrl('logout.php') ?>" class="nav-logout">Logout</a>
            <?php else: ?>
            <a href="<?= navUrl('login.php') ?>" class="btn btn-sm btn-ghost">Login</a>
            <a href="<?= navUrl('signup.php') ?>" class="btn btn-sm">Sign Up</a>
            <?php endif; ?>
        </div>
    </div>
</header>
