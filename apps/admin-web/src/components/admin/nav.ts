import type { ComponentType } from 'react';

import {
  IconBell,
  IconBoxes,
  IconDashboard,
  IconDownload,
  IconMenuBook,
  IconPlus,
  IconQr,
  IconReceipt,
  IconStar,
  IconStorefront,
  IconTicket,
  IconTrendUp,
  IconUsers,
  IconWallet,
} from './icons';

/**
 * The sidebar.
 *
 * Grouped by the question each group answers, which is what keeps two screens
 * about different things from ending up with the same name:
 *
 *  - BÁN HÀNG: the work of a service day.
 *  - THỰC ĐƠN & KHO: what there is to sell, and what it is made of.
 *  - KHÁCH HÀNG: who buys, and what brings them back.
 *  - HỆ THỐNG: configuration.
 *
 * Two deliberate decisions behind the wording:
 *
 * `/inventory` counts PORTIONS OF A DISH still sellable today; `/stock`
 * counts INGREDIENTS on the shelf. Both used to carry the word "kho", in two
 * different groups, which made them impossible to tell apart from the
 * sidebar alone. They now sit next to each other and each says which of the
 * two it is - adjacency is what makes the distinction obvious, where
 * separation made it look like an accident.
 *
 * The four ingredient screens are one area, so they take one row and carry
 * their own tabs (see `STOCK_TABS`). Every route still exists and every deep
 * link still resolves; they are simply not four top-level rows for something
 * a shop opens once or twice a week.
 */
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
    title: 'BÁN HÀNG',
    items: [
      { href: '/', Icon: IconDashboard, label: 'Tổng quan' },
      { href: '/orders/new', Icon: IconBell, label: 'Đơn hàng mới', badge: 'pending' },
      { href: '/orders', Icon: IconReceipt, label: 'Đơn hàng' },
      // Confirming a bank transfer is a cashier's job during service, not a
      // back-office one, so it belongs with the rest of the day's work.
      { href: '/payments', Icon: IconWallet, label: 'Thanh toán' },
      { href: '/expenses', Icon: IconTrendUp, label: 'Chi phí vận hành' },
    ],
  },
  {
    title: 'THỰC ĐƠN & KHO',
    items: [
      { href: '/menu', Icon: IconMenuBook, label: 'Thực đơn & món ăn' },
      { href: '/toppings', Icon: IconPlus, label: 'Topping' },
      { href: '/inventory', Icon: IconBoxes, label: 'Số suất bán hôm nay' },
      { href: '/stock', Icon: IconDownload, label: 'Kho nguyên liệu' },
    ],
  },
  {
    title: 'KHÁCH HÀNG',
    items: [
      { href: '/customers', Icon: IconUsers, label: 'Khách hàng' },
      { href: '/loyalty', Icon: IconStar, label: 'Tích điểm & đổi món' },
      { href: '/promotions', Icon: IconTicket, label: 'Mã ưu đãi' },
    ],
  },
  {
    title: 'HỆ THỐNG',
    items: [
      { href: '/settings', Icon: IconStorefront, label: 'Thông tin cửa hàng' },
      { href: '/qr', Icon: IconQr, label: 'Mã QR cửa hàng' },
    ],
  },
];

/**
 * The ingredient area's own tabs, in the order a shop meets them.
 *
 * Tồn kho answers "what do I have", Nhập kho is the thing done most often,
 * Nguyên liệu is setup, and Nhật ký is for when a number looks wrong. One
 * list, used both to draw the tabs and to resolve breadcrumbs, so a tab can
 * never exist without a name or gain one the sidebar disagrees with.
 */
export const STOCK_TABS: readonly NavItem[] = [
  { href: '/stock', Icon: IconBoxes, label: 'Tồn kho' },
  { href: '/stock/receipts', Icon: IconDownload, label: 'Nhập kho' },
  { href: '/stock/ingredients', Icon: IconMenuBook, label: 'Nguyên liệu' },
  { href: '/stock/ledger', Icon: IconReceipt, label: 'Nhật ký nhập xuất' },
];

/** Everything with a route and a name, sidebar rows and area tabs alike. */
const ALL_ITEMS: readonly NavItem[] = [
  ...NAV_GROUPS.flatMap((group) => group.items),
  ...STOCK_TABS,
];

/**
 * Breadcrumb label for a pathname; falls back to the dashboard.
 *
 * Longest matching prefix, not an exact match, so a route nested under one of
 * these still gets the nearest name rather than the dashboard's.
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

/** True while the sidebar row for `href` should read as the current one. */
export function isCurrentRoute(href: string, pathname: string): boolean {
  return href === '/' ? pathname === '/' : pathname === href || pathname.startsWith(href + '/');
}
