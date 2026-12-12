'use client';

import type { ReactNode } from 'react';

import { money } from '@/lib/money';
import { isPreorder, remainingPercent, variantLabel, type MenuProduct } from '@/lib/menu-api';
import { AVAILABILITY_LABELS, availabilityOf, type MenuAvailability } from '@/lib/menu-view';

import { IconAlert, IconBoxes, IconCalendar, IconCheckCircle, IconXCircle } from '../icons';
import { ProductThumb } from '../ProductThumb';

/** The badge's icon, one per state; the label always travels with it. */
const STATE_ICONS: Readonly<Record<MenuAvailability, ReactNode>> = {
  SELLING: <IconCheckCircle size={13} />,
  LOW: <IconAlert size={13} />,
  SOLD_OUT: <IconXCircle size={13} />,
  UNTRACKED: <IconBoxes size={13} />,
  PREORDER: <IconCalendar size={13} />,
};

const STATE_CLASS: Readonly<Record<MenuAvailability, string>> = {
  SELLING: 'is-selling',
  LOW: 'is-low',
  SOLD_OUT: 'is-out',
  UNTRACKED: 'is-untracked',
  PREORDER: 'is-preorder',
};

export interface MenuProductCardProps {
  readonly product: MenuProduct;
  /** False for kitchen accounts, which have no pricing access at all. */
  readonly canSeeMoney: boolean;
  /** False for cashiers and kitchen: the server would refuse every write. */
  readonly canManage: boolean;
  readonly onEdit: () => void;
  readonly onStock: () => void;
  readonly onDelete: () => void;
}

/**
 * One dish.
 *
 * The card answers three questions in the order a shop asks them: what is it,
 * what does it cost, and can a customer order it right now. The last one is
 * the reason the badge is never colour alone - it carries its own words, so
 * "Hết hàng" and "Chưa ghi số suất" stay distinguishable on a monochrome
 * screen and to a screen reader (spec section 2.8).
 */
export function MenuProductCard({
  product,
  canSeeMoney,
  canManage,
  onEdit,
  onStock,
  onDelete,
}: MenuProductCardProps) {
  const state = availabilityOf(product);
  const weight = variantLabel(product);
  const percent = remainingPercent(product);

  return (
    <article className="dish-card">
      <div className="dish-head">
        <span className="dish-thumb">
          <ProductThumb product={product} size={30} />
        </span>
        <div className="dish-ident">
          {/*
           * `title` carries the whole name: the heading clamps to two lines,
           * and a dish called "Combo bánh mì + cà phê sữa đá size lớn" would
           * otherwise be unreadable at the exact width where it is clipped.
           */}
          <h3 className="dish-name" title={product.name}>
            {product.name}
          </h3>
          <p className="dish-cat">
            {product.cat}
            {/*
             * The packaged weight, when the dish has more than one: three
             * rows of chả ốc are otherwise the same card at three prices,
             * and a shop owner cannot tell which one they are about to edit.
             */}
            {weight === null ? null : <span className="dish-weight">{weight}</span>}
          </p>
        </div>
      </div>

      {canSeeMoney ? <p className="dish-price">{money(product.price)}</p> : null}

      <div className="dish-state">
        <span className={`dish-badge ${STATE_CLASS[state]}`}>
          <span aria-hidden="true">{STATE_ICONS[state]}</span>
          {AVAILABILITY_LABELS[state]}
        </span>
        {isPreorder(product) ? (
          <span className="dish-count">đặt trước {product.preorderLeadDays ?? 0} ngày</span>
        ) : percent === null ? null : (
          <span className="dish-count">
            {product.stock}/{product.capacity} suất
          </span>
        )}
      </div>

      {percent === null ? null : (
        <div
          className={`dish-bar ${STATE_CLASS[state]}`}
          role="img"
          aria-label={`${product.name}: còn ${percent}% số suất đã chuẩn bị`}
        >
          <div style={{ width: `${percent}%` }} />
        </div>
      )}

      {canManage ? (
        <div className="dish-actions">
          <button type="button" className="dish-action" onClick={onEdit}>
            Sửa
          </button>
          {/*
           * No portion button on a dish that is not portion-counted. The
           * dialog would open on a 0 it never had and saving it would turn an
           * unlimited drink into a sold-out one - a destructive answer to a
           * question nobody asked. Starting to count a dish in portions is a
           * deliberate change, and belongs in the edit form.
           */}
          {isPreorder(product) ? (
            // The one switch a dish made to order has: whether the shop is
            // taking orders for it at all.
            <button type="button" className="dish-action" onClick={onStock}>
              {product.isAvailable ? 'Ngừng nhận' : 'Nhận đặt'}
            </button>
          ) : product.portionsTracked ? (
            <button type="button" className="dish-action" onClick={onStock}>
              Số suất
            </button>
          ) : null}
          <button type="button" className="dish-action is-danger" onClick={onDelete}>
            Xoá
          </button>
        </div>
      ) : null}
    </article>
  );
}
