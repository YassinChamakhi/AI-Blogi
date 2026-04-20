<?php
session_start();
require_once '../db.php';
requireUser();

$currentUserId = currentUserId();
$isAdminUser   = isAdmin();
$currentName   = currentUserName() ?? 'User';

$isEdit = isset($_GET['id']);
$post   = null;
$error  = '';

if ($isEdit) {
    $stmt = $pdo->prepare("SELECT * FROM posts WHERE id = :id");
    $stmt->execute([':id' => (int)$_GET['id']]);
    $post = $stmt->fetch();
    if (!$post) { header('Location: index.php'); exit; }
    if (!$isAdminUser && (int)$post['author_id'] !== $currentUserId) {
        header('Location: ../index.php'); exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title    = trim($_POST['title']    ?? '');
    $excerpt  = trim($_POST['excerpt']  ?? '');
    $content  = trim($_POST['content']  ?? '');
    $category = trim($_POST['category'] ?? '');
    $image    = trim($_POST['image']    ?? '');

    if (!empty($_FILES['image_file']['name'])) {
        if (($_FILES['image_file']['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            $error = 'Image upload failed.';
        } else {
            $maxBytes = 5 * 1024 * 1024;
            if ($_FILES['image_file']['size'] > $maxBytes) {
                $error = 'Image too large (max 5MB).';
            } else {
                $allowed = ['image/jpeg'=>'jpg','image/png'=>'png','image/gif'=>'gif','image/webp'=>'webp'];
                $finfo   = finfo_open(FILEINFO_MIME_TYPE);
                $mime    = $finfo ? finfo_file($finfo, $_FILES['image_file']['tmp_name']) : '';
                if ($finfo) finfo_close($finfo);
                if (!isset($allowed[$mime])) {
                    $error = 'Invalid image type. Use JPG, PNG, GIF, or WEBP.';
                } else {
                    $dir  = __DIR__ . '/../uploads';
                    if (!is_dir($dir)) mkdir($dir, 0755, true);
                    $name = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
                    if (!move_uploaded_file($_FILES['image_file']['tmp_name'], "$dir/$name")) {
                        $error = 'Could not save image.';
                    } else { $image = "uploads/$name"; }
                }
            }
        }
    }

    if (!$error && (!$title || !$content)) $error = 'Title and content are required.';

    if (!$error) {
        $slug = slugify($title);
        $chk  = $pdo->prepare("SELECT id FROM posts WHERE slug=:s" . ($isEdit ? " AND id!=:id" : ""));
        $pr   = [':s' => $slug];
        if ($isEdit) $pr[':id'] = $post['id'];
        $chk->execute($pr);
        if ($chk->fetch()) $slug .= '-' . time();

        $ret = '../index.php';
        if ($isEdit) {
            $pdo->prepare("UPDATE posts SET title=:t,slug=:s,excerpt=:e,content=:c,category=:cat,image=:img,updated_at=NOW() WHERE id=:id")
                ->execute([':t'=>$title,':s'=>$slug,':e'=>$excerpt,':c'=>$content,':cat'=>$category,':img'=>$image,':id'=>$post['id']]);
            header("Location: $ret?msg=updated"); exit;
        } else {
            $pdo->prepare("INSERT INTO posts(title,slug,excerpt,content,category,image,author_id) VALUES(:t,:s,:e,:c,:cat,:img,:a)")
                ->execute([':t'=>$title,':s'=>$slug,':e'=>$excerpt,':c'=>$content,':cat'=>$category,':img'=>$image,':a'=>$currentUserId]);
            header("Location: $ret?msg=created"); exit;
        }
    }
}

$pageTitle = $isEdit ? 'Edit Post' : 'New Post';
$formData  = $isEdit ? $post : ($_POST ?: []);
$existing  = htmlspecialchars($formData['content'] ?? '', ENT_QUOTES, 'UTF-8');
$cancelUrl = $isAdminUser ? 'index.php' : '../index.php';
$cats      = $pdo->query("SELECT DISTINCT category FROM posts WHERE category!=''")->fetchAll(PDO::FETCH_COLUMN);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= $pageTitle ?> — Blogi</title>
<link rel="stylesheet" href="../assets/style.css">
<link rel="stylesheet" href="../assets/admin.css">
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@700;900&family=Source+Serif+4:ital,opsz,wght@0,8..60,300;0,8..60,400;1,8..60,300&family=DM+Mono:wght@400;500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/themes/prism-tomorrow.min.css">

<style>
/* ── page chrome ───────────────────────────────────────── */
.admin-body { background: #f0ede6; display: block; }
.admin-main {
  margin: 0 auto;
  max-width: 1100px;
  padding: 2.25rem 1.5rem 3rem;
}

/* ── topbar ────────────────────────────────────────────── */
.admin-topbar {
  margin-bottom: 1.75rem;
  padding-bottom: 1rem;
  border-bottom: 1.5px solid var(--border);
  display: flex;
  align-items: center;
  gap: .75rem;
}
.topbar-left   { flex: 1; display: flex; align-items: center; gap: .75rem; }
.topbar-h1 {
  font-family: var(--f-display);
  font-size: 1.6rem;
  font-weight: 900;
  color: var(--ink);
  letter-spacing: -.02em;
}
.topbar-badge {
  display: inline-flex;
  align-items: center;
  gap: .3rem;
  font-size: .68rem;
  font-weight: 700;
  letter-spacing: .08em;
  text-transform: uppercase;
  padding: 3px 10px;
  border-radius: 999px;
  background: <?= $isEdit ? 'rgba(200,75,30,.12)' : 'rgba(22,101,52,.1)' ?>;
  color: <?= $isEdit ? 'var(--accent)' : '#166534' ?>;
}
.btn-preview {
  display: inline-flex;
  align-items: center;
  gap: .4rem;
  font-size: .8rem;
  color: var(--mid);
  text-decoration: none;
  border: 1.5px solid var(--border);
  border-radius: 8px;
  padding: .38rem .85rem;
  background: #fff;
  transition: all .18s;
}
.btn-preview:hover { color: var(--accent); border-color: var(--accent); }

/* ── error ─────────────────────────────────────────────── */
.post-error {
  display: flex;
  align-items: center;
  gap: .6rem;
  background: #fef2f2;
  border: 1.5px solid #fecaca;
  color: #b91c1c;
  padding: .85rem 1.2rem;
  border-radius: 12px;
  margin-bottom: 1.5rem;
  font-size: .88rem;
}

/* ── editor layout ─────────────────────────────────────── */
.post-editor {
  display: grid;
  grid-template-columns: 1fr 292px;
  gap: 1.75rem;
  align-items: start;
}
.editor-main { display: flex; flex-direction: column; gap: 1rem; }

/* ── enhanced form cards ───────────────────────────────── */
.field-card {
  background: #fff;
  border: 1.5px solid var(--border);
  border-radius: 16px;
  padding: 1.4rem 1.6rem;
  box-shadow: 0 1px 12px rgba(14,14,14,.04);
  transition: border-color .2s, box-shadow .2s;
}
.field-card:focus-within {
  border-color: rgba(200,75,30,.4);
  box-shadow: 0 1px 12px rgba(14,14,14,.04), 0 0 0 3px rgba(200,75,30,.08);
}

.fc-label {
  display: flex;
  align-items: center;
  gap: .45rem;
  font-size: .68rem;
  font-weight: 700;
  letter-spacing: .09em;
  text-transform: uppercase;
  color: #b8b0a6;
  margin-bottom: .65rem;
  user-select: none;
}
.fc-label svg { color: var(--accent); }

.fc-input {
  width: 100%;
  border: none;
  outline: none;
  background: transparent;
  font-family: var(--f-display);
  font-size: 1.35rem;
  font-weight: 700;
  color: var(--ink);
  letter-spacing: -.015em;
  line-height: 1.3;
}
.fc-input::placeholder { color: #d4cdc5; }

.fc-textarea {
  width: 100%;
  border: none;
  outline: none;
  resize: none;
  background: transparent;
  font-family: var(--f-body);
  font-size: .95rem;
  font-style: italic;
  color: var(--mid);
  line-height: 1.65;
}
.fc-textarea::placeholder { color: #d4cdc5; }

/* word count strip inside editor card */
.editor-card-footer {
  display: flex;
  align-items: center;
  gap: .65rem;
  padding-top: .75rem;
  margin-top: .75rem;
  border-top: 1px solid #f0ede6;
  font-size: .7rem;
  color: #c0b8b0;
}
.ecf-dot { width: 3px; height: 3px; border-radius: 50%; background: #ddd8d0; }
.ecf-wc  { color: var(--mid); font-weight: 500; }
.ecf-save {
  margin-left: auto;
  display: flex;
  align-items: center;
  gap: .35rem;
}
.ecf-dot-live {
  width: 6px; height: 6px;
  border-radius: 50%;
  background: #22c55e;
  transition: background .4s;
}
.ecf-dot-live.saving { background: #f59e0b; animation: savePulse .7s infinite alternate; }
@keyframes savePulse { to { opacity: .3; } }

/* content editor canvas */
.editor-canvas-card {
  background: #fff;
  border: 1.5px solid var(--border);
  border-radius: 16px;
  box-shadow: 0 1px 12px rgba(14,14,14,.04);
}

/* ── right sidebar ─────────────────────────────────────── */
.editor-sidebar {
  display: flex;
  flex-direction: column;
  gap: 1rem;
  position: sticky;
  top: 1.5rem;
}

.widget {
  background: #fff;
  border: 1.5px solid var(--border);
  border-radius: 16px;
  overflow: hidden;
  box-shadow: 0 1px 12px rgba(14,14,14,.04);
}
.widget-head {
  display: flex;
  align-items: center;
  gap: .5rem;
  padding: .8rem 1.2rem;
  background: #faf8f4;
  border-bottom: 1px solid var(--border);
  font-size: .67rem;
  font-weight: 800;
  letter-spacing: .1em;
  text-transform: uppercase;
  color: #b0a89e;
}
.wh-ico { color: var(--accent); }
.widget-body { padding: 1.1rem 1.2rem; display: flex; flex-direction: column; gap: .85rem; }

/* slug pill */
.slug-pill {
  display: block;
  background: #f5f1eb;
  border: 1px solid #e8e3da;
  border-radius: 7px;
  padding: .45rem .8rem;
  font-family: 'DM Mono', 'Courier New', monospace;
  font-size: .68rem;
  color: #9a9088;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  letter-spacing: -.01em;
}

/* publish button */
.btn-publish {
  width: 100%;
  background: var(--accent);
  color: #fff;
  border: none;
  border-radius: 11px;
  padding: .82rem 1rem;
  font-family: var(--f-body);
  font-size: .95rem;
  cursor: pointer;
  transition: background .2s, transform .15s, box-shadow .2s;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: .5rem;
  font-weight: 400;
}
.btn-publish:hover {
  background: var(--accent-h);
  transform: translateY(-1px);
  box-shadow: 0 6px 18px rgba(200,75,30,.3);
}
.btn-publish:active { transform: translateY(0); }

.btn-discard {
  display: block;
  text-align: center;
  font-size: .8rem;
  color: #b0a89e;
  text-decoration: none;
  padding: .35rem;
  border-radius: 7px;
  transition: color .15s;
}
.btn-discard:hover { color: var(--ink); }

/* sidebar inputs */
.w-label {
  display: block;
  font-size: .67rem;
  font-weight: 700;
  letter-spacing: .07em;
  text-transform: uppercase;
  color: #b0a89e;
  margin-bottom: .35rem;
}
.w-input {
  display: block;
  width: 100%;
  box-sizing: border-box;
  border: 1.5px solid var(--border);
  border-radius: 9px;
  padding: .55rem .8rem;
  font-family: var(--f-body);
  font-size: .87rem;
  color: var(--ink);
  background: #fff;
  transition: border-color .18s, box-shadow .18s;
  outline: none;
}
.w-input:focus { border-color: var(--accent); box-shadow: 0 0 0 3px rgba(200,75,30,.1); }

/* ── featured image dropzone ───────────────────────────── */
.img-dz-wrap { display: flex; flex-direction: column; gap: 0; border-radius: 11px; overflow: hidden; border: 1.5px solid var(--border); }
.img-dz {
  position: relative;
  background: #faf8f4;
  cursor: pointer;
  transition: background .18s, border-color .18s;
  min-height: 110px;
  display: flex;
  align-items: center;
  justify-content: center;
  flex-direction: column;
  gap: .4rem;
  padding: 1.2rem 1rem;
}
.img-dz input[type="file"] {
  position: absolute;
  inset: 0;
  opacity: 0;
  cursor: pointer;
  width: 100%;
  height: 100%;
}
.img-dz:hover, .img-dz.dz-over { background: rgba(200,75,30,.04); border-color: var(--accent); }
.img-dz-icon {
  width: 38px; height: 38px;
  border-radius: 50%;
  background: #fff;
  border: 1.5px solid var(--border);
  display: flex;
  align-items: center;
  justify-content: center;
  color: var(--accent);
  flex-shrink: 0;
}
.img-dz-text {
  font-size: .72rem;
  color: #b8b0a6;
  text-align: center;
  line-height: 1.55;
  pointer-events: none;
}
.img-dz-text strong { color: var(--accent-h); }
.img-dz-url {
  border: none;
  border-top: 1.5px solid var(--border);
  padding: .5rem .75rem;
  font-family: 'DM Mono', monospace;
  font-size: .67rem;
  color: var(--mid);
  background: #fff;
  outline: none;
  width: 100%;
  transition: background .15s;
}
.img-dz-url::placeholder { color: #ccc; }
.img-dz-url:focus { background: #fffaf7; }

/* image preview in sidebar */
.img-preview { display: none; position: relative; }
.img-preview.has-img { display: block; }
.img-preview img { width: 100%; aspect-ratio: 16/9; object-fit: cover; display: block; }
.img-rm {
  position: absolute; top: .4rem; right: .4rem;
  width: 24px; height: 24px; border-radius: 50%;
  background: rgba(0,0,0,.5); border: none; color: #fff;
  font-size: 14px; cursor: pointer;
  display: flex; align-items: center; justify-content: center;
  backdrop-filter: blur(4px); transition: background .15s;
}
.img-rm:hover { background: rgba(200,75,30,.85); }

/* ── stats ─────────────────────────────────────────────── */
.stat-big-num {
  font-family: var(--f-display);
  font-size: 2.2rem;
  font-weight: 900;
  color: var(--accent);
  line-height: 1;
}
.stat-big-label { font-size: .64rem; text-transform: uppercase; letter-spacing: .09em; color: #c0b8b0; }
.stat-row {
  display: flex; justify-content: space-between;
  font-size: .78rem; color: var(--mid);
  padding: .28rem 0; border-bottom: 1px solid #f0ede6;
}
.stat-row:last-child { border: none; }
.stat-row strong { color: var(--ink); font-weight: 600; }

/* ── responsive ────────────────────────────────────────── */
@media (max-width: 880px) {
  .post-editor { grid-template-columns: 1fr; }
  .editor-sidebar { position: static; }
}

/* ── AI button base ──────────────────────────────────────────── */
.ai-btn {
  display: inline-flex;
  align-items: center;
  gap: .35rem;
  font-size: .72rem;
  font-family: var(--f-body);
  font-weight: 500;
  padding: .3rem .75rem;
  border-radius: 8px;
  border: 1.5px solid rgba(200,75,30,.3);
  background: rgba(200,75,30,.06);
  color: var(--accent);
  cursor: pointer;
  transition: all .18s;
  letter-spacing: .01em;
  white-space: nowrap;
}
.ai-btn:hover:not(:disabled) {
  background: rgba(200,75,30,.12);
  border-color: var(--accent);
}
.ai-btn:disabled {
  opacity: .55;
  cursor: not-allowed;
}
.ai-btn-full { width: 100%; justify-content: center; }
 
/* ── Spinner ─────────────────────────────────────────────────── */
.ai-spin {
  display: inline-block;
  width: 11px; height: 11px;
  border: 2px solid rgba(200,75,30,.25);
  border-top-color: var(--accent);
  border-radius: 50%;
  animation: aiSpin .6s linear infinite;
}
@keyframes aiSpin { to { transform: rotate(360deg); } }
 
/* ── Title suggestion dropdown ───────────────────────────────── */
.ai-title-wrap { position: relative; margin-top: .5rem; display: flex; justify-content: flex-end; }
.ai-menu {
  display: none;
  position: absolute;
  top: calc(100% + 6px);
  right: 0;
  z-index: 200;
  background: #fff;
  border: 1.5px solid var(--border);
  border-radius: 12px;
  box-shadow: 0 8px 28px rgba(0,0,0,.1);
  min-width: 320px;
  max-width: 480px;
  overflow: hidden;
}
.ai-menu.open { display: block; }
.ai-menu-item {
  padding: .7rem 1rem;
  font-size: .87rem;
  color: var(--ink);
  cursor: pointer;
  border-bottom: 1px solid #f5f0eb;
  transition: background .13s;
  line-height: 1.4;
}
.ai-menu-item:last-child { border: none; }
.ai-menu-item:hover { background: rgba(200,75,30,.05); color: var(--accent); }
</style>
</head>
<body class="admin-body">

<?php include '../includes/navbar.php'; ?>

<div class="admin-main">

  <!-- topbar -->
  <div class="admin-topbar">
    <div class="topbar-left">
      <h1 class="topbar-h1"><?= $pageTitle ?></h1>
      <span class="topbar-badge"><?= $isEdit ? 'Editing' : 'Draft' ?></span>
    </div>
    <?php if ($isEdit): ?>
    <a href="../post.php?slug=<?= urlencode($post['slug']) ?>" target="_blank" class="btn-preview">
      <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M18 13v6a2 2 0 01-2 2H5a2 2 0 01-2-2V8a2 2 0 012-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
      View Live
    </a>
    <?php endif; ?>
  </div>

  <?php if ($error): ?>
  <div class="post-error">
    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
    <?= htmlspecialchars($error) ?>
  </div>
  <?php endif; ?>

  <form method="POST" enctype="multipart/form-data" id="postForm">
    <input type="hidden" name="content" id="contentData" value="<?= $existing ?>">

    <div class="post-editor">

      <!-- ─── LEFT: editor fields ─── -->
      <div class="editor-main">

        <!-- Title -->
        <div class="field-card">
          <div class="fc-label">
            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 013 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>
            Title <span style="color:#e8e0d8">*</span>
          </div>
          <input type="text" name="title" id="titleInput" class="fc-input"
                 placeholder="What's this post about?"
                 value="<?= htmlspecialchars($formData['title'] ?? '') ?>"
                 required autocomplete="off">
                  <div class="ai-title-wrap">
          <button type="button" id="ai-title-btn" class="ai-btn">✨ Suggest Titles</button>
          <div id="ai-title-menu" class="ai-menu"></div>
        </div>
        <div id="ai-title-status" style="margin-top:.45rem;font-size:.75rem;color:#b0a89e;display:none;"></div>
        </div>

        <!-- Excerpt -->
        <div class="field-card">
          <div class="fc-label">
            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="17" y1="10" x2="3" y2="10"/><line x1="21" y1="6" x2="3" y2="6"/><line x1="21" y1="14" x2="3" y2="14"/><line x1="17" y1="18" x2="3" y2="18"/></svg>
            Excerpt <small style="font-weight:400;text-transform:none;letter-spacing:0;color:#d0c8c0">&nbsp;shown on cards &amp; search</small>
          </div>
          <textarea name="excerpt" class="fc-textarea" rows="2" maxlength="300"
                    placeholder="A short teaser that makes people want to read more…"><?= htmlspecialchars($formData['excerpt'] ?? '') ?></textarea>
                     <div style="margin-top:.5rem;display:flex;justify-content:flex-end">
            <button type="button" id="ai-summary-btn" class="ai-btn">✨ Generate from Content</button>
          </div>
        </div>

        <!-- Content editor -->
        <div class="editor-canvas-card">
          <div id="blockEditor" style="min-height:480px;"></div>
          <div class="editor-card-footer">
            <span class="ecf-wc" id="wordCount">0 words</span>
            <span class="ecf-dot"></span>
            <span id="readTime">~0 min read</span>
            <button type="button" id="ai-grammar-btn" class="ai-btn">✨ Fix Grammar</button>
            <span class="ecf-dot"></span>
            <div class="ecf-save">
              <span class="ecf-dot-live" id="saveDot"></span>
              <span id="saveLabel" style="color:var(--mid)">auto-save on</span>
            </div>
          </div>
        </div>

      </div>

      <aside class="editor-sidebar">

        <!-- Publish -->
        <div class="widget">
          <div class="widget-head"><span class="wh-ico">🚀</span> Publish</div>
          <div class="widget-body">
            <div>
              <span class="w-label">URL Slug</span>
              <code class="slug-pill" id="slugPreview"><?= htmlspecialchars($formData['slug'] ?? 'your-post-title') ?></code>
            </div>
            <button type="submit" class="btn-publish">
              <?php if ($isEdit): ?>
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M19 21H5a2 2 0 01-2-2V5a2 2 0 012-2h11l5 5v13a2 2 0 01-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg>
              Update Post
              <?php else: ?>
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
              Publish Post
              <?php endif; ?>
            </button>
            <a href="<?= $cancelUrl ?>" class="btn-discard">← Discard &amp; go back</a>
          </div>
        </div>

        <!-- Details -->
        <div class="widget">
          <div class="widget-head"><span class="wh-ico">📂</span> Details</div>
          <div class="widget-body">
            <div>
              <label class="w-label" for="catInput">Category</label>
              <input type="text" id="catInput" name="category" class="w-input"
                     placeholder="e.g. Technology"
                     value="<?= htmlspecialchars($formData['category'] ?? '') ?>"
                     list="cats" autocomplete="off">
              <datalist id="cats">
                <?php foreach ($cats as $c): ?><option value="<?= htmlspecialchars($c) ?>"><?php endforeach; ?>
              </datalist>
            </div>
          </div>
        </div>

        <!-- Featured Image -->
        <div class="widget">
          <div class="widget-head"><span class="wh-ico">🖼</span> Cover Image</div>
          <div class="widget-body">
            <button type="button" id="ai-image-btn" class="ai-btn ai-btn-full">✨ Generate Cover with AI</button>
            <div class="img-dz-wrap">
              <div class="img-dz" id="imgDropzone">
                <input type="file" name="image_file" id="imageFileInput"
                       accept="image/png,image/jpeg,image/gif,image/webp">
                <div class="img-dz-icon">
                  <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><polyline points="16 16 12 12 8 16"/><line x1="12" y1="12" x2="12" y2="21"/><path d="M20.39 18.39A5 5 0 0018 9h-1.26A8 8 0 103 16.3"/></svg>
                </div>
                <div class="img-dz-text">
                  <strong>Click or drag</strong> an image here<br>JPG · PNG · GIF · WEBP · max 5MB
                </div>
              </div>
              <input type="url" name="image" id="imageUrlInput" class="img-dz-url"
                     placeholder="…or paste an image URL"
                     value="<?= htmlspecialchars($formData['image'] ?? '') ?>">
            </div>
            <div class="img-preview <?= !empty($formData['image']) ? 'has-img' : '' ?>" id="imgPreview">
              <?php if (!empty($formData['image'])): ?>
              <img src="<?= htmlspecialchars(imageUrl($formData['image'])) ?>" alt="">
              <button type="button" class="img-rm" onclick="clearCoverImg()">×</button>
              <?php endif; ?>
            </div>
          </div>
        </div>

        <!-- Stats (edit only) -->
        <?php if ($isEdit): ?>
        <div class="widget">
          <div class="widget-head"><span class="wh-ico">📊</span> Stats</div>
          <div class="widget-body">
            <div>
              <div class="stat-big-num"><?= number_format($post['views']) ?></div>
              <div class="stat-big-label" style="margin-bottom:.5rem">total views</div>
            </div>
            <div class="stat-row"><span>Created</span><strong><?= date('M j, Y', strtotime($post['created_at'])) ?></strong></div>
            <div class="stat-row"><span>Updated</span><strong><?= date('M j, Y', strtotime($post['updated_at'])) ?></strong></div>
          </div>
        </div>
        <?php endif; ?>

      </aside>
    </div><!-- /.post-editor -->
  </form>

</div><!-- /.admin-main -->

<script src="../assets/script.js"></script>
<script src="../assets/editor.js"></script>
<script src="../assets/ai_features.js"></script>

<script>
/* ── title → slug ─────────────────────────────────────── */
const titleInput  = document.getElementById('titleInput');
const slugPreview = document.getElementById('slugPreview');
titleInput?.addEventListener('input', function () {
  const s = this.value.toLowerCase().trim()
    .replace(/[^\w\s-]/g,'').replace(/[\s_]+/g,'-').replace(/^-+|-+$/g,'');
  slugPreview.textContent = s || 'your-post-title';
});

/* ── cover image helpers ──────────────────────────────── */
const fileInput    = document.getElementById('imageFileInput');
const urlInput     = document.getElementById('imageUrlInput');
const imgPreview   = document.getElementById('imgPreview');
const imgDropzone  = document.getElementById('imgDropzone');

function setCoverPreview(src) {
  if (!src) { clearCoverImg(); return; }
  imgPreview.innerHTML = `<img src="${src}" alt=""><button type="button" class="img-rm" onclick="clearCoverImg()">×</button>`;
  imgPreview.classList.add('has-img');
}

window.clearCoverImg = function () {
  imgPreview.innerHTML = '';
  imgPreview.classList.remove('has-img');
  urlInput.value = '';
  fileInput.value = '';
};

urlInput?.addEventListener('input', function () { setCoverPreview(this.value.trim()); });

fileInput?.addEventListener('change', function () {
  const f = this.files?.[0]; if (!f) return;
  const r = new FileReader(); r.onload = e => setCoverPreview(e.target.result); r.readAsDataURL(f);
});

/* sidebar dropzone drag & drop */
['dragenter','dragover'].forEach(ev => imgDropzone?.addEventListener(ev, e => {
  e.preventDefault(); imgDropzone.classList.add('dz-over');
}));
['dragleave','drop'].forEach(ev => imgDropzone?.addEventListener(ev, () => imgDropzone.classList.remove('dz-over')));
imgDropzone?.addEventListener('drop', e => {
  e.preventDefault();
  const f = e.dataTransfer?.files?.[0]; if (!f?.type.startsWith('image/')) return;
  const dt = new DataTransfer(); dt.items.add(f); fileInput.files = dt.files;
  const r = new FileReader(); r.onload = ev => setCoverPreview(ev.target.result); r.readAsDataURL(f);
});

/* ── word count ───────────────────────────────────────── */
function updateWordCount() {
  const el = document.getElementById('medEditor'); if (!el) return;
  const w  = (el.innerText.trim().match(/\S+/g)||[]).length;
  document.getElementById('wordCount').textContent = w.toLocaleString() + ' words';
  document.getElementById('readTime').textContent  = '~' + Math.max(1,Math.round(w/200)) + ' min read';
}
setInterval(updateWordCount, 2500);
document.addEventListener('medEditorInput', updateWordCount);

/* ── auto-save status ─────────────────────────────────── */
const saveDot   = document.getElementById('saveDot');
const saveLabel = document.getElementById('saveLabel');
document.addEventListener('medSaving', () => {
  saveDot.classList.add('saving');
  saveLabel.textContent = 'saving…';
  saveLabel.style.color = '#f59e0b';
});
document.addEventListener('medSaved', () => {
  saveDot.classList.remove('saving');
  saveLabel.textContent = 'saved ' + new Date().toLocaleTimeString([],{hour:'2-digit',minute:'2-digit'});
  saveLabel.style.color = '#22c55e';
  setTimeout(() => { saveLabel.textContent = 'auto-save on'; saveLabel.style.color = 'var(--mid)'; }, 3000);
});
</script>
</body>
</html>