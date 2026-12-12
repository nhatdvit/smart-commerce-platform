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
