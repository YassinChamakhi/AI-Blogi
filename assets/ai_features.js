/* ─────────────────────────────────────────────────────────────
   assets/ai_features.js  —  All AI buttons for the post editor
   Loaded at the bottom of admin/create.php
   ───────────────────────────────────────────────────────────── */
(function () {
  'use strict';

  const ENDPOINT = 'ai.php';

  /* ── Content accessors ──────────────────────────────────── */
  function getContent() {
    // Try the hidden input that editor.js syncs to on submit,
    // fall back to reading the editor DOM directly
    const hidden = document.getElementById('contentData');
    if (hidden && hidden.value.trim()) return hidden.value;
    const editor = document.getElementById('medEditor');
    return editor ? editor.innerHTML : '';
  }
  function getTitle()    { return (document.getElementById('titleInput')?.value   || '').trim(); }
  function getCategory() { return (document.getElementById('catInput')?.value     || '').trim(); }
  function getExcerptEl(){ return document.querySelector('textarea[name="excerpt"]'); }

  /* ── POST to ai.php ─────────────────────────────────────── */
  async function aiPost(action, data) {
    const body = new FormData();
    body.append('action', action);
    for (const [k, v] of Object.entries(data)) body.append(k, v);
    const res = await fetch(ENDPOINT, { method: 'POST', body });
    if (!res.ok) throw new Error('Server error ' + res.status);
    return res.json();
  }

  /* ── Loading state on buttons ───────────────────────────── */
  function btnLoad(btn) {
    btn.dataset.orig = btn.innerHTML;
    btn.innerHTML    = '<span class="ai-spin"></span> Working…';
    btn.disabled     = true;
  }
  function btnReset(btn) {
    btn.innerHTML = btn.dataset.orig;
    btn.disabled  = false;
  }

  /* ── Toast notifications ────────────────────────────────── */
  function toast(msg, type = 'info') {
    let rack = document.getElementById('ai-toast-rack');
    if (!rack) {
      rack = document.createElement('div');
      rack.id = 'ai-toast-rack';
      Object.assign(rack.style, {
        position:'fixed', bottom:'1.5rem', right:'1.5rem',
        zIndex:'9999', display:'flex', flexDirection:'column', gap:'8px'
      });
      document.body.appendChild(rack);
    }
    const colors = {
      success: { bg:'#f0fdf4', border:'#86efac', color:'#166534' },
      error:   { bg:'#fef2f2', border:'#fca5a5', color:'#991b1b' },
      warn:    { bg:'#fffbeb', border:'#fcd34d', color:'#92400e' },
      info:    { bg:'#eff6ff', border:'#93c5fd', color:'#1e40af' },
    };
    const c = colors[type] || colors.info;
    const el = document.createElement('div');
    Object.assign(el.style, {
      background: c.bg, border: '1px solid ' + c.border, color: c.color,
      padding: '.65rem 1rem', borderRadius: '10px', fontSize: '13px',
      boxShadow: '0 4px 12px rgba(0,0,0,.08)', opacity:'0',
      transition: 'opacity .2s, transform .2s', transform: 'translateY(6px)',
      maxWidth: '300px', lineHeight:'1.45'
    });
    el.textContent = msg;
    rack.appendChild(el);
    requestAnimationFrame(() => {
      el.style.opacity   = '1';
      el.style.transform = 'translateY(0)';
    });
    setTimeout(() => {
      el.style.opacity   = '0';
      el.style.transform = 'translateY(6px)';
      setTimeout(() => el.remove(), 250);
    }, type === 'info' ? 4000 : 3000);
  }

  /* ══════════════════════════════════════════════════════════
     FEATURE 1 — Title Generator
     ══════════════════════════════════════════════════════════ */
  function initTitleGen() {
    const btn  = document.getElementById('ai-title-btn');
    const menu = document.getElementById('ai-title-menu');
    const status = document.getElementById('ai-title-status');
    if (!btn || !menu) return;

    btn.addEventListener('click', async () => {
      const content = getContent() || getExcerptEl()?.value || getTitle();
      if (!content.trim()) {
        toast('Write some content or an excerpt first', 'warn'); return;
      }
      if (status) { status.style.display = 'none'; status.textContent = ''; }
      btnLoad(btn);
      try {
        const titles = await aiPost('titles', { content });
        if (titles.error) {
          const detail = titles.raw ? ` (raw: ${String(titles.raw).slice(0, 200)})` : '';
          throw new Error(titles.error + detail);
        }
        if (!Array.isArray(titles) || !titles.length) throw new Error('No titles returned');

        menu.innerHTML = '';
        titles.forEach(t => {
          const item = document.createElement('div');
          item.className   = 'ai-menu-item';
          item.textContent = t;
          item.addEventListener('click', () => {
            document.getElementById('titleInput').value = t;
            document.getElementById('titleInput').dispatchEvent(new Event('input'));
            menu.classList.remove('open');
            toast('Title applied ✓', 'success');
          });
          menu.appendChild(item);
        });
        menu.classList.add('open');
        if (status) { status.style.display = 'none'; status.textContent = ''; }
      } catch (e) {
        const msg = 'Title generation failed: ' + e.message;
        toast(msg, 'error');
        if (status) {
          status.textContent = msg;
          status.style.display = 'block';
          status.style.color = '#b91c1c';
        }
      } finally {
        btnReset(btn);
      }
    });

    document.addEventListener('click', e => {
      if (!btn.contains(e.target) && !menu.contains(e.target)) menu.classList.remove('open');
    });
  }

  /* ══════════════════════════════════════════════════════════
     FEATURE 2 — Excerpt / Summary Generator
     ══════════════════════════════════════════════════════════ */
  function initSummary() {
    const btn = document.getElementById('ai-summary-btn');
    if (!btn) return;

    btn.addEventListener('click', async () => {
      const content = getContent();
      if (!content.trim()) { toast('Write some content first', 'warn'); return; }

      btnLoad(btn);
      try {
        const data = await aiPost('summary', { content });
        if (data.error) throw new Error(data.error);
        const ta = getExcerptEl();
        if (ta) { ta.value = data.summary; ta.dispatchEvent(new Event('input')); }
        toast('Excerpt generated ✓', 'success');
      } catch (e) {
        toast('Summary failed: ' + e.message, 'error');
      } finally {
        btnReset(btn);
      }
    });
  }

  /* ══════════════════════════════════════════════════════════
     FEATURE 3 — Grammar Corrector
     ══════════════════════════════════════════════════════════ */
  function initGrammar() {
    const btn = document.getElementById('ai-grammar-btn');
    if (!btn) return;

    btn.addEventListener('click', async () => {
      const sel  = window.getSelection();
      const text = sel?.toString().trim();

      if (!text) {
        toast('Select the text you want to fix first', 'warn'); return;
      }
      btnLoad(btn);
      try {
        const data = await aiPost('grammar', { content: text });
        if (data.error) throw new Error(data.error);

        // Replace the selected text in the editor with the corrected version
        if (sel.rangeCount) {
          const range = sel.getRangeAt(0);
          range.deleteContents();
          range.insertNode(document.createTextNode(data.corrected));
          sel.removeAllRanges();
        }
        toast('Grammar fixed ✓', 'success');
      } catch (e) {
        toast('Grammar fix failed: ' + e.message, 'error');
      } finally {
        btnReset(btn);
      }
    });
  }

  /* ══════════════════════════════════════════════════════════
     FEATURE 4 — AI Cover Image Generator
     ══════════════════════════════════════════════════════════ */
  function initImageGen() {
    const btn = document.getElementById('ai-image-btn');
    if (!btn) return;

    btn.addEventListener('click', async () => {
      const title = getTitle();
      if (!title) { toast('Enter a post title first', 'warn'); return; }

      btnLoad(btn);
      toast('Generating image — takes ~15 seconds…', 'info');

      try {
        const data = await aiPost('image', { title, category: getCategory() });
        if (data.error) throw new Error(data.error);

        // Re-use the existing preview mechanism already in create.php
        const urlInput = document.getElementById('imageUrlInput');
        if (urlInput) {
          urlInput.value = data.url;
          urlInput.dispatchEvent(new Event('input'));
        }
        toast('Image generated ✓', 'success');
      } catch (e) {
        toast('Image generation failed: ' + e.message, 'error');
      } finally {
        btnReset(btn);
      }
    });
  }

  /* ── Boot ───────────────────────────────────────────────── */
  function boot() {
    initTitleGen();
    initSummary();
    initGrammar();
    initImageGen();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }

})();