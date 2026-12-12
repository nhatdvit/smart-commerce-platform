/**
 * "Add to home screen", as far as a browser lets a page offer it.
 *
 * Nothing can install the app by itself, and a QR code can only open a
 * link. Chrome on Android hands the page an install prompt that a tap may
 * fire; iOS Safari has no such prompt, only Share > Add to Home Screen,
 * so the page can only explain it.
 */

export type InstallMode =
  /** Not known yet, or nothing to offer: already installed, or this browser cannot. */
  | 'none'
  /** Chrome / Edge on Android: one tap on our own button. */
  | 'prompt'
  /** Safari on iPhone / iPad: show the Share steps. */
  | 'ios-steps'
  /** An iPhone browser that cannot add to the home screen (Zalo, Facebook, Chrome...). */
  | 'ios-open-safari';

/** The event Chromium fires when the page qualifies; not in lib.dom. */
export interface BeforeInstallPromptEvent extends Event {
  prompt(): Promise<void>;
  readonly userChoice: Promise<{ readonly outcome: 'accepted' | 'dismissed' }>;
}

export function isStandalone(): boolean {
  return (
    window.matchMedia('(display-mode: standalone)').matches ||
    (navigator as Navigator & { readonly standalone?: boolean }).standalone === true
  );
}

function isIos(): boolean {
  return (
    /iPad|iPhone|iPod/.test(navigator.userAgent) ||
    (navigator.userAgent.includes('Macintosh') && navigator.maxTouchPoints > 1)
  );
}

/**
 * Whether this iOS browser is real Safari. The in-app browsers (Zalo, Facebook,
 * Messenger, Instagram) and the other iOS browsers (CriOS, FxiOS, EdgiOS) all
 * lack the Share > Add to Home Screen route that matters here.
 */
function isIosSafari(): boolean {
  const ua = navigator.userAgent;

  return !/CriOS|FxiOS|EdgiOS|OPiOS|FBAN|FBAV|Zalo|Instagram|Line\/|Messenger/i.test(ua);
}

/** The mode for devices that never fire `beforeinstallprompt`; 'none' otherwise. */
export function staticInstallMode(): InstallMode {
  if (isStandalone() || !isIos()) {
    return 'none';
  }

  return isIosSafari() ? 'ios-steps' : 'ios-open-safari';
}

const DISMISSED_KEY = 'install-banner-dismissed-at';
/** A customer who said no is not asked again for this long. */
const QUIET_MS = 14 * 24 * 60 * 60 * 1000;

export function wasRecentlyDismissed(): boolean {
  try {
    const at = Number(window.localStorage.getItem(DISMISSED_KEY));

    return at > 0 && Date.now() - at < QUIET_MS;
  } catch {
    return false;
  }
}

export function rememberDismissed(): void {
  try {
    window.localStorage.setItem(DISMISSED_KEY, String(Date.now()));
  } catch {
    // Private mode: it simply asks again next visit.
  }
}
