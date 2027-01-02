// Nothing is cached, so savings figures are never stale or left on the phone.
// Without internet, show a short message instead of the browser's error page.
self.addEventListener('fetch', function (event) {
  if (event.request.mode !== 'navigate') return;
  event.respondWith(fetch(event.request).catch(function () {
    return new Response('<meta name="viewport" content="width=device-width"><p style="font:18px sans-serif;padding:24px">You are offline. Connect to the internet and reload.</p>',
      { headers: { 'Content-Type': 'text/html; charset=utf-8' } });
  }));
});
