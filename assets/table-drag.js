/* Drag horizontally across wide data tables with a mouse. Delegation covers tables rendered later. */
(function () {
  var selector = '.mv-table-wrap, .ldx-tw';
  var interactive = 'a, button, input, select, textarea, label, summary, [contenteditable], [role="button"], [role="link"], [draggable="true"]';
  var drag = null;
  var suppressClick = false;

  document.addEventListener('pointerdown', function (event) {
    if (event.pointerType !== 'mouse' || event.button !== 0 || event.target.closest(interactive)) return;
    var wrap = event.target.closest(selector);
    if (!wrap || !event.target.closest('table') || wrap.scrollWidth <= wrap.clientWidth + 1) return;
    drag = { wrap: wrap, x: event.clientX, y: event.clientY, left: wrap.scrollLeft, moving: false };
  });

  document.addEventListener('pointermove', function (event) {
    if (!drag) return;
    var dx = event.clientX - drag.x;
    if (!drag.moving) {
      if (Math.abs(dx) < 5 || Math.abs(dx) < Math.abs(event.clientY - drag.y)) return;
      drag.moving = true;
      drag.wrap.classList.add('table-dragging');
      document.documentElement.classList.add('table-drag-active');
      window.getSelection()?.removeAllRanges();
    }
    drag.wrap.scrollLeft = drag.left - dx;
    event.preventDefault();
  }, { passive: false });

  function stop() {
    if (!drag) return;
    if (drag.moving) {
      suppressClick = true;
      setTimeout(function () { suppressClick = false; }, 0);
    }
    drag.wrap.classList.remove('table-dragging');
    document.documentElement.classList.remove('table-drag-active');
    drag = null;
  }
  document.addEventListener('pointerup', stop);
  document.addEventListener('pointercancel', stop);
  window.addEventListener('blur', stop);
  document.addEventListener('click', function (event) {
    if (suppressClick) { event.preventDefault(); event.stopImmediatePropagation(); suppressClick = false; }
  }, true);
  document.addEventListener('selectstart', function (event) {
    if (drag && drag.moving && drag.wrap.contains(event.target)) event.preventDefault();
  });
})();
/* Move an item line of a quotation by the handle on its left (owner, 26/12/2026): with the mouse, a finger, or the up and down arrow keys.
   The row is moved in the table and the form is read again in that order, so nothing else of a line changes. Its key (lk) goes with it: jobs and bills stay with their line. */
