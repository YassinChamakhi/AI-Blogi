-- ─────────────────────────────────────────────────────────
--  DevBlog CMS — Database Setup (optional, auto-runs via PHP)
-- ─────────────────────────────────────────────────────────

CREATE DATABASE IF NOT EXISTS blog_cms CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE blog_cms;

-- Tables are created automatically by db.php on first run.
-- Use this file only if you prefer to set up manually.

CREATE TABLE IF NOT EXISTS users (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  full_name  VARCHAR(100) NOT NULL,
  email      VARCHAR(150) NOT NULL UNIQUE,
  password   VARCHAR(255) NOT NULL,
  role       ENUM('admin','user') NOT NULL DEFAULT 'user',
  status     ENUM('active','pending','disabled') NOT NULL DEFAULT 'pending',
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS posts (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    title      VARCHAR(255) NOT NULL,
    slug       VARCHAR(255) NOT NULL UNIQUE,
    excerpt    TEXT,
    content    LONGTEXT NOT NULL,
    image      VARCHAR(255),
    category   VARCHAR(100),
    author_id  INT,
    views      INT DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (author_id) REFERENCES users(id)
);

CREATE TABLE IF NOT EXISTS comments (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    post_id    INT NOT NULL,
    name       VARCHAR(100) NOT NULL,
    email      VARCHAR(150) NOT NULL,
    message    TEXT NOT NULL,
    approved   TINYINT(1) DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS favorites (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  user_id    INT NOT NULL,
  post_id    INT NOT NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY unique_favorite (user_id, post_id),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS post_views (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  post_id    INT NOT NULL,
  user_id    INT NULL,
  session_id VARCHAR(128) NOT NULL,
  ip_address VARCHAR(45) NULL,
  viewed_at  DATETIME DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY unique_view_user (post_id, user_id),
  UNIQUE KEY unique_view_session (post_id, session_id),
  FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE
);

-- Sample data
INSERT INTO users (id,full_name, email, password, role, status) VALUES
  (1,'Admin', 'admin@example.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin', 'active'); -- password: password

INSERT INTO posts (title, slug, excerpt, content, category, author_id) VALUES
  ('Welcome to DevBlog', 'welcome-to-devblog',
   'This is your first post on DevBlog, a clean PHP CMS.',
   'Welcome to DevBlog! This is a full CMS built with PHP, MySQL, HTML, CSS and JavaScript.\n\nEdit or delete this post from the admin panel at /login.php.',
   'General', 1),
  ('Getting Started with PHP', 'getting-started-with-php',
   'PHP is a powerful server-side scripting language perfect for web development.',
   'PHP (Hypertext Preprocessor) is one of the most popular server-side scripting languages.\n\nIn this article we cover the basics of PHP syntax, variables, and functions.',
   'Technology', 1),
  ('CSS Tips & Tricks', 'css-tips-and-tricks',
   'Level up your CSS with these professional tips and modern techniques.',
   'Modern CSS has evolved dramatically. Custom properties, Grid, Flexbox, and container queries give us powerful tools.\n\nHere are some tips to write cleaner, more maintainable stylesheets.',
   'Design', 1);
