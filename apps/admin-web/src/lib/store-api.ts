/**
 * The store this session is scoped to, and the shop's public contact details.
 *
 * `loadStoreContext` - "which store is this session in." Every other screen
 * never needs this: the API resolves its store silently by host or default.
 * The two payment-settings endpoints are the one place the store id has to
 * travel in the URL (CLAUDE.md section 8's own example), so this is the one
 * lookup the dashboard needs before it can build them.
 *
 * `loadStoreProfile` / `saveStoreProfile` - phone, email, address and social
 * links, which the customer storefront shows in its footer. No store id in
 * the path: the API takes the store from the session, as it does for every
 * admin route that is not a payment setting.
 */

import { api } from './api-client';

export interface StoreContext {
  readonly id: string;
  readonly name: string;
  readonly slug: string;
  readonly timezone: string;
}

export async function loadStoreContext(): Promise<StoreContext> {
  return api.get<StoreContext>('/admin/store');
}

/** The five social channels, in the order the form and the storefront show them. */
export const SOCIAL_CHANNELS = ['facebook', 'zalo', 'tiktok', 'instagram', 'youtube'] as const;

export type SocialChannel = (typeof SOCIAL_CHANNELS)[number];

/** The shop's public contact details - what the storefront footer shows. */
export interface StoreProfile {
  readonly phone: string | null;
  readonly email: string | null;
  readonly address: string | null;
  readonly address_note: string | null;
  readonly social: Readonly<Record<`${SocialChannel}_url`, string | null>>;
  readonly updated_at: string | null;
}

/** What the form holds: every box is text, an empty one meaning "not set". */
export interface StoreProfileDraft {
  readonly phone: string;
  readonly email: string;
  readonly address: string;
  readonly addressNote: string;
  readonly links: Readonly<Record<SocialChannel, string>>;
}

export function draftFromProfile(profile: StoreProfile): StoreProfileDraft {
  return {
    phone: profile.phone ?? '',
    email: profile.email ?? '',
    address: profile.address ?? '',
    addressNote: profile.address_note ?? '',
    links: {
      facebook: profile.social.facebook_url ?? '',
      zalo: profile.social.zalo_url ?? '',
      tiktok: profile.social.tiktok_url ?? '',
      instagram: profile.social.instagram_url ?? '',
      youtube: profile.social.youtube_url ?? '',
    },
  };
}

/**
 * What a shop owner typed in a link box, as a URL the API will accept.
 *
 * Owners paste what they have, which is rarely a full URL: "facebook.com/bep"
 * from the address bar, or - for Zalo above all - just their phone number,
 * because that is what Zalo is to them. The API insists on an absolute
 * http(s) URL (it becomes an `href` on the storefront), so the form meets the
 * owner halfway instead of answering a 422:
 *
 *   - blank stays blank;
 *   - anything already starting http:// or https:// is left exactly as typed;
 *   - for Zalo, a bare phone number becomes `https://zalo.me/<digits>`, which
 *     is a real address;
 *   - anything carrying some other scheme (`javascript:`, `mailto:`) is left
 *     exactly as typed so the API refuses it by name - the form must never
 *     "repair" it into something that merely looks like a link;
 *   - anything else gets `https://` put in front.
 */
export function normalizeLink(channel: SocialChannel, raw: string): string {
  const value = raw.trim();

  if (value === '' || /^https?:\/\//i.test(value)) {
    return value;
  }

  const digits = value.replace(/[\s.()-]/g, '');

  if (channel === 'zalo' && /^\+?\d{9,15}$/.test(digits)) {
    return `https://zalo.me/${digits.replace(/^\+/, '')}`;
  }

  if (/^[^/?#]*:/.test(value)) {
    return value;
  }

  return `https://${value}`;
}

export async function loadStoreProfile(): Promise<StoreProfile> {
  return api.get<StoreProfile>('/admin/store/profile');
}

export async function saveStoreProfile(draft: StoreProfileDraft): Promise<StoreProfile> {
  const text = (value: string): string | null => (value.trim() === '' ? null : value.trim());
  const link = (channel: SocialChannel): string | null =>
    text(normalizeLink(channel, draft.links[channel]));

  return api.put<StoreProfile>('/admin/store/profile', {
    phone: text(draft.phone),
    email: text(draft.email),
    address: text(draft.address),
    address_note: text(draft.addressNote),
    facebook_url: link('facebook'),
    zalo_url: link('zalo'),
    tiktok_url: link('tiktok'),
    instagram_url: link('instagram'),
    youtube_url: link('youtube'),
  });
}
