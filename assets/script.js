/* ═══════════════════════════════════════════════════════
   DevBlog — Main JavaScript
   ═══════════════════════════════════════════════════════ */

document.addEventListener('DOMContentLoaded', () => {

  // ── Search toggle ────────────────────────────────────
  const searchToggle = document.getElementById('searchToggle');
  const searchBar    = document.getElementById('searchBar');

  searchToggle?.addEventListener('click', () => {
    searchBar.classList.toggle('open');
    if (searchBar.classList.contains('open')) {
      searchBar.querySelector('input')?.focus();
    }
  });

  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') searchBar?.classList.remove('open');
    if ((e.metaKey || e.ctrlKey) && e.key === 'k') {
      e.preventDefault();
      searchToggle?.click();
    }
  });

  // ── Reading progress bar ─────────────────────────────
  const progress  = document.getElementById('readingProgress');
  const content   = document.getElementById('postContent');

  if (progress && content) {
    const updateProgress = () => {
      const rect    = content.getBoundingClientRect();
      const total   = content.offsetHeight;
      const scrolled = Math.max(0, -rect.top);
      const pct     = Math.min(100, (scrolled / total) * 100);
      progress.style.width = pct + '%';
    };
    window.addEventListener('scroll', updateProgress, { passive: true });
    updateProgress();
  }

  // ── Scroll-reveal cards ──────────────────────────────
  const observer = new IntersectionObserver((entries) => {
    entries.forEach(entry => {
      if (entry.isIntersecting) {
        entry.target.style.opacity = '1';
        entry.target.style.transform = 'translateY(0)';
        observer.unobserve(entry.target);
      }
    });
  }, { threshold: 0.08 });

  document.querySelectorAll('[data-aos]').forEach((el, i) => {
    el.style.opacity = '0';
    el.style.transform = 'translateY(28px)';
    el.style.transition = `opacity .5s ease ${i * 0.07}s, transform .5s ease ${i * 0.07}s`;
    observer.observe(el);
  });

  // ── Comment form live validation ─────────────────────
  const commentForm = document.getElementById('commentForm');
  if (commentForm) {
    commentForm.addEventListener('submit', (e) => {
      const inputs  = commentForm.querySelectorAll('[required]');
      let   valid   = true;
      inputs.forEach(input => {
        if (!input.value.trim()) {
          input.style.borderColor = 'var(--accent)';
          valid = false;
        } else {
          input.style.borderColor = '';
        }
      });
      if (!valid) {
        e.preventDefault();
        commentForm.querySelector('[required]:invalid, [required]')?.focus();
      }
    });
  }

  // ── Smooth header hide/show on scroll ────────────────
  let lastScroll = 0;
  const header   = document.querySelector('.site-header');
  if (header) {
    window.addEventListener('scroll', () => {
      const cur = window.scrollY;
      if (cur > lastScroll && cur > 100) {
        header.style.transform = 'translateY(-100%)';
      } else {
        header.style.transform = '';
      }
      lastScroll = cur;
    }, { passive: true });
    header.style.transition = 'transform .3s ease';
  }

  // ── Admin: auto-resize textareas ─────────────────────
  document.querySelectorAll('textarea').forEach(ta => {
    ta.addEventListener('input', function () {
      if (this.id === 'contentEditor') return; // skip large editor
      this.style.height = 'auto';
      this.style.height = this.scrollHeight + 'px';
    });
  });

});

// ── Share helpers (global) ────────────────────────────
function sharePost(platform) {
  const url   = encodeURIComponent(window.location.href);
  const title = encodeURIComponent(document.title);
  const urls  = {
    twitter:  `https://twitter.com/intent/tweet?url=${url}&text=${title}`,
    linkedin: `https://www.linkedin.com/sharing/share-offsite/?url=${url}`,
  };
  if (urls[platform]) window.open(urls[platform], '_blank', 'width=600,height=400');
}

function copyLink() {
  navigator.clipboard.writeText(window.location.href).then(() => {
    const btn = document.getElementById('copyLink');
    if (btn) {
      btn.textContent = '✓';
      btn.style.background = 'var(--accent)';
      btn.style.color = '#fff';
      setTimeout(() => {
        btn.textContent = '⎘';
        btn.style.background = '';
        btn.style.color = '';
      }, 2000);
    }
  });
}
