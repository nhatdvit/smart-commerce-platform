'use client';

import type { ReactNode } from 'react';

import { earliestCollectionDate, formatCollectionDate, type MenuProductCard } from '@/lib/menu-api';
import { money } from '@/lib/money';

import { IconCalendar, IconFlame } from './icons';
import { ProductPlaceholder } from './ProductPlaceholder';

/** Matches the 24px heading type the design sets on `.section-heading h2`. */
const HEADING_ICON = 22;

interface ProductCardProps {
  readonly card: MenuProductCard;
  readonly liked: boolean;
  /** The store's own today (`Y-m-d`), for working out a preorder's first day. */
  readonly serviceDate: string;
  readonly onAdd: (card: MenuProductCard) => void;
  readonly onToggleFavorite: (productId: string) => void;
  readonly onViewProduct: (productId: string) => void;
}

/**
 * Favourite icon.
 *
 * The design used the text characters ♡ / ♥ (U+2661 / U+2665). Neither is in
 * the body font, so every platform resolves them through its own symbol or
 * emoji fallback: on Windows they come back oversized and off-centre inside
 * the 27px button. An inline SVG draws the same shape identically everywhere
 * and takes its colour from the button's `color`, so the design's red and the
 * `liked` background still apply.
 */
function HeartIcon({ filled }: { filled: boolean }) {
  return (
    <svg
      viewBox="0 0 24 24"
      width="15"
      height="15"
      aria-hidden="true"
      focusable="false"
      fill={filled ? 'currentColor' : 'none'}
      stroke="currentColor"
      strokeWidth={filled ? 0 : 2}
      strokeLinejoin="round"
    >
      <path d="M12 21.35 10.55 20C5.4 15.36 2 12.28 2 8.5 2 5.42 4.42 3 7.5 3c1.74 0 3.41.81 4.5 2.09C13.09 3.81 14.76 3 16.5 3 19.58 3 22 5.42 22 8.5c0 3.78-3.4 6.86-8.55 11.54L12 21.35Z" />
    </svg>
  );
}

/**
 * What a card says about when the dish can be had.
 *
 * Nothing at all for today's food - "hôm nay" is already the section it sits
 * in. For a dish made to order, the number of days and the first day it can
 * be collected, counted from the store's own today so it agrees with what
 * checkout will accept.
 */
function collectionNote(card: MenuProductCard, serviceDate: string): string | null {
  const leadDays = card.preorderLeadDays;

  if (card.saleMode !== 'PREORDER' || leadDays === null) {
    return null;
  }

  if (serviceDate === '') {
    return `Đặt trước ${leadDays} ngày`;
  }

  return `Đặt trước ${leadDays} ngày · nhận từ ${formatCollectionDate(
    earliestCollectionDate(serviceDate, leadDays),
  )}`;
}

function ProductCard({
  card,
  liked,
  serviceDate,
  onAdd,
  onToggleFavorite,
  onViewProduct,
}: ProductCardProps) {
  const note = collectionNote(card, serviceDate);
  const subtitle = card.options.length <= 1 ? null : 'Nhiều quy cách đóng gói';
  const cheapest = card.options.reduce<number | null>(
    (min, option) => (min === null || option.price < min ? option.price : min),
    null,
  );
  const price =
    cheapest === null
      ? 'Hết hàng'
      : card.options.length > 1
        ? `Từ ${money(cheapest)}`
        : money(cheapest);

  return (
    <article className={card.isSoldOut ? 'product sold-out' : 'product'}>
      <div className="product-photo">
        <button
          type="button"
          className="photo-open"
          aria-label={`Xem chi tiết ${card.name}`}
          onClick={() => onViewProduct(card.productId)}
        >
          {card.imageUrl === null ? (
            <ProductPlaceholder
              icon={card.icon}
              categorySlug={card.category?.slug ?? null}
              size={52}
              variant="card"
            />
          ) : (
            <img src={card.imageUrl} alt={card.name} loading="lazy" />
          )}
        </button>
        <button
          type="button"
          className={liked ? 'heart liked' : 'heart'}
          aria-label={`Yêu thích ${card.name}`}
          onClick={() => onToggleFavorite(card.productId)}
        >
          <HeartIcon filled={liked} />
        </button>
      </div>
      <div className="product-content">
        <div className="product-name">{card.name}</div>
        {note === null ? null : <div className="product-lead">{note}</div>}
        {subtitle === null ? null : <div className="product-sub">{subtitle}</div>}
        <div className="product-bottom">
          <span className="product-price">{price}</span>
          <button
            type="button"
            className="add"
            aria-label={
              card.saleMode === 'PREORDER' ? `Đặt trước ${card.name}` : `Thêm ${card.name}`
            }
            disabled={card.isSoldOut}
            onClick={() => onAdd(card)}
          >
            {card.isSoldOut ? '✕' : '+'}
          </button>
        </div>
      </div>
    </article>
  );
}

