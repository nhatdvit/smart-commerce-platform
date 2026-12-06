/*
 * Shows Web Push notifications and opens the app when one is tapped. It caches
 * nothing and intercepts no requests.
 */
self.addEventListener('install', () => self.skipWaiting());

self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

self.addEventListener('push', (event) => {
  let notice = {};
  try {
    notice = event.data.json();
  } catch {
    // A push must still show something: browsers revoke subscriptions that stay silent.
  }

  const tag = typeof notice.tag === 'string' ? notice.tag : undefined;

  event.waitUntil(
    self.registration.showNotification(notice.title || 'Bếp nhà mình', {
      body: notice.body || '',
      tag,
      // A newer message about the same order replaces the old one, audibly.
      renotify: tag !== undefined,
      icon: new URL('push-icon.png', self.registration.scope).href,
      data: { path: typeof notice.path === 'string' ? notice.path : '' },
    }),
  );
});

self.addEventListener('notificationclick', (event) => {
  event.notification.close();

  // Resolved against this app's own root, so the same file serves the
  // storefront at "/" and the dashboard under a sub-path.
  const target = new URL(event.notification.data?.path ?? '', self.registration.scope);

  if (target.origin !== self.location.origin) {
    return;
  }

  event.waitUntil(
    self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((windows) => {
      const open = windows.find((client) => new URL(client.url).pathname === target.pathname);

      return open === undefined ? self.clients.openWindow(target.href) : open.focus();
    }),
  );
});
