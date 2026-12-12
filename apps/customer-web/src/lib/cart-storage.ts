/**
 * The one place that touches the cart's localStorage key - there is no
 * persisted Cart module yet (see `use-storefront.ts`'s own doc comment), so
 * this is what lets the home page and the order-history page's "Đặt lại"
 * action agree on the same cart without sharing any React state.
 */

export type CartState = Readonly<Record<string, number>>;

const CART_KEY = 'pq-v5-cart';

/**
 * A cart line's key: the menu item, plus its toppings when it has any. The
 * same dish with two different selections is two lines. A dish without
 * toppings keys on the bare id, so carts stored before toppings still load.
 */
export function cartKey(menuItemId: string, optionIds: readonly string[] = []): string {
  return optionIds.length === 0 ? menuItemId : `${menuItemId}|${[...optionIds].sort().join(',')}`;
}

export function parseCartKey(key: string): {
  readonly menuItemId: string;
  readonly optionIds: readonly string[];
} {
  const [menuItemId = '', options = ''] = key.split('|');

  return { menuItemId, optionIds: options === '' ? [] : options.split(',') };
}

function readStored(): unknown {
  try {
    const raw = window.localStorage.getItem(CART_KEY);

    return raw === null ? undefined : (JSON.parse(raw) as unknown);
  } catch {
    // A private window, blocked site data or a corrupted value: fall back to defaults.
    return undefined;
  }
}

function asCart(value: unknown): CartState {
  if (typeof value !== 'object' || value === null) {
    return {};
  }

  const cart: Record<string, number> = {};
  for (const [key, quantity] of Object.entries(value as Record<string, unknown>)) {
    if (typeof quantity === 'number' && Number.isFinite(quantity) && quantity > 0) {
      cart[key] = Math.floor(quantity);
    }
  }

  return cart;
}

export function readCart(): CartState {
  return asCart(readStored());
}

export function writeCart(cart: CartState): void {
  try {
    window.localStorage.setItem(CART_KEY, JSON.stringify(cart));
  } catch {
    // Storage unavailable: the caller's own in-memory state keeps working.
  }
}

/** Adds `quantity` of one line on top of whatever is already in the stored cart, and returns the result. */
export function addToStoredCart(
  menuItemId: string,
  quantity: number,
  optionIds: readonly string[] = [],
): CartState {
  const current = readCart();
  const key = cartKey(menuItemId, optionIds);
  const next = { ...current, [key]: (current[key] ?? 0) + quantity };
  writeCart(next);

  return next;
}
