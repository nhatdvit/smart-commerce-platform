import type { MetadataRoute } from 'next';

import { publicEnv } from '@/lib/env';

/** Written out as a file by the static export. */
export const dynamic = 'force-static';

/** What "add to home screen" installs: name, icons and a window without browser chrome. */
export default function manifest(): MetadataRoute.Manifest {
  return {
    name: publicEnv.siteName,
    // The label under the icon: the brand alone, which fits where the page title does not.
    short_name: 'Bếp nhà mình',
    lang: 'vi',
    start_url: '/',
    scope: '/',
    display: 'standalone',
    background_color: '#fff8e8',
    theme_color: '#fff8e8',
    icons: [
      { src: '/icons/icon-192.png', sizes: '192x192', type: 'image/png' },
      { src: '/icons/icon-512.png', sizes: '512x512', type: 'image/png' },
      {
        src: '/icons/icon-maskable-512.png',
        sizes: '512x512',
        type: 'image/png',
        purpose: 'maskable',
      },
    ],
  };
}
