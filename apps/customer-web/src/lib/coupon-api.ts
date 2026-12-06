/**
 * The offers tab's data layer: the codes this store advertises, from
 * `GET /coupons`.
 *
 * Public, like `menu-api.ts`, so this is a bare `fetch` with no credentials
 * and no CSRF dance. The server lists only codes an operator deliberately
 * published AND that work at this moment, so there is nothing to filter here:
 * whatever comes back is what a customer may take.
 *
 * Listing a code is not applying one. What a code takes off a particular
 * basket is still `POST /orders/quote` (see `use-coupon.ts`), and the order
 * transaction checks it once more with the coupon row locked.
 */

import { storefrontEnv } from './env';

export class CouponApiError extends Error {}

interface ApiMoney {
  readonly amount: string;
  readonly currency: string;
}

interface ApiPublicCoupon {
  readonly code: string;
  readonly description: string | null;
  readonly discount_type: string;
  readonly discount_value: number;
  readonly max_discount_amount: ApiMoney | null;
  readonly min_order_amount: ApiMoney;
  readonly ends_at: string | null;
}

export type DiscountType = 'PERCENTAGE' | 'FIXED_AMOUNT';

/** One advertised code, as the offers tab renders it. */
export interface PublicCoupon {
  /** Upper case, and the only identifier a customer needs. */
  readonly code: string;
  readonly description: string | null;
  readonly discountType: DiscountType;
  /** Percent (1-100) or integer đồng, according to `discountType`. */
  readonly discountValue: number;
  /** Ceiling for a percentage, in đồng. Null means uncapped. */
  readonly maxDiscount: number | null;
  /** Integer đồng; 0 means no minimum. */
  readonly minOrder: number;
  /** ISO instant, or null for an open-ended code. */
  readonly endsAt: string | null;
}

/** Integer đồng from the transport string (CLAUDE.md section 6). */
function toAmount(money: ApiMoney | null): number | null {
  return money === null ? null : Number.parseInt(money.amount, 10);
}

/** Narrowed through the known values rather than cast. */
function toDiscountType(value: string): DiscountType {
  return value === 'PERCENTAGE' ? 'PERCENTAGE' : 'FIXED_AMOUNT';
}

function toCoupon(coupon: ApiPublicCoupon): PublicCoupon {
  return {
    code: coupon.code,
    description: coupon.description,
    discountType: toDiscountType(coupon.discount_type),
    discountValue: coupon.discount_value,
    maxDiscount: toAmount(coupon.max_discount_amount),
    minOrder: toAmount(coupon.min_order_amount) ?? 0,
    endsAt: coupon.ends_at,
  };
}

/**
 * What this store is advertising right now.
 *
 * An empty list is an ordinary answer - most shops advertise nothing most of
 * the time - and only a real failure throws.
 */
export async function loadPublicCoupons(): Promise<readonly PublicCoupon[]> {
  let response: Response;

  try {
    response = await fetch(`${storefrontEnv.apiBaseUrl}/coupons`, {
      headers: { Accept: 'application/json' },
    });
  } catch {
    throw new CouponApiError('Không kết nối được máy chủ.');
  }

  if (!response.ok) {
    throw new CouponApiError('Không tải được danh sách ưu đãi.');
  }

  const data = (await response.json()) as { readonly items?: readonly ApiPublicCoupon[] };

  return (data.items ?? []).map(toCoupon);
}
