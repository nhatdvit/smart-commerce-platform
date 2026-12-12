'use client';

import type { ReactNode } from 'react';

/**
 * One summary tile on a stock screen.
 *
 * The delivered design floats a tinted glyph to the right of the title and
 * sets the figure large underneath. That shape is kept; the colours are not -
 * they come from the project's tokens, because the package's own greys
 * (`#7d8b9e` on white for the footnote) sit around 3.6:1 and would undo the
 * contrast work the dashboard and menu redesigns did.
 *
 * Separate from the shell's `Metric` because the shapes genuinely differ: a
 * `Metric` leads with a label row and a tinted square, this leads with the
 * figure. Forcing one component to be both would mean a prop that switches
 * layout, which is two components wearing a trench coat.
 */
export function StockCard({
  title,
  value,
  foot,
  icon,
  tone = 'neutral',
}: {
  readonly title: string;
  readonly value: ReactNode;
  readonly foot: string;
  readonly icon: ReactNode;
  readonly tone?: 'neutral' | 'warn' | 'danger';
}) {
  return (
    <article className={`stock-card tone-${tone}`}>
      <span className="stock-card-symbol" aria-hidden="true">
        {icon}
      </span>
      <p className="stock-card-title">{title}</p>
      <strong className="stock-card-value">{value}</strong>
      <small className="stock-card-foot">{foot}</small>
    </article>
  );
}
