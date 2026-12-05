/**
 * The storefront's side of Web Push: whether the shop can send, which orders
 * this device follows, and turning it off.
 */
import { api } from './api-client';
import { unsubscribeDevice, type PushRegistration, type PushSetup } from './web-push';

export const CUSTOMER_PUSH: PushSetup = { basePath: '', flag: 'scp.push' };

/** The server's public key, or null while notifications are switched off there. */
export async function pushPublicKey(): Promise<string | null> {
  try {
    const config = await api.get<{ readonly public_key: string | null }>('/push/config');

    return config.public_key;
  } catch {
    return null;
  }
}

/** A guest proves the order is theirs with its token; a signed-in customer needs none. */
export async function followOrder(
  orderId: string,
  guestOrderToken: string | null,
  registration: PushRegistration,
): Promise<void> {
  const headers = guestOrderToken === null ? undefined : { 'X-Guest-Order-Token': guestOrderToken };

  await api.post(`/orders/${orderId}/push-subscription`, registration, headers);
}

/** Never throws: it also runs on the way out of a session, which must not be held up. */
export async function turnOffPush(): Promise<void> {
  try {
    const endpoint = await unsubscribeDevice(CUSTOMER_PUSH);

    if (endpoint !== null) {
      await api.post('/push/unsubscribe', { endpoint });
    }
  } catch {
    // The browser has already dropped the subscription; the server removes a
    // dead endpoint the first time it tries to use it.
  }
}
