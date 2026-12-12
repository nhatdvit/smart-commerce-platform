'use client';

import { useCallback, useEffect, useState } from 'react';

import { ADMIN_PUSH, pushPublicKey, registerStaffDevice, turnOffPush } from '@/lib/push-api';
import {
  currentSubscription,
  readPushState,
  subscribeDevice,
  type PushState,
} from '@/lib/web-push';

/** Where "not now" on the banner is remembered. */
const LATER_KEY = 'scp.admin.push.later';

export interface StaffPush {
  readonly state: PushState;
  readonly busy: boolean;
  /** Whether to put the offer in front of the operator unasked. */
  readonly offer: boolean;
  readonly enable: () => void;
  readonly disable: () => Promise<void>;
  readonly dismiss: () => void;
}

export function useStaffPush(signedIn: boolean, notify: (message: string) => void): StaffPush {
  const [state, setState] = useState<PushState>('checking');
  const [publicKey, setPublicKey] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [dismissed, setDismissed] = useState(true);

  useEffect(() => {
    if (!signedIn) {
      setState('checking');

      return;
    }
    let cancelled = false;
    setDismissed(window.localStorage.getItem(LATER_KEY) !== null);

    void (async () => {
      const key = await pushPublicKey();
      const next = await readPushState(ADMIN_PUSH, key).catch(() => 'unavailable' as const);

      if (cancelled) {
        return;
      }
      setPublicKey(key);
      setState(next);

      // Told again on every visit: whoever is signed in now is who this
      // device belongs to.
      if (next === 'on') {
        const registration = await currentSubscription(ADMIN_PUSH);
        if (registration !== null) {
          await registerStaffDevice(registration).catch(() => undefined);
        }
      }
    })();

    return () => {
      cancelled = true;
    };
  }, [signedIn]);

  const enable = useCallback((): void => {
    if (publicKey === null) {
      return;
    }
    setBusy(true);
    // Called before anything is awaited: iOS only asks straight from a tap.
    subscribeDevice(ADMIN_PUSH, publicKey)
      .then(async (registration) => {
        if (registration === null) {
          setState('blocked');
          notify('Trình duyệt đang chặn thông báo.');

          return;
        }
        await registerStaffDevice(registration);
        setState('on');
        notify('Đã bật thông báo trên thiết bị này.');
      })
      .catch(async () => {
        await turnOffPush();
        setState('off');
        notify('Chưa bật được thông báo, vui lòng thử lại.');
      })
      .finally(() => setBusy(false));
  }, [publicKey, notify]);

  const disable = useCallback(async (): Promise<void> => {
    await turnOffPush();
    setState((current) => (current === 'on' ? 'off' : current));
  }, []);

  const dismiss = useCallback((): void => {
    window.localStorage.setItem(LATER_KEY, '1');
    setDismissed(true);
  }, []);

  return {
    state,
    busy,
    offer: !dismissed && (state === 'off' || state === 'needs-install'),
    enable,
    disable,
    dismiss,
  };
}
