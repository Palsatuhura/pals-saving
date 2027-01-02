// Loaded in <head> so the saved theme applies before the page is drawn.
(function () {
  var theme;
  try { theme = localStorage.getItem('theme'); } catch (e) {}
  if (!theme) theme = matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
  document.documentElement.dataset.theme = theme;
  document.documentElement.classList.add('loading');
  try { if (localStorage.getItem('mini') === '1') document.documentElement.classList.add('mini'); } catch (e) {}
})();

document.addEventListener('click', function (event) {
  if (event.target.closest('.theme')) {
    var next = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
    document.documentElement.dataset.theme = next;
    try { localStorage.setItem('theme', next); } catch (e) {}
  }
  var eye = event.target.closest('.eye');
  if (eye) {
    var input = eye.parentNode.querySelector('input');
    var show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    eye.textContent = show ? 'Hide' : 'Show';
  }
});

document.addEventListener('click', function (event) {
  if (event.target.closest('.menu')) {
    if (matchMedia('(max-width: 800px)').matches) document.body.classList.toggle('open');
    else {
      var mini = document.documentElement.classList.toggle('mini');
      try { localStorage.setItem('mini', mini ? '1' : '0'); } catch (e) {}
    }
  }
  else if (!event.target.closest('.sidebar')) document.body.classList.remove('open');
});

// Installing as an app (needs https or localhost).
if ('serviceWorker' in navigator) navigator.serviceWorker.register('sw.js').catch(function () {});

var installPrompt;
window.addEventListener('beforeinstallprompt', function (event) {
  event.preventDefault();
  installPrompt = event;
  var button = document.querySelector('.install');
  if (button) button.hidden = false;
});
document.addEventListener('click', function (event) {
  var button = event.target.closest('.install');
  if (!button || !installPrompt) return;
  installPrompt.prompt();
  installPrompt = null;
  button.hidden = true;
});

// App lock: the device's fingerprint, face or screen lock.
function toBytes(text) {
  return Uint8Array.from(atob(text.replace(/-/g, '+').replace(/_/g, '/')), function (c) { return c.charCodeAt(0); });
}
function toText(buffer) { return btoa(String.fromCharCode.apply(null, new Uint8Array(buffer))); }

function send(csrf, fields) {
  var body = new FormData();
  body.append('csrf', csrf);
  Object.keys(fields).forEach(function (k) { body.append(k, fields[k]); });
  return fetch('lock.php', { method: 'POST', body: body }).then(function (r) { return r.json(); }).then(function (data) {
    if (data.error) throw new Error(data.error);
    return data;
  });
}

function showLockError(error) {
  var box = document.getElementById('lock-error');
  box.textContent = error.name === 'NotAllowedError' ? 'Cancelled or timed out. Try again.' : error.message;
  box.hidden = false;
}

function unlock(button) {
  var csrf = button.dataset.csrf;
  send(csrf, { action: 'challenge' }).then(function (data) {
    return navigator.credentials.get({ publicKey: {
      challenge: toBytes(data.challenge), userVerification: 'required', timeout: 60000,
      allowCredentials: [{ type: 'public-key', id: toBytes(button.dataset.id), transports: ['internal'] }]
    } });
  }).then(function (c) {
    return send(csrf, { action: 'unlock', id: c.id, client: toText(c.response.clientDataJSON),
      auth: toText(c.response.authenticatorData), signature: toText(c.response.signature) });
  }).then(function () { location.replace('index.php'); }).catch(showLockError);
}

function enableLock(form) {
  var csrf = form.dataset.csrf;
  if (!window.PublicKeyCredential) return showLockError(new Error('This browser does not support device locks.'));
  send(csrf, { action: 'check', password: form.querySelector('input').value }).then(function (data) {
    return navigator.credentials.create({ publicKey: {
      challenge: toBytes(data.challenge),
      rp: { name: 'Pals Saving' },
      user: { id: new TextEncoder().encode('user-' + data.userId), name: data.name, displayName: data.name },
      pubKeyCredParams: [{ type: 'public-key', alg: -7 }, { type: 'public-key', alg: -257 }],
      authenticatorSelection: { authenticatorAttachment: 'platform', userVerification: 'required' },
      timeout: 60000
    } });
  }).then(function (c) {
    return send(csrf, { action: 'register', id: c.id, client: toText(c.response.clientDataJSON),
      auth: toText(c.response.getAuthenticatorData()), key: toText(c.response.getPublicKey()) });
  }).then(function () { location.reload(); }).catch(showLockError);
}

document.addEventListener('click', function (event) {
  var button = event.target.closest('#unlock');
  if (button) unlock(button);
  var off = event.target.closest('#lock-off');
  if (off && confirm('Turn off the app lock on this device?')) {
    send(off.dataset.csrf, { action: 'disable' }).then(function () { location.reload(); }).catch(showLockError);
  }
});
document.addEventListener('submit', function (event) {
  if (event.target.id !== 'lock-on') return;
  event.preventDefault();
  enableLock(event.target);
});

// Lock again after the app has been in the background for a minute.
var hiddenAt = 0;
document.addEventListener('visibilitychange', function () {
  if (document.hidden) hiddenAt = Date.now();
  else if (hiddenAt) document.documentElement.classList.remove('loading');
  else if (hiddenAt && document.body.dataset.lock && Date.now() - hiddenAt > 60000) location.replace('lock.php');
});

// Confirmation dialogs, messages, loading state and Escape for the menu.
document.addEventListener('click', function (event) {
  var opener = event.target.closest('[data-open]');
  if (opener) document.getElementById(opener.dataset.open).showModal();
  if (event.target.closest('[data-print]')) window.print();
  if (event.target.closest('[data-close]')) event.target.closest('dialog').close();
  if (event.target.closest('.toast .close')) event.target.closest('.toast').remove();
});
document.addEventListener('DOMContentLoaded', function () {
  var toast = document.querySelector('.toast.ok');
  if (toast) setTimeout(function () { toast.remove(); }, 6000);
});
document.addEventListener('submit', function (event) {
  var button = event.submitter;
  if (!button || event.defaultPrevented || event.target.id === 'lock-on') return;
  if (button.classList.contains('busy')) return event.preventDefault();
  button.classList.add('busy');
  setTimeout(function () {   // a download does not leave the page
    button.classList.remove('busy');
    var dialog = button.closest('dialog');
    if (dialog) dialog.close();
  }, 4000);
});
document.addEventListener('keydown', function (event) {
  if (event.key === 'Escape') document.body.classList.remove('open');
});
window.addEventListener('pageshow', function () {
  document.querySelectorAll('.busy').forEach(function (b) { b.classList.remove('busy'); });
});

// Loading animation: while a page opens and while moving to the next one.
function loading(on) { document.documentElement.classList.toggle('loading', on); }
window.addEventListener('load', function () { loading(false); });
window.addEventListener('pageshow', function () { loading(false); });
setTimeout(function () { loading(false); }, 8000);   // never stay stuck
document.addEventListener('click', function (event) {
  var link = event.target.closest('a[href]');
  if (!link || event.defaultPrevented || event.button || event.ctrlKey || event.metaKey || event.shiftKey) return;
  var href = link.getAttribute('href');
  if (link.target || link.hasAttribute('download') || href.charAt(0) === '#' || /[?&]csv/.test(href) || link.origin !== location.origin) return;
  loading(true);
});
document.addEventListener('submit', function (event) {
  if (event.defaultPrevented || (event.submitter && event.submitter.hasAttribute('data-download'))) return;
  if (event.target.method === 'dialog') return;
  loading(true);
});
