/* Icons in the Action column of every list (owner, 30/12/2026: "All other action column also i want icon in all view").
   One icon and one colour for one work, everywhere. A button is still written as words (U.btn, class mv-btn, data-a ...); UmangIcons turns the words of a cell into icons, and the words become the name of the icon.
   A new button of a list needs its data-a in ACTS below; without it the words stay, and tests/action_icons_test.cjs tells it. */
(function () {
  'use strict';
  // icon: [colour, drawing]
  var PIC = {
    view: ['#0369a1', '<path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12z"/><circle cx="12" cy="12" r="3"/>'],
    edit: ['#1e40af', '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/>'],
    pdf: ['#475569', '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M12 11v7M9 15l3 3 3-3"/>'],
    history: ['#6b21a8', '<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5M12 7v5l3 2"/>'],
    cancel: ['#b91c1c', '<circle cx="12" cy="12" r="9"/><path d="M8.5 8.5l7 7M15.5 8.5l-7 7"/>'],
    del: ['#9f1239', '<path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13M10 11v5M14 11v5"/>'],
    update: ['#0f766e', '<path d="M10 6h11M10 12h11M10 18h11"/><path d="M3 6l1.5 1.5L7 5M3 12l1.5 1.5L7 11M3 18l1.5 1.5L7 17"/>'],
    assign: ['#1e40af', '<circle cx="9" cy="8" r="4"/><path d="M2 21v-1a7 7 0 0 1 12-5"/><path d="M15 18h7M19 15l3 3-3 3"/>'],
    change: ['#b45309', '<path d="M7 4L3 8l4 4M3 8h14"/><path d="M17 12l4 4-4 4M21 16H7"/>'],
    check: ['#15803d', '<circle cx="12" cy="12" r="9"/><path d="M8 12.5l3 3 5-6"/>'],
    send: ['#0f766e', '<path d="M22 2L11 13"/><path d="M22 2l-7 20-4-9-9-4z"/>'],
    follow: ['#0369a1', '<path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7A8.38 8.38 0 0 1 4 11.5a8.5 8.5 0 0 1 4.7-7.6A8.38 8.38 0 0 1 12.5 3h.5A8.48 8.48 0 0 1 21 11v.5z"/>'],
    prepare: ['#0e7490', '<path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9z"/><path d="M14 3v6h6M8 13h8M8 17h5"/>'],
    quote: ['#15803d', '<path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9z"/><path d="M14 3v6h6M12 12v6M9 15h6"/>'],
    project: ['#15803d', '<path d="M3 6a2 2 0 0 1 2-2h4l2 3h8a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><path d="M12 10.5v6M9 13.5h6"/>'],
    job: ['#15803d', '<rect x="3" y="7" width="18" height="13" rx="2"/><path d="M8 7V5a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2M12 11v5M9.5 13.5h5"/>'],
    tojob: ['#0369a1', '<path d="M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.7 1.7"/><path d="M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.7-1.7"/>'],
    sheet: ['#7c2d12', '<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4V2.5h6V4M9 10h6M9 14h6"/>'],
    qc: ['#15803d', '<path d="M12 2l8 3v6c0 5-3.5 9-8 11-4.5-2-8-6-8-11V5z"/><path d="M8.5 12l2.5 2.5 4.5-5"/>'],
    truck: ['#0369a1', '<path d="M1 4h13v12H1z"/><path d="M14 8h4l3 4v4h-7z"/><circle cx="5.5" cy="18" r="2"/><circle cx="17.5" cy="18" r="2"/>'],
    order: ['#0f766e', '<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4V2.5h6V4M12 9.5v7M8.5 13h7"/>'],
    eway: ['#b45309', '<path d="M1 4h13v12H1z"/><path d="M14 8h4l3 4v4h-7z"/><circle cx="5.5" cy="18" r="2"/><circle cx="17.5" cy="18" r="2"/>'],
    upload: ['#1d4ed8', '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M12 18v-7M9 14l3-3 3 3"/>'],
    bill: ['#b45309', '<path d="M5 2v20l2.5-1.5L10 22l2-1.5 2 1.5 2.5-1.5L19 22V2l-2.5 1.5L14 2l-2 1.5L10 2 7.5 3.5z"/><path d="M9 9h6M9 13h6"/>'],
    rate: ['#7c2d12', '<path d="M20.5 13.5l-7 7a2 2 0 0 1-2.8 0L3 12.8V3h9.8l7.7 7.7a2 2 0 0 1 0 2.8z"/><circle cx="8" cy="8" r="1.5"/>'],
    tally: ['#0f766e', '<path d="M12 16V4M7 9l5-5 5 5"/><path d="M4 16v4h16v-4"/>'],
    money: ['#15803d', '<path d="M6 4h12M6 9h12M6 4h4a5 5 0 0 1 0 10H6l8 7"/>'],
    adjust: ['#0369a1', '<circle cx="9" cy="9" r="6"/><path d="M15.5 9.3A6 6 0 1 1 9.3 15.5"/>'],
    refund: ['#6b21a8', '<path d="M9 14L4 9l5-5"/><path d="M4 9h11a5 5 0 0 1 0 10h-4"/>'],
    undo: ['#9f1239', '<path d="M3 4v6h6"/><path d="M3.5 14a9 9 0 1 0 2.1-9.4L3 10"/>'],
    ledger: ['#0f766e', '<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20V2H6.5A2.5 2.5 0 0 0 4 4.5z"/><path d="M4 19.5A2.5 2.5 0 0 0 6.5 22H20v-5"/>'],
    rework: ['#b45309', '<path d="M20.5 12a8.5 8.5 0 0 1-15 5.5L3 15M3.5 12a8.5 8.5 0 0 1 15-5.5L21 9"/><path d="M21 4v5h-5M3 20v-5h5"/>'],
    done: ['#059669', '<path d="M5 12l5 5 9-10"/>'],
    list: ['#0369a1', '<path d="M8 6h13M8 12h13M8 18h13"/><path d="M3.5 6h.01M3.5 12h.01M3.5 18h.01"/>'],
    less: ['#9a3412', '<path d="M4 6h16M4 12h7M4 18h7"/><path d="M15 15h6"/>'],
    box: ['#b45309', '<path d="M21 8l-9-5-9 5v8l9 5 9-5z"/><path d="M3 8l9 5 9-5M12 13v8"/>'],
    open: ['#0f766e', '<path d="M5 12h14M13 6l6 6-6 6"/>'],
    unlock: ['#b45309', '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 7.5-2"/>'],
    recce: ['#b45309', '<path d="M12 21s-7-6.2-7-11a7 7 0 0 1 14 0c0 4.8-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/>'],
    design: ['#6b21a8', '<path d="M12 19l7-7 3 3-7 7-3-3z"/><path d="M18 13l-1.5-7.5L2 2l3.5 14.5L13 18l5-5z"/><circle cx="11" cy="11" r="2"/>']
  };
  // icon: the buttons that have it (data-a, data-act, "ops:" data-ops, or the name of data-dpdf, data-pfpdf, data-rcpdf, data-qpdf)
  var ACTS = {
    view: 'q-view j-view p-view c-view wo-view',
    history: 'st-history d-history design-history recce-history',
    pdf: 'q-pdf wo-pdf ops:job-pdf ops:project-sheet dpdf pfpdf rcpdf qpdf',
    edit: 'edit q-edit q-revise j-edit p-edit recce-edit design-edit recce-worked-edit d-edit w-edit tpl-edit pf-edit rc-edit cn-edit i-edit wo-edit fr-revise msx-acc msx-more',
    cancel: 'q-cancel j-cancel p-cancel p-cancel-order pf-cancel sr-cancel mr-cancel cn-cancel wo-cancel vm-cancel',
    del: 'delete-master recce-delete recce-worked-delete w-del tpl-del',
    undo: 'q-restore ta-back rf-undo rc-reverse rc-undo rc-uncert rc-open-cancel vf-reverse vf-refund-reverse vf-unallocate vo-cancel vt-undo',
    update: 'recce-update design-update st-update ins-update c-resolve',
    assign: 'st-assign ta-go ins-assign c-assign p-quote-give',
    change: 'st-change ins-change wo-change',
    check: 'q-check q-charge-ok design-approve',
    send: 'q-send pf-sent i-sent mr-send msx-resend',
    follow: 'fu q-outcome i-fu',
    prepare: 'q-prepare',
    quote: 'p-quote',
    project: 'p-create mp-create',
    job: 'dj-add p-job',
    tojob: 'dj-link',
    sheet: 'p-sheet',
    qc: 'qc-check',
    truck: 'p-deliver', eway: 'i-eway', order: 'wo-from-tasks',
    upload: 'd-cert d-receiving recce-ppt ins-ppt',
    bill: 'pf-make p-proforma wo-bill',
    rate: 'dr-open',
    tally: 'pf-give rc-post cn-post mi-post wk-go',
    money: 'rc-advance rc-new i-pay wo-pay vf-pay-vendor',
    adjust: 'rc-adjust vf-allocate',
    refund: 'rf-add vf-refund',
    ledger: 'rc-ledger pv-open',
    rework: 'sr-rework c-rework',
    done: 'p-complete vm-update',
    unlock: 'pf-unlock rc-unlock cn-unlock mi-unlock',
    list: 'wo-list',
    less: 'wo-cancel-qty',
    box: 'mi-issue-wo',
    recce: 'p-recce',
    design: 'p-design'
  }, OF = {};
  Object.keys(ACTS).forEach(function (k) { ACTS[k].split(' ').forEach(function (a) { OF[a] = k; }); });
  function kind(at, label) {
    var m = /\bdata-(?:a|act)="([^"]*)"/.exec(at) || /\bdata-(ops)="([^"]*)"/.exec(at) || /\bdata-(dpdf|pfpdf|rcpdf|qpdf)="/.exec(at), a = !m ? '' : m[1] === 'ops' ? 'ops:' + m[2] : m[1], k = OF[a];
    if (k === 'history' && /^View/.test(label)) return 'view';
    if (a === 'c-assign' && label === 'Reassign') return 'change';
    return k;
  }
  function svg(k) { return '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + PIC[k][1] + '</svg>'; }
  function look(k, label) { return ' style="background:' + PIC[k][0] + '" title="' + label + '" aria-label="' + label + '">' + svg(k); } // label is HTML already
  function buttons(html) {
    return String(html == null ? '' : html).replace(/<a class="mv-btn[^"]*" href="([^"]+)">([^<]*)<\/a>/g, function (all, href, label) { return '<a class="ico-act" href="' + href + '"' + look('open', label) + '</a>'; }).replace(/<button\b([^>]*\bclass="mv-btn[^"]*"[^>]*)>([\s\S]*?)<\/button>/g, function (all, at, inner) {
      var t = /\b(?:aria-label|title)="([^"]*)"/.exec(at), label = inner.replace(/<svg[\s\S]*?<\/svg>/g, '').replace(/<[^>]+>/g, '').replace(/^[\s\uFF0B+]+|\s+$/g, '') || (t ? t[1] : ''), k = label && kind(at, label);
      return k ? '<button' + at.replace(/\bclass="[^"]*"/, 'class="ico-act"').replace(/\s(?:style|title|aria-label)="[^"]*"/g, '') + look(k, label) + '</button>' : all;
    });
  }
  // The cell of an Action column. Icons stand in one line.
  window.UmangIcons = function (html) { var h = buttons(html); return h.indexOf('class="ico-act') >= 0 && !/^\s*<span class="(?:row-acts|ico-acts)[^"]*">/.test(h) ? '<span class="ico-acts">' + h + '</span>' : h; };
  window.UmangIcons.buttons = buttons;
  window.UmangIcons.svg = svg; // the drawing alone, by the name of the icon
  // The columns of a list with icons in the Action column. The Pending E-Way Bill screen stays as it is (owner, 22/12/2026).
  window.UmangIcons.cols = function (cols) {
    if (/^#?invoices\.pending-e-way-bill/.test(location.hash)) return cols;
    return cols.map(function (c) { if (c[2] !== 'act') return c; var d = c.slice(), f = c[1]; d[1] = function () { return window.UmangIcons(f.apply(this, arguments)); }; return d; });
  };

  /* The name of an icon: at once when the mouse or the keyboard is on it; on a phone or tablet when it is held (then nothing is opened). */
  var tip = null, held = 0, timer = 0, skip = false;
  function hide() { clearTimeout(timer); if (tip) tip.hidden = true; }
  function show(b) {
    var t = b.getAttribute('aria-label') || b.getAttribute('title'); if (!t) return; if (b.title) b.removeAttribute('title'); // else the browser shows its own a second later
    if (!tip) { tip = document.createElement('div'); tip.id = 'ico-tip'; tip.setAttribute('role', 'tooltip'); document.body.appendChild(tip); }
    tip.textContent = t; tip.hidden = false; var r = b.getBoundingClientRect(), w = tip.offsetWidth, h = tip.offsetHeight, up = r.top - h - 7;
    tip.style.left = Math.max(6, Math.min(r.left + r.width / 2 - w / 2, document.documentElement.clientWidth - w - 6)) + 'px'; tip.style.top = (up < 6 ? r.bottom + 7 : up) + 'px';
  }
  function of(e) { return e.target && e.target.closest ? e.target.closest('.ico-act, .master-icon') : null; }
  document.addEventListener('pointerover', function (e) { if (e.pointerType === 'touch') return; var b = of(e); if (b) show(b); else hide(); });
  document.addEventListener('focusin', function (e) { var b = of(e); if (b && b.matches(':focus-visible')) show(b); else hide(); });
  document.addEventListener('pointerdown', function (e) { hide(); skip = false; var b = e.pointerType === 'touch' ? of(e) : null; if (b) timer = setTimeout(function () { skip = true; show(b); clearTimeout(held); }, 400); });
  document.addEventListener('pointerup', function (e) { clearTimeout(timer); if (skip) held = setTimeout(hide, 1500); });
  document.addEventListener('pointercancel', function () { clearTimeout(timer); });
  document.addEventListener('contextmenu', function (e) { if (skip && of(e)) e.preventDefault(); });
  document.addEventListener('click', function (e) { if (skip && of(e)) { skip = false; e.preventDefault(); e.stopImmediatePropagation(); return; } hide(); }, true);
  window.addEventListener('scroll', hide, true); window.addEventListener('hashchange', hide); document.addEventListener('keydown', function (e) { if (e.key === 'Escape') hide(); });
})();
