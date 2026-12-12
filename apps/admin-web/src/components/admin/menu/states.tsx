'use client';

import type { ReactNode } from 'react';

import { IconAlert, IconMenuBook, IconPlus, IconScissors } from '../icons';

/**
 * The grid's shape before the dishes arrive.
 *
 * Built from the real layout rather than a spinner, so nothing jumps when the
 * menu lands: two labelled groups of three cards, which is what a seeded shop
 * looks like (spec section 2.6).
 */
export function MenuSkeleton() {
  return (
    <div className="menu-skeleton">
      <span className="sr-only" role="status">
        Đang tải thực đơn…
      </span>
      <div aria-hidden="true">
        {[0, 1].map((group) => (
          <div className="menu-skel-group" key={group}>
            <div className="skel menu-skel-title" />
            <div className="menu-skel-grid">
              {[0, 1, 2].map((card) => (
                <div className="skel menu-skel-card" key={card} />
              ))}
            </div>
          </div>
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
    <div className="menu-placeholder">
      <span className="menu-placeholder-icon" aria-hidden="true">
        {icon}
      </span>
      <strong>{title}</strong>
      <div>{children}</div>
    </div>
  );
}

/**
 * The menu could not be read.
 *
 * Said plainly rather than shown as an empty menu, because a shop that reads
 * "no dishes" will fix it by adding the dishes again - on top of whatever is
 * really stored.
 */
export function MenuErrorState({
  message,
  onRetry,
}: {
  readonly message: string;
  readonly onRetry: () => void;
}) {
  return (
    <Placeholder icon={<IconAlert size={22} />} title="Không tải được thực đơn">
      <p>{message}</p>
      <button type="button" className="btn btn-primary" onClick={onRetry}>
        Thử lại
      </button>
    </Placeholder>
  );
}

/** Nothing on the menu at all - a new store, not a filtered view. */
export function MenuEmptyState({ onAdd }: { readonly onAdd: (() => void) | null }) {
  return (
    <Placeholder icon={<IconMenuBook size={22} />} title="Thực đơn chưa có món nào">
      <p>
        {onAdd === null
          ? 'Hãy nhờ chủ cửa hàng hoặc quản lý thêm món đầu tiên vào thực đơn.'
          : 'Thêm món đầu tiên để khách có thể bắt đầu đặt hàng.'}
      </p>
      {onAdd === null ? null : (
        <button type="button" className="btn btn-primary" onClick={onAdd}>
          <IconPlus size={15} /> Thêm món mới
        </button>
      )}
    </Placeholder>
  );
}

/** The menu has dishes; this particular combination of filters has none. */
export function MenuNoMatchState({ onClear }: { readonly onClear: () => void }) {
  return (
    <Placeholder icon={<IconScissors size={22} />} title="Không có món nào phù hợp">
      <p>Thử đổi từ khoá tìm kiếm, chọn danh mục khác hoặc bỏ bộ lọc trạng thái.</p>
      <button type="button" className="btn" onClick={onClear}>
        Xoá bộ lọc
      </button>
    </Placeholder>
  );
}
