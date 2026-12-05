'use client';

import { useCallback, useEffect, useRef, useState } from 'react';

import { CUSTOMER_PUSH, followOrder, pushPublicKey, turnOffPush } from '@/lib/push-api';
import {
  currentSubscription,
  readPushState,
  subscribeDevice,
  type PushState,
} from '@/lib/web-push';

export interface FollowedOrder {
  readonly id: string;
  /** Null for a signed-in customer. */
  readonly guestOrderToken: string | null;
}

/**
 * "Tell me about this order". Once the device is on, every order shown beside
 * it is followed without asking again.
 */
export function PushOptIn({ orders }: { readonly orders: readonly FollowedOrder[] }) {
  const [state, setState] = useState<PushState>('checking');
  const [publicKey, setPublicKey] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [failed, setFailed] = useState(false);
  const followed = useRef(new Set<string>());
  const latest = useRef(orders);
  latest.current = orders;
  const orderKey = orders.map((order) => order.id).join(',');

  useEffect(() => {
    let cancelled = false;

    void (async () => {
      const key = await pushPublicKey();
      const next = await readPushState(CUSTOMER_PUSH, key).catch(() => 'unavailable' as const);

      if (!cancelled) {
        setPublicKey(key);
        setState(next);
      }
    })();

    return () => {
      cancelled = true;
    };
  }, []);

  const followAll = useCallback(async (): Promise<void> => {
    const registration = await currentSubscription(CUSTOMER_PUSH);

    if (registration === null) {
      return;
    }
    for (const order of latest.current) {
      if (!followed.current.has(order.id)) {
        await followOrder(order.id, order.guestOrderToken, registration);
        followed.current.add(order.id);
      }
    }
  }, []);

  useEffect(() => {
    if (state === 'on') {
      followAll().catch(() => setFailed(true));
    }
  }, [state, orderKey, followAll]);

  function enable(): void {
    if (publicKey === null) {
      return;
    }
    setBusy(true);
    setFailed(false);
    // Called before anything is awaited: iOS only asks straight from a tap.
    subscribeDevice(CUSTOMER_PUSH, publicKey)
      .then((registration) => setState(registration === null ? 'blocked' : 'on'))
      .catch(() => setFailed(true))
      .finally(() => setBusy(false));
  }

  function disable(): void {
    setBusy(true);
    followed.current.clear();
    void turnOffPush().finally(() => {
      setState('off');
      setBusy(false);
    });
  }

  if (state === 'checking' || state === 'unavailable') {
    return null;
  }

  return (
    <div className="push-optin" role="status">
      {state === 'needs-install' ? (
        <span>
          Muốn nhận thông báo trên iPhone: bấm <strong>Chia sẻ</strong> →{' '}
          <strong>Thêm vào MH chính</strong>, rồi mở quán từ biểu tượng đó.
        </span>
      ) : null}
      {state === 'blocked' ? (
        <span>Thông báo đang bị chặn. Bạn có thể bật lại trong cài đặt của trình duyệt.</span>
      ) : null}
      {state === 'off' ? (
        <>
          <span>Nhận thông báo khi quán nhận đơn, làm xong món hoặc hủy đơn.</span>
          <button type="button" className="btn btn-yellow" disabled={busy} onClick={enable}>
            {busy ? 'Đang bật...' : 'Bật thông báo'}
          </button>
        </>
      ) : null}
      {state === 'on' ? (
        <>
          <span>Thiết bị này sẽ nhận thông báo về đơn của bạn.</span>
          <button type="button" className="link-button" disabled={busy} onClick={disable}>
            Tắt
          </button>
        </>
      ) : null}
      {failed ? <span className="push-optin-error">Chưa bật được, vui lòng thử lại.</span> : null}
    </div>
  );
}
