import type { MetadataRoute } from 'next';

/** Written to a file at build time, like every other page of the static export. */
export const dynamic = 'force-static';

// Next does not put the base path in front of anything written here.
const base = process.env.NEXT_PUBLIC_BASE_PATH ?? '';

export default function manifest(): MetadataRoute.Manifest {
  return {
    name: 'Bếp nhà mình — Quản lý',
    short_name: 'Quản lý bếp',
    lang: 'vi',
    id: base || '/',
    start_url: base || '/',
    // Without a trailing slash, so the app's own front page is inside it.
    scope: base || '/',
    display: 'standalone',
    background_color: '#14243b',
    theme_color: '#14243b',
    icons: [
      { src: `${base}/icons/icon-192.png`, sizes: '192x192', type: 'image/png' },
      { src: `${base}/icons/icon-512.png`, sizes: '512x512', type: 'image/png' },
      {
        src: `${base}/icons/icon-maskable-512.png`,
        sizes: '512x512',
        type: 'image/png',
        purpose: 'maskable',
      },
    ],
  };
}
