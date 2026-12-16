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