(function () {
  var held = null, GRIP = '#qi-wrap .qi-grip', EDGE = 80;
  function rowsOf(body) { return Array.prototype.slice.call(body.children); }
  function place(row, to) {
    var body = row.parentNode, list = rowsOf(body), from = list.indexOf(row), wrap = row.closest('.mv-table-wrap'), left = wrap.scrollLeft;
    if (to === from || to < 0 || to >= list.length) return;
    body.insertBefore(row, to > from ? list[to].nextSibling : list[to]);
    window.U.render();
    var grip = document.querySelectorAll(GRIP)[to]; if (!grip) return;
    grip.closest('.mv-table-wrap').scrollLeft = left; grip.focus({ preventScroll: true });
  }
  function draw() {
    var h = held, top = h.body.getBoundingClientRect().top, mine = h.at[h.from], all = h.at[h.at.length - 1];
    var dy = Math.max(-mine.top - 12, Math.min(all.top + all.height - mine.top - mine.height + 12, h.y - top - h.start));
    h.to = h.from;
    h.at.forEach(function (r, i) { // a line gives way when the held one covers half of it
      var mid = r.top + r.height / 2;
      if (i > h.from && mine.top + dy + mine.height > mid) h.to = i;
      if (i < h.from && mine.top + dy < mid) h.to = Math.min(h.to, i);
    });
    h.rows.forEach(function (row, i) {
      var move = i === h.from ? dy : i > h.from && i <= h.to ? -mine.height : i < h.from && i >= h.to ? mine.height : 0;
      row.style.transform = move ? 'translateY(' + move + 'px)' : '';
    });
    var spot = h.at[h.to], y = h.to > h.from ? spot.top + spot.height - mine.height : spot.top;
    h.slot.style.top = (top - h.wrap.getBoundingClientRect().top - h.wrap.clientTop + y + 3) + 'px';
  }
  // Near the top or the bottom of the window the page scrolls along, for a quotation with many lines.
  function follow() {
    if (!held) return;
    if (!held.row.isConnected) { stop(false); return; } // the form was drawn again meanwhile
    var box = held.body.getBoundingClientRect(), by = 0;
    if (held.y < EDGE && box.top < EDGE) by = -Math.ceil((EDGE - held.y) / 6);
    else if (held.y > window.innerHeight - EDGE && box.bottom > window.innerHeight - EDGE) by = Math.ceil((held.y - window.innerHeight + EDGE) / 6);
    if (by) { window.scrollBy(0, Math.max(-16, Math.min(16, by))); draw(); }
    held.frame = requestAnimationFrame(follow);
  }
  function stop(drop) {
    var h = held; if (!h) return; held = null;
    cancelAnimationFrame(h.frame); h.slot.remove(); h.wrap.classList.remove('row-moving'); h.row.classList.remove('row-held');
    h.rows.forEach(function (row) { row.style.transform = ''; });
    if (drop && h.row.isConnected) place(h.row, h.to);
  }
  document.addEventListener('pointerdown', function (event) {
    var grip = event.target.closest && event.target.closest(GRIP); if (!grip || grip.disabled || event.button || held) return;
    event.preventDefault();
    var nth = Array.prototype.indexOf.call(document.querySelectorAll(GRIP), grip);
    grip.focus({ preventScroll: true }); // a box that was being filled is finished first, which may draw the form again
    if (!grip.isConnected) { grip = document.querySelectorAll(GRIP)[nth]; if (!grip) return; }
    var row = grip.closest('tr'), body = row.parentNode, wrap = row.closest('.mv-table-wrap'), rows = rowsOf(body), top = body.getBoundingClientRect().top;
    var at = rows.map(function (r) { var b = r.getBoundingClientRect(); return { top: b.top - top, height: b.height }; }), from = rows.indexOf(row), slot = document.createElement('div');
    slot.className = 'row-slot'; slot.style.width = body.parentNode.offsetWidth + 'px'; slot.style.height = Math.max(0, at[from].height - 6) + 'px';
    wrap.insertBefore(slot, wrap.firstChild); wrap.classList.add('row-moving'); row.classList.add('row-held');
    held = { id: event.pointerId, row: row, rows: rows, body: body, wrap: wrap, at: at, from: from, to: from, y: event.clientY, start: event.clientY - top, slot: slot };
    try { grip.setPointerCapture(event.pointerId); } catch (e) {}
    draw(); held.frame = requestAnimationFrame(follow);
  });
  function moved(event) { if (!held || event.pointerId !== held.id) return false; held.y = event.clientY; if (held.row.isConnected) draw(); return true; }
  document.addEventListener('pointermove', moved);
  document.addEventListener('pointerup', function (event) { if (moved(event)) stop(true); }); // where it is let go counts, also on a slow computer
  document.addEventListener('pointercancel', function (event) { if (held && event.pointerId === held.id) stop(false); });
  window.addEventListener('blur', function () { stop(false); });
  document.addEventListener('keydown', function (event) {
    if (held) { if (event.key === 'Escape') { event.preventDefault(); event.stopPropagation(); stop(false); } return; }
    var step = event.key === 'ArrowUp' ? -1 : event.key === 'ArrowDown' ? 1 : 0, grip = step && event.target.closest && event.target.closest(GRIP); if (!grip || grip.disabled) return;
    event.preventDefault(); var row = grip.closest('tr'); place(row, rowsOf(row.parentNode).indexOf(row) + step);
  }, true);
})();
