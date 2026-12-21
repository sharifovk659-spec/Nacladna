/* Support console: live refresh, sending without reload, emoji and ready replies. */
(function () {
  'use strict';
  var root = document.getElementById('sc');
  if (!root) { return; }
  var list = document.getElementById('sc-list');
  var msgs = document.getElementById('sc-msgs');
  var form = document.querySelector('.sc-compose');
  var ticket = root.dataset.ticket;
  var title = document.title;
  var lastList = '', lastMsgs = '', newest = null, busy = false;
  var toBottom = function () { if (msgs) { msgs.scrollTop = msgs.scrollHeight; } };
  toBottom();
  window.addEventListener('load', toBottom);

  function key() {
    var b = new Uint8Array(16);
    crypto.getRandomValues(b);
    return Array.prototype.map.call(b, function (x) { return ('0' + x.toString(16)).slice(-2); }).join('');
  }

  function poll() {
    var q = new URLSearchParams(location.search);
    q.set('ticket', document.hidden ? 0 : ticket); // a hidden tab must not mark messages as read
    return fetch('/admin/support/poll?' + q.toString(), { headers: { Accept: 'application/json' }, redirect: 'error' })
      .then(function (r) { if (!r.ok) { throw new Error(r.status); } return r.json(); })
      .then(function (d) {
        if (d.list !== lastList) { lastList = d.list; var top = list.scrollTop; list.innerHTML = d.list; list.scrollTop = top; }
        if (msgs && d.messages && d.messages !== lastMsgs) {
          var stick = msgs.scrollHeight - msgs.scrollTop - msgs.clientHeight < 80;
          // Do not restart a voice message that is being played.
          var playing = Array.prototype.some.call(msgs.querySelectorAll('audio,video'), function (m) { return !m.paused; });
          if (!playing) { lastMsgs = d.messages; msgs.innerHTML = d.messages; if (stick) { toBottom(); } }
        }
        document.querySelector('[data-unread]').textContent = d.unread;
        document.title = (d.unread ? '(' + d.unread + ') ' : '') + title;
        if (newest !== null && d.newest > newest) { notice(); }
        newest = d.newest;
      })
      .catch(function () {});
  }

  function notice() {
    var n = document.getElementById('sc-notice');
    if (!n) {
      n = document.createElement('div');
      n.id = 'sc-notice';
      n.className = 'msg';
      n.setAttribute('role', 'status');
      n.setAttribute('data-testid', 'new-notice');
      root.parentNode.insertBefore(n, root);
    }
    n.textContent = 'Новое сообщение';
    clearTimeout(n.timer);
    n.timer = setTimeout(function () { n.remove(); }, 6000);
  }

  function loop() { poll().then(function () { setTimeout(loop, document.hidden ? 15000 : 3000); }); }
  loop();

  var status = document.querySelector('[data-autosubmit]');
  if (status) {
    status.form.querySelector('button').hidden = true;
    status.addEventListener('change', function () { status.form.submit(); });
  }

  if (!form) { return; }
  var text = form.elements.body;
  var file = form.elements.file;
  var button = form.querySelector('.sc-row button');
  var insert = function (s) {
    var a = text.selectionStart, b = text.selectionEnd;
    text.value = text.value.slice(0, a) + s + text.value.slice(b);
    text.focus();
    text.selectionStart = text.selectionEnd = a + s.length;
  };
  form.addEventListener('click', function (e) {
    var emoji = e.target.closest('[data-emoji]');
    if (emoji) { insert(emoji.dataset.emoji); }
  });
  var ready = form.querySelector('[data-ready]');
  ready.addEventListener('change', function () { if (ready.value) { insert(ready.value); ready.value = ''; } });
  file.addEventListener('change', function () { form.querySelector('.sc-filename').textContent = file.files.length ? file.files[0].name : ''; });
  text.addEventListener('keydown', function (e) { if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) { e.preventDefault(); form.requestSubmit(); } });

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    if (busy || (!text.value.trim() && !file.files.length)) { text.focus(); return; }
    busy = true;
    button.disabled = true;
    // The server answers with a redirect to the ticket page that carries the success or error message.
    fetch(form.action, { method: 'POST', body: new FormData(form) })
      .then(function (r) { return r.text(); })
      .then(function (html) {
        var err = new DOMParser().parseFromString(html, 'text/html').querySelector('[data-testid="flash-error"]');
        if (err) { alert(err.textContent); return null; }
        text.value = '';
        file.value = '';
        form.querySelector('.sc-filename').textContent = '';
        form.elements.client_key.value = key();
        return poll().then(toBottom);
      })
      .catch(function () { alert('Не удалось отправить. Проверьте связь и повторите.'); })
      .then(function () { busy = false; button.disabled = false; });
  });
})();