interface ProductSectionsProps {
  readonly cards: readonly MenuProductCard[];
  readonly favorites: readonly string[];
  readonly serviceDate: string;
  readonly onAdd: (card: MenuProductCard) => void;
  readonly onToggleFavorite: (productId: string) => void;
  readonly onViewProduct: (productId: string) => void;
}

interface SectionProps extends ProductSectionsProps {
  readonly id: string;
  readonly heading: string;
  readonly icon: ReactNode;
  readonly intro: string | null;
}

/** One block of the menu: a heading, an optional line of explanation, a grid. */
function Section({
  id,
  heading,
  icon,
  intro,
  cards,
  favorites,
  serviceDate,
  onAdd,
  onToggleFavorite,
  onViewProduct,
}: SectionProps) {
  return (
    <section className={intro === null ? 'product-section' : 'product-section--editorial'}>
      <div className="section-heading">
        <h2 id={id}>
          {icon} {heading}
        </h2>
        <span className="section-count">{cards.length} món</span>
      </div>
      {intro === null ? null : <p className="product-section-intro">{intro}</p>}
      <div className="product-grid">
        {cards.map((card) => (
          <ProductCard
            key={card.productId}
            card={card}
            liked={favorites.includes(card.productId)}
            serviceDate={serviceDate}
            onAdd={onAdd}
            onToggleFavorite={onToggleFavorite}
            onViewProduct={onViewProduct}
          />
        ))}
      </div>
    </section>
  );
}

/**
 * The menu, arranged the way the store configured it.
 *
 * Two blocks, because a store sells two different things and a customer has to
 * know which they are looking at: what is on the tray this morning, and what is
 * made to order with notice. That split comes from the menu itself - each item
 * carries its `sale_mode` and days of notice - and not, as it did before, from
 * a hard-coded list of category slugs that only happened to hold the specialty
 * chả. A shop can now mark any dish either way and this follows.
 *
 * The category tabs above narrow `cards`; the two blocks stay, so filtering to
 * "Chả đặc sản" still says plainly that those dishes need two days.
 */
export function ProductSections(props: ProductSectionsProps) {
  const { cards } = props;

  if (cards.length === 0) {
    return (
      <div id="menu">
        <p className="notice">Chưa có món nào trên thực đơn hôm nay.</p>
      </div>
    );
  }

  const today = cards.filter((card) => card.saleMode !== 'PREORDER');
  const preorder = cards.filter((card) => card.saleMode === 'PREORDER');

  return (
    <div id="menu">
      {today.length === 0 ? null : (
        <Section
          {...props}
          id="menu-today"
          heading="Bán hôm nay"
          icon={<IconFlame size={HEADING_ICON} />}
          intro={null}
          cards={today}
        />
      )}

      {preorder.length === 0 ? null : (
        <Section
          {...props}
          id="menu-preorder"
          heading="Đặt trước"
          icon={<IconCalendar size={HEADING_ICON} />}
          intro="Làm theo đơn, bán mọi ngày - đặt trước số ngày ghi trên từng món. Đơn đặt trước tách riêng với món bán trong ngày."
          cards={preorder}
        />
      )}
    </div>
  );
}
