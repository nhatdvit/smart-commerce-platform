'use client';

import { useEffect, useState } from 'react';

import {
  isStandalone,
  rememberDismissed,
  staticInstallMode,
  wasRecentlyDismissed,
  type BeforeInstallPromptEvent,
  type InstallMode,
} from '@/lib/install-app';

/**
 * Invites a first-time visitor to put the shop on their home screen.
 *
 * Shown once per two weeks at most, never inside the installed app, and only
 * where something can actually be done: a tap on Android, the Share steps on
 * Safari, "open in Safari" in an iPhone in-app browser.
 */
export function InstallBanner() {
  const [mode, setMode] = useState<InstallMode>('none');
  const [deferred, setDeferred] = useState<BeforeInstallPromptEvent | null>(null);

  useEffect(() => {
    if (isStandalone() || wasRecentlyDismissed()) {
      return;
    }

    setMode(staticInstallMode());

    function onPrompt(event: Event): void {
      // Keep the event so our own button can fire it; the mini-infobar stays away.
      event.preventDefault();
      setDeferred(event as BeforeInstallPromptEvent);
      setMode('prompt');
    }
    function onInstalled(): void {
      setDeferred(null);
      setMode('none');
    }

    window.addEventListener('beforeinstallprompt', onPrompt);
    window.addEventListener('appinstalled', onInstalled);

    return () => {
      window.removeEventListener('beforeinstallprompt', onPrompt);
      window.removeEventListener('appinstalled', onInstalled);
    };
  }, []);

  function dismiss(): void {
    rememberDismissed();
    setMode('none');
  }

  function install(): void {
    if (deferred === null) {
      return;
    }
    // Straight from the tap: the browser refuses a prompt that is not.
    void deferred.prompt();
    void deferred.userChoice.finally(() => {
      setDeferred(null);
      setMode('none');
    });
  }

  if (mode === 'none') {
    return null;
  }

  return (
    <div className="install-banner" role="region" aria-label="Cài ứng dụng">
      <div className="install-banner-text">
        <strong>Thêm quán vào màn hình chính</strong>
        {mode === 'prompt' ? <span>Mở nhanh như một ứng dụng, đặt món chỉ vài chạm.</span> : null}
        {mode === 'ios-steps' ? (
          <span>
            Bấm <strong>Chia sẻ</strong> (biểu tượng ô vuông có mũi tên) rồi chọn{' '}
            <strong>Thêm vào MH chính</strong>.
          </span>
        ) : null}
        {mode === 'ios-open-safari' ? (
          <span>
            Mở trang này bằng <strong>Safari</strong> (menu <strong>⋯</strong> → Mở trong Safari) để
            thêm vào màn hình chính.
          </span>
        ) : null}
      </div>
      <div className="install-banner-actions">
        {mode === 'prompt' ? (
          <button type="button" className="btn btn-yellow" onClick={install}>
            Cài ứng dụng
          </button>
        ) : null}
        <button type="button" className="link-button" onClick={dismiss}>
          Để sau
        </button>
      </div>
    </div>
  );
}
