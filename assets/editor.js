/* ═══════════════════════════════════════════════════════════
   BLOGI  —  Rich-Text Editor  v3
   ═══════════════════════════════════════════════════════════

   ✦ Bubble toolbar   — accurate position (fixed relative to selection)
   ✦ Drag handles     — pure mouse-event reorder (no HTML5 drag API bugs)
   ✦ Image modal      — popup with blank drop-zone → preview → insert
   ✦ Side + menu      — YouTube · Code · Heading · Divider
   ✦ Auto-save        — localStorage every 30 s

   Expects:  <div id="blockEditor"></div>
             <input type="hidden" id="contentData">
   ═══════════════════════════════════════════════════════════ */

(function () {
'use strict';

/* ─────────────────────────────────────────────────────────
   TINY HELPERS
───────────────────────────────────────────────────────── */
const $  = id  => document.getElementById(id);
const eh = s   => String(s||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
const ea = s   => String(s||'').replace(/"/g,'&quot;');
const fe = n   => document.dispatchEvent(new Event(n));      // fire event

/* ─────────────────────────────────────────────────────────
   STATE
───────────────────────────────────────────────────────── */
let editorMount, hiddenInput;

// Drag-reorder state (pure mouse, not HTML5 drag API)
let drag = {
  active : false,
  src    : null,   // element being dragged
  marker : null,   // thin line showing drop target
  startY : 0,
  hovered: null,   // block under grip cursor
};

// Image modal state
let imgModal = {
  resolveFile : null,  // callback when user confirms
  pendingSrc  : null,  // data-url or remote url chosen in modal
  pendingFile : null,  // File object if chosen by file input
};

// Code modal state
let codeModal = {
  open: false,
};

// Video modal state
let videoModal = {
  open: false,
};

let lastRange = null;

/* ─────────────────────────────────────────────────────────
   BOOT
───────────────────────────────────────────────────────── */
document.addEventListener('DOMContentLoaded', () => {
  editorMount = $('blockEditor');
  hiddenInput = $('contentData');
  if (!editorMount || !hiddenInput) return;

  injectStyles();
  buildDOM();
  buildModal();
  buildCodeModal();
  buildVideoModal();
  loadContent();
  wireEvents();
  setupSubmit();
  setupAutoSave();
  setupBlockObservers();
});

/* ─────────────────────────────────────────────────────────
   BUILD EDITOR DOM
───────────────────────────────────────────────────────── */
function buildDOM() {
  editorMount.innerHTML = `
    <div class="ed-root" id="edRoot">

      <!-- ① Drag handle — follows cursor over blocks -->
      <div class="ed-grip" id="edGrip" title="Drag to reorder">
        <svg width="10" height="14" viewBox="0 0 10 14" fill="currentColor">
          <circle cx="2.5" cy="2"  r="1.6"/>
          <circle cx="7.5" cy="2"  r="1.6"/>
          <circle cx="2.5" cy="7"  r="1.6"/>
          <circle cx="7.5" cy="7"  r="1.6"/>
          <circle cx="2.5" cy="12" r="1.6"/>
          <circle cx="7.5" cy="12" r="1.6"/>
        </svg>
      </div>

      <!-- ② Drop-position marker line (shown while dragging) -->
      <div class="ed-marker" id="edMarker"></div>

      <!-- ③ Side + button (shows on empty lines) -->
      <div class="ed-side" id="edSide">
        <button class="ed-plus" id="edPlus" type="button" title="Add block">
          <svg class="ed-plus-icon" width="16" height="16" viewBox="0 0 24 24"
               fill="none" stroke="currentColor" stroke-width="2.5">
            <line x1="12" y1="5" x2="12" y2="19"/>
            <line x1="5"  y1="12" x2="19" y2="12"/>
          </svg>
        </button>
        <div class="ed-actions" id="edActions">
          <button class="ed-ac" id="acImg"  type="button" title="Image">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9">
              <rect x="3" y="3" width="18" height="18" rx="2"/>
              <circle cx="8.5" cy="8.5" r="1.5"/>
              <polyline points="21 15 16 10 5 21"/>
            </svg>
          </button>
          <button class="ed-ac" id="acYt"   type="button" title="YouTube">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9">
              <rect x="2" y="5" width="20" height="14" rx="2"/>
              <path d="M10 9l5 3-5 3V9z" fill="currentColor" stroke="none"/>
            </svg>
          </button>
          <button class="ed-ac" id="acCode" type="button" title="Code block">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
              <polyline points="16 18 22 12 16 6"/><polyline points="8 6 2 12 8 18"/>
            </svg>
          </button>
          <button class="ed-ac" id="acH2"   type="button" title="Heading">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3">
              <path d="M4 6v12M20 6v12M4 12h16"/>
            </svg>
          </button>
          <button class="ed-ac" id="acHr"   type="button" title="Divider">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3">
              <line x1="3" y1="12" x2="21" y2="12"/>
            </svg>
          </button>
        </div>
      </div>

      <!-- ④ Bubble formatting toolbar -->
      <div class="ed-bubble" id="edBubble" style="display:none;">
        <button class="bbl" id="bB"     type="button"><b>B</b></button>
        <button class="bbl" id="bI"     type="button"><i>i</i></button>
        <button class="bbl" id="bLink"  type="button">
          <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3">
            <path d="M10 13a5 5 0 007.54.54l3-3a5 5 0 00-7.07-7.07l-1.72 1.71"/>
            <path d="M14 11a5 5 0 00-7.54-.54l-3 3a5 5 0 007.07 7.07l1.71-1.71"/>
          </svg>
        </button>
        <span class="bbl-sep"></span>
        <button class="bbl bbl-sm" id="bH2"    type="button">H2</button>
        <button class="bbl bbl-sm" id="bH3"    type="button">H3</button>
        <button class="bbl" id="bQuote"  type="button">
          <svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor">
            <path d="M3 21c3 0 7-1 7-8V5c0-1.25-.756-2.017-2-2H4c-1.25 0-2 .75-2 1.972V11c0 1.25.75 2 2 2 1 0 1 0 1 1v1c0 1-1 2-2 2s-1 .008-1 1.031V20c0 1 0 1 1 1z"/>
            <path d="M15 21c3 0 7-1 7-8V5c0-1.25-.757-2.017-2-2h-4c-1.25 0-2 .75-2 1.972V11c0 1.25.75 2 2 2h.75c0 2.25.25 4-2.75 4v3c0 1 0 1 1 1z"/>
          </svg>
        </button>
        <span class="bbl-sep"></span>
        <button class="bbl bbl-xs" id="bX" type="button" title="Clear formatting">✕</button>
      </div>

      <!-- ⑤ Writing surface -->
      <div class="ed-surface" id="medEditor"
           contenteditable="true"
           data-placeholder="Begin writing your post…"></div>

    </div>`;
}

/* ─────────────────────────────────────────────────────────
   IMAGE INSERTION MODAL
───────────────────────────────────────────────────────── */
function buildModal() {
  const m = document.createElement('div');
  m.id = 'imgModal';
  m.className = 'img-modal';
  m.innerHTML = `
    <div class="img-modal-backdrop" id="imgModalBackdrop"></div>
    <div class="img-modal-box" role="dialog" aria-modal="true" aria-label="Insert image">

      <div class="img-modal-head">
        <span class="img-modal-title">Insert Image</span>
        <button class="img-modal-close" id="imgModalClose" type="button">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
            <line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>
          </svg>
        </button>
      </div>

      <!-- Drop zone / preview -->
      <div class="img-modal-drop" id="imgModalDrop">
        <!-- empty state -->
        <div class="imd-empty" id="imdEmpty">
          <input type="file" id="imdFileInput" accept="image/png,image/jpeg,image/gif,image/webp">
          <div class="imd-icon">
            <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6">
              <rect x="3" y="3" width="18" height="18" rx="3"/>
              <circle cx="8.5" cy="8.5" r="1.5"/>
              <polyline points="21 15 16 10 5 21"/>
            </svg>
          </div>
          <p class="imd-label"><strong>Drop an image here</strong><br>or click to browse your files</p>
          <span class="imd-sub">JPG · PNG · GIF · WEBP</span>
        </div>
        <!-- filled state -->
        <div class="imd-filled" id="imdFilled" style="display:none">
          <img id="imdPreviewImg" src="" alt="preview">
          <button class="imd-clear" id="imdClear" type="button">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
              <line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>
            </svg>
            Change image
          </button>
        </div>
        <!-- drag-over highlight -->
        <div class="imd-over-label">
          <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
            <polyline points="16 16 12 12 8 16"/><line x1="12" y1="12" x2="12" y2="21"/>
            <path d="M20.39 18.39A5 5 0 0018 9h-1.26A8 8 0 103 16.3"/>
          </svg>
          <span>Drop to use this image</span>
        </div>
      </div>

      <!-- URL input row -->
      <div class="img-modal-url-row">
        <span class="img-modal-url-label">Or paste URL</span>
        <input type="url" id="imdUrlInput" class="img-modal-url-input" placeholder="https://example.com/photo.jpg">
        <button type="button" class="img-modal-url-btn" id="imdUrlLoad">Load</button>
      </div>

      <!-- Caption -->
      <div class="img-modal-caption-row">
        <label class="img-modal-caption-label" for="imdCaption">Caption <span>(optional)</span></label>
        <input type="text" id="imdCaption" class="img-modal-caption-input" placeholder="Describe this image…">
      </div>

      <!-- Footer -->
      <div class="img-modal-footer">
        <button type="button" class="img-modal-cancel" id="imgModalCancel">Cancel</button>
        <button type="button" class="img-modal-insert" id="imgModalInsert" disabled>
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3">
            <polyline points="20 6 9 17 4 12"/>
          </svg>
          Insert Image
        </button>
      </div>
    </div>`;
  document.body.appendChild(m);
  wireModal();
}

function buildCodeModal() {
  const m = document.createElement('div');
  m.id = 'codeModal';
  m.className = 'code-modal';
  m.innerHTML = `
    <div class="code-modal-backdrop" id="codeModalBackdrop"></div>
    <div class="code-modal-box" role="dialog" aria-modal="true" aria-label="Insert code block">
      <div class="code-modal-head">
        <span class="code-modal-title">Insert Code Block</span>
        <button class="code-modal-close" id="codeModalClose" type="button">✕</button>
      </div>
      <div class="code-modal-body">
        <div class="code-chip-row" id="codeChipRow">
          <button type="button" class="code-chip" data-lang="javascript">JavaScript</button>
          <button type="button" class="code-chip" data-lang="python">Python</button>
          <button type="button" class="code-chip" data-lang="php">PHP</button>
          <button type="button" class="code-chip" data-lang="html">HTML</button>
          <button type="button" class="code-chip" data-lang="css">CSS</button>
          <button type="button" class="code-chip" data-lang="sql">SQL</button>
          <button type="button" class="code-chip" data-lang="bash">Bash</button>
          <button type="button" class="code-chip" data-lang="json">JSON</button>
          <button type="button" class="code-chip" data-lang="typescript">TypeScript</button>
          <button type="button" class="code-chip" data-lang="c">C</button>
        </div>
        <div class="code-custom-row">
          <input type="text" id="codeCustomInput" placeholder="Custom language (e.g. go, rust)">
          <button type="button" class="code-custom-btn" id="codeCustomInsert">Insert</button>
        </div>
      </div>
    </div>`;
  document.body.appendChild(m);
  wireCodeModal();
}

function buildVideoModal() {
  const m = document.createElement('div');
  m.id = 'videoModal';
  m.className = 'video-modal';
  m.innerHTML = `
    <div class="video-modal-backdrop" id="videoModalBackdrop"></div>
    <div class="video-modal-box" role="dialog" aria-modal="true" aria-label="Insert video">
      <div class="video-modal-head">
        <span class="video-modal-title">Insert Video</span>
        <button class="video-modal-close" id="videoModalClose" type="button">✕</button>
      </div>
      <div class="video-modal-body">
        <label class="video-modal-label" for="videoUrlInput">Paste URL</label>
        <input type="url" id="videoUrlInput" class="video-modal-input" placeholder="YouTube, Vimeo, or direct .mp4 URL">
        <div class="video-modal-actions">
          <button type="button" class="video-modal-btn" id="videoInsertBtn">Insert Video</button>
        </div>
        <div class="video-modal-hint">Supports YouTube/Vimeo links or direct video URLs (.mp4/.webm/.ogg).</div>
      </div>
    </div>`;
  document.body.appendChild(m);
  wireVideoModal();
}

function wireVideoModal() {
  const modal    = $('videoModal');
  const backdrop = $('videoModalBackdrop');
  const closeBtn = $('videoModalClose');
  const input    = $('videoUrlInput');
  const insert   = $('videoInsertBtn');

  function closeModal() {
    modal.classList.remove('open');
    videoModal.open = false;
    input.value = '';
  }

  backdrop.addEventListener('click', closeModal);
  closeBtn.addEventListener('click', closeModal);
  document.addEventListener('keydown', e => {
    if (e.key === 'Escape' && modal.classList.contains('open')) closeModal();
  });

  insert.addEventListener('click', () => {
    const url = (input.value || '').trim();
    if (!url) return;
    closeModal();
    insertVideoFromUrl(url);
  });

  input.addEventListener('keydown', e => {
    if (e.key === 'Enter') {
      e.preventDefault();
      insert.click();
    }
  });
}

function openVideoModal() {
  const modal = $('videoModal');
  if (!modal) return;
  saveSelection();
  modal.classList.add('open');
  videoModal.open = true;
  $('videoUrlInput')?.focus();
}

function wireCodeModal() {
  const modal    = $('codeModal');
  const backdrop = $('codeModalBackdrop');
  const closeBtn = $('codeModalClose');
  const chipRow  = $('codeChipRow');
  const custom   = $('codeCustomInput');
  const insert   = $('codeCustomInsert');

  function closeModal() {
    modal.classList.remove('open');
    codeModal.open = false;
  }

  backdrop.addEventListener('click', closeModal);
  closeBtn.addEventListener('click', closeModal);
  document.addEventListener('keydown', e => {
    if (e.key === 'Escape' && modal.classList.contains('open')) closeModal();
  });

  chipRow.addEventListener('click', e => {
    const btn = e.target.closest('.code-chip');
    if (!btn) return;
    closeModal();
    insertCodeWithLang(btn.dataset.lang || 'text');
  });

  insert.addEventListener('click', () => {
    const lang = (custom.value || 'text').trim();
    closeModal();
    insertCodeWithLang(lang || 'text');
  });

  custom.addEventListener('keydown', e => {
    if (e.key === 'Enter') {
      e.preventDefault();
      insert.click();
    }
  });
}

function openCodeModal() {
  const modal = $('codeModal');
  if (!modal) return;
  saveSelection();
  modal.classList.add('open');
  codeModal.open = true;
  $('codeCustomInput')?.focus();
}

function wireModal() {
  const modal    = $('imgModal');
  const backdrop = $('imgModalBackdrop');
  const drop     = $('imgModalDrop');
  const empty    = $('imdEmpty');
  const filled   = $('imdFilled');
  const fileInp  = $('imdFileInput');
  const preview  = $('imdPreviewImg');
  const clearBtn = $('imdClear');
  const urlInp   = $('imdUrlInput');
  const urlLoad  = $('imdUrlLoad');
  const caption  = $('imdCaption');
  const insert   = $('imgModalInsert');

  function closeModal() {
    modal.classList.remove('open');
    clearModalState();
  }

  function clearModalState() {
    empty.style.display   = '';
    filled.style.display  = 'none';
    drop.classList.remove('dz-over');
    preview.src           = '';
    urlInp.value          = '';
    caption.value         = '';
    insert.disabled       = true;
    imgModal.pendingSrc   = null;
    imgModal.pendingFile  = null;
    if (fileInp) fileInp.value = '';
  }

  function setSrc(src, file) {
    imgModal.pendingSrc  = src;
    imgModal.pendingFile = file || null;
    preview.src          = src;
    empty.style.display  = 'none';
    filled.style.display = '';
    insert.disabled      = false;
  }

  // Close triggers
  backdrop.addEventListener('click', closeModal);
  $('imgModalClose').addEventListener('click', closeModal);
  $('imgModalCancel').addEventListener('click', closeModal);
  document.addEventListener('keydown', e => { if (e.key === 'Escape' && modal.classList.contains('open')) closeModal(); });

  // File input change
  fileInp.addEventListener('change', () => {
    const f = fileInp.files?.[0]; if (!f) return;
    const r = new FileReader();
    r.onload = ev => setSrc(ev.target.result, f);
    r.readAsDataURL(f);
  });

  // Clear (change image)
  clearBtn.addEventListener('click', () => {
    clearModalState();
    fileInp.value = '';
  });

  // URL load button
  urlLoad.addEventListener('click', () => {
    const u = urlInp.value.trim();
    if (u) { imgModal.pendingFile = null; setSrc(u, null); }
  });
  urlInp.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); urlLoad.click(); } });

  // Drag & drop onto modal drop zone
  let dzCount = 0;
  drop.addEventListener('dragenter', e => { e.preventDefault(); dzCount++; drop.classList.add('dz-over'); });
  drop.addEventListener('dragleave', () => { dzCount = Math.max(0, dzCount-1); if (!dzCount) drop.classList.remove('dz-over'); });
  drop.addEventListener('dragover',  e => { e.preventDefault(); e.dataTransfer.dropEffect='copy'; });
  drop.addEventListener('drop', e => {
    e.preventDefault(); dzCount = 0; drop.classList.remove('dz-over');
    const f = e.dataTransfer?.files?.[0];
    if (!f?.type.startsWith('image/')) return;
    const r = new FileReader();
    r.onload = ev => setSrc(ev.target.result, f);
    r.readAsDataURL(f);
  });

  // Insert button
  insert.addEventListener('click', () => {
    const src     = imgModal.pendingSrc;
    const capText = caption.value.trim();
    const file    = imgModal.pendingFile;
    if (!src) return;
    closeModal();

    if (file) {
      // Upload file then insert
      const fd = new FormData();
      fd.append('image_file', file);
      fetch('../upload_inline.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
          if (d.url) doInsertImg(d.url, capText);
          else       showToast('Upload failed: ' + (d.error || 'unknown'));
        })
        .catch(() => showToast('Upload failed — check server'));
    } else {
      doInsertImg(src, capText);
    }
  });
}

