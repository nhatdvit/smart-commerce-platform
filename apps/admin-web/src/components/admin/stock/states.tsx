'use client';

import type { ReactNode } from 'react';

import { IconAlert, IconBoxes } from '../icons';

/**
 * Loading, empty and error, shared by the four stock screens.
 *
 * The skeleton is built from the real layout rather than a spinner, so
 * nothing moves when the data lands (admin-dashboard-redesign.md section 2.7).
 */
export function StockSkeleton({ rows = 6 }: { readonly rows?: number }) {
  return (
    <div className="stock-skeleton">
      <span className="sr-only" role="status">
        Đang tải dữ liệu kho…
      </span>
      <div aria-hidden="true">
        <div className="skel stock-skel-bar" />
        {Array.from({ length: rows }, (_, index) => (
          <div className="skel stock-skel-row" key={index} />
        ))}
      </div>
    </div>
  );
}

function Placeholder({
  icon,
  title,
  children,
}: {
  readonly icon: ReactNode;
  readonly title: string;
  readonly children: ReactNode;
}) {
  return (
    <div className="stock-placeholder">
      <span className="stock-placeholder-icon" aria-hidden="true">
        {icon}
      </span>
      <strong>{title}</strong>
      <div>{children}</div>
    </div>
  );
}

/**
 * The read failed.
 *
 * Said plainly rather than shown as an empty shelf: a shop that reads "no
 * ingredients" will go and add them again, on top of whatever is really
 * stored.
 */
export function StockError({
  message,
  onRetry,
}: {
  readonly message: string;
  readonly onRetry: () => void;
}) {
  return (
    <Placeholder icon={<IconAlert size={22} />} title="Không tải được dữ liệu kho">
      <p>{message}</p>
      <button type="button" className="btn btn-primary" onClick={onRetry}>
        Thử lại
      </button>
    </Placeholder>
  );
}

export function StockEmpty({
  title,
  children,
}: {
  readonly title: string;
  readonly children: ReactNode;
}) {
  return (
    <Placeholder icon={<IconBoxes size={22} />} title={title}>
      <p>{children}</p>
    </Placeholder>
  );
}
