'use client';

import { type PublicCoupon } from '@/lib/coupon-api';
import { money } from '@/lib/money';

import { IconTag, IconTicket } from './icons';

interface OffersSectionProps {
  readonly coupons: readonly PublicCoupon[];
  readonly busy: boolean;
  readonly error: string;
  readonly onUse: (code: string) => void;
}

/** "Giảm 10%" or "Giảm 15.000đ" - the headline number, on its own. */
function headline(coupon: PublicCoupon): string {
  return coupon.discountType === 'PERCENTAGE'
    ? `Giảm ${coupon.discountValue}%`
    : `Giảm ${money(coupon.discountValue)}`;
}

/**
 * The conditions, each one a reason the code might refuse itself at checkout.
 *
 * Said here rather than discovered after typing the code: a minimum order is
 * the single most common reason a customer thinks a code is broken.
 */
function conditions(coupon: PublicCoupon): readonly string[] {
  const parts: string[] = [];

  if (coupon.discountType === 'PERCENTAGE' && coupon.maxDiscount !== null) {
    parts.push(`Giảm tối đa ${money(coupon.maxDiscount)}`);
  }

  if (coupon.minOrder > 0) {
    parts.push(`Đơn từ ${money(coupon.minOrder)}`);
  }

  const until = endsLabel(coupon.endsAt);

  if (until !== null) {
    parts.push(until);
  }

  return parts;
}

/**
 * "Đến hết 30/12/2026".
 *
 * The stored end is the first instant the code no longer works, so the last
 * usable day is the day before - the same reading the admin form writes.
 */
function endsLabel(endsAt: string | null): string | null {
  if (endsAt === null) {
    return null;
  }

  const at = new Date(endsAt);

  if (Number.isNaN(at.getTime())) {
    return null;
  }

  at.setDate(at.getDate() - 1);

  return `Đến hết ${at.toLocaleDateString('vi-VN')}`;
}

/**
 * The "Ưu đãi" tab: the discount codes this store is advertising.
 *
 * Not a product list. The tile used to filter the menu, which is why clicking
 * it looked like it did nothing - see `use-storefront.ts`.
 *
 * "Dùng mã" puts the code in the cart's discount field and asks the server
 * what it is worth. It is never applied here: this screen knows what a code
 * says on the tin, and only `POST /orders/quote` knows what it does to this
 * basket.
 */
export function OffersSection({ coupons, busy, error, onUse }: OffersSectionProps) {
  if (error !== '') {
    return (
      <div id="menu">
        <p className="notice">{error}</p>
      </div>
    );
  }

  if (busy) {
    return (
      <div id="menu">
        <p className="notice">Đang tải ưu đãi...</p>
      </div>
    );
  }

  if (coupons.length === 0) {
    return (
      <div id="menu">
        <div className="offers-empty">
          <IconTicket size={34} />
          <strong>Chưa có mã ưu đãi nào</strong>
          <span>
            Cửa hàng chưa phát mã công khai. Nếu bạn đã được tặng mã riêng, nhập mã ở giỏ hàng khi
            đặt món.
          </span>
        </div>
      </div>
    );
  }

  return (
    <div id="menu">
      <section className="offers" aria-label="Mã ưu đãi">
        {coupons.map((coupon) => (
          <article className="offer" key={coupon.code}>
            <div className="offer-value">
              <IconTicket size={22} />
              <strong>{headline(coupon)}</strong>
            </div>

            <div className="offer-body">
              <div className="offer-code">
                <IconTag size={14} />
                <b>{coupon.code}</b>
              </div>

              {coupon.description === null ? null : (
                <p className="offer-description">{coupon.description}</p>
              )}

              <ul className="offer-conditions">
                {conditions(coupon).map((line) => (
                  <li key={line}>{line}</li>
                ))}
              </ul>

              <button type="button" className="btn btn-yellow" onClick={() => onUse(coupon.code)}>
                Dùng mã
              </button>
            </div>
          </article>
        ))}
      </section>
    </div>
  );
}