function openImageModal() {
  saveSelection();
  $('imgModal').classList.add('open');
  // Restore focus to editor after modal closes
  $('imdUrlInput').focus();
}

function doInsertImg(src, cap) {
  const ed = $('medEditor'); if (ed) ed.focus();
  const capHtml = cap ? `<figcaption contenteditable="true">${eh(cap)}</figcaption>` : `<figcaption contenteditable="true"></figcaption>`;
  injectHtml(`<figure><img src="${ea(src)}" alt="${ea(cap)}"> ${capHtml}</figure><p><br></p>`);
}

/* ─────────────────────────────────────────────────────────
   CONTENT LOADING
───────────────────────────────────────────────────────── */
function loadContent() {
  const raw = hiddenInput.value.trim();
  const ed  = $('medEditor');
  if (!raw) { ed.innerHTML = '<p><br></p>'; return; }

  let html = raw;
  try {
    const parsed = JSON.parse(raw);
    if (Array.isArray(parsed)) html = parsed.map(jsonBlock).join('');
  } catch (_) { /* already HTML */ }

  ed.innerHTML = html || '<p><br></p>';
}

function jsonBlock(b) {
  switch (b.type) {
    case 'paragraph': return b.html || '<p><br></p>';
    case 'heading':   return `<h${b.level||2}>${b.text||''}</h${b.level||2}>`;
    case 'image':     return b.url ? `<figure><img src="${ea(b.url)}" alt="${ea(b.caption||'')}"><figcaption contenteditable="true">${eh(b.caption||'')}</figcaption></figure><p><br></p>` : '';
    case 'youtube':   return b.id ? `<div class="ed-yt"><iframe src="https://www.youtube.com/embed/${ea(b.id)}" frameborder="0" allowfullscreen></iframe></div><p><br></p>` : '';
    case 'code':      return `<pre><code class="language-${ea(b.lang||'')}">${eh(b.text||'')}</code></pre><p><br></p>`;
    case 'divider':   return '<hr><p><br></p>';
    default:          return b.html || '';
  }
}

