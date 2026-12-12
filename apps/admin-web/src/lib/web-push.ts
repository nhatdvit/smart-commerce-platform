/**
 * The browser side of Web Push: the service worker, the permission and the
 * subscription. What the subscription is registered FOR is the caller's
 * business.
 */

export type PushState =
  /** Not known yet. */
  | 'checking'
  /** This browser cannot, or the server has no keys: offer nothing. */
  | 'unavailable'
  /** An iPhone or iPad that has to add the app to its home screen first. */
  | 'needs-install'
  /** The person said no; only their browser settings can change that. */
  | 'blocked'
  | 'off'
  | 'on';

export interface PushRegistration {
  readonly endpoint: string;
  readonly keys: { readonly p256dh: string; readonly auth: string };
}

export interface PushSetup {
  /** The app's own root: '' for the storefront, the base path for the dashboard. */
  readonly basePath: string;
  /** localStorage key remembering that this device was turned on. */
  readonly flag: string;
}

function isSupported(): boolean {
  return (
    window.isSecureContext &&
    'serviceWorker' in navigator &&
    'PushManager' in window &&
    'Notification' in window
  );
}

/** iOS offers Web Push only to an app opened from the home screen (16.4 on). */
function needsInstall(): boolean {
  const ios =
    /iPad|iPhone|iPod/.test(navigator.userAgent) ||
    (navigator.userAgent.includes('Macintosh') && navigator.maxTouchPoints > 1);
  const standalone =
    window.matchMedia('(display-mode: standalone)').matches ||
    (navigator as Navigator & { readonly standalone?: boolean }).standalone === true;

  return ios && !standalone;
}

function scopeOf(setup: PushSetup): string {
  return new URL(`${setup.basePath}/`, window.location.origin).href;
}

async function existingRegistration(
  setup: PushSetup,
): Promise<ServiceWorkerRegistration | undefined> {
  const registrations = await navigator.serviceWorker.getRegistrations();

  // By exact scope: the storefront's worker at "/" also covers the dashboard's
  // path, and must not be mistaken for the dashboard's own.
  return registrations.find((registration) => registration.scope === scopeOf(setup));
}

async function activeRegistration(setup: PushSetup): Promise<ServiceWorkerRegistration> {
  const registration = await navigator.serviceWorker.register(`${setup.basePath}/sw.js`, {
    scope: `${setup.basePath}/`,
  });
  const pending = registration.installing ?? registration.waiting;

  if (registration.active === null && pending !== null) {
    await new Promise<void>((resolve, reject) => {
      pending.addEventListener('statechange', () => {
        if (pending.state === 'activated') {
          resolve();
        } else if (pending.state === 'redundant') {
          reject(new Error('Service worker did not activate'));
        }
      });
    });
  }

  return registration;
}

function toRegistration(subscription: PushSubscription): PushRegistration {
  const { endpoint, keys } = subscription.toJSON();

  if (endpoint === undefined || keys?.p256dh === undefined || keys.auth === undefined) {
    throw new Error('Incomplete push subscription');
  }

  return { endpoint, keys: { p256dh: keys.p256dh, auth: keys.auth } };
}

function decodeKey(base64Url: string): Uint8Array<ArrayBuffer> {
  const base64 = base64Url.replace(/-/g, '+').replace(/_/g, '/');
  const raw = window.atob(base64.padEnd(Math.ceil(base64.length / 4) * 4, '='));
  const bytes = new Uint8Array(raw.length);

  for (let index = 0; index < raw.length; index += 1) {
    bytes[index] = raw.charCodeAt(index);
  }

  return bytes;
}

export async function readPushState(
  setup: PushSetup,
  publicKey: string | null,
): Promise<PushState> {
  if (publicKey === null) {
    return 'unavailable';
  }
  if (!isSupported()) {
    return needsInstall() ? 'needs-install' : 'unavailable';
  }
  if (Notification.permission === 'denied') {
    return 'blocked';
  }
  if (Notification.permission !== 'granted' || window.localStorage.getItem(setup.flag) !== 'on') {
    return 'off';
  }

  return (await currentSubscription(setup)) === null ? 'off' : 'on';
}

export async function currentSubscription(setup: PushSetup): Promise<PushRegistration | null> {
  if (!isSupported()) {
    return null;
  }
  const registration = await existingRegistration(setup);
  const subscription = await registration?.pushManager.getSubscription();

  return subscription === null || subscription === undefined ? null : toRegistration(subscription);
}

/**
 * Must be called straight from a tap: iOS refuses the permission prompt once
 * anything else has been awaited, so asking comes first.
 *
 * @returns null when the person did not allow it
 */
export async function subscribeDevice(
  setup: PushSetup,
  publicKey: string,
): Promise<PushRegistration | null> {
  if ((await Notification.requestPermission()) !== 'granted') {
    return null;
  }

  const registration = await activeRegistration(setup);
  const options = { userVisibleOnly: true, applicationServerKey: decodeKey(publicKey) };
  let subscription: PushSubscription;

  try {
    subscription = await registration.pushManager.subscribe(options);
  } catch {
    // A subscription made with an earlier server key blocks a new one.
    await (await registration.pushManager.getSubscription())?.unsubscribe();
    subscription = await registration.pushManager.subscribe(options);
  }

  window.localStorage.setItem(setup.flag, 'on');

  return toRegistration(subscription);
}

/** @returns the endpoint that was dropped, for the server to forget too */
export async function unsubscribeDevice(setup: PushSetup): Promise<string | null> {
  window.localStorage.removeItem(setup.flag);

  if (!isSupported()) {
    return null;
  }
  const registration = await existingRegistration(setup);
  const subscription = await registration?.pushManager.getSubscription();

  if (subscription === null || subscription === undefined) {
    return null;
  }
  const { endpoint } = subscription;
  await subscription.unsubscribe();

  return endpoint;
}
