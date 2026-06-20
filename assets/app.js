/* ===== Notyx — client logic ===== */
'use strict';

const API = 'api.php';

/** Translate an English string via window.I18N; supports %s placeholders. */
function t(en, ...args) {
  let s = (window.I18N && window.I18N[en]) || en;
  if (args.length) {
    let i = 0;
    s = s.replace(/%s/g, () => args[i++]);
  }
  return s;
}

/** Call the API. */
async function api(action, data = {}, method = 'POST') {
  const opts = { method, headers: {} };
  let url = `${API}?action=${encodeURIComponent(action)}`;
  if (method === 'POST') {
    opts.headers['Content-Type'] = 'application/json';
    opts.body = JSON.stringify(data);
  }
  const res = await fetch(url, opts);
  const json = await res.json().catch(() => ({ ok: false, error: t('Server response error') }));
  if (!json.ok && res.status === 401 && action !== 'login' && action !== 'status') {
    location.reload();
  }
  return json;
}

/* ================= Language selector ================= */
// Present both on the login screen and in Settings; stores the choice in a
// cookie that the server reads on the next request.
document.querySelectorAll('.lang-select').forEach((sel) => {
  sel.addEventListener('change', () => {
    document.cookie = 'lang=' + encodeURIComponent(sel.value) + ';path=/;max-age=31536000;samesite=strict';
    location.reload();
  });
});

/* ================= Authentication ================= */
const body = document.body;
const authForm = document.getElementById('auth-form');

if (authForm) {
  authForm.addEventListener('submit', async (e) => {
    e.preventDefault();
    const errEl = document.getElementById('auth-error');
    errEl.textContent = '';
    const pass = document.getElementById('auth-pass').value;
    const pass2El = document.getElementById('auth-pass2'); // present only in create mode

    if (pass2El) {
      if (pass.length < 4) { errEl.textContent = t('Password must be at least 4 characters.'); return; }
      if (pass !== pass2El.value) { errEl.textContent = t('Passwords do not match.'); return; }
    }

    const r = await api('login', { password: pass });
    if (r.ok) location.reload();
    else errEl.textContent = r.error || t('Invalid password.');
  });
}

if (body.dataset.authed === '1') {
  initApp();
}