/* ─────────────────────────────────────────────────────────
   WIRE ALL EVENTS
───────────────────────────────────────────────────────── */
function wireEvents() {
  const root    = $('edRoot');
  const ed      = $('medEditor');
  const side    = $('edSide');
  const plus    = $('edPlus');
  const actions = $('edActions');
  const grip    = $('edGrip');
  const bubble  = $('edBubble');
  const marker  = $('edMarker');

  let menuOpen = false;
  let lastSelNode = null, lastSelOff = 0;

  /* ─ ① Plus menu ─ */
  noBlur(plus, () => {
    menuOpen = !menuOpen;
    actions.classList.toggle('open', menuOpen);
    plus.classList.toggle('rotated', menuOpen);
    ed.focus();
  });

  const closeMenu = () => {
    menuOpen = false;
    actions.classList.remove('open');
    plus.classList.remove('rotated');
  };

  document.addEventListener('click', e => {
    if (!side.contains(e.target) && !grip.contains(e.target)) closeMenu();
  });

  /* ─ ② Insert actions ─ */
  noBlur($('acImg'),  () => { closeMenu(); openImageModal(); });
  noBlur($('acYt'),   () => { closeMenu(); openVideoModal(); });
  noBlur($('acCode'), () => { closeMenu(); openCodeModal(); });
  noBlur($('acH2'),   () => { closeMenu(); cmd('formatBlock','h2'); ed.focus(); });
  noBlur($('acHr'),   () => { closeMenu(); injectHtml('<hr><p><br></p>'); });

  /* ─ ③ Bubble buttons ─ */
  fmtBtn($('bB'),     () => cmd('bold'));
  fmtBtn($('bI'),     () => cmd('italic'));
  fmtBtn($('bH2'),    () => cmd('formatBlock','h2'));
  fmtBtn($('bH3'),    () => cmd('formatBlock','h3'));
  fmtBtn($('bQuote'), () => cmd('formatBlock','blockquote'));
  fmtBtn($('bX'),     () => { cmd('removeFormat'); cmd('formatBlock','p'); });

  const bLink = $('bLink');
  bLink.addEventListener('mousedown', e => e.preventDefault());
  bLink.addEventListener('click', () => {
    const url = prompt('URL (blank to remove link):');
    if (url === null) return;
    url ? cmd('createLink', url) : cmd('unlink');
  });

  /* ─ ④ Selection → bubble + side tool ─
     KEY FIX: position relative to scroll-adjusted root rect  */
  document.addEventListener('selectionchange', () => {
    // Don't interfere when user is typing in a code-block textarea
    if (document.activeElement?.classList?.contains('ec-ta')) { hideBubble(); return; }

    const sel = window.getSelection();
    if (!sel?.rangeCount) { hideBubble(); return; }

    const range = sel.getRangeAt(0);
    if (isInsideEditor(sel.anchorNode)) saveSelection(range);

    if (isInsideCodeBlock(sel.anchorNode)) {
      hideBubble();
      side.style.display = 'none';
      return;
    }

    // Reset side menu when cursor moves
    if (sel.anchorNode !== lastSelNode || sel.anchorOffset !== lastSelOff) {
      closeMenu();
      lastSelNode = sel.anchorNode;
      lastSelOff  = sel.anchorOffset;
    }

    /* BUBBLE: only when text is selected inside editor */
    if (!sel.isCollapsed && isInsideEditor(sel.anchorNode)) {
      positionBubble(range, root, bubble);
      return;
    }
    hideBubble();

    /* SIDE TOOL: on empty block-level nodes */
    let node = sel.anchorNode;
    while (node && node.parentNode !== ed) node = node.parentNode;

    if (node?.nodeType === 1 && !node.textContent.trim() && sel.isCollapsed) {
      const nr = node.getBoundingClientRect();
      const rr = root.getBoundingClientRect();
      side.style.top     = (nr.top - rr.top + nr.height / 2 - 14) + 'px';
      side.style.display = 'flex';
      grip.style.display = 'none';
    } else {
      side.style.display = 'none';
    }
  });

  function hideBubble() { bubble.style.display = 'none'; }

  function positionBubble(range, root, bubble) {
    /* Make bubble visible but offscreen first to measure its size */
    bubble.style.visibility = 'hidden';
    bubble.style.display    = 'flex';

    requestAnimationFrame(() => {
      const rng  = range.getBoundingClientRect();
      const rr   = root.getBoundingClientRect();

      /* Both rects are in viewport coordinates — subtract root's top-left
         to get position relative to .ed-root (which is position:relative) */
      const bW   = bubble.offsetWidth;
      const bH   = bubble.offsetHeight;
      const gap  = 10;

      let left = rng.left - rr.left + rng.width / 2 - bW / 2;
      let top  = rng.top  - rr.top  - bH - gap;

      // Clamp horizontally inside root
      const rootW = rr.width;
      left = Math.max(4, Math.min(left, rootW - bW - 4));

      // If no room above, flip below
      if (top < 4) top = rng.bottom - rr.top + gap;

      bubble.style.left       = left + 'px';
      bubble.style.top        = top  + 'px';
      bubble.style.visibility = 'visible';
    });
  }

  /* ─ ⑤ DRAG HANDLE — pure mouse events (reliable) ─ */

  // Show grip when hovering over blocks
  ed.addEventListener('mousemove', e => {
    if (drag.active) return;
    const blk = topChild(ed, e.target);
    if (!blk || !blk.textContent.trim()) {
      grip.style.display = 'none';
      drag.hovered = null;
      return;
    }
    drag.hovered = blk;
    const nr = blk.getBoundingClientRect();
    const rr = root.getBoundingClientRect();
    const cy = nr.top - rr.top + nr.height / 2;
    grip.style.top     = (cy - 12) + 'px';
    grip.style.display = 'flex';
    side.style.display = 'none';
  });

  ed.addEventListener('mouseleave', () => {
    if (!drag.active) { grip.style.display = 'none'; drag.hovered = null; }
  });

  // Start drag on grip mousedown
  grip.addEventListener('mousedown', e => {
    if (!drag.hovered) return;
    e.preventDefault();

    drag.active = true;
    drag.src    = drag.hovered;
    drag.startY = e.clientY;
    drag.src.classList.add('ed-dragging');
    grip.classList.add('ed-grip-active');

    document.addEventListener('mousemove', onDragMove);
    document.addEventListener('mouseup',   onDragEnd, { once: true });
  });

  function onDragMove(e) {
    if (!drag.active || !drag.src) return;
    e.preventDefault();

    // Find which block the pointer is over
    const el = document.elementFromPoint(e.clientX, e.clientY);
    const tgt = topChild(ed, el);

    // Hide marker first
    marker.style.display = 'none';

    if (!tgt || tgt === drag.src) return;

    if (drag.dropTarget && drag.dropTarget !== tgt) {
      drag.dropTarget.classList.remove('ed-drop-target');
    }

    const rr   = root.getBoundingClientRect();
    const tgtR = tgt.getBoundingClientRect();
    const midY = tgtR.top + tgtR.height / 2;

    // Show marker line above or below target
    const markerY = e.clientY < midY
      ? tgtR.top    - rr.top - 1
      : tgtR.bottom - rr.top + 1;

    marker.style.top     = markerY + 'px';
    marker.style.display = 'block';

    // Store target info for drop
    drag.dropTarget  = tgt;
    drag.dropBefore  = e.clientY < midY;
    drag.dropTarget.classList.add('ed-drop-target');
  }

  function onDragEnd() {
    if (!drag.active) return;
    document.removeEventListener('mousemove', onDragMove);

    marker.style.display = 'none';

    // Perform reorder
    if (drag.dropTarget) drag.dropTarget.classList.remove('ed-drop-target');
    if (drag.dropTarget && drag.src && drag.dropTarget !== drag.src) {
      if (drag.dropBefore) {
        ed.insertBefore(drag.src, drag.dropTarget);
      } else {
        ed.insertBefore(drag.src, drag.dropTarget.nextSibling);
      }
    }

    // Cleanup
    if (drag.src) drag.src.classList.remove('ed-dragging');
    grip.classList.remove('ed-grip-active');
    drag = { active: false, src: null, marker: null, startY: 0, hovered: null,
             dropTarget: null, dropBefore: true };
    drag.marker = marker;
  }

  // Patch back marker ref after reset
  drag.marker = marker;

  /* ─ ⑥ Enter key → always <p> ─ */
  ed.addEventListener('keydown', e => {
    // Code-block textareas handle their own keydown (Tab, Enter, etc.) with stopPropagation
    if (e.key === 'Enter') {
      setTimeout(() => { cmd('formatBlock','p'); fe('medEditorInput'); }, 0);
    }
  });

  ed.addEventListener('paste', e => {
    if (e.target.tagName === 'TEXTAREA') return; // let code-block textarea handle it
    const clip = e.clipboardData || window.clipboardData;
    const text = clip?.getData('text/plain');
    if (!text) return;
    e.preventDefault();
    const lines = text.replace(/\r\n/g, '\n').replace(/\r/g, '\n').split('\n');
    const html = lines.map(line => line.trim() ? `<p>${eh(line)}</p>` : '<p><br></p>').join('');
    injectHtml(html);
  });

  ed.addEventListener('input', () => {
    maybeOpenSlashMenu();
    fe('medEditorInput');
  });
}

