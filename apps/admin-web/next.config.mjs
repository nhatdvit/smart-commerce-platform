/** @type {import('next').NextConfig} */
const nextConfig = {
  reactStrictMode: true,
  poweredByHeader: false,
  // A static export. The app ships as plain files served by LiteSpeed on the
  // shared hosting account, with no Node process behind it (CLAUDE.md §2,
  // decision of 2026-12-03). That is only possible because this app carries no
  // middleware, no route handlers and no server actions: every page is
  // client-rendered against the API. Adding any of those three breaks the
  // build rather than silently needing a server, which is the warning we want.
  output: 'export',
  // Served from a sub-path when NEXT_BASE_PATH is set - how the dashboard
  // shares one hostname with the storefront and the API on a temporary host
  // (infra/deploy/single-domain.htaccess). An export writes absolute
  // /_next/... URLs, so a sub-path cannot be arranged by the web server
  // alone; the build has to know. The API calls are unaffected either way,
  // because basePath does not touch a raw fetch() and the client asks for
  // the root-relative /api/v1. Unset, nothing changes: the dashboard expects
  // a hostname of its own.
  basePath: process.env.NEXT_BASE_PATH || undefined,
  // The same value for the browser: the service worker and the manifest are
  // plain URLs that Next does not prefix.
  env: { NEXT_PUBLIC_BASE_PATH: process.env.NEXT_BASE_PATH || '' },
  // next/image's optimiser needs a server and there is none, so images are
  // served exactly as authored.
  images: { unoptimized: true },
  // Workspace packages ship TypeScript source, so Next compiles them.
  transpilePackages: ['@scp/ui', '@scp/api-contracts'],
  experimental: {
    typedRoutes: false,
  },
  // No headers() here: an export writes files, not responses, so Next has
  // nothing to attach them to. They are set by the web server instead - see
  // infra/deploy/web.htaccess, which is what actually serves these files.
};

export default nextConfig;
