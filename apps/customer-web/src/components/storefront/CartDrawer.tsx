'use client';

import { formatCollectionDate } from '@/lib/menu-api';

import { CartLines, CartTotalsRows } from './CartContents';
import { CouponEntry } from './CouponEntry';
import { IconCart } from './icons';
import type { CartKey, CartLine, CartTotals } from './use-storefront';

interface CartDrawerProps {
  readonly lines: readonly CartLine[];
  readonly totals: CartTotals;
  /** The first day this basket may be collected (`Y-m-d`); '' for today's food. */
  readonly earliestCollection: string;
  readonly couponInput: string;
  readonly couponMessage: string;
  readonly onCouponInputChange: (value: string) => void;
  readonly onApplyCoupon: () => void;
  readonly onChangeQuantity: (key: CartKey, delta: number) => void;
  readonly onCheckout: () => void;
  readonly onClose: () => void;
}

/** Mobile cart: the right-hand column is hidden below 760px, so the cart slides in. */
export function CartDrawer({
  lines,
  totals,
  earliestCollection,
  couponInput,
  couponMessage,
  onCouponInputChange,
  onApplyCoupon,
  onChangeQuantity,
  onCheckout,
  onClose,
}: CartDrawerProps) {
  return (
    <div className="drawer" role="dialog" aria-modal="true" aria-label="Giỏ hàng">
      <div className="drawer-head">
        <h3>
          <IconCart size={17} /> Giỏ hàng của bạn
        </h3>
        <button type="button" className="close" onClick={onClose}>
          ✕
        </button>
      </div>
      <div>
        <CartLines lines={lines} onChangeQuantity={onChangeQuantity} />
        {/*
         * A preordered basket says its earliest day here, where the customer
         * decides to check out, rather than only inside the checkout form.
         */}
        {earliestCollection === '' ? null : (
          <p className="cart-preorder-note">
            Đơn đặt trước · nhận từ <strong>{formatCollectionDate(earliestCollection)}</strong>
          </p>
        )}
        <CouponEntry
          value={couponInput}
          message={couponMessage}
          onChange={onCouponInputChange}
          onApply={onApplyCoupon}
        />
        <CartTotalsRows totals={totals} alwaysShowDiscount />
        <button
          type="button"
          className="btn btn-yellow checkout-btn"
          disabled={totals.count === 0}
          onClick={onCheckout}
        >
          Đặt hàng ngay →
        </button>
      </div>
    </div>
  );
}