/* ─────────────────────────────────────────────────────────
   INSERT HELPERS
───────────────────────────────────────────────────────── */
function insertYouTube() {
  const url = prompt('Paste YouTube URL:');
  if (!url) return;
  const id = ytId(url.trim());
  if (!id) { showToast('No YouTube video ID found in that URL.'); return; }
  injectHtml(`<div class="ed-yt"><iframe src="https://www.youtube.com/embed/${ea(id)}" frameborder="0" allowfullscreen></iframe></div><p><br></p>`);
}

function insertVideoFromUrl(url) {
  const yt = ytId(url);
  if (yt) {
    injectHtml(`<div class="ed-yt"><iframe src="https://www.youtube.com/embed/${ea(yt)}" frameborder="0" allowfullscreen></iframe></div><p><br></p>`);
    return;
  }
  const vimeo = vimeoId(url);
  if (vimeo) {
    injectHtml(`<div class="ed-yt"><iframe src="https://player.vimeo.com/video/${ea(vimeo)}" frameborder="0" allowfullscreen></iframe></div><p><br></p>`);
    return;
  }
  if (isVideoFile(url)) {
    injectHtml(`<div class="ed-video"><video controls src="${ea(url)}"></video></div><p><br></p>`);
    return;
  }
  showToast('Unsupported video URL.');
}

function insertCodeWithLang(lang) {
  const safeLang = (lang || 'text').trim();
  const uid = 'ecb-' + Date.now();
  injectHtml(`<div class="ed-code-block" id="${uid}" data-lang="${ea(safeLang)}"></div><p><br></p>`);
  setTimeout(() => {
    const el = document.getElementById(uid);
    if (!el) return;
    el.removeAttribute('id');
    buildCodeEditor(el, safeLang, '');
    patchBlockRemovers($('medEditor'));
  }, 60);
}

/* ─────────────────────────────────────────────────────────
   CODE EDITOR WIDGET
───────────────────────────────────────────────────────── */
function buildCodeEditor(container, lang, initialCode) {
  container.dataset.lang = lang;

  container.innerHTML = `
    <div class="ec-head">
      <div class="ec-dots" aria-hidden="true">
        <span class="ec-dot ec-dot-r"></span>
        <span class="ec-dot ec-dot-y"></span>
        <span class="ec-dot ec-dot-g"></span>
      </div>
      <span class="ec-lang">${eh(lang)}</span>
      <div class="ec-head-actions">
        <button type="button" class="ec-copy">
          <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
            <rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 01-2-2V4a2 2 0 012-2h9a2 2 0 012 2v1"/>
          </svg>
          Copy
        </button>
        <button type="button" class="ec-del" title="Remove block">
          <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
            <line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>
          </svg>
        </button>
      </div>
    </div>
    <div class="ec-body">
      <textarea class="ec-ta"
        spellcheck="false" autocorrect="off" autocapitalize="off"
        autocomplete="off" data-gramm="false"
      >${eh(initialCode)}</textarea>
      <pre class="ec-pre" aria-hidden="true"><code class="ec-hl language-${ea(lang)}"></code></pre>
    </div>`;

  const ta  = container.querySelector('.ec-ta');
  const pre = container.querySelector('.ec-pre');
  const hl  = container.querySelector('.ec-hl');

  /* ── Highlighting ── */
  function doHighlight(code) {
    return SHL.highlight(code, lang);
  }

  function syncHighlight() {
    hl.innerHTML = doHighlight(ta.value) + '\n'; // trailing newline prevents last-line clip
    /* Auto-grow textarea to content height (overflow:hidden so scrollHeight = real height) */
    ta.style.height = 'auto';
    ta.style.height = Math.max(140, ta.scrollHeight) + 'px';
  }

  ta.addEventListener('input', () => { syncHighlight(); fe('medEditorInput'); });

  /* ── Keyboard ── */
  ta.addEventListener('keydown', e => {
    /* Tab → 2-space indent */
    if (e.key === 'Tab') {
      e.preventDefault();
      e.stopPropagation();
      const s = ta.selectionStart, end = ta.selectionEnd;
      ta.value = ta.value.slice(0, s) + '  ' + ta.value.slice(end);
      ta.selectionStart = ta.selectionEnd = s + 2;
      syncHighlight();
      return;
    }
    /* Enter → preserve indent of current line */
    if (e.key === 'Enter') {
      e.preventDefault();
      e.stopPropagation();
      const s    = ta.selectionStart;
      const ls   = ta.value.lastIndexOf('\n', s - 1) + 1;
      const line = ta.value.slice(ls, s);
      const ind  = line.match(/^(\s*)/)[1];
      const ins  = '\n' + ind;
      ta.value = ta.value.slice(0, s) + ins + ta.value.slice(ta.selectionEnd);
      ta.selectionStart = ta.selectionEnd = s + ins.length;
      syncHighlight();
      return;
    }
    /* Block bold/italic/underline shortcuts inside code */
    if ((e.ctrlKey || e.metaKey) && ['b','i','u'].includes(e.key.toLowerCase())) {
      e.preventDefault();
      e.stopPropagation();
    }
  });

  /* ── Paste: plain text only, stop bubble to ed's paste handler ── */
  ta.addEventListener('paste', e => {
    e.stopPropagation();
    requestAnimationFrame(syncHighlight);
  });

  /* ── Copy button ── */
  container.querySelector('.ec-copy').addEventListener('click', e => {
    e.stopPropagation();
    const btn = e.currentTarget;
    const original = btn.innerHTML;
    navigator.clipboard?.writeText(ta.value)
      .then(() => {
        btn.classList.add('ec-copied');
        btn.innerHTML = `<svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg> Copied!`;
        setTimeout(() => { btn.classList.remove('ec-copied'); btn.innerHTML = original; }, 2200);
      })
      .catch(() => showToast('Copy failed'));
  });

  /* ── Delete button ── */
  container.querySelector('.ec-del').addEventListener('click', e => {
    e.stopPropagation();
    removeBlock(container);
  });

  syncHighlight();
  requestAnimationFrame(() => ta.focus());
}

/* ─────────────────────────────────────────────────────────
   BUILT-IN SYNTAX HIGHLIGHTER — instant, zero CDN dependency
   One-pass tokeniser: comments → strings → keywords →
   numbers → function calls → class names → operators
───────────────────────────────────────────────────────── */
const SHL = (() => {
  const esc = s => String(s)
    .replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
  const sp  = (c,t) => `<span class="shl-${c}">${esc(t)}</span>`;

  /* ── Keyword sets per language ── */
  const KW = {};
  const def = (k,v) => { KW[k] = new Set(v.split(' ')); };

  def('javascript',
    'async await break case catch class const continue debugger default delete ' +
    'do else export extends finally for from function if import in instanceof let ' +
    'new null of return static super switch this throw true false try typeof ' +
    'undefined var void while with yield');
  def('typescript',
    'async await break case catch class const continue debugger declare default ' +
    'delete do else enum export extends finally for from function if implements ' +
    'import in instanceof interface keyof let namespace new null of readonly ' +
    'return static super switch this throw true false try type typeof undefined ' +
    'var void while with yield abstract infer');
  def('python',
    'False None True and as assert async await break class continue def del elif ' +
    'else except finally for from global if import in is lambda nonlocal not or ' +
    'pass raise return try while with yield');
  def('php',
    'abstract and array as break callable case catch class clone const continue ' +
    'declare default die do echo else elseif empty enum extends final finally fn ' +
    'for foreach function global goto if implements include instanceof interface ' +
    'isset list match namespace new null or print private protected public ' +
    'readonly require return static switch throw trait true false try use var ' +
    'while xor yield');
  def('sql',
    'ADD ALL ALTER AND AS ASC BY CASE CHECK COLUMN CONSTRAINT CREATE DATABASE ' +
    'DEFAULT DELETE DESC DISTINCT DROP ELSE END EXISTS FOREIGN FROM FULL GROUP ' +
    'HAVING IN INDEX INNER INSERT INTO IS JOIN KEY LEFT LIKE LIMIT NOT NULL OR ' +
    'ORDER OUTER PRIMARY SELECT SET TABLE THEN TRUNCATE UNION UNIQUE UPDATE ' +
    'VALUES VIEW WHERE WHEN add all alter and as asc by case check column ' +
    'constraint create database default delete desc distinct drop else end exists ' +
    'foreign from full group having in index inner insert into is join key left ' +
    'like limit not null or order outer primary select set table then truncate ' +
    'union unique update values view where when');
  def('bash',
    'if then else elif fi for while do done case esac function return in break ' +
    'continue exit export local readonly set unset source echo printf read');
  def('c',
    'auto break case char const continue default do double else enum extern float ' +
    'for goto if int long register return short signed sizeof static struct switch ' +
    'typedef union unsigned void volatile while NULL true false bool');
  def('json', 'true false null');

  KW.js     = KW.javascript;
  KW.ts     = KW.typescript;
  KW.py     = KW.python;
  KW.sh     = KW.bash;
  KW.shell  = KW.bash;
  KW.html   = new Set();
  KW.markup = new Set();
  KW.css    = new Set();

  const HASH = new Set(['python','py','bash','sh','shell','php']);
  const DASH = new Set(['sql']);

  function highlight(code, lang) {
    if (!code) return '';
    const L  = (lang || 'text').toLowerCase();
    const kw = KW[L] || new Set();
    const out = [];
    let i = 0, n = code.length;

    while (i < n) {
      const c = code[i];

      /* Comments */
      if (c === '/' && code[i+1] === '/') {
        let j = i+2; while (j < n && code[j] !== '\n') j++;
        out.push(sp('cmt', code.slice(i,j))); i = j; continue;
      }
      if (c === '/' && code[i+1] === '*') {
        let j = i+2;
        while (j < n-1 && !(code[j]==='*' && code[j+1]==='/')) j++;
        j = Math.min(j+2, n);
        out.push(sp('cmt', code.slice(i,j))); i = j; continue;
      }
      if (c === '#' && HASH.has(L)) {
        let j = i+1; while (j < n && code[j] !== '\n') j++;
        out.push(sp('cmt', code.slice(i,j))); i = j; continue;
      }
      if (c === '-' && code[i+1] === '-' && DASH.has(L)) {
        let j = i+2; while (j < n && code[j] !== '\n') j++;
        out.push(sp('cmt', code.slice(i,j))); i = j; continue;
      }

      /* Triple-quoted strings (Python / PHP) — must come before single-char check */
      if ((c==='"'||c==="'") && code[i+1]===c && code[i+2]===c) {
        const q = c+c+c; let j = i+3;
        while (j < n-2 && code.slice(j,j+3) !== q) j++;
        j = Math.min(j+3, n);
        out.push(sp('str', code.slice(i,j))); i = j; continue;
      }

      /* Strings */
      if (c==='"' || c==="'" || c==='`') {
        let j = i+1;
        while (j < n) {
          if (code[j]==='\\') { j+=2; continue; }
          if (code[j]===c)   { j++;  break;  }
          j++;
        }
        out.push(sp('str', code.slice(i,j))); i = j; continue;
      }

      /* Identifiers, keywords, function calls, class names */
      if (/[a-zA-Z_$]/.test(c)) {
        let j = i;
        while (j < n && /[\w$]/.test(code[j])) j++;
        const word = code.slice(i, j);
        let k = j;
        while (k < n && (code[k]===' '||code[k]==='\t')) k++;
        if (kw.has(word)) {
          out.push(sp('kw', word));
        } else if (code[k]==='(') {
          out.push(sp('fn', word));
        } else if (/^[A-Z]/.test(word)) {
          out.push(sp('cls', word));
        } else {
          out.push(esc(word));
        }
        i = j; continue;
      }

      /* Numbers (hex, float, int, BigInt) */
      if (/\d/.test(c) || (c==='.' && /\d/.test(code[i+1]||''))) {
        let j = i;
        if (c==='0' && /[xX]/.test(code[i+1]||'')) {
          j += 2;
          while (j < n && /[0-9a-fA-F_]/.test(code[j])) j++;
        } else {
          while (j < n && /[\d_]/.test(code[j])) j++;
          if (j < n && code[j]==='.') { j++; while (j < n && /[\d_]/.test(code[j])) j++; }
          if (j < n && /[eE]/.test(code[j])) {
            j++;
            if (j < n && /[+-]/.test(code[j])) j++;
            while (j < n && /\d/.test(code[j])) j++;
          }
          if (j < n && /[nfLuU]/.test(code[j])) j++;
        }
        out.push(sp('num', code.slice(i,j))); i = j; continue;
      }

      /* Operators */
      if (/[+\-*/%&|^~<>=!?:@]/.test(c)) {
        out.push(sp('op', c)); i++; continue;
      }

      /* Fallback — plain char (punctuation, whitespace, newlines) */
      out.push(esc(c)); i++;
    }

    return out.join('');
  }

  return { highlight };
})();

