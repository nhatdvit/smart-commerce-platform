import type { ComponentType } from 'react';

import {
  IconBell,
  IconBoxes,
  IconDashboard,
  IconDownload,
  IconMenuBook,
  IconReceipt,
  IconSettings,
  IconStar,
  IconStorefront,
  IconTicket,
  IconUsers,
  IconWallet,
} from './icons';

/** The sidebar, grouped exactly as the design groups it. */
export interface NavItem {
  readonly href: string;
  readonly Icon: ComponentType<{ readonly size?: number }>;
  readonly label: string;
  /** Renders the pending-order count on the right of the row. */
  readonly badge?: 'pending';
}

export interface NavGroup {
  readonly title: string;
  readonly items: readonly NavItem[];
}

export const NAV_GROUPS: readonly NavGroup[] = [
  {
    title: 'TỔNG QUAN',
    items: [
      { href: '/', Icon: IconDashboard, label: 'Tổng quan' },
      { href: '/orders/new', Icon: IconBell, label: 'Đơn hàng mới', badge: 'pending' },
      { href: '/orders', Icon: IconReceipt, label: 'Đơn hàng' },
      { href: '/menu', Icon: IconMenuBook, label: 'Thực đơn & món ăn' },
      { href: '/inventory', Icon: IconBoxes, label: 'Số suất & tồn kho' },
    ],
  },
  {
    title: 'NGUYÊN LIỆU & KHO',
    items: [
      { href: '/stock', Icon: IconBoxes, label: 'Tổng quan kho' },
      { href: '/stock/ingredients', Icon: IconMenuBook, label: 'Nguyên liệu' },
      { href: '/stock/receipts', Icon: IconDownload, label: 'Nhập kho' },
      { href: '/stock/ledger', Icon: IconReceipt, label: 'Nhật ký nhập xuất' },
    ],
  },
  {
    title: 'KINH DOANH',
    items: [
      { href: '/payments', Icon: IconWallet, label: 'Thanh toán' },
      { href: '/promotions', Icon: IconTicket, label: 'Mã ưu đãi' },
      { href: '/loyalty', Icon: IconStar, label: 'Tích điểm & đổi món' },
      { href: '/customers', Icon: IconUsers, label: 'Khách hàng' },
    ],
  },
  {
    title: 'HỆ THỐNG',
    items: [
      { href: '/storefront', Icon: IconStorefront, label: 'Giao diện cửa hàng' },
      { href: '/settings', Icon: IconSettings, label: 'Cài đặt' },
    ],
  },
];

const ALL_ITEMS = NAV_GROUPS.flatMap((group) => group.items);

/**
 * Breadcrumb label for a pathname; falls back to the dashboard.
 *
 * Longest matching prefix, not an exact match. Exact matching was fine while
 * every screen was a top-level route, but it labels `/stock/ingredients` as
 * 'Tổng quan' - the dashboard - which is worse than no breadcrumb. Sorting by
 * length first is what makes `/stock/ingredients` win over `/stock`.
 *
 * `/` is excluded from prefix matching for the obvious reason: it prefixes
 * everything.
 */
export function navLabelFor(pathname: string): string {
  const exact = ALL_ITEMS.find((item) => item.href === pathname);

  if (exact !== undefined) {
    return exact.label;
  }

  const nested = ALL_ITEMS.filter(
    (item) => item.href !== '/' && pathname.startsWith(item.href + '/'),
  ).sort((a, b) => b.href.length - a.href.length)[0];

  return nested?.label ?? 'Tổng quan';
}
