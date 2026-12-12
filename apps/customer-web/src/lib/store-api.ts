/**
 * The shop's own details - phone, email, address and the social accounts it
 * answers on - from `GET /store`, public and resolved by host.
 *
 * Read once per page life by the footer. Nothing here is needed to browse or
 * to order, so a failure is swallowed into "no details" rather than surfaced:
 * a footer with nothing in it is a smaller loss than an error banner on a
 * page whose menu loaded fine.
 */
import { api } from './api-client';

interface ApiStoreProfile {
  readonly name: string;
  readonly phone: string | null;
  readonly email: string | null;
  readonly address: string | null;
  readonly address_note: string | null;
  readonly social: {
    readonly facebook_url: string | null;
    readonly zalo_url: string | null;
    readonly tiktok_url: string | null;
    readonly instagram_url: string | null;
    readonly youtube_url: string | null;
  };
}

/** Which social account a link is - decides its label, never its destination. */
export type SocialChannel = 'facebook' | 'zalo' | 'tiktok' | 'instagram' | 'youtube';

export interface SocialLink {
  readonly channel: SocialChannel;
  readonly label: string;
  readonly href: string;
}

export interface StoreProfile {
  readonly name: string;
  readonly phone: string | null;
  readonly email: string | null;
  readonly address: string | null;
  /** How to find the place once on the street: "hẻm 42, cạnh trường học". */
  readonly addressNote: string | null;
  /** Only the channels the shop has set, in a fixed order. */
  readonly socialLinks: readonly SocialLink[];
}

const CHANNEL_LABELS: Readonly<Record<SocialChannel, string>> = {
  facebook: 'Facebook',
  zalo: 'Zalo',
  tiktok: 'TikTok',
  instagram: 'Instagram',
  youtube: 'YouTube',
};

/**
 * An `href` only if it really is an http(s) URL.
 *
 * The API already guarantees this - a Form Request and a database CHECK
 * constraint both refuse anything else - so this is the third and last line,
 * for the one place the value turns into a link a customer can click. It is
 * cheap, and it means a bad row written some future way by a path that skips
 * both would render as plain absence rather than as `javascript:`.
 */
function safeHref(value: string | null): string | null {
  if (value === null) {
    return null;
  }

  try {
    const { protocol } = new URL(value);

    return protocol === 'https:' || protocol === 'http:' ? value : null;
  } catch {
    return null;
  }
}

function toSocialLinks(social: ApiStoreProfile['social']): readonly SocialLink[] {
  const entries: readonly (readonly [SocialChannel, string | null])[] = [
    ['facebook', social.facebook_url],
    ['zalo', social.zalo_url],
    ['tiktok', social.tiktok_url],
    ['instagram', social.instagram_url],
    ['youtube', social.youtube_url],
  ];

  return entries.flatMap(([channel, url]) => {
    const href = safeHref(url);

    return href === null ? [] : [{ channel, label: CHANNEL_LABELS[channel], href }];
  });
}

export async function loadStoreProfile(): Promise<StoreProfile> {
  const data = await api.get<ApiStoreProfile>('/store');

  return {
    name: data.name,
    phone: data.phone,
    email: data.email,
    address: data.address,
    addressNote: data.address_note,
    socialLinks: toSocialLinks(data.social),
  };
}

/**
 * A phone number as a `tel:` target: digits and a leading plus only.
 *
 * What a shop types is "0901 234 567" or "(028) 3822 1234"; a dialler wants
 * neither the spaces nor the brackets.
 */
export function telHref(phone: string): string {
  return `tel:${phone.replace(/[^\d+]/g, '')}`;
}