/* ─────────────────────────────────────────────────────────
   SERIALIZE (used by submit + autosave)
   Converts live .ed-code-block widgets → <pre><code> for storage
───────────────────────────────────────────────────────── */
function serializeEditor() {
  const ed = $('medEditor');
  if (!ed) return '';

  // Snapshot textarea values from live DOM before cloning
  const liveBlocks  = [...ed.querySelectorAll('.ed-code-block')];
  const snapshots   = liveBlocks.map(b => ({
    lang : b.dataset.lang || 'text',
    code : b.querySelector('.ec-ta')?.value || '',
  }));

  const clone = ed.cloneNode(true);

  clone.querySelectorAll('.ed-code-block').forEach((block, i) => {
    const { lang, code } = snapshots[i] || { lang: 'text', code: '' };
    const pre  = document.createElement('pre');
    pre.className = 'ed-code';
    pre.setAttribute('dir', 'ltr');
    const codeEl = document.createElement('code');
    codeEl.className = `language-${lang}`;
    codeEl.textContent = code;
    pre.appendChild(codeEl);
    block.replaceWith(pre);
  });

  // Strip ephemeral UI buttons added by patchBlockRemovers
  clone.querySelectorAll('.ed-remove').forEach(b => b.remove());

  return clone.innerHTML;
}

function setupBlockObservers() {
  const ed = $('medEditor');
  if (!ed) return;
  patchBlockRemovers(ed);
  patchCodeBlocks(ed);
  const obs = new MutationObserver(() => patchBlockRemovers(ed));
  obs.observe(ed, { childList: true, subtree: true });
}

function patchBlockRemovers(ed) {
  ed.querySelectorAll('figure, pre, .ed-yt, .ed-video').forEach(block => {
    if (block.querySelector('.ed-remove')) return;
    if (block.closest('.ed-code-block')) return; // code widget has its own del
    block.classList.add('ed-block');
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'ed-remove';
    btn.textContent = '×';
    btn.addEventListener('click', () => removeBlock(block));
    block.appendChild(btn);
  });
}

function patchCodeBlocks(ed) {
  // Convert old-style <pre class="ed-code"><code class="language-X"> to new widget
  ed.querySelectorAll('pre.ed-code, pre:has(code[class*="language-"])').forEach(pre => {
    if (pre.closest('.ed-code-block')) return; // already inside a widget
    const code = pre.querySelector('code');
    const langMatch = (code?.className || '').match(/language-(\S+)/);
    const lang = langMatch ? langMatch[1] : 'text';
    const text = code ? (code.textContent || '') : '';

    const wrap = document.createElement('div');
    wrap.className = 'ed-code-block';
    wrap.dataset.lang = lang;
    pre.replaceWith(wrap);
    buildCodeEditor(wrap, lang, text);
  });

  // Any .ed-code-block not yet built (e.g. from JSON loader)
  ed.querySelectorAll('.ed-code-block').forEach(block => {
    if (block.querySelector('.ec-head')) return; // already built
    const lang = block.dataset.lang || 'text';
    const text = block.dataset.code || '';
    buildCodeEditor(block, lang, text);
  });
}

function removeBlock(block) {
  const ed = $('medEditor');
  if (!ed) return;
  block.remove();
  if (!ed.textContent.trim()) {
    ed.innerHTML = '<p><br></p>';
  }
}

function focusCodeBlock(codeEl) {
  codeEl.setAttribute('dir', 'ltr');
  codeEl.style.direction = 'ltr';
  codeEl.style.textAlign = 'left';
  codeEl.style.unicodeBidi = 'plaintext';
  const range = document.createRange();
  range.setStart(codeEl, 0);
  range.collapse(true);
  const sel = window.getSelection();
  if (!sel) return;
  sel.removeAllRanges();
  sel.addRange(range);
  codeEl.focus();
}

function injectHtml(html) {
  const ed = $('medEditor'); if (ed) ed.focus();
  restoreSelection();
  document.execCommand('insertHTML', false, html);
}

/* ─────────────────────────────────────────────────────────
   UTILITIES
───────────────────────────────────────────────────────── */
function cmd(c, v) { document.execCommand(c, false, v || null); }

function isInsideCodeBlock(node) {
  let n = node;
  while (n) {
    if (n.nodeType === 1) {
      if (n.tagName === 'CODE' || n.tagName === 'PRE') return true;
      if (n.classList?.contains('ed-code-block')) return true;
      if (n.classList?.contains('ec-ta')) return true;
    }
    n = n.parentNode;
  }
  return false;
}

function isInsideEditor(node) {
  const ed = $('medEditor');
  let n = node;
  while (n) { if (n === ed) return true; n = n.parentNode; }
  return false;
}

function insertPlainTextAtSelection(text) {
  const sel = window.getSelection();
  if (!sel?.rangeCount) return;
  const range = sel.getRangeAt(0);
  range.deleteContents();
  const node = document.createTextNode(text);
  range.insertNode(node);
  range.setStartAfter(node);
  range.setEndAfter(node);
  sel.removeAllRanges();
  sel.addRange(range);
}

function maybeOpenSlashMenu() {
  const sel = window.getSelection();
  if (!sel?.rangeCount || !sel.isCollapsed) return;
  const range = sel.getRangeAt(0);
  const info = getTextNodeBeforeCaret(range);
  if (!info || !info.node || !isInsideEditor(info.node)) return;
  if (isInsideCodeBlock(info.node)) return;
  const before = info.node.textContent.slice(0, info.offset);
  if (before.endsWith('//')) openQuickMenuAtSelection();
}

function getTextNodeBeforeCaret(range) {
  const node = range.startContainer;
  const offset = range.startOffset;
  if (node.nodeType === 3) return { node, offset };
  if (node.nodeType === 1 && node.childNodes.length) {
    const idx = Math.min(offset - 1, node.childNodes.length - 1);
    const candidate = node.childNodes[idx] || node.childNodes[node.childNodes.length - 1];
    if (candidate?.nodeType === 3) {
      return { node: candidate, offset: candidate.textContent.length };
    }
  }
  return null;
}

function saveSelection(range) {
  const sel = window.getSelection();
  const r = range || (sel && sel.rangeCount ? sel.getRangeAt(0) : null);
  if (r) lastRange = r.cloneRange();
}

function restoreSelection() {
  if (!lastRange) return;
  const ed = $('medEditor');
  if (!ed || !ed.contains(lastRange.startContainer)) return;
  const sel = window.getSelection();
  if (!sel) return;
  sel.removeAllRanges();
  sel.addRange(lastRange);
}

function topChild(parent, node) {
  let n = node;
  while (n && n.parentNode !== parent) n = n.parentNode;
  return (n && n !== parent) ? n : null;
}

