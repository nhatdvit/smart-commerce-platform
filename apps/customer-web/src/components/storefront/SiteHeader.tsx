'use client';

import type { ReactNode } from 'react';

import type { CurrentCustomer } from '@/lib/auth-api';

import { IconCart, IconHome, IconMenuList, IconSearch, IconStar, IconUser } from './icons';
import type { NavTarget } from './nav';

// "Đặt trước" (preorder) is left out: that is Phase 2 scope (CLAUDE.md
// delivery stages) and isn't built, so the link had nowhere real to go.
const NAV_ITEMS: readonly {
  readonly label: string;
  readonly target: NavTarget;
  readonly icon: ReactNode;
}[] = [
  { label: 'Trang chủ', target: 'top', icon: <IconHome size={16} /> },
  { label: 'Thực đơn', target: 'menu', icon: <IconMenuList size={16} /> },
  { label: 'Tích điểm', target: 'rewards', icon: <IconStar size={16} /> },
];

interface SiteHeaderProps {
  readonly search: string;
  readonly cartCount: number;
  readonly pinned: boolean;
  readonly currentCustomer: CurrentCustomer | null;
  /** Which nav item reads as the current one; see `NavTarget`. */
  readonly activeNav: NavTarget;
  readonly onSearchChange: (value: string) => void;
  readonly onNavigate: (target: NavTarget) => void;
  readonly onOpenCart: () => void;
  readonly onOpenLogin: () => void;
  readonly onOpenProfile: () => void;
}

export function SiteHeader({
  search,
  cartCount,
  pinned,
  currentCustomer,
  activeNav,
  onSearchChange,
  onNavigate,
  onOpenCart,
  onOpenLogin,
  onOpenProfile,
}: SiteHeaderProps) {
  return (
    <header className={pinned ? 'header header--pinned' : 'header'}>
      <div
        className="brand"
        role="button"
        tabIndex={0}
        onClick={() => onNavigate('top')}
        onKeyDown={(event) => {
          if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            onNavigate('top');
          }
        }}
      >
        {/*
         * The supplied logo is one lockup: emblem above, wordmark below. At
         * the 80px header height (62px on a phone) that whole lockup would be
         * unreadable, so the emblem carries the mark and the wordmark is set
         * as live text beside it - which also keeps it crisp at any zoom and
         * readable to a screen reader.
         */}
        <img
          className="brand-logo"
          src="/brand/logo-mark.webp"
          alt="Bếp nhà mình"
          width={240}
          height={180}
        />
        <span>
          <strong>Bếp nhà mình</strong>
          <small>Món ngon nhà làm</small>
        </span>
      </div>

      <nav className="topnav" aria-label="Điều hướng">
        {NAV_ITEMS.map((item) => (
          <button
            key={item.label}
            type="button"
            className={item.target === activeNav ? 'nav-active' : undefined}
            // The current section, not a current page: one scrolling page has
            // no route to read it from, so `aria-current="true"` is what says
            // it rather than `page`.
            aria-current={item.target === activeNav ? true : undefined}
            onClick={() => onNavigate(item.target)}
          >
            {item.icon} {item.label}
          </button>
        ))}
      </nav>

      <label className="search">
        <IconSearch size={20} />
        <input
          type="search"
          placeholder="Tìm món ăn, đồ uống..."
          aria-label="Tìm món"
          value={search}
          onChange={(event) => onSearchChange(event.target.value)}
        />
        <kbd>
          <IconSearch size={18} />
        </kbd>
      </label>

      <button className="header-cart" type="button" aria-label="Mở giỏ hàng" onClick={onOpenCart}>
        <IconCart size={24} />
        <span>{cartCount}</span>
      </button>

      {currentCustomer === null ? (
        <button className="login" type="button" onClick={onOpenLogin}>
          <IconUser size={17} /> <span>Đăng nhập</span>
        </button>
      ) : (
        <button
          className="login"
          type="button"
          onClick={onOpenProfile}
          title="Hồ sơ của bạn"
          aria-label={`Hồ sơ của ${currentCustomer.name}`}
        >
          <IconUser size={17} /> <span>{currentCustomer.name}</span>
        </button>
      )}
    </header>
  );
}
