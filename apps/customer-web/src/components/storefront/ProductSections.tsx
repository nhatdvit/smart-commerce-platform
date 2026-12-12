'use client';

import {
  earliestCollectionDate,
  formatCollectionDate,
  groupIntoCategorySections,
  type MenuCategorySection,
  type MenuProductCard,
} from '@/lib/menu-api';
import { money } from '@/lib/money';

import { CategoryIcon, IconCalendar } from './icons';
import { ProductPlaceholder } from './ProductPlaceholder';

/** Matches the heading type the design sets on `.section-heading h2`. */
const HEADING_ICON = 22;

/**
 * Below this many portions left, the card says so.
 *
 * "Còn 12 suất" at opening time is noise; "còn 2 suất" is the reason someone
 * orders now rather than later. The number itself is the server's, never an
 * estimate - see `MenuProductCard.remainingPortions`.
 */
const FEW_PORTIONS_LEFT = 5;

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
 * the button. An inline SVG draws the same shape identically everywhere and
 * takes its colour from the button's `color`, so the design's red and the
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
 * Nothing at all for today's food - that it is on today's tray is the normal
 * case and needs no label. For a dish made to order, the number of days and
 * the first day it can be collected, counted from the store's own today so it
 * agrees with what checkout will accept. This is the whole of what tells the
 * two apart now that both sit under their own category heading rather than in
 * separate blocks; the dish dialog adds that a preorder is its own order.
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

/**
 * One dish: photo on the left, everything else on the right.
 *
 * A row rather than a tile, so the name, the note about when it can be had,
 * the description and the price are all read in one downward sweep beside the
 * photo instead of being squeezed under a wide picture.
 *
 * A sold-out dish is dimmed and loses its add button - the photo stays
 * openable, because reading about a dish that comes back tomorrow is still
 * worth doing.
 */
function ProductCard({
  card,
  liked,
  serviceDate,
  onAdd,
  onToggleFavorite,
  onViewProduct,
}: ProductCardProps) {
  const note = collectionNote(card, serviceDate);
  const left = card.remainingPortions;
  const fewLeft = !card.isSoldOut && left !== null && left > 0 && left <= FEW_PORTIONS_LEFT;
  const cheapest = card.options.reduce<number | null>(
    (min, option) => (min === null || option.price < min ? option.price : min),
    null,
  );

  return (
    <article className={card.isSoldOut ? 'dish is-sold-out' : 'dish'}>
      <button
        type="button"
        className="dish-media"
        aria-label={`Xem chi tiết ${card.name}`}
        onClick={() => onViewProduct(card.productId)}
      >
        {card.imageUrl === null ? (
          <ProductPlaceholder
            icon={card.icon}
            categorySlug={card.category?.slug ?? null}
            size={44}
            variant="card"
          />
        ) : (
          <img src={card.imageUrl} alt={card.name} loading="lazy" />
        )}
        {card.isSoldOut ? <span className="dish-stamp">Hết hàng</span> : null}
      </button>

      <div className="dish-body">
        <div className="dish-head">
          <h3 className="dish-name">{card.name}</h3>
          <button
            type="button"
            className={liked ? 'heart liked' : 'heart'}
            aria-label={`Yêu thích ${card.name}`}
            onClick={() => onToggleFavorite(card.productId)}
          >
            <HeartIcon filled={liked} />
          </button>
        </div>

        {note === null && !fewLeft && card.options.length <= 1 ? null : (
          <div className="dish-tags">
            {note === null ? null : (
              <span className="dish-tag dish-tag--preorder">
                <IconCalendar size={13} /> {note}
              </span>
            )}
            {fewLeft ? <span className="dish-tag dish-tag--few">Còn {left} suất</span> : null}
            {card.options.length > 1 ? (
              <span className="dish-tag">{card.options.length} quy cách</span>
            ) : null}
          </div>
        )}

        {card.description === null || card.description === '' ? null : (
          <p className="dish-description">{card.description}</p>
        )}

        <div className="dish-foot">
          {cheapest === null ? (
            <span className="dish-price is-muted">Hết hàng</span>
          ) : (
            <span className="dish-price">
              {card.options.length > 1 ? `Từ ${money(cheapest)}` : money(cheapest)}
            </span>
          )}
          {card.isSoldOut ? null : (
            <button
              type="button"
              className="add"
              aria-label={
                card.saleMode === 'PREORDER' ? `Đặt trước ${card.name}` : `Thêm ${card.name}`
              }
              onClick={() => onAdd(card)}
            >
              +
            </button>
          )}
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

interface SectionProps {
  readonly section: MenuCategorySection;
  readonly favorites: readonly string[];
  readonly serviceDate: string;
  readonly onAdd: (card: MenuProductCard) => void;
  readonly onToggleFavorite: (productId: string) => void;
  readonly onViewProduct: (productId: string) => void;
}

/** One category: its heading, how much of it is left, and its dishes. */
function Section({
  section,
  favorites,
  serviceDate,
  onAdd,
  onToggleFavorite,
  onViewProduct,
}: SectionProps) {
  const headingId = `menu-cat-${section.key === '' ? 'other' : section.key}`;
  const soldOut = section.cards.length - section.availableCount;

  return (
    <section className="product-section" aria-labelledby={headingId}>
      <div className="section-heading">
        <h2 id={headingId}>
          <CategoryIcon slug={section.slug} size={HEADING_ICON} /> {section.name}
        </h2>
        <span className="section-count">
          {section.cards.length} món
          {soldOut === 0 ? '' : ` · ${soldOut} hết hàng`}
        </span>
      </div>
      <div className="dish-list">
        {section.cards.map((card) => (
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
 * The menu, one block per category.
 *
 * The arrangement is the store's own: categories in the order its menu lists
 * them, dishes in the order it sorted them. What this adds is sale order -
 * within a category, what can be bought comes first, and a category with
 * nothing left sinks to the bottom (`groupIntoCategorySections`).
 *
 * This replaces the earlier split by sale mode ("Bán hôm nay" / "Đặt trước").
 * A customer looking for bánh mì was having to know which of the two blocks
 * held it; a dish made to order now sits under its own category with the days
 * of notice on its card, which is the fact they actually needed. The cart
 * still refuses to mix the two, and says so when it does.
 *
 * The category tabs above narrow `cards`, so picking one leaves a single
 * block standing.
 */
export function ProductSections({
  cards,
  favorites,
  serviceDate,
  onAdd,
  onToggleFavorite,
  onViewProduct,
}: ProductSectionsProps) {
  const sections = groupIntoCategorySections(cards);

  if (sections.length === 0) {
    return (
      <div id="menu">
        <p className="notice">Chưa có món nào trên thực đơn hôm nay.</p>
      </div>
    );
  }

  return (
    <div id="menu">
      {sections.map((section) => (
        <Section
          key={section.key}
          section={section}
          favorites={favorites}
          serviceDate={serviceDate}
          onAdd={onAdd}
          onToggleFavorite={onToggleFavorite}
          onViewProduct={onViewProduct}
        />
      ))}
    </div>
  );
}