function ytId(url) {
  try {
    const u = new URL(url);
    if (u.hostname.includes('youtu.be'))    return u.pathname.slice(1).split('?')[0];
    if (u.hostname.includes('youtube.com')) return u.searchParams.get('v') || '';
  } catch (_) {}
  return '';
}

function vimeoId(url) {
  try {
    const u = new URL(url);
    if (!u.hostname.includes('vimeo.com')) return '';
    const parts = u.pathname.split('/').filter(Boolean);
    return parts[0] || '';
  } catch (_) {}
  return '';
}

function isVideoFile(url) {
  return /\.(mp4|webm|ogg)(\?.*)?$/i.test(url);
}

function openQuickMenuAtSelection() {
  const ed = $('medEditor');
  const side = $('edSide');
  const actions = $('edActions');
  const plus = $('edPlus');
  if (!ed || !side || !actions || !plus) return;
  const sel = window.getSelection();
  if (!sel?.rangeCount) return;
  const range = sel.getRangeAt(0);
  const node = range.startContainer;
  if (!isInsideEditor(node)) return;
  let block = node;
  while (block && block.parentNode !== ed) block = block.parentNode;
  if (!block || block.nodeType !== 1) return;
  const nr = block.getBoundingClientRect();
  const rr = $('edRoot').getBoundingClientRect();
  side.style.top = (nr.top - rr.top + nr.height / 2 - 14) + 'px';
  side.style.display = 'flex';
  actions.classList.add('open');
  plus.classList.add('rotated');
}

function noBlur(el, fn) {
  if (!el) return;
  el.addEventListener('mousedown', e => e.preventDefault());
  el.addEventListener('click', fn);
}

function fmtBtn(el, fn) {
  if (!el) return;
  el.addEventListener('mousedown', e => e.preventDefault());
  el.addEventListener('click', fn);
}

function showToast(msg) {
  const t = document.createElement('div');
  t.className = 'ed-toast';
  t.textContent = msg;
  document.body.appendChild(t);
  requestAnimationFrame(() => t.classList.add('ed-toast-in'));
  setTimeout(() => t.remove(), 3200);
}

/* ─────────────────────────────────────────────────────────
   SUBMIT
───────────────────────────────────────────────────────── */
function setupSubmit() {
  const form = editorMount?.closest('form');
  if (!form) return;
  form.addEventListener('submit', () => {
    hiddenInput.value = serializeEditor();
  });
}

/* ─────────────────────────────────────────────────────────
   AUTO-SAVE
───────────────────────────────────────────────────────── */
function setupAutoSave() {
  const params = new URLSearchParams(window.location.search);
  const postId = params.get('id');
  const key    = 'blogi_v4_' + (postId || 'new');
  const msg    = params.get('msg');

  if (!postId || msg === 'created' || msg === 'updated') {
    try { localStorage.removeItem(key); } catch (_) {}
  }

  // Restore draft on new posts
  if (!postId) {
    try {
      const saved = localStorage.getItem(key);
      if (saved) {
        const ed = $('medEditor');
        if (ed && !ed.textContent.trim()) { ed.innerHTML = saved; showToast('Draft restored'); }
      }
    } catch (_) {}
  }

  setInterval(() => {
    const ed = $('medEditor'); if (!ed) return;
    fe('medSaving');
    try { localStorage.setItem(key, serializeEditor()); } catch (_) {}
    setTimeout(() => fe('medSaved'), 400);
  }, 30_000);
}

