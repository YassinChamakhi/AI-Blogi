# 🤖 AI Blogi

AI Blogi is a modern Blog/CMS built with **PHP, MySQL, HTML, CSS & JavaScript**, enhanced with AI helpers for faster writing and editing.

---

## 🗂️ File Structure

```
blog-cms/
├── index.php          ← Public homepage (posts list)
├── post.php           ← Single post + comments
├── login.php          ← Admin login
├── logout.php         ← Logout
├── db.php             ← DB connection + helpers
├── setup.sql          ← Optional: manual DB setup
├── includes/
│   └── navbar.php      ← Shared site navbar
├── admin/
│   ├── index.php      ← Dashboard (stats, posts table)
│   ├── create.php     ← Create & edit posts
│   └── edit.php       ← Redirect to create.php?id=X
└── assets/
    ├── style.css      ← Main public styles
    ├── admin.css      ← Admin-only styles
    ├── script.js      ← JS (search, reading bar, animations, share)
    └── ai_features.js ← JS (AI helpers)
└── uploads/            ← Uploaded images
```

---

## ⚙️ Setup (5 minutes)

### 1. Requirements
- PHP 8.0+
- MySQL 5.7+ or MariaDB 10+
- A local server: **XAMPP**, **Laragon**, **MAMP**, or **WAMP**

### 2. Place files
Copy the `blog-cms/` folder into your server's root:
- XAMPP → `C:/xampp/htdocs/blog-cms/`
- Laragon → `C:/laragon/www/blog-cms/`
- Linux → `/var/www/html/blog-cms/`

### 3. Create the database
Open **phpMyAdmin** → create a database named `blog_cms`.

Or run in MySQL:
```sql
CREATE DATABASE blog_cms CHARACTER SET utf8mb4;
```

### 4. Configure connection
Open `db.php` and edit:
```php
define('DB_HOST', 'localhost');
define('DB_NAME', 'blog_cms');
define('DB_USER', 'root');
define('DB_PASS', '');
```

### 5. Open in browser
```
http://localhost/blog-cms/
```

Tables are created **automatically** on first visit.
The default admin account is also created automatically:

| Field    | Value      |
|----------|-----------|
| Username | `admin`   |
| Password | `admin123` |

> ⚠️ Change the password after your first login!

---

## ✨ Features

### Public side
- ✅ Homepage with paginated post grid
- ✅ Hero section for latest post
- ✅ Single post page with reading progress bar
- ✅ Live comments + comment form
- ✅ Related posts
- ✅ Category filtering
- ✅ Search (title + excerpt)
- ✅ Social share buttons (Twitter / LinkedIn / Copy link)
- ✅ Responsive on all screen sizes

### Admin side
- ✅ Secure login with hashed passwords (bcrypt)
- ✅ Dashboard with stats (posts, views, comments)
- ✅ Create, edit, delete posts
- ✅ Auto slug generation from title
- ✅ Image URL preview
- ✅ Simple editor toolbar (bold, italic, H2, link, code, quote)
- ✅ Comment deletion

### AI features
- ✅ AI title suggestions
- ✅ AI excerpt generation
- ✅ AI content assist inside the editor
- ✅ One-click prompts for tone, clarity, and expansion

---

## 🛡️ Security
- Passwords hashed with `password_hash()` / `password_verify()`
- All DB queries use **PDO prepared statements** (no SQL injection)
- Output escaped with `htmlspecialchars()` (no XSS)
- Session-based auth with `requireLogin()` guard

---

## 🚀 What to add next
- Image upload (not just URL)
- Tags (many-to-many)
- User management (multiple admins)
- RSS feed (`/feed.php`)
- SEO meta tags per post
- Dark mode toggle

---

## 🧠 About AI Blogi
AI Blogi focuses on a clean writing experience with smart AI helpers that accelerate drafting, summarizing, and polishing posts while keeping full control in the editor.
