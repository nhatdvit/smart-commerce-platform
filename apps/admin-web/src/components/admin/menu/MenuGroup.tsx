'use client';

import { useId, type ReactNode } from 'react';

/**
 * One labelled block of the grid.
 *
 * A real `<section>` with a real heading, not a styled div: a menu read by
 * keyboard or screen reader is a list of categories, and the category names
 * are how anyone navigates it (spec section 2.8). When the dishes are sorted
 * by something other than category there is nothing to label, so the heading
 * is omitted and the section becomes a plain group.
 */
export function MenuGroup({
  title,
  count,
  children,
}: {
  readonly title: string;
  readonly count: number;
  readonly children: ReactNode;
}) {
  const headingId = useId();
  const labelled = title !== '';

  return (
    <section
      className="menu-group"
      aria-labelledby={labelled ? headingId : undefined}
      aria-label={labelled ? undefined : 'Danh sách món'}
    >
      {labelled ? (
        <h2 className="menu-group-title" id={headingId}>
          {title}
          <span className="menu-group-count">{count} món</span>
        </h2>
      ) : null}
      <div className="dish-grid">{children}</div>
    </section>
  );
}