/* ─────────────────────────────────────────────────────────
   STYLES
───────────────────────────────────────────────────────── */
function injectStyles() {
  const s = document.createElement('style');
  s.textContent = `
    /* ── Root ─────────────────────────────────────────── */
    .ed-root {
      position: relative;
      padding: 1.6rem 2.2rem 1.6rem 2.8rem;
      font-family: 'Source Serif 4', Georgia, serif;
    }

    /* ── Writing surface ──────────────────────────────── */
    #medEditor {
      outline: none;
      font-size: 18.5px;
      line-height: 1.74;
      color: #0e0e0e;
      word-break: break-word;
      min-height: 380px;
      caret-color: #c84b1e;
    }
    #medEditor[data-placeholder]:empty::before {
      content: attr(data-placeholder);
      color: #d0c8be;
      pointer-events: none;
    }
    #medEditor p          { margin: 0 0 1em; min-height: 1.74em; }
    #medEditor h2         { font-family: 'Playfair Display', Georgia, serif; font-size: 1.7em; font-weight: 700; letter-spacing: -.025em; margin: 1.1em 0 .4em; line-height: 1.18; }
    #medEditor h3         { font-family: 'Playfair Display', Georgia, serif; font-size: 1.28em; font-weight: 700; margin: 1em 0 .4em; line-height: 1.28; }
    #medEditor blockquote { border-left: 3px solid #c84b1e; margin: 1.4em 0; padding: .15em 0 .15em 1.3em; color: #6b6660; font-style: italic; }
    #medEditor a          { color: #c84b1e; text-decoration-thickness: 1px; text-underline-offset: 3px; }
    #medEditor hr         { border: none; border-top: 1px solid #e5e1da; margin: 2.2em 0; }
    #medEditor figure     { margin: 1.8em auto; text-align: center; }
    #medEditor figure img { max-width: 100%; max-height: 750px; object-fit: contain; border-radius: 9px; display: block; margin: 0 auto; box-shadow: 0 3px 20px rgba(0,0,0,.09); }
    #medEditor figcaption { margin-top: .5em; font-size: 13.5px; color: #aaa; text-align: center; font-style: italic; outline: none; }
    #medEditor figcaption:empty::before { content: 'Add a caption…'; color: #d8d0c8; pointer-events: none; }
    #medEditor pre        { background: #14161a; color: #e2e8f0; padding: 1.15em 1.4em; border-radius: 10px; overflow-x: auto; font-size: 13.5px; line-height: 1.7; margin: 1.4em 0; }
    #medEditor pre code   { font-family: 'DM Mono','Fira Code','Consolas', monospace; white-space: pre; }

    /* ── Code Block Widget ────────────────────────────── */
    .ed-code-block {
      margin: 1.4em 0;
      border-radius: 13px;
      overflow: hidden;
      background: #14161a;
      border: 1px solid rgba(255,255,255,.065);
      position: relative;
      font-size: 0; /* kill inline-block gaps */
    }

    /* Header bar */
    .ec-head {
      display: flex;
      align-items: center;
      gap: .6rem;
      padding: .52rem .9rem;
      background: #1b1e26;
      border-bottom: 1px solid rgba(255,255,255,.055);
      user-select: none;
      font-size: 13px; /* reset */
    }
    .ec-dots { display: flex; gap: 5px; align-items: center; flex-shrink: 0; }
    .ec-dot  { width: 10px; height: 10px; border-radius: 50%; }
    .ec-dot-r { background: #ff5f57; }
    .ec-dot-y { background: #febc2e; }
    .ec-dot-g { background: #28c840; }
    .ec-lang {
      flex: 1;
      font-family: 'DM Mono','Fira Code',monospace;
      font-size: .7rem;
      color: rgba(255,255,255,.3);
      letter-spacing: .09em;
      text-transform: lowercase;
    }
    .ec-head-actions { display: flex; align-items: center; gap: .35rem; }
    .ec-copy {
      display: inline-flex; align-items: center; gap: .28rem;
      background: rgba(255,255,255,.055);
      border: 1px solid rgba(255,255,255,.1);
      color: rgba(255,255,255,.38);
      border-radius: 6px;
      padding: .22rem .58rem;
      font-size: .7rem; cursor: pointer;
      transition: background .15s, color .15s, border-color .15s;
      font-family: 'Source Serif 4', Georgia, serif;
      white-space: nowrap;
    }
    .ec-copy:hover       { background: rgba(255,255,255,.1); color: rgba(255,255,255,.72); border-color: rgba(255,255,255,.18); }
    .ec-copy.ec-copied   { color: #28c840; border-color: rgba(40,200,64,.3); background: rgba(40,200,64,.08); }
    .ec-del {
      display: inline-flex; align-items: center; justify-content: center;
      width: 22px; height: 22px;
      background: rgba(255,95,87,.1);
      border: 1px solid rgba(255,95,87,.22);
      color: rgba(255,95,87,.55);
      border-radius: 5px; cursor: pointer;
      transition: all .15s;
    }
    .ec-del:hover { background: rgba(255,95,87,.22); color: #ff5f57; border-color: rgba(255,95,87,.4); }

    /* Editor body */
    .ec-body { position: relative; min-height: 140px; font-size: 13px; /* reset */ }

    /* Shared typography — textarea and pre MUST be identical */
    .ec-ta, .ec-pre {
      padding: 1.05rem 1.2rem;
      font-family: 'DM Mono', 'Fira Code', 'Consolas', monospace;
      font-size: 13.5px;
      line-height: 1.75;
      tab-size: 2;
      -moz-tab-size: 2;
      white-space: pre;
      word-spacing: normal;
      word-break: normal;
      word-wrap: normal;
      box-sizing: border-box;
      width: 100%;
      border: none;
      margin: 0;
      border-radius: 0;
      text-align: left;
      direction: ltr;
    }

    /* Textarea: on top, text invisible, caret visible */
    .ec-ta {
      display: block;
      position: relative;
      z-index: 2;
      resize: none;
      overflow: hidden;  /* no scrollbar — grows to content */
      min-height: 140px;
      background: transparent;
      color: transparent;
      caret-color: rgba(255,255,255,.82);
      outline: none;
    }
    .ec-ta::selection { background: rgba(130,170,255,.22); }

    /* Pre: behind textarea, shows highlighted code */
    .ec-pre {
      position: absolute;
      top: 0; left: 0; right: 0; bottom: 0;
      z-index: 1;
      background: transparent;
      color: #abb2bf;
      overflow: hidden;
      pointer-events: none;
      min-height: 140px;
    }
    .ec-hl {
      display: block;
      font: inherit;
      white-space: pre;
      background: none;
      padding: 0;
      text-shadow: none;
    }

    /* Token colours — One Dark palette */
    .shl-kw  { color: #c792ea; }                        /* keywords    — purple  */
    .shl-str { color: #c3e88d; }                        /* strings     — green   */
    .shl-num { color: #f78c6c; }                        /* numbers     — orange  */
    .shl-cmt { color: #546e7a; font-style: italic; }    /* comments    — slate   */
    .shl-fn  { color: #82aaff; }                        /* functions   — blue    */
    .shl-cls { color: #ffcb6b; }                        /* classes     — yellow  */
    .shl-op  { color: #89ddff; }                        /* operators   — cyan    */
    .ed-yt                { position: relative; padding-bottom: 56.25%; height: 0; margin: 1.8em auto; border-radius: 10px; overflow: hidden; background: #000; }
    .ed-yt iframe         { position: absolute; inset: 0; width: 100%; height: 100%; border: none; }
    .ed-video             { margin: 1.8em auto; }
    .ed-video video        { width: 100%; max-height: 750px; border-radius: 10px; display: block; background: #0e0e0e; }

    /* ── Drag reorder ─────────────────────────────────── */
    .ed-dragging          { opacity: .22; background: rgba(200,75,30,.04); outline: 2px dashed rgba(200,75,30,.5); outline-offset: 4px; border-radius: 4px; }
    .ed-drop-target       { outline: 2px solid rgba(200,75,30,.35); outline-offset: 3px; border-radius: 6px; }

    /* ── Block remove button ─────────────────────────── */
    .ed-block { position: relative; }
    .ed-remove {
      position: absolute; top: 8px; right: 8px;
      width: 26px; height: 26px; border-radius: 50%;
      border: none; background: rgba(14,14,14,.6); color: #fff;
      cursor: pointer; display: flex; align-items: center; justify-content: center;
      font-size: 16px; line-height: 1; opacity: 0; transform: scale(.95);
      transition: opacity .15s, transform .15s, background .15s;
      z-index: 5;
    }
    .ed-block:hover .ed-remove { opacity: 1; transform: scale(1); }
    .ed-remove:hover { background: rgba(185,28,28,.9); }

    /* Drop marker line */
    .ed-marker {
      display: none;
      position: absolute;
      left: 0; right: 0;
      height: 3px;
      background: #c84b1e;
      border-radius: 3px;
      z-index: 50;
      pointer-events: none;
      box-shadow: 0 0 6px rgba(200,75,30,.5);
    }
    .ed-marker::before, .ed-marker::after {
      content: '';
      position: absolute;
      top: 50%; transform: translateY(-50%);
      width: 8px; height: 8px;
      border-radius: 50%;
      background: #c84b1e;
    }
    .ed-marker::before { left: -4px; }
    .ed-marker::after  { right: -4px; }

    /* ── Drag handle ──────────────────────────────────── */
    .ed-grip {
      position: absolute;
      left: 2px;
      display: none;
      align-items: center;
      justify-content: center;
      width: 24px; height: 24px;
      border-radius: 6px;
      cursor: grab;
      color: #ccc5bb;
      z-index: 30;
      user-select: none;
      transition: color .15s, background .15s;
    }
    .ed-grip:hover        { color: #c84b1e; background: rgba(200,75,30,.08); }
    .ed-grip.ed-grip-active { cursor: grabbing; color: #c84b1e; }

    /* ── Side + tool ──────────────────────────────────── */
    .ed-side {
      position: absolute;
      left: -2px;
      display: none;
      align-items: center;
      z-index: 40;
      pointer-events: none;
    }
    .ed-plus {
      width: 26px; height: 26px;
      border-radius: 50%;
      background: #fff;
      border: 1.5px solid #ddd8cf;
      display: flex; align-items: center; justify-content: center;
      cursor: pointer; pointer-events: auto; color: #c0b8ae;
      transition: border-color .18s, color .18s, box-shadow .18s;
    }
    .ed-plus:hover { border-color: #c84b1e; color: #c84b1e; box-shadow: 0 2px 10px rgba(200,75,30,.18); }
    .ed-plus-icon  { transition: transform .28s cubic-bezier(.175,.885,.32,1.275); }
    .ed-plus.rotated .ed-plus-icon { transform: rotate(135deg); }

    .ed-actions {
      display: flex; gap: 6px; margin-left: 10px;
      opacity: 0; transform: translateX(-10px);
      transition: opacity .18s, transform .18s;
      pointer-events: none;
    }
    .ed-actions.open { opacity: 1; transform: translateX(0); pointer-events: auto; }
    .ed-ac {
      width: 28px; height: 28px;
      border-radius: 50%;
      background: #fff; border: 1.5px solid #e5e1da;
      display: flex; align-items: center; justify-content: center;
      cursor: pointer; color: #c84b1e; pointer-events: auto;
      transition: border-color .15s, background .15s, transform .12s;
    }
    .ed-ac:hover { border-color: #c84b1e; background: #fff7f5; transform: scale(1.1); }

    /* ── Bubble toolbar ───────────────────────────────── */
    .ed-bubble {
      position: absolute;
      background: #0e0e0e;
      border-radius: 9px;
      align-items: center;
      padding: 5px 8px;
      gap: 2px;
      z-index: 100;
      white-space: nowrap;
      pointer-events: auto;
      box-shadow: 0 8px 28px rgba(0,0,0,.28), 0 2px 6px rgba(0,0,0,.12), inset 0 1px 0 rgba(255,255,255,.06);
    }
    .ed-bubble::after {
      content: '';
      position: absolute;
      bottom: -6px; left: 50%;
      transform: translateX(-50%);
      border: 6px solid transparent;
      border-top-color: #0e0e0e;
      border-bottom: 0;
    }
    .bbl {
      background: none; border: none; color: #fff;
      padding: 4px 8px; cursor: pointer; font-size: 14px;
      border-radius: 5px; line-height: 1;
      display: flex; align-items: center; justify-content: center;
      transition: background .12s;
      font-family: 'Source Serif 4', Georgia, serif;
    }
    .bbl:hover    { background: rgba(255,255,255,.14); }
    .bbl-sm       { font-size: 11px; font-weight: 800; letter-spacing: .04em; }
    .bbl-xs       { font-size: 10px; opacity: .5; }
    .bbl-sep      { width: 1px; height: 17px; background: rgba(255,255,255,.15); margin: 0 3px; flex-shrink: 0; }

    /* ── Toast ────────────────────────────────────────── */
    .ed-toast {
      position: fixed; bottom: 26px; right: 26px;
      background: #0e0e0e; color: rgba(255,255,255,.88);
      padding: .6rem 1.15rem; border-radius: 9px; font-size: .82rem;
      z-index: 9999; opacity: 0; transform: translateY(6px);
      transition: opacity .22s, transform .22s;
      font-family: 'Source Serif 4', Georgia, serif;
      box-shadow: 0 4px 18px rgba(0,0,0,.22);
    }
    .ed-toast.ed-toast-in { opacity: 1; transform: translateY(0); }

    /* ══════════════════════════════════════════════════
       IMAGE MODAL
    ══════════════════════════════════════════════════ */
    .img-modal {
      position: fixed; inset: 0;
      z-index: 10000;
      display: none;
      align-items: center;
      justify-content: center;
    }
    .img-modal.open { display: flex; }

    .img-modal-backdrop {
      position: absolute; inset: 0;
      background: rgba(14,14,14,.55);
      backdrop-filter: blur(4px);
      animation: modalFadeIn .18s ease;
    }
    @keyframes modalFadeIn { from { opacity: 0; } }

    .img-modal-box {
      position: relative;
      background: #fff;
      border-radius: 18px;
      width: 100%;
      max-width: 520px;
      box-shadow: 0 24px 80px rgba(0,0,0,.28), 0 4px 16px rgba(0,0,0,.12);
      overflow: hidden;
      animation: modalSlideIn .22s cubic-bezier(.22,1,.36,1);
    }
    @keyframes modalSlideIn { from { opacity: 0; transform: scale(.96) translateY(8px); } }

    .img-modal-head {
      display: flex; align-items: center; justify-content: space-between;
      padding: 1.1rem 1.4rem .9rem;
      border-bottom: 1px solid #f0ede6;
    }
    .img-modal-title {
      font-family: 'Playfair Display', Georgia, serif;
      font-size: 1.05rem; font-weight: 700; color: #0e0e0e; letter-spacing: -.01em;
    }
    .img-modal-close {
      width: 28px; height: 28px; border-radius: 50%;
      background: #f5f1eb; border: none; cursor: pointer;
      display: flex; align-items: center; justify-content: center;
      color: #6b6660; transition: background .15s, color .15s;
    }
    .img-modal-close:hover { background: #fde8e1; color: #c84b1e; }

    /* ── Drop zone ────────────────────────────────────── */
    .img-modal-drop {
      position: relative;
      margin: 1.2rem 1.4rem;
      border-radius: 14px;
      overflow: hidden;
      border: 2px dashed #e5e1da;
      background: #faf8f4;
      transition: border-color .18s, background .18s;
    }
    .img-modal-drop.dz-over { border-color: #c84b1e; background: rgba(200,75,30,.04); }

    /* Empty state */
    .imd-empty {
      position: relative;
      padding: 2.5rem 1rem;
      display: flex; flex-direction: column;
      align-items: center; justify-content: center;
      gap: .65rem; text-align: center;
      cursor: pointer;
    }
    .imd-empty input[type="file"] {
      position: absolute; inset: 0; opacity: 0; cursor: pointer;
      width: 100%; height: 100%;
    }
    .imd-icon {
      width: 54px; height: 54px; border-radius: 50%;
      background: #fff; border: 2px solid #e8e3da;
      display: flex; align-items: center; justify-content: center;
      color: #c84b1e;
      transition: border-color .18s, box-shadow .18s;
    }
    .imd-empty:hover .imd-icon { border-color: #c84b1e; box-shadow: 0 0 0 4px rgba(200,75,30,.1); }
    .imd-label {
      font-size: .88rem; color: #6b6660; line-height: 1.6; margin: 0; pointer-events: none;
    }
    .imd-label strong { color: #0e0e0e; }
    .imd-sub { font-size: .7rem; color: #c0b8b0; pointer-events: none; }

    /* Filled state */
    .imd-filled {
      position: relative;
    }
    #imdPreviewImg {
      width: 100%; max-height: 280px; object-fit: contain;
      display: block; background: #0e0e0e;
    }
    .imd-clear {
      position: absolute; bottom: .6rem; right: .6rem;
      display: inline-flex; align-items: center; gap: .35rem;
      background: rgba(14,14,14,.7); color: #fff;
      border: none; border-radius: 7px;
      padding: .35rem .75rem; font-size: .75rem; cursor: pointer;
      backdrop-filter: blur(4px); transition: background .15s;
      font-family: 'Source Serif 4', Georgia, serif;
    }
    .imd-clear:hover { background: rgba(14,14,14,.9); }

    /* Drag-over overlay label inside drop zone */
    .imd-over-label {
      position: absolute; inset: 0;
      background: rgba(200,75,30,.08);
      display: none; flex-direction: column;
      align-items: center; justify-content: center;
      gap: .5rem; color: #c84b1e;
      font-family: 'Playfair Display', Georgia, serif; font-size: .95rem; font-weight: 700;
      pointer-events: none;
    }
    .img-modal-drop.dz-over .imd-over-label { display: flex; }

    /* URL row */
    .img-modal-url-row {
      display: flex; align-items: center; gap: .5rem;
      padding: 0 1.4rem .85rem;
    }
    .img-modal-url-label { font-size: .72rem; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: #c0b8b0; white-space: nowrap; }
    .img-modal-url-input {
      flex: 1; border: 1.5px solid #e5e1da; border-radius: 8px;
      padding: .48rem .75rem; font-size: .82rem;
      font-family: 'DM Mono','Courier New',monospace; color: #0e0e0e;
      outline: none; transition: border-color .15s, box-shadow .15s;
    }
    .img-modal-url-input:focus { border-color: #c84b1e; box-shadow: 0 0 0 3px rgba(200,75,30,.1); }
    .img-modal-url-btn {
      padding: .48rem .9rem; background: #f5f1eb;
      border: 1.5px solid #e5e1da; border-radius: 8px;
      font-size: .78rem; cursor: pointer; white-space: nowrap; color: #0e0e0e;
      transition: background .15s, border-color .15s;
      font-family: 'Source Serif 4', Georgia, serif;
    }
    .img-modal-url-btn:hover { background: #ede8e0; border-color: #ccc; }

    /* Caption row */
    .img-modal-caption-row { padding: 0 1.4rem .75rem; }
    .img-modal-caption-label { display: block; font-size: .68rem; font-weight: 700; letter-spacing: .07em; text-transform: uppercase; color: #c0b8b0; margin-bottom: .35rem; }
    .img-modal-caption-label span { font-weight: 400; text-transform: none; letter-spacing: 0; color: #d8d0c8; }
    .img-modal-caption-input {
      width: 100%; box-sizing: border-box;
      border: 1.5px solid #e5e1da; border-radius: 8px;
      padding: .5rem .8rem; font-size: .88rem;
      font-family: 'Source Serif 4', Georgia, serif; color: #0e0e0e;
      outline: none; transition: border-color .15s, box-shadow .15s;
    }
    .img-modal-caption-input:focus { border-color: #c84b1e; box-shadow: 0 0 0 3px rgba(200,75,30,.1); }

    /* Footer */
    .img-modal-footer {
      display: flex; align-items: center; justify-content: flex-end;
      gap: .65rem;
      padding: .9rem 1.4rem 1.1rem;
      border-top: 1px solid #f0ede6;
      background: #faf8f4;
    }
    .img-modal-cancel {
      padding: .55rem 1.1rem; background: none;
      border: 1.5px solid #e5e1da; border-radius: 9px;
      font-size: .85rem; cursor: pointer; color: #6b6660;
      transition: all .15s; font-family: 'Source Serif 4', Georgia, serif;
    }
    .img-modal-cancel:hover { border-color: #c0b8b0; color: #0e0e0e; }
    .img-modal-insert {
      display: inline-flex; align-items: center; gap: .4rem;
      padding: .55rem 1.3rem; background: #c84b1e;
      border: none; border-radius: 9px;
      font-size: .88rem; font-weight: 400; cursor: pointer; color: #fff;
      transition: background .18s, transform .12s, box-shadow .18s;
      font-family: 'Source Serif 4', Georgia, serif;
    }
    .img-modal-insert:hover:not(:disabled) { background: #a83a12; transform: translateY(-1px); box-shadow: 0 4px 14px rgba(200,75,30,.3); }
    .img-modal-insert:disabled { opacity: .4; cursor: not-allowed; }

    /* ══════════════════════════════════════════════════
       CODE MODAL
    ══════════════════════════════════════════════════ */
    .code-modal {
      position: fixed; inset: 0; z-index: 10001;
      display: none; align-items: center; justify-content: center;
    }
    .code-modal.open { display: flex; }
    .code-modal-backdrop {
      position: absolute; inset: 0; background: rgba(14,14,14,.55);
      backdrop-filter: blur(4px);
    }
    .code-modal-box {
      position: relative; background: #fff; border-radius: 16px;
      width: 100%; max-width: 520px; overflow: hidden;
      box-shadow: 0 24px 80px rgba(0,0,0,.28), 0 4px 16px rgba(0,0,0,.12);
      animation: modalSlideIn .22s cubic-bezier(.22,1,.36,1);
    }
    .code-modal-head {
      display: flex; align-items: center; justify-content: space-between;
      padding: 1rem 1.3rem; border-bottom: 1px solid #f0ede6;
    }
    .code-modal-title {
      font-family: 'Playfair Display', Georgia, serif; font-size: 1.05rem; font-weight: 700;
    }
    .code-modal-close {
      width: 30px; height: 30px; border-radius: 50%; border: none;
      background: #f5f1eb; color: #6b6660; cursor: pointer;
    }
    .code-modal-body { padding: 1.2rem 1.3rem 1.4rem; }
    .code-chip-row { display: flex; flex-wrap: wrap; gap: .5rem; margin-bottom: 1rem; }
    .code-chip {
      border: 1.5px solid #e5e1da; background: #fff; color: #0e0e0e;
      padding: .4rem .7rem; border-radius: 999px; font-size: .82rem;
      cursor: pointer; transition: border-color .15s, background .15s;
      font-family: 'Source Serif 4', Georgia, serif;
    }
    .code-chip:hover { border-color: #c84b1e; background: #fff7f5; }
    .code-custom-row { display: flex; gap: .5rem; }
    #codeCustomInput {
      flex: 1; border: 1.5px solid #e5e1da; border-radius: 8px;
      padding: .48rem .75rem; font-size: .88rem; font-family: 'DM Mono','Courier New',monospace;
      outline: none; transition: border-color .15s, box-shadow .15s;
    }
    #codeCustomInput:focus { border-color: #c84b1e; box-shadow: 0 0 0 3px rgba(200,75,30,.1); }
    .code-custom-btn {
      padding: .48rem .9rem; background: #c84b1e; color: #fff; border: none; border-radius: 8px;
      cursor: pointer; font-size: .82rem; font-family: 'Source Serif 4', Georgia, serif;
    }

    /* ══════════════════════════════════════════════════
       VIDEO MODAL
    ══════════════════════════════════════════════════ */
    .video-modal {
      position: fixed; inset: 0; z-index: 10002;
      display: none; align-items: center; justify-content: center;
    }
    .video-modal.open { display: flex; }
    .video-modal-backdrop {
      position: absolute; inset: 0; background: rgba(14,14,14,.55);
      backdrop-filter: blur(4px);
    }
    .video-modal-box {
      position: relative; background: #fff; border-radius: 16px;
      width: 100%; max-width: 520px; overflow: hidden;
      box-shadow: 0 24px 80px rgba(0,0,0,.28), 0 4px 16px rgba(0,0,0,.12);
      animation: modalSlideIn .22s cubic-bezier(.22,1,.36,1);
    }
    .video-modal-head {
      display: flex; align-items: center; justify-content: space-between;
      padding: 1rem 1.3rem; border-bottom: 1px solid #f0ede6;
    }
    .video-modal-title {
      font-family: 'Playfair Display', Georgia, serif; font-size: 1.05rem; font-weight: 700;
    }
    .video-modal-close {
      width: 30px; height: 30px; border-radius: 50%; border: none;
      background: #f5f1eb; color: #6b6660; cursor: pointer;
    }
    .video-modal-body { padding: 1.2rem 1.3rem 1.4rem; }
    .video-modal-label {
      display: block; font-size: .7rem; font-weight: 700; letter-spacing: .08em;
      text-transform: uppercase; color: #c0b8b0; margin-bottom: .45rem;
    }
    .video-modal-input {
      width: 100%; border: 1.5px solid #e5e1da; border-radius: 8px;
      padding: .55rem .8rem; font-size: .9rem; font-family: 'DM Mono','Courier New',monospace;
      outline: none; transition: border-color .15s, box-shadow .15s;
    }
    .video-modal-input:focus { border-color: #c84b1e; box-shadow: 0 0 0 3px rgba(200,75,30,.1); }
    .video-modal-actions { display: flex; justify-content: flex-end; margin-top: .9rem; }
    .video-modal-btn {
      padding: .55rem 1rem; background: #c84b1e; color: #fff; border: none; border-radius: 8px;
      cursor: pointer; font-size: .85rem; font-family: 'Source Serif 4', Georgia, serif;
    }
    .video-modal-hint { margin-top: .6rem; font-size: .75rem; color: #b8b0a6; }
  `;
  document.head.appendChild(s);
}

})();