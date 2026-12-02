'use client';

import Link from 'next/link';
import { usePathname } from 'next/navigation';

import { STOCK_TABS } from '../nav';

/**
 * The ingredient area's own section nav.
 *
 * Four screens that belong together - what is on the shelf, what came in,
 * what the ingredients are, and the log to check when a figure looks wrong -
 * used to take four rows of the sidebar, as much room as the whole of
 * selling. They are one area now, and this is how you move inside it.
 *
 * Rendered once by `app/stock/layout.tsx`, so it is impossible for one of
 * these screens to be reachable without its siblings being visible from it,
 * which is exactly what went wrong when each screen carried its own ad-hoc
 * row of links to a subset of the others.
 *
 * `aria-current="page"` rather than colour alone: the yellow pill is the
 * visual cue, the attribute is the one a screen reader announces.
 */
export function StockTabs() {
  const pathname = usePathname();

  return (
    <nav className="stock-tabs" aria-label="Kho nguyên liệu">
      {STOCK_TABS.map(({ href, Icon, label }) => {
        // Exact match here, unlike the sidebar: these are siblings, and a
        // prefix test would light up "Tồn kho" on every one of them.
        const current = pathname === href;

        return (
          <Link
            key={href}
            className={current ? 'btn is-current' : 'btn'}
            href={href}
            aria-current={current ? 'page' : undefined}
          >
            <Icon size={15} /> {label}
          </Link>
        );
      })}
    </nav>
  );
}
