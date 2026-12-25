/* "View as": an Admin sees the app as another person, with that person's View Permissions and records. What is saved there is saved in the name of that person, with that person's rights.
   It belongs to this browser tab only (see hostinger.js) and ends with "Back to my view", signing out or closing the tab. */
(function () {
  'use strict';
  var S = window.UmangServer; if (!S) return;
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
  function bar() {
    var on = S.user && S.user.viewing, b = document.getElementById('va-bar');
    if (!on) { if (b) b.remove(); return; }
    if (b) return;
    b = document.createElement('div'); b.id = 'va-bar'; b.setAttribute('role', 'status');
    b.innerHTML = '<span>You are viewing as <b>' + esc(S.user.name) + '</b>. What you save is saved in this person’s name.</span><button type="button" class="mv-btn sm">Back to my view</button>';
    b.querySelector('button').addEventListener('click', function () { S.viewAs(''); });
    document.body.insertBefore(b, document.body.firstChild);
  }
  function pick() {
    var U = window.U, head = document.querySelector('#home-view .head'), box = document.getElementById('va-pick'), may = S.canViewAs && S.user && !S.user.viewing;
    if (!may) { if (box) box.remove(); return; }
    if (!U || !U.db || !head) return;
    U.watch(U.m('users')); U.watch(U.m('user-roles'));
    if (!U.has(U.m('users'), U.m('user-roles'))) return;
    var opts = U.mact('users').filter(function (u) { return u.id !== S.user.id; }).map(function (u) { var r = U.nm('user-roles', u.role_id); return '<option value="' + esc(u.id) + '">' + esc(u.name + (r ? ' · ' + r : '')) + '</option>'; }).join('');
    if (box && box._o === opts) return;
    if (!box) { box = document.createElement('div'); box.id = 'va-pick'; head.appendChild(box); }
    box._o = opts;
    box.innerHTML = '<label for="va-sel">View as</label><select id="va-sel"><option value="">My view</option>' + opts + '</select>';
    box.querySelector('select').addEventListener('change', function () { if (this.value) S.viewAs(this.value); });
  }
  function run() { try { bar(); pick(); } catch (e) { console.error(e); } }
  window.addEventListener('umang-auth', run); window.addEventListener('hashchange', run);
  if (window.U) { window.U.onChange(run); window.U.onBoot(run); }
  S.ready.then(run);
})();