/* ================= Application ================= */
async function initApp() {
  const cmHost = document.getElementById('cm-host');
  const textarea = document.getElementById('editor');
  const preview = document.getElementById('preview');
  const emptyState = document.getElementById('empty-state');
  const activeTitle = document.getElementById('active-title');
  const saveStatus = document.getElementById('save-status');
  const treeEl = document.getElementById('file-tree');
  const searchEl = document.getElementById('search');
  const ctxMenu = document.getElementById('context-menu');
  const app = document.getElementById('app');

  /* ----- Collapsing the sidebar ----- */
  const isNarrow = () => window.innerWidth <= 700;
  document.getElementById('btn-toggle-nav').addEventListener('click', () => {
    app.classList.toggle('nav-hidden');
  });
  if (isNarrow()) app.classList.add('nav-hidden');

  let currentPath = null;
  let activeFolder = '';   // folder where new notes/folders are created ('' = root)
  let mode = 'edit'; // 'edit' (live) | 'preview' (read)
  let saveTimer = null;
  let treeData = [];
  const expanded = new Set(JSON.parse(localStorage.getItem('expanded') || '[]'));

  // Autosave interval (ms) — taken from the server (config.php).
  let saveIntervalMs = Math.round((parseFloat(body.dataset.autosave) || 0.8) * 1000);

  marked.setOptions({ breaks: true, gfm: true });

  /* ----- Editor setup (CodeMirror or fallback textarea) ----- */
  const onContentChange = () => scheduleSave();
  let ed;
  let edEl; // editor DOM element we show/hide

  const LE = await window.LiveEditorReady;
  if (LE && LE.available) {
    const inst = LE.create(cmHost, '', onContentChange);
    edEl = cmHost;
    ed = {
      getValue: () => inst.getValue(),
      setValue: (v) => inst.setValue(v),
      focus: () => inst.focus(),
    };
    textarea.remove();
  } else {
    cmHost.remove();
    textarea.addEventListener('input', onContentChange);
    edEl = textarea;
    ed = {
      getValue: () => textarea.value,
      setValue: (v) => { textarea.value = v; },
      focus: () => textarea.focus(),
    };
  }

  /* ----- Tree ----- */
  async function loadTree() {
    const r = await api('tree', {}, 'GET');
    if (r.ok) { treeData = r.tree; renderTree(); }
  }

  function renderTree() {
    const filter = searchEl.value.trim().toLowerCase();
    treeEl.innerHTML = '';
    treeEl.appendChild(buildNodes(treeData, filter));
  }

  function buildNodes(items, filter) {
    const frag = document.createDocumentFragment();
    for (const item of items) {
      if (item.type === 'folder') {
        const childWrap = buildNodes(item.children, filter);
        if (filter && !childWrap.childNodes.length && !item.name.toLowerCase().includes(filter)) continue;
        const isOpen = expanded.has(item.path) || !!filter;
        const div = el('div', 'tree-item');
        const row = el('div', 'tree-row');
        if (item.path === activeFolder) row.classList.add('selected');
        row.innerHTML = `<span class="twirl">${isOpen ? '▾' : '▸'}</span><span class="ico">📁</span><span class="label"></span>`;
        row.querySelector('.label').textContent = item.name;
        row.addEventListener('click', () => {
          activeFolder = item.path;
          if (expanded.has(item.path)) expanded.delete(item.path); else expanded.add(item.path);
          localStorage.setItem('expanded', JSON.stringify([...expanded]));
          renderTree();
        });
        row.addEventListener('contextmenu', (e) => folderMenu(e, item));
        div.appendChild(row);
        if (isOpen) { const c = el('div', 'tree-children'); c.appendChild(childWrap); div.appendChild(c); }
        frag.appendChild(div);
      } else {
        if (filter && !item.name.toLowerCase().includes(filter)) continue;
        const div = el('div', 'tree-item');
        const row = el('div', 'tree-row');
        if (item.path === currentPath) row.classList.add('active');
        row.innerHTML = `<span class="twirl"></span><span class="ico">📄</span><span class="label"></span>`;
        row.querySelector('.label').textContent = item.name;
        row.addEventListener('click', () => openNote(item.path));
        row.addEventListener('contextmenu', (e) => noteMenu(e, item));
        div.appendChild(row);
        frag.appendChild(div);
      }
    }
    return frag;
  }

  /* ----- Opening / editing ----- */
  async function openNote(path) {
    if (currentPath) await flushSave();
    const r = await api('read', { path });
    if (!r.ok) { alert(r.error); return; }
    currentPath = path;
    activeFolder = path.includes('/') ? path.slice(0, path.lastIndexOf('/')) : '';
    ed.setValue(r.content);
    activeTitle.textContent = path;
    emptyState.classList.add('hidden');
    applyMode();
    if (mode === 'edit') ed.focus();
    renderTree();
    saveStatus.textContent = '';
    if (isNarrow()) app.classList.add('nav-hidden');
  }

  function renderPreview() {
    preview.innerHTML = marked.parse(ed.getValue() || '');
  }

  function applyMode() {
    if (!currentPath) return;
    edEl.classList.toggle('hidden', mode === 'preview');
    preview.classList.toggle('hidden', mode === 'edit');
    if (mode === 'preview') renderPreview();
    document.querySelectorAll('.toggle-btn').forEach(b =>
      b.classList.toggle('active', b.dataset.mode === mode));
  }

  function scheduleSave() {
    saveStatus.textContent = '● ' + t('Unsaved');
    saveStatus.className = 'save-status saving';
    clearTimeout(saveTimer);
    saveTimer = setTimeout(flushSave, saveIntervalMs);
  }

  async function flushSave() {
    if (!currentPath) return;
    clearTimeout(saveTimer);
    saveStatus.textContent = t('Saving…');
    const r = await api('save', { path: currentPath, content: ed.getValue() });
    if (r.ok) { saveStatus.textContent = '✓ ' + t('Saved'); saveStatus.className = 'save-status saved'; }
    else { saveStatus.textContent = t('Error'); saveStatus.className = 'save-status'; }
  }

  // Ctrl+S
  document.addEventListener('keydown', (e) => {
    if ((e.ctrlKey || e.metaKey) && e.key === 's') { e.preventDefault(); flushSave(); }
  });

  /* ----- Mode toggle ----- */
  document.querySelectorAll('.toggle-btn').forEach(btn => {
    btn.addEventListener('click', () => { mode = btn.dataset.mode; applyMode(); });
  });

  /* ----- Toolbar buttons ----- */
  document.getElementById('btn-refresh').addEventListener('click', loadTree);
  document.getElementById('btn-new-note').addEventListener('click', () => createNote(activeFolder));
  document.getElementById('btn-new-folder').addEventListener('click', () => createFolder(activeFolder));
  document.getElementById('btn-logout').addEventListener('click', async () => {
    await flushSave();
    await api('logout');
    location.reload();
  });
  searchEl.addEventListener('input', renderTree);

  /* ----- Import .md files (button + drag-and-drop) ----- */
  const importInput = document.getElementById('import-input');
  const dropOverlay = document.getElementById('drop-overlay');
  document.getElementById('btn-import').addEventListener('click', () => importInput.click());
  importInput.addEventListener('change', async () => {
    await importFiles(importInput.files);
    importInput.value = '';
  });

  const dragHasFiles = (e) => e.dataTransfer && Array.from(e.dataTransfer.types || []).includes('Files');
  let dragDepth = 0;
  window.addEventListener('dragenter', (e) => {
    if (!dragHasFiles(e)) return;
    e.preventDefault(); dragDepth++; dropOverlay.classList.remove('hidden');
  });
  window.addEventListener('dragover', (e) => { if (dragHasFiles(e)) e.preventDefault(); });
  window.addEventListener('dragleave', (e) => {
    if (!dragHasFiles(e)) return;
    dragDepth--; if (dragDepth <= 0) { dragDepth = 0; dropOverlay.classList.add('hidden'); }
  });
  window.addEventListener('drop', (e) => {
    if (!dragHasFiles(e)) return;
    e.preventDefault(); dragDepth = 0; dropOverlay.classList.add('hidden');
    importFiles(e.dataTransfer.files);
  });

  // Read each dropped/selected file and create a note from it. Multiple files
  // (bulk import) are supported; name collisions get a numeric suffix server-side.
  async function importFiles(fileList) {
    const files = Array.from(fileList).filter(f => /\.(md|markdown|txt)$/i.test(f.name));
    if (!files.length) return;
    let lastPath = null;
    for (const f of files) {
      let content;
      try { content = await f.text(); } catch (err) { continue; }
      let name = f.name.replace(/\.(md|markdown|txt)$/i, '').replace(/[<>:"|?*\x00-\x1F\/\\]/g, '-').trim();
      if (!name) name = t('Untitled');
      const path = (activeFolder ? activeFolder + '/' : '') + name;
      const r = await api('import', { path, content });
      if (r.ok) lastPath = r.path; else alert(r.error);
    }
    await loadTree();
    if (lastPath) openNote(lastPath);
  }

  /* ----- Settings ----- */
  const modal = document.getElementById('settings-modal');
  const intervalInput = document.getElementById('set-interval');
  const pwMsg = document.getElementById('pw-msg');
  intervalInput.value = (saveIntervalMs / 1000).toString();

  const openSettings = () => {
    pwMsg.textContent = '';
    document.getElementById('cur-pass').value = '';
    document.getElementById('new-pass').value = '';
    document.getElementById('new-pass2').value = '';
    modal.classList.remove('hidden');
  };
  const closeSettings = () => modal.classList.add('hidden');

  document.getElementById('btn-settings').addEventListener('click', openSettings);
  document.getElementById('settings-close').addEventListener('click', closeSettings);
  modal.addEventListener('click', (e) => { if (e.target === modal) closeSettings(); });

  intervalInput.addEventListener('change', async () => {
    let sec = parseFloat(intervalInput.value);
    if (isNaN(sec)) sec = 0.8;
    const r = await api('setinterval', { seconds: sec });
    if (r.ok) {
      saveIntervalMs = Math.round(r.seconds * 1000);
      intervalInput.value = r.seconds.toString();
    } else {
      alert(r.error || t('Could not save the interval.'));
      intervalInput.value = (saveIntervalMs / 1000).toString();
    }
  });

  document.getElementById('change-pw-btn').addEventListener('click', async () => {
    pwMsg.className = 'modal-msg';
    pwMsg.textContent = '';
    const cur = document.getElementById('cur-pass').value;
    const np = document.getElementById('new-pass').value;
    const np2 = document.getElementById('new-pass2').value;
    if (np.length < 4) { pwMsg.textContent = t('New password must be at least 4 characters.'); return; }
    if (np !== np2) { pwMsg.textContent = t('The new passwords do not match.'); return; }

    await flushSave(); // save the current note before re-encrypting
    pwMsg.classList.add('busy');
    pwMsg.textContent = t('Re-encrypting notes…');
    const r = await api('changepw', { current: cur, new: np });
    if (r.ok) {
      pwMsg.className = 'modal-msg ok';
      pwMsg.textContent = '✓ ' + t('Password changed.');
      document.getElementById('cur-pass').value = '';
      document.getElementById('new-pass').value = '';
      document.getElementById('new-pass2').value = '';
    } else {
      pwMsg.className = 'modal-msg';
      pwMsg.textContent = r.error || t('Could not change password.');
    }
  });

  async function createNote(folder) {
    const name = prompt(t('New note name:'), t('Untitled'));
    if (!name) return;
    const path = (folder ? folder + '/' : '') + name;
    const r = await api('create', { path });
    if (!r.ok) { alert(r.error); return; }
    await loadTree();
    openNote(path);
  }

  async function createFolder(parent) {
    const name = prompt(t('New folder name:'), t('New folder'));
    if (!name) return;
    const path = (parent ? parent + '/' : '') + name;
    const r = await api('mkdir', { path });
    if (!r.ok) { alert(r.error); return; }
    expanded.add(path);
    await loadTree();
  }

  /* ----- Context menus ----- */
  function showMenu(e, items) {
    e.preventDefault();
    ctxMenu.innerHTML = '';
    for (const it of items) {
      const b = el('button', it.danger ? 'danger' : '');
      b.textContent = it.label;
      b.addEventListener('click', () => { hideMenu(); it.action(); });
      ctxMenu.appendChild(b);
    }
    ctxMenu.style.left = e.clientX + 'px';
    ctxMenu.style.top = e.clientY + 'px';
    ctxMenu.classList.remove('hidden');
  }
  function hideMenu() { ctxMenu.classList.add('hidden'); }
  document.addEventListener('click', hideMenu);

  function noteMenu(e, item) {
    showMenu(e, [
      { label: '✎ ' + t('Rename'), action: () => renameNote(item) },
      { label: '🗑 ' + t('Delete'), danger: true, action: () => deleteNote(item) },
    ]);
  }
  function folderMenu(e, item) {
    e.stopPropagation();
    showMenu(e, [
      { label: '＋ ' + t('New note here'), action: () => createNote(item.path) },
      { label: '📁 ' + t('New subfolder'), action: () => createFolder(item.path) },
      { label: '✎ ' + t('Rename folder'), action: () => renameFolder(item) },
      { label: '🗑 ' + t('Delete folder'), danger: true, action: () => deleteFolder(item) },
    ]);
  }

  async function renameNote(item) {
    const dir = item.path.includes('/') ? item.path.slice(0, item.path.lastIndexOf('/') + 1) : '';
    const name = prompt(t('New name:'), item.name);
    if (!name || name === item.name) return;
    const to = dir + name;
    const r = await api('rename', { from: item.path, to });
    if (!r.ok) { alert(r.error); return; }
    if (currentPath === item.path) { currentPath = to; activeTitle.textContent = to; }
    await loadTree();
  }

  async function deleteNote(item) {
    if (!confirm(t('Delete note “%s”? This action cannot be undone.', item.name))) return;
    const r = await api('delete', { path: item.path });
    if (!r.ok) { alert(r.error); return; }
    if (currentPath === item.path) {
      currentPath = null; ed.setValue(''); preview.innerHTML = '';
      edEl.classList.add('hidden'); preview.classList.add('hidden');
      emptyState.classList.remove('hidden');
      activeTitle.textContent = t('No note open');
    }
    await loadTree();
  }

  async function renameFolder(item) {
    const parent = item.path.includes('/') ? item.path.slice(0, item.path.lastIndexOf('/') + 1) : '';
    const name = prompt(t('New folder name:'), item.name);
    if (!name || name === item.name) return;
    const to = parent + name;
    const r = await api('renamedir', { from: item.path, to });
    if (!r.ok) { alert(r.error); return; }
    const prefix = item.path + '/';
    // Update paths of the open note / active folder / expanded folders.
    if (currentPath === item.path || (currentPath && currentPath.startsWith(prefix))) {
      currentPath = to + currentPath.slice(item.path.length);
      activeTitle.textContent = currentPath;
    }
    if (activeFolder === item.path || activeFolder.startsWith(prefix)) {
      activeFolder = to + activeFolder.slice(item.path.length);
    }
    for (const p of [...expanded]) {
      if (p === item.path || p.startsWith(prefix)) {
        expanded.delete(p);
        expanded.add(to + p.slice(item.path.length));
      }
    }
    localStorage.setItem('expanded', JSON.stringify([...expanded]));
    await loadTree();
  }

  async function deleteFolder(item) {
    if (!confirm(t('Delete folder “%s” and all its contents? This action cannot be undone.', item.name))) return;
    const r = await api('rmdir', { path: item.path });
    if (!r.ok) { alert(r.error); return; }
    const prefix = item.path + '/';
    if (currentPath === item.path || (currentPath && currentPath.startsWith(prefix))) {
      currentPath = null; ed.setValue(''); preview.innerHTML = '';
      edEl.classList.add('hidden'); preview.classList.add('hidden');
      emptyState.classList.remove('hidden');
      activeTitle.textContent = t('No note open');
    }
    if (activeFolder === item.path || activeFolder.startsWith(prefix)) activeFolder = '';
    await loadTree();
  }

  /* ----- helpers ----- */
  function el(tag, cls) { const e = document.createElement(tag); if (cls) e.className = cls; return e; }

  loadTree();
}
