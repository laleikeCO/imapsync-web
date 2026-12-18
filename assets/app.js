// app.js – Oberfläche von imapsync-web (Login, Einstellungen, Dashboard)
(() => {
  'use strict';

  // ---------------------------------------------------------------- Grundlagen

  const $    = (sel, root = document) => root.querySelector(sel);
  const csrf = $('meta[name=csrf]').content;
  const boot = JSON.parse($('#boot').textContent || '{}');
  const page = document.body.dataset.page;

  /** Baut ein DOM-Element. Texte werden immer als Text eingefügt, nie als HTML. */
  function h(tag, attrs = {}, ...kids) {
    const el = document.createElement(tag);
    for (const [k, v] of Object.entries(attrs || {})) {
      if (v == null || v === false) continue;
      if (k === 'class') el.className = v;
      else if (k.startsWith('on')) el.addEventListener(k.slice(2), v);
      else if (v === true) el.setAttribute(k, '');
      else el.setAttribute(k, v);
    }
    for (const kid of kids.flat(Infinity)) {
      if (kid == null || kid === false) continue;
      el.append(kid.nodeType ? kid : document.createTextNode(String(kid)));
    }
    return el;
  }

  const ICONS = {
    play:   '<path d="M7 5v14l11-7z"/>',
    stop:   '<rect x="6" y="6" width="12" height="12" rx="1.5"/>',
    check:  '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
    scan:   '<circle cx="11" cy="11" r="6.5"/><path d="M20 20l-4.3-4.3"/>',
    log:    '<path d="M5 6h14M5 12h14M5 18h9"/>',
    more:   '<circle cx="5" cy="12" r="1.3"/><circle cx="12" cy="12" r="1.3"/><circle cx="19" cy="12" r="1.3"/>',
    plus:   '<path d="M12 5v14M5 12h14"/>',
    upload: '<path d="M12 16V5m0 0l-4 4m4-4l4 4M5 19h14"/>',
    x:      '<path d="M6 6l12 12M18 6L6 18"/>',
    retry:  '<path d="M4 12a8 8 0 0114-5.3L20 9M20 4v5h-5M20 12a8 8 0 01-14 5.3L4 15M4 20v-5h5"/>',
    warn:   '<path d="M12 4l9 16H3z"/><path d="M12 10v4M12 17.2v.1"/>',
  };

  function icon(name, cls = 'h-4 w-4') {
    const tpl = document.createElement('template');
    tpl.innerHTML = `<svg class="${cls} flex-none" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true">${ICONS[name]}</svg>`;
    return tpl.content.firstChild;
  }

  const BTN = {
    primary:   'bg-indigo-600 hover:bg-indigo-500 text-white',
    secondary: 'bg-slate-800 hover:bg-slate-700 text-slate-100 border border-slate-700',
    danger:    'bg-red-600 hover:bg-red-500 text-white',
    ghost:     'text-slate-300 hover:text-white hover:bg-slate-800',
  };

  function btn(label, { kind = 'secondary', ic, onclick, disabled, title, type = 'button', small } = {}) {
    return h('button', {
      type, title, disabled, onclick,
      class: `inline-flex items-center justify-center gap-2 rounded-lg font-medium transition disabled:opacity-40 disabled:cursor-not-allowed ${small ? 'px-2.5 py-1.5 text-xs' : 'px-3.5 py-2 text-sm'} ${BTN[kind]}`,
    }, ic && icon(ic), label);
  }

  // ---------------------------------------------------------------- Formatierung

  const nf = new Intl.NumberFormat('de-DE');
  const fmtNum = n => (n == null ? '–' : nf.format(n));

  function fmtBytes(b) {
    if (b == null) return '–';
    const dec = v => v.toLocaleString('de-DE', { maximumFractionDigits: v < 10 ? 2 : 1 });
    if (b < 1024 ** 2) return dec(b / 1024) + ' KB';
    if (b < 1024 ** 3) return dec(b / 1024 ** 2) + ' MB';
    return dec(b / 1024 ** 3) + ' GB';
  }

  function fmtEta(s) {
    if (s >= 3600) return `noch etwa ${(s / 3600).toLocaleString('de-DE', { maximumFractionDigits: 1 })} Std.`;
    if (s >= 60) return `noch etwa ${Math.round(s / 60)} Min.`;
    return `noch ${s} Sek.`;
  }

  const fmtClock = unix => new Date(unix * 1000).toLocaleTimeString('de-DE', { hour: '2-digit', minute: '2-digit' });

  /** 'YYYY-MM-DD HH:MM:SS' → 'DD.MM. HH:MM' */
  function fmtStamp(s) {
    const m = /^(\d{4})-(\d\d)-(\d\d) (\d\d):(\d\d)/.exec(s || '');
    return m ? `${m[3]}.${m[2]}. ${m[4]}:${m[5]}` : '';
  }

  // ---------------------------------------------------------------- API

  class ApiError extends Error {
    constructor(message, code, status) {
      super(message);
      this.code = code;
      this.status = status;
    }
  }

  let sessionGone = false;

  function sessionLost(message) {
    if (sessionGone) return;
    sessionGone = true;
    toast(message + ' Die Seite wird neu geladen.', 'error');
    setTimeout(() => location.reload(), 1800);
  }

  /** POST an die API. Wirft ApiError mit einer Meldung, die dem Nutzer gezeigt werden kann. */
  async function api(action, data = {}) {
    const body = new FormData();
    body.append('action', action);
    for (const [k, v] of Object.entries(data)) {
      if (v == null) continue;
      body.append(k, v === true ? '1' : v === false ? '' : v);
    }

    let res;
    try {
      res = await fetch('/', { method: 'POST', body, headers: { 'X-CSRF-Token': csrf, Accept: 'application/json' }, credentials: 'same-origin' });
    } catch {
      throw new ApiError('Der Server ist nicht erreichbar.', 'network', 0);
    }

    let json = null;
    try { json = await res.json(); } catch { /* keine JSON-Antwort */ }
    if (!json) throw new ApiError(`Unerwartete Antwort vom Server (HTTP ${res.status}).`, 'bad_response', res.status);

    if (!json.ok) {
      const err = new ApiError(json.error?.message || 'Unbekannter Fehler.', json.error?.code, res.status);
      if (page !== 'login' && (res.status === 401 || err.code === 'csrf')) sessionLost(err.message);
      throw err;
    }
    return json;
  }

  // ---------------------------------------------------------------- Meldungen, Dialoge, Menüs

  const TOAST = {
    info:    'border-slate-700 bg-slate-900 text-slate-100',
    success: 'border-emerald-500/40 bg-emerald-950 text-emerald-100',
    error:   'border-red-500/40 bg-red-950 text-red-100',
  };

  function toast(message, type = 'info', ms) {
    const el = h('div', { class: `toast flex items-start gap-3 rounded-xl border px-4 py-3 text-sm shadow-xl ${TOAST[type]}` },
      h('p', { class: 'flex-1 break-words' }, message),
      h('button', { type: 'button', class: 'opacity-60 hover:opacity-100', 'aria-label': 'Meldung schließen', onclick: () => el.remove() }, icon('x')));
    $('#toasts').append(el);
    setTimeout(() => el.remove(), ms ?? (type === 'error' ? 10000 : 4500));
    return el;
  }

  function openModal({ title, content, width = 'max-w-lg' }) {
    const close = () => {
      wrap.remove();
      document.removeEventListener('keydown', onKey);
    };
    const onKey = e => { if (e.key === 'Escape') close(); };
    const wrap = h('div', { class: 'fixed inset-0 z-40 flex items-start sm:items-center justify-center p-4 overflow-y-auto' },
      h('div', { class: 'fixed inset-0 bg-slate-950/75 backdrop-blur-sm', onclick: close }),
      h('div', { class: `dialog relative w-full ${width} bg-slate-900 border border-slate-700 rounded-2xl shadow-2xl`, role: 'dialog', 'aria-modal': 'true', 'aria-label': title },
        h('div', { class: 'flex items-center justify-between px-5 py-4 border-b border-slate-800' },
          h('h2', { class: 'font-medium' }, title),
          h('button', { type: 'button', class: 'text-slate-400 hover:text-white', 'aria-label': 'Schließen', onclick: close }, icon('x', 'h-5 w-5'))),
        h('div', { class: 'p-5' }, content)));
    $('#overlays').append(wrap);
    document.addEventListener('keydown', onKey);
    (wrap.querySelector('input:not([type=hidden]), select, textarea') || wrap.querySelector('button[data-default]'))?.focus();
    return { close };
  }

  const INPUT = 'w-full bg-slate-950 border border-slate-700 rounded-lg px-3 py-2 text-sm placeholder-slate-500 focus:outline-none focus:border-indigo-400 focus:ring-1 focus:ring-indigo-400';

  function field(label, input, hint) {
    return h('label', { class: 'block' },
      h('span', { class: 'block text-sm text-slate-300 mb-1.5' }, label),
      input,
      hint && h('span', { class: 'block text-xs text-slate-500 mt-1' }, hint));
  }

  /**
   * Rückfrage. Mit `typed` muss der Nutzer genau diesen Text eintippen (Groß-/Kleinschreibung egal).
   * Ergebnis: true bzw. der eingetippte Text, sonst false.
   */
  function confirmDialog({ title, text, confirmLabel = 'OK', danger = false, typed = null }) {
    return new Promise(resolve => {
      let done = false;
      const finish = value => {
        if (done) return;
        done = true;
        modal.close();
        resolve(value);
      };
      const input = typed != null && h('input', { class: INPUT + ' font-mono', autocomplete: 'off', spellcheck: 'false', placeholder: typed });
      const ok = btn(confirmLabel, { kind: danger ? 'danger' : 'primary', type: 'submit' });
      ok.dataset.default = '1';
      if (input) {
        ok.disabled = true;
        input.addEventListener('input', () => { ok.disabled = input.value.trim().toLowerCase() !== typed.toLowerCase(); });
      }
      const form = h('form', { class: 'space-y-4', onsubmit: e => { e.preventDefault(); if (!ok.disabled) finish(input ? input.value.trim() : true); } },
        h('p', { class: 'text-sm text-slate-300 whitespace-pre-line' }, text),
        input && field(`Zur Bestätigung „${typed}“ eintippen`, input),
        h('div', { class: 'flex justify-end gap-2 pt-1' },
          btn('Abbrechen', { kind: 'ghost', onclick: () => finish(false) }), ok));
      const modal = openModal({ title, content: form, width: 'max-w-md' });
      const obs = new MutationObserver(() => { if (!form.isConnected) { obs.disconnect(); finish(false); } });
      obs.observe($('#overlays'), { childList: true });
    });
  }

  let closeMenu = () => {};

  /** Kleines Aufklappmenü am Knopf. items: [{label, onclick, danger, disabled}] oder null als Trenner. */
  function openMenu(anchor, items) {
    closeMenu();
    const menu = h('div', { class: 'dialog fixed z-40 min-w-56 py-1.5 bg-slate-900 border border-slate-700 rounded-xl shadow-2xl', role: 'menu' },
      items.map(it => it === null
        ? h('div', { class: 'my-1.5 border-t border-slate-800' })
        : h('button', {
            type: 'button', role: 'menuitem', disabled: it.disabled,
            class: `block w-full text-left px-3.5 py-2 text-sm disabled:opacity-40 ${it.danger ? 'text-red-300 hover:bg-red-500/10' : 'text-slate-200 hover:bg-slate-800'}`,
            onclick: () => { closeMenu(); it.onclick(); },
          }, it.label)));
    $('#overlays').append(menu);
    const r = anchor.getBoundingClientRect();
    const m = menu.getBoundingClientRect();
    menu.style.left = Math.max(8, Math.min(r.right - m.width, innerWidth - m.width - 8)) + 'px';
    menu.style.top  = (r.bottom + m.height + 8 > innerHeight ? Math.max(8, r.top - m.height - 6) : r.bottom + 6) + 'px';

    const away = e => { if (!menu.contains(e.target)) closeMenu(); };
    const key  = e => { if (e.key === 'Escape') closeMenu(); };
    closeMenu = () => {
      menu.remove();
      document.removeEventListener('pointerdown', away, true);
      document.removeEventListener('keydown', key);
      window.removeEventListener('scroll', closeMenu, true);
      closeMenu = () => {};
    };
    setTimeout(() => {
      document.addEventListener('pointerdown', away, true);
      document.addEventListener('keydown', key);
      window.addEventListener('scroll', closeMenu, true);
    });
    menu.querySelector('button:not([disabled])')?.focus();
  }

  // Abmelden (Einstellungen und Dashboard)
  document.querySelectorAll('[data-action=logout]').forEach(b => b.addEventListener('click', async () => {
    try { await api('logout'); } catch { /* Sitzung ist ohnehin weg */ }
    location.href = '/';
  }));

  // ---------------------------------------------------------------- Login

  function initLogin() {
    const stepEmail = $('#stepEmail'), stepCode = $('#stepCode');
    const email = $('#loginEmail'), code = $('#loginCode');
    const emailErr = $('#emailError'), codeErr = $('#codeError');

    const show = (el, msg) => { el.textContent = msg; el.classList.toggle('hidden', !msg); };
    const busy = (form, on) => form.querySelectorAll('button').forEach(b => { b.disabled = on; });

    stepEmail.addEventListener('submit', async e => {
      e.preventDefault();
      show(emailErr, '');
      busy(stepEmail, true);
      try {
        const res = await api('request_code', { email: email.value });
        $('#codeInfo').textContent = res.message;
        stepEmail.classList.add('hidden');
        stepCode.classList.remove('hidden');
        code.value = '';
        code.focus();
      } catch (err) {
        show(emailErr, err.message);
      } finally {
        busy(stepEmail, false);
      }
    });

    stepCode.addEventListener('submit', async e => {
      e.preventDefault();
      show(codeErr, '');
      busy(stepCode, true);
      try {
        await api('verify_code', { code: code.value });
        location.href = '/';
      } catch (err) {
        show(codeErr, err.message);
        code.select();
        busy(stepCode, false);
      }
    });

    code.addEventListener('input', () => {
      code.value = code.value.replace(/\D/g, '').slice(0, 6);
      if (code.value.length === 6) stepCode.requestSubmit();
    });

    $('#btnBack').addEventListener('click', () => {
      stepCode.classList.add('hidden');
      stepEmail.classList.remove('hidden');
      show(codeErr, '');
      email.focus();
    });
  }

  // ---------------------------------------------------------------- Einstellungen

  function initSetup() {
    const form = $('#setupForm'), err = $('#setupError');
    form.addEventListener('submit', async e => {
      e.preventDefault();
      err.classList.add('hidden');
      const data = Object.fromEntries(new FormData(form));
      for (const box of form.querySelectorAll('input[type=checkbox]')) data[box.name] = box.checked;
      try {
        await api('save_config', data);
        location.href = '/';
      } catch (ex) {
        err.textContent = ex.message;
        err.classList.remove('hidden');
      }
    });
  }

  // ---------------------------------------------------------------- Dashboard

  const DRY = {
    pending:     ['ungeprüft', 'slate'],
    queued:      ['wartet', 'slate'],
    checking:    ['wird geprüft', 'amber', true],
    checked:     ['geprüft', 'sky'],
    check_error: ['Prüfung fehlgeschlagen', 'red'],
  };
  const SYNC = {
    pending: ['ausstehend', 'slate'],
    queued:  ['wartet', 'slate'],
    running: ['läuft', 'indigo', true],
    done:    ['fertig', 'emerald'],
    error:   ['Fehler', 'red'],
  };

  function badge([label, color, spin]) {
    return h('span', { class: `badge badge-${color}` }, spin && h('span', { class: 'spinner' }), label);
  }

  function initDashboard() {
    const st = {
      accounts: boot.accounts || [],
      worker: !!boot.worker,
      hasWork: !!boot.has_work,
      skew: (boot.now || Date.now() / 1000) - Date.now() / 1000, // Uhr des Servers minus Uhr des Browsers
      filter: 'all',
      search: '',
      offline: false,
    };
    const settings = boot.settings || {};
    let lastKey = null;

    const apply = res => {
      if (res && Array.isArray(res.accounts)) {
        st.accounts = res.accounts;
        st.worker = !!res.worker;
        st.hasWork = !!res.has_work;
        st.skew = res.now - Date.now() / 1000;
      }
      render();
    };

    /** Führt eine Aktion aus, übernimmt den neuen Stand und zeigt Fehler als Meldung. */
    async function act(action, data, okMsg) {
      try {
        const res = await api(action, data);
        apply(res);
        if (okMsg) toast(typeof okMsg === 'function' ? okMsg(res) : okMsg, 'success');
        schedule(1500);
        return res;
      } catch (err) {
        if (err.status !== 401) toast(err.message, 'error');
        return null;
      }
    }

    // --- Gruppen für Filter und Überblick ---

    const isActive = a => a.status === 'running' || a.status === 'queued' || a.dry_status === 'checking' || a.dry_status === 'queued';
    const hasError = a => a.status === 'error' || a.dry_status === 'check_error';
    const FILTERS = {
      all:    ['Alle', () => true],
      open:   ['Offen', a => !a.disabled && a.status === 'pending'],
      active: ['In Arbeit', isActive],
      done:   ['Fertig', a => a.status === 'done'],
      error:  ['Fehler', hasError],
    };

    // --- Überblick ---

    function tile(label, value, sub, tone = 'text-slate-100') {
      return h('div', { class: 'bg-slate-900/60 border border-slate-800 rounded-xl px-4 py-3' },
        h('p', { class: 'text-xs text-slate-400' }, label),
        h('p', { class: `text-2xl font-semibold tabular-nums mt-0.5 ${tone}` }, value),
        h('p', { class: 'text-xs text-slate-500 mt-0.5 min-h-4' }, sub || ''));
    }

    function renderSummary() {
      const on      = st.accounts.filter(a => !a.disabled);
      const total   = on.length;
      const done    = on.filter(a => a.status === 'done').length;
      const running = on.filter(a => a.status === 'running').length;
      const waiting = on.filter(a => a.status === 'queued').length;
      const errors  = on.filter(hasError).length;
      const checked = on.filter(a => a.dry_status === 'checked' || a.size_bytes != null).length;
      const bytes   = on.reduce((s, a) => s + (a.size_bytes || 0), 0);
      const bytesDone = on.reduce((s, a) => s + (a.status === 'done' ? (a.size_bytes || 0)
        : a.status === 'running' && a.progress && a.size_bytes ? Math.min(a.size_bytes, a.progress.mib * 1048576) : 0), 0);
      const pct = n => (total ? (n / total) * 100 : 0);

      const headline = total === 0 ? 'Noch keine Konten'
        : done === total ? 'Alle Konten sind umgezogen'
        : running + waiting > 0 ? `Migration läuft – ${done} von ${total} Konten fertig`
        : `${done} von ${total} Konten fertig`;

      const box = h('div', { class: 'space-y-4' },
        st.offline && h('div', { class: 'flex items-center gap-2 rounded-xl border border-amber-500/30 bg-amber-500/10 px-4 py-2.5 text-sm text-amber-200', role: 'alert' },
          icon('warn'), 'Keine Verbindung zum Server – die Anzeige ist möglicherweise veraltet. Laufende Migrationen sind davon nicht betroffen.'),
        h('div', { class: 'bg-slate-900/60 border border-slate-800 rounded-2xl p-5' },
          h('div', { class: 'flex flex-wrap items-baseline justify-between gap-x-6 gap-y-1' },
            h('h1', { class: 'text-lg font-semibold tracking-tight' }, headline),
            bytes > 0 && h('p', { class: 'text-sm text-slate-400 tabular-nums' }, `${fmtBytes(bytesDone)} von ${fmtBytes(bytes)} kopiert`)),
          total > 0 && h('div', { class: 'mt-4 h-2.5 rounded-full bg-slate-800 overflow-hidden flex', role: 'progressbar', 'aria-valuemin': '0', 'aria-valuemax': String(total), 'aria-valuenow': String(done), 'aria-label': 'Fertige Konten' },
            h('div', { class: 'h-full bg-emerald-500 transition-all duration-700', style: `width:${pct(done)}%` }),
            h('div', { class: 'h-full bar-running transition-all duration-700', style: `width:${pct(running)}%` }),
            h('div', { class: 'h-full bg-red-500/80 transition-all duration-700', style: `width:${pct(on.filter(a => a.status === 'error').length)}%` }))),
        h('div', { class: 'grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3' },
          tile('Konten', fmtNum(total), st.accounts.length > total ? `${st.accounts.length - total} deaktiviert` : ''),
          tile('Geprüft', `${checked}/${total}`, 'Größe bekannt'),
          tile('In Arbeit', fmtNum(running), waiting ? `${waiting} warten` : '', running ? 'text-indigo-300' : undefined),
          tile('Fertig', fmtNum(done), '', done ? 'text-emerald-300' : undefined),
          tile('Fehler', fmtNum(errors), errors ? 'siehe Filter „Fehler“' : '', errors ? 'text-red-300' : undefined),
          tile('Datenmenge', bytes ? fmtBytes(bytes) : '–', bytes ? `${fmtNum(on.reduce((s, a) => s + (a.message_count || 0), 0))} Mails` : 'nach der Prüfung')));
      $('#summary').replaceChildren(box);

      $('#workerState').replaceChildren(
        h('span', { class: `h-2 w-2 rounded-full ${st.worker ? 'bg-emerald-400' : 'bg-slate-600'}` }),
        st.worker ? 'Worker aktiv – läuft ohne Browser weiter' : 'Worker im Leerlauf');
    }

    // --- Werkzeugleiste ---

    function renderToolbar() {
      const usable   = st.accounts.filter(a => !a.disabled && a.has_credentials);
      const toStart  = usable.filter(a => a.status === 'pending').length;
      const toCheck  = usable.filter(a => ['pending', 'check_error'].includes(a.dry_status) && a.status !== 'running').length;
      const failed   = usable.filter(a => a.status === 'error').length;
      const anyWork  = st.accounts.some(isActive);

      const more = btn('Mehr', { ic: 'more', onclick: e => openMenu(e.currentTarget, [
        { label: 'IMAP-Login testen …', onclick: imapTestDialog },
        { label: 'Ergebnis als CSV exportieren', onclick: exportCsv, disabled: !st.accounts.length },
        null,
        { label: 'Zugangsdaten fertiger Konten entfernen …', onclick: wipeCredentials, disabled: !st.accounts.some(a => a.status === 'done' && a.has_credentials) },
        { label: 'Alle Zielpostfächer leeren …', onclick: purgeAll, danger: true, disabled: !usable.length },
        { label: 'Alle Konten löschen …', onclick: deleteAll, danger: true, disabled: !st.accounts.length },
      ]) });

      $('#toolbar').replaceChildren(...[
        btn(toStart ? `Migration starten (${toStart})` : 'Migration starten', { kind: 'primary', ic: 'play', disabled: !toStart,
          onclick: () => act('start_all', {}, r => `${r.queued} Konten eingereiht. Die Migration läuft auch bei geschlossenem Browser weiter.`) }),
        btn(toCheck ? `Alle prüfen (${toCheck})` : 'Alle prüfen', { ic: 'scan', disabled: !toCheck, title: 'Ermittelt Größe und Anzahl der Mails, ohne etwas zu kopieren',
          onclick: () => act('dry_run_all', {}, r => `Prüfung für ${r.queued} Konten eingereiht.`) }),
        failed > 0 && btn(`Fehler erneut versuchen (${failed})`, { ic: 'retry',
          onclick: () => act('start_all', { include_errors: true }, r => `${r.queued} Konten eingereiht.`) }),
        anyWork && btn('Alles stoppen', { ic: 'stop', onclick: stopAll }),
        h('span', { class: 'flex-1' }),
        btn('Konto hinzufügen', { ic: 'plus', onclick: () => accountDialog(null) }),
        btn('CSV importieren', { ic: 'upload', onclick: () => $('#csvFile').click() }),
        more,
      ].filter(Boolean));
    }

    // --- Filter (die Suche wird nur einmal gebaut, damit der Fokus beim Tippen bleibt) ---

    const chips  = h('div', { class: 'flex flex-wrap items-center gap-1.5', role: 'tablist', 'aria-label': 'Konten filtern' });
    const search = h('input', { type: 'search', class: INPUT + ' max-w-64 py-1.5', placeholder: 'Konto suchen', 'aria-label': 'Konto suchen',
      oninput: e => { st.search = e.target.value.trim().toLowerCase(); render(); } });
    $('#filters').append(chips, h('span', { class: 'flex-1' }), search);

    function renderChips() {
      chips.replaceChildren(...Object.entries(FILTERS).map(([key, [label, test]]) => {
        const n = st.accounts.filter(test).length;
        const on = st.filter === key;
        return h('button', {
          type: 'button', role: 'tab', 'aria-selected': String(on),
          class: `px-3 py-1 rounded-full text-sm border transition ${on ? 'bg-slate-100 text-slate-900 border-slate-100' : 'border-slate-700 text-slate-300 hover:bg-slate-800'}`,
          onclick: () => { st.filter = key; render(); },
        }, `${label} `, h('span', { class: on ? 'text-slate-500' : 'text-slate-500' }, n));
      }));
    }

    // --- Kontenliste ---

    function errorBlock(err) {
      return h('div', { class: 'mt-1.5 text-xs' },
        h('p', { class: 'text-red-300 font-medium' }, err.title),
        h('p', { class: 'text-slate-400' }, err.hint),
        err.detail && h('p', { class: 'text-slate-500 font-mono break-words line-clamp-2 mt-0.5', title: err.detail }, err.detail));
    }

    function dryCell(a) {
      return h('div', {},
        badge(DRY[a.dry_status] || [a.dry_status, 'slate']),
        a.size_bytes != null && h('p', { class: 'mt-1.5 text-xs text-slate-400 tabular-nums' }, `${fmtBytes(a.size_bytes)} · ${fmtNum(a.message_count)} Mails`),
        a.dry_status === 'check_error' && a.dry_error && errorBlock(a.dry_error));
    }

    function syncCell(a) {
      const retrying = a.status === 'queued' && a.retry_at;
      const parts = [badge(retrying ? ['Neuversuch geplant', 'amber'] : SYNC[a.status] || [a.status, 'slate'])];

      if (a.status === 'running') {
        const p = a.progress;
        if (p && p.total) {
          const copied = p.total - p.left;
          parts.push(
            h('div', { class: 'mt-2 h-1.5 w-full max-w-64 rounded-full bg-slate-800 overflow-hidden' },
              h('div', { class: 'h-full bg-indigo-400 rounded-full transition-all duration-700', style: `width:${Math.min(100, (copied / p.total) * 100)}%` })),
            h('p', { class: 'mt-1 text-xs text-slate-400 tabular-nums' },
              `${fmtNum(copied)} von ${fmtNum(p.total)} Mails · ${fmtBytes(p.mib * 1048576)} · ${fmtEta(p.eta_s)}`));
        } else {
          parts.push(h('p', { class: 'mt-1.5 text-xs text-slate-400' }, 'Ordner werden abgeglichen …'));
        }
        if (a.attempts > 1) parts.push(h('p', { class: 'text-xs text-slate-500' }, `Versuch ${a.attempts} von ${settings.max_attempts}`));
      } else if (retrying) {
        parts.push(h('p', { class: 'mt-1.5 text-xs text-amber-200/90' },
          `Versuch ${a.attempts} von ${settings.max_attempts} fehlgeschlagen – nächster Start um ${fmtClock(a.retry_at - st.skew)} Uhr`));
        if (a.error) parts.push(h('p', { class: 'text-xs text-slate-400' }, a.error.title));
      } else if (a.status === 'done') {
        parts.push(h('p', { class: 'mt-1.5 text-xs text-slate-400 tabular-nums' },
          `${fmtNum(a.transferred_msgs)} Mails · ${fmtBytes(a.transferred_bytes)} übertragen${a.finished_at ? ' · ' + fmtStamp(a.finished_at) : ''}`));
      } else if (a.status === 'error' && a.error) {
        parts.push(errorBlock(a.error));
      }
      return h('div', {}, parts);
    }

    function rowActions(a) {
      const busyDry  = a.dry_status === 'checking' || a.dry_status === 'queued';
      const busySync = a.status === 'running' || a.status === 'queued';
      const blocked  = a.disabled || !a.has_credentials;
      const ib = (name, title, onclick, disabled, tone = '') => h('button', {
        type: 'button', title, 'aria-label': `${title}: ${a.email}`, disabled, onclick,
        class: `p-2 rounded-lg text-slate-300 hover:text-white hover:bg-slate-800 disabled:opacity-30 disabled:hover:bg-transparent transition ${tone}`,
      }, icon(name));

      return h('div', { class: 'flex items-center justify-end gap-0.5' },
        ib('scan', 'Prüfen (ohne zu kopieren)', () => act('dry_run', { id: a.id }), blocked || busyDry || a.status === 'running'),
        busySync
          ? ib('stop', 'Stoppen', () => act('stop_job', { id: a.id }, 'Gestoppt.'))
          : ib('play', a.status === 'done' ? 'Erneut abgleichen' : 'Migration starten', () => act('start_job', { id: a.id }), blocked, 'text-indigo-300'),
        ib('log', 'Log ansehen', () => openLog(a, busyDry && !busySync ? 'dry' : 'sync')),
        ib('more', 'Weitere Aktionen', e => openMenu(e.currentTarget, [
          { label: 'Zugangsdaten testen', onclick: () => testCredentials(a), disabled: !a.has_credentials },
          { label: 'Bearbeiten …', onclick: () => accountDialog(a), disabled: busyDry || busySync },
          { label: a.disabled ? 'Aktivieren' : 'Deaktivieren', onclick: () => act('toggle_disabled', { id: a.id }) },
          { label: 'Status zurücksetzen', onclick: () => act('reset_job', { id: a.id }), disabled: a.status === 'pending' },
          null,
          { label: 'Zielpostfach leeren …', onclick: () => purgeOne(a), danger: true, disabled: !a.has_credentials },
          { label: 'Konto löschen …', onclick: () => deleteOne(a), danger: true },
        ])));
    }

    const GRID = 'md:grid md:grid-cols-[minmax(0,2.2fr)_minmax(0,1.5fr)_minmax(0,2.4fr)_auto] md:gap-4 md:items-start';

    function renderList() {
      const test = FILTERS[st.filter][1];
      const rows = st.accounts.filter(a => test(a) && (!st.search || `${a.email} ${a.new_username} ${a.old_username}`.toLowerCase().includes(st.search)));
      const list = $('#list');

      if (!st.accounts.length) {
        list.replaceChildren(h('div', { class: 'px-6 py-14 text-center' },
          h('p', { class: 'text-base font-medium' }, 'Noch keine Konten'),
          h('p', { class: 'text-sm text-slate-400 mt-1 max-w-md mx-auto' }, 'Importiere eine CSV-Datei mit den Spalten E-Mail, altes Passwort, neues Passwort und neuer Benutzername – oder lege ein einzelnes Konto an.'),
          h('div', { class: 'mt-5 flex justify-center gap-2' },
            btn('CSV importieren', { kind: 'primary', ic: 'upload', onclick: () => $('#csvFile').click() }),
            btn('Konto hinzufügen', { ic: 'plus', onclick: () => accountDialog(null) }))));
        return;
      }
      if (!rows.length) {
        list.replaceChildren(h('p', { class: 'px-6 py-10 text-center text-sm text-slate-400' }, 'Kein Konto passt zu Filter und Suche.'));
        return;
      }

      list.replaceChildren(
        h('div', { class: `hidden ${GRID} px-5 py-2.5 border-b border-slate-800 text-xs uppercase tracking-wide text-slate-500` },
          h('span', {}, 'Konto'), h('span', {}, 'Quellpostfach'), h('span', {}, 'Migration'), h('span', { class: 'text-right' }, 'Aktionen')),
        ...rows.map(a => h('div', { class: `${GRID} px-5 py-4 border-b border-slate-800/70 last:border-b-0 space-y-3 md:space-y-0 ${a.disabled ? 'opacity-50' : ''}` },
          h('div', { class: 'min-w-0' },
            h('p', { class: 'font-mono text-sm truncate', title: a.email }, a.email),
            a.new_username !== a.email && h('p', { class: 'font-mono text-xs text-slate-400 truncate', title: `Ziel: ${a.new_username}` }, `→ ${a.new_username}`),
            a.old_username !== a.email && h('p', { class: 'font-mono text-xs text-slate-500 truncate' }, `Login alt: ${a.old_username}`),
            h('div', { class: 'flex flex-wrap gap-1.5 mt-1 empty:hidden' },
              a.disabled && h('span', { class: 'badge badge-slate' }, 'deaktiviert'),
              !a.has_credentials && h('span', { class: 'badge badge-amber' }, 'Zugangsdaten entfernt'))),
          dryCell(a), syncCell(a), rowActions(a))));
    }

    function render() {
      const key = JSON.stringify([st.accounts, st.worker, st.hasWork, st.filter, st.search, st.offline, Math.round(st.skew / 30)]);
      if (key === lastKey) return;
      lastKey = key;
      renderSummary();
      renderToolbar();
      renderChips();
      renderList();
    }

    // --- Aktualisierung: schnell, solange etwas läuft; pausiert bei verdecktem Tab ---

    let timer = null, fails = 0;

    function schedule(ms) {
      clearTimeout(timer);
      timer = setTimeout(poll, ms ?? (st.hasWork || st.accounts.some(isActive) ? 3000 : 15000));
    }

    async function poll() {
      if (!document.hidden && !sessionGone) {
        try {
          const res = await api('status');
          fails = 0;
          st.offline = false;
          apply(res);
        } catch (err) {
          if (err.status !== 401 && ++fails >= 2) {
            st.offline = true;
            render();
          }
        }
      }
      if (!sessionGone) schedule();
    }

    document.addEventListener('visibilitychange', () => { if (!document.hidden) schedule(0); });

    // --- Konto anlegen / bearbeiten ---

    function accountDialog(a) {
      const edit = !!a;
      const f = {
        email:        h('input', { class: INPUT + ' font-mono', type: 'email', required: true, value: a?.email || '', autocomplete: 'off', placeholder: 'max@example.com' }),
        old_username: h('input', { class: INPUT + ' font-mono', value: a && a.old_username !== a.email ? a.old_username : '', autocomplete: 'off', placeholder: 'wie E-Mail' }),
        old_password: h('input', { class: INPUT, type: 'password', autocomplete: 'new-password', required: !edit, placeholder: edit ? 'unverändert' : '' }),
        new_username: h('input', { class: INPUT + ' font-mono', value: a && a.new_username !== a.email ? a.new_username : '', autocomplete: 'off', placeholder: 'wie E-Mail' }),
        new_password: h('input', { class: INPUT, type: 'password', autocomplete: 'new-password', required: !edit, placeholder: edit ? 'unverändert' : '' }),
      };
      const error = h('p', { class: 'hidden text-sm text-red-300', role: 'alert' });
      const group = (title, ...kids) => h('fieldset', { class: 'border border-slate-800 rounded-xl p-4 space-y-3' },
        h('legend', { class: 'px-1.5 text-xs text-slate-400' }, title), kids);

      const form = h('form', { class: 'space-y-4', novalidate: true, onsubmit: async e => {
        e.preventDefault();
        error.classList.add('hidden');
        const data = Object.fromEntries(Object.entries(f).map(([k, el]) => [k, el.value]));
        if (edit) data.id = a.id;
        try {
          apply(await api(edit ? 'update_account' : 'add_account', data));
          modal.close();
          toast(edit ? 'Konto gespeichert.' : 'Konto angelegt.', 'success');
        } catch (ex) {
          error.textContent = ex.message;
          error.classList.remove('hidden');
        }
      } },
        field('E-Mail-Adresse', f.email),
        group(`Quellserver · ${settings.source_host}`,
          field('Benutzername', f.old_username, 'Leer lassen, wenn er der E-Mail-Adresse entspricht.'),
          field('Passwort', f.old_password)),
        group(`Zielserver · ${settings.target_host}`,
          field('Benutzername', f.new_username, 'Leer lassen, wenn er der E-Mail-Adresse entspricht.'),
          field('Passwort', f.new_password)),
        error,
        h('div', { class: 'flex justify-end gap-2' },
          btn('Abbrechen', { kind: 'ghost', onclick: () => modal.close() }),
          btn(edit ? 'Speichern' : 'Anlegen', { kind: 'primary', type: 'submit' })));
      const modal = openModal({ title: edit ? 'Konto bearbeiten' : 'Konto hinzufügen', content: form });
    }

    // --- Zugangsdaten testen ---

    function resultLine(label, r) {
      return h('div', { class: 'flex gap-3 items-start' },
        h('span', { class: `mt-0.5 flex-none rounded-full p-1 ${r.ok ? 'bg-emerald-500/15 text-emerald-300' : 'bg-red-500/15 text-red-300'}` }, icon(r.ok ? 'check' : 'x', 'h-3.5 w-3.5')),
        h('div', { class: 'min-w-0' },
          h('p', { class: 'text-sm' }, `${label}: ${r.ok ? 'Login erfolgreich' : 'Login fehlgeschlagen'}`),
          h('p', { class: 'text-xs text-slate-400 font-mono break-words' }, r.msg)));
    }

    async function testCredentials(a) {
      const body  = h('div', { class: 'space-y-4' }, h('p', { class: 'text-sm text-slate-400 flex items-center gap-2' }, h('span', { class: 'spinner' }), 'Verbinde mit beiden Servern …'));
      const modal = openModal({ title: `Zugangsdaten testen – ${a.email}`, content: body });
      try {
        const res = await api('test_credentials', { id: a.id });
        body.replaceChildren(
          resultLine(`Quellserver ${settings.source_host}`, res.source),
          resultLine(`Zielserver ${settings.target_host}`, res.target),
          h('div', { class: 'flex justify-end' }, btn('Schließen', { onclick: () => modal.close() })));
      } catch (err) {
        body.replaceChildren(h('p', { class: 'text-sm text-red-300' }, err.message));
      }
    }

    function imapTestDialog() {
      const which = h('select', { class: INPUT },
        h('option', { value: 'source' }, `Quellserver – ${settings.source_host}`),
        h('option', { value: 'target' }, `Zielserver – ${settings.target_host}`));
      const user = h('input', { class: INPUT + ' font-mono', autocomplete: 'off', required: true });
      const pass = h('input', { class: INPUT, type: 'password', autocomplete: 'new-password', required: true });
      const out  = h('div', { class: 'empty:hidden' });
      const go   = btn('Login testen', { kind: 'primary', type: 'submit' });
      const form = h('form', { class: 'space-y-4', onsubmit: async e => {
        e.preventDefault();
        go.disabled = true;
        out.replaceChildren(h('p', { class: 'text-sm text-slate-400 flex items-center gap-2' }, h('span', { class: 'spinner' }), 'Verbinde …'));
        try {
          const res = await api('test_imap', { which: which.value, user: user.value, pass: pass.value });
          out.replaceChildren(resultLine(which.selectedOptions[0].textContent, res.result));
        } catch (err) {
          out.replaceChildren(h('p', { class: 'text-sm text-red-300' }, err.message));
        }
        go.disabled = false;
      } },
        h('p', { class: 'text-sm text-slate-400' }, 'Prüft einen Login direkt am Server. Die Eingaben werden nicht gespeichert.'),
        field('Server', which), field('Benutzername', user), field('Passwort', pass), out,
        h('div', { class: 'flex justify-end' }, go));
      openModal({ title: 'IMAP-Login testen', content: form });
    }

    // --- Gefährliche Aktionen: immer mit Rückfrage ---

    async function stopAll() {
      const ok = await confirmDialog({ title: 'Alles stoppen?', confirmLabel: 'Stoppen',
        text: 'Laufende und wartende Läufe werden beendet. Bereits kopierte Mails bleiben erhalten; ein späterer Start setzt dort fort.' });
      if (ok) act('stop_all', {}, 'Alle Läufe gestoppt.');
    }

    async function purgeOne(a) {
      const typed = await confirmDialog({
        title: 'Zielpostfach leeren', confirmLabel: 'Endgültig leeren', danger: true, typed: a.new_username,
        text: `Alle Mails in allen Ordnern von ${a.new_username} auf ${settings.target_host} werden gelöscht.\nDas lässt sich nicht rückgängig machen. Der Quellserver wird nicht angefasst.`,
      });
      if (typed) act('purge_target', { id: a.id, confirm: typed }, r => `Zielpostfach geleert (${r.cleared} Ordner).`);
    }

    async function purgeAll() {
      const targets = st.accounts.filter(a => !a.disabled && a.has_credentials);
      const typed = await confirmDialog({
        title: 'Alle Zielpostfächer leeren', confirmLabel: `${targets.length} Postfächer leeren`, danger: true, typed: settings.target_host,
        text: `In ${targets.length} Postfächern auf ${settings.target_host} werden alle Mails gelöscht.\nDas lässt sich nicht rückgängig machen. Der Quellserver wird nicht angefasst.`,
      });
      if (!typed) return;
      const note = toast(`Leere Postfächer … 0 von ${targets.length}`, 'info', 3600000);
      let ok = 0;
      const failed = [];
      for (const [i, a] of targets.entries()) {
        note.querySelector('p').textContent = `Leere Postfächer … ${i + 1} von ${targets.length}: ${a.new_username}`;
        try {
          apply(await api('purge_target', { id: a.id, confirm: a.new_username }));
          ok++;
        } catch (err) {
          failed.push(`${a.new_username}: ${err.message}`);
        }
      }
      note.remove();
      toast(`${ok} von ${targets.length} Zielpostfächern geleert.`, failed.length ? 'info' : 'success');
      if (failed.length) toast('Nicht geleert – ' + failed.join(' · '), 'error', 30000);
    }

    async function deleteOne(a) {
      const ok = await confirmDialog({ title: 'Konto löschen?', confirmLabel: 'Löschen', danger: true,
        text: `${a.email} wird aus der Liste entfernt, samt gespeicherten Zugangsdaten und Logs. Die Postfächer selbst bleiben unberührt.` });
      if (ok) act('delete_account', { id: a.id }, 'Konto gelöscht.');
    }

    async function deleteAll() {
      const typed = await confirmDialog({ title: 'Alle Konten löschen', confirmLabel: 'Alle löschen', danger: true, typed: 'LÖSCHEN',
        text: `Alle ${st.accounts.length} Konten werden aus der Liste entfernt, laufende Läufe gestoppt. Die Postfächer selbst bleiben unberührt.` });
      if (typed) act('delete_all', { confirm: 'LÖSCHEN' }, 'Alle Konten gelöscht.');
    }

    async function wipeCredentials() {
      const ok = await confirmDialog({ title: 'Zugangsdaten entfernen?', confirmLabel: 'Entfernen', danger: true,
        text: 'Die gespeicherten Passwörter aller fertig migrierten Konten werden gelöscht. Ergebnis und Logs bleiben erhalten. Für einen erneuten Lauf müssten die Passwörter neu eingetragen werden.' });
      if (ok) act('wipe_credentials', {}, r => `Zugangsdaten von ${r.wiped} Konten entfernt.`);
    }

    async function exportCsv() {
      try {
        const res = await api('export_csv');
        const url = URL.createObjectURL(new Blob([res.csv], { type: 'text/csv;charset=utf-8' }));
        const link = h('a', { href: url, download: res.filename, class: 'hidden' });
        document.body.append(link);
        link.click();
        link.remove();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
      } catch (err) {
        toast(err.message, 'error');
      }
    }

    // --- CSV-Import ---

    async function importCsv(file) {
      if (!file) return;
      const res = await act('upload_csv', { csv: file });
      if (!res) return;
      const parts = [`${res.added} importiert`];
      if (res.skipped) parts.push(`${res.skipped} bereits vorhanden`);
      if (res.invalid) parts.push(`${res.invalid} ungültige Zeilen übersprungen`);
      toast(parts.join(' · '), res.invalid ? 'info' : 'success', 8000);
    }

    $('#csvFile').addEventListener('change', e => {
      importCsv(e.target.files[0]);
      e.target.value = '';
    });
    const list = $('#list');
    list.addEventListener('dragover', e => { e.preventDefault(); list.classList.add('ring-2', 'ring-indigo-400'); });
    list.addEventListener('dragleave', () => list.classList.remove('ring-2', 'ring-indigo-400'));
    list.addEventListener('drop', e => {
      e.preventDefault();
      list.classList.remove('ring-2', 'ring-indigo-400');
      importCsv(e.dataTransfer.files[0]);
    });

    // --- Log-Ansicht ---

    function openLog(a, startKind) {
      let kind = startKind, timerId = null, closed = false;
      const pre    = h('pre', { class: 'log-view flex-1 overflow-auto px-5 py-4 text-xs leading-5 font-mono text-slate-300 whitespace-pre-wrap break-words', tabindex: '0' });
      const status = h('span', { class: 'text-xs text-slate-400 inline-flex items-center gap-2' });
      const tabs   = h('div', { class: 'flex gap-1.5', role: 'tablist' });

      const close = () => {
        closed = true;
        clearTimeout(timerId);
        wrap.remove();
        document.removeEventListener('keydown', onKey);
      };
      const onKey = e => { if (e.key === 'Escape') close(); };

      const drawTabs = () => tabs.replaceChildren(...[['sync', 'Migration'], ['dry', 'Prüfung']].map(([k, label]) => h('button', {
        type: 'button', role: 'tab', 'aria-selected': String(k === kind),
        class: `px-3 py-1 rounded-full text-sm border ${k === kind ? 'bg-slate-100 text-slate-900 border-slate-100' : 'border-slate-700 text-slate-300 hover:bg-slate-800'}`,
        onclick: () => { kind = k; pre.textContent = ''; drawTabs(); load(); },
      }, label)));

      async function load() {
        clearTimeout(timerId);
        if (closed) return;
        let active = false;
        try {
          const res = await api('get_log', { id: a.id, kind });
          const atEnd = pre.scrollHeight - pre.scrollTop - pre.clientHeight < 60;
          pre.textContent = res.log || 'Noch kein Log vorhanden.';
          if (atEnd) pre.scrollTop = pre.scrollHeight;
          active = res.active;
          status.replaceChildren(...(active ? [h('span', { class: 'spinner' }), 'läuft – wird laufend aktualisiert'] : ['kein Lauf aktiv']));
        } catch (err) {
          status.replaceChildren(err.message);
        }
        if (!closed) timerId = setTimeout(load, active ? 2500 : 10000);
      }

      const wrap = h('div', { class: 'fixed inset-0 z-40 flex justify-end' },
        h('div', { class: 'fixed inset-0 bg-slate-950/60', onclick: close }),
        h('aside', { class: 'drawer relative w-full max-w-3xl h-full bg-slate-900 border-l border-slate-700 flex flex-col shadow-2xl', role: 'dialog', 'aria-modal': 'true', 'aria-label': `Log von ${a.email}` },
          h('div', { class: 'px-5 py-4 border-b border-slate-800 flex items-center justify-between gap-4' },
            h('div', { class: 'min-w-0' },
              h('h2', { class: 'font-medium' }, 'Log'),
              h('p', { class: 'text-xs font-mono text-slate-400 truncate' }, a.email)),
            h('button', { type: 'button', class: 'text-slate-400 hover:text-white', 'aria-label': 'Schließen', onclick: close }, icon('x', 'h-5 w-5'))),
          h('div', { class: 'px-5 py-3 border-b border-slate-800 flex items-center justify-between gap-4' }, tabs, status),
          pre));
      $('#overlays').append(wrap);
      document.addEventListener('keydown', onKey);
      drawTabs();
      load().then(() => { pre.scrollTop = pre.scrollHeight; });
    }

    render();
    schedule();
  }

  // ---------------------------------------------------------------- Start

  if (page === 'login') initLogin();
  if (page === 'setup') initSetup();
  if (page === 'dashboard') initDashboard();
})();
