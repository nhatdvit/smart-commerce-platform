/**
 * The dashboard's side of Web Push: whether the server can send, registering
 * this device for the store's orders, and turning it off.
 */
import { api } from './api-client';
import { unsubscribeDevice, type PushRegistration, type PushSetup } from './web-push';

export const ADMIN_PUSH: PushSetup = {
  basePath: process.env.NEXT_PUBLIC_BASE_PATH ?? '',
  flag: 'scp.admin.push',
};

/** The server's public key, or null while notifications are switched off there. */
export async function pushPublicKey(): Promise<string | null> {
  try {
    const config = await api.get<{ readonly public_key: string | null }>('/push/config');

    return config.public_key;
  } catch {
    return null;
  }
}

export async function registerStaffDevice(registration: PushRegistration): Promise<void> {
  await api.post('/admin/push-subscription', registration);
}

/** Never throws: it also runs on the way out of a session, which must not be held up. */
export async function turnOffPush(): Promise<void> {
  try {
    const endpoint = await unsubscribeDevice(ADMIN_PUSH);

    if (endpoint !== null) {
      await api.post('/push/unsubscribe', { endpoint });
    }
  } catch {
    // The browser has already dropped the subscription; the server removes a
    // dead endpoint the first time it tries to use it.
  }
}
