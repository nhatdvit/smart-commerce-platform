'use client';

import { useCallback, useEffect, useMemo, useRef, useState } from 'react';

import { apiErrorMessage as authErrorMessage } from '@/lib/api-error-message';
import {
  type CurrentCustomer,
  type LoyaltyStanding,
  changeOwnPassword,
  getCurrentCustomer,
  getOwnLoyalty,
  loginCustomer,
  logoutCustomer,
  registerCustomer,
  updateOwnProfile,
} from '@/lib/auth-api';
import { type CartState, cartKey, parseCartKey, readCart, writeCart } from '@/lib/cart-storage';
import { CouponApiError, loadPublicCoupons, type PublicCoupon } from '@/lib/coupon-api';
import {
  earliestCollectionDate,
  groupIntoCards,
  resolveSelection,
  type MenuItem,
  type MenuProductCard,
  type SaleMode,
} from '@/lib/menu-api';
import {
  type CheckoutDraft,
  type OrderConfirmation,
  createOrder,
  newIdempotencyKey,
} from '@/lib/order-api';
import { turnOffPush } from '@/lib/push-api';
import { useCoupon } from './use-coupon';
import { useTodayMenu } from './use-today-menu';

/**
 * Which section of the menu is showing.
 *
 * `'all'` and `'promo'` are reserved navigation values, not real categories;
 * `'promo'` shows the advertised discount codes rather than any dish, which
 * is the whole point of that tile. Any other string is a category id. One
 * alias rather than a union, because a category id is itself a string and
 * TypeScript collapses `'all' | string` to `string` anyway.
 */
export type CategoryFilter = string;

/** Cart key: the menu item plus its chosen toppings - see `cartKey`. */
export type CartKey = string;
export type { CartState };

export interface CartLine {
  readonly key: CartKey;
  readonly item: MenuItem;
  readonly quantity: number;
  /** Product name with the chosen variant appended, when the dish has more than one. */
  readonly displayName: string;
  readonly optionIds: readonly string[];
  /** "Thêm trứng, Thêm pate", or '' when the line has no toppings. */
  readonly toppings: string;
  /** Dish plus toppings, per portion. What the screen shows; the server decides. */
  readonly unitPrice: number;
}

export interface CartTotals {
  readonly subtotal: number;
  readonly count: number;
  readonly discount: number;
  readonly total: number;
  /** The server is still working out a discount for this basket. */
  readonly discountPending: boolean;
}

export type ModalView =
  | { readonly kind: 'product'; readonly productId: string }
  | { readonly kind: 'checkout' }
  | { readonly kind: 'rewards' }
  | { readonly kind: 'login' }
  | { readonly kind: 'profile' }
  | { readonly kind: 'order-confirmed'; readonly confirmation: OrderConfirmation };

const FAVORITES_KEY = 'pq-v5-favorites';

function readStored(key: string): unknown {
  try {
    const raw = window.localStorage.getItem(key);

    return raw === null ? undefined : (JSON.parse(raw) as unknown);
  } catch {
    // A private window, blocked site data or a corrupted value: fall back to defaults.
    return undefined;
  }
}

function asFavorites(value: unknown): readonly string[] {
  return Array.isArray(value) ? value.filter((id): id is string => typeof id === 'string') : [];
}

/** What a cart line costs and whether it can still be bought, to notice a change. */
function lineState(itemsById: ReadonlyMap<string, MenuItem>, key: CartKey): string {
  const { menuItemId, optionIds } = parseCartKey(key);
  const item = itemsById.get(menuItemId);
  const chosen = item === undefined ? null : resolveSelection(item.modifierGroups, optionIds);

  if (item === undefined || chosen === null) {
    return '';
  }
  const price = chosen.reduce((sum, option) => sum + option.priceDelta, item.price);
  const onSale = item.isAvailable && chosen.every((option) => option.isAvailable);

  return `${price}|${onSale}|${item.saleMode}`;
}

/**
 * All storefront interaction state.
 *
 * The menu, checkout, discount codes and a signed-in customer's own
 * profile/loyalty are real. The cart itself (which lines, what quantity) stays
 * in the browser - there is no persisted Cart module yet.
 */
export function useStorefront() {
  const { items, serviceDate, menuBusy, menuError, refreshMenu } = useTodayMenu();

  const cards = useMemo(() => groupIntoCards(items), [items]);
  const itemsById = useMemo(() => new Map(items.map((item) => [item.id, item])), [items]);
  const cardsByProductId = useMemo(
    () => new Map(cards.map((card) => [card.productId, card])),
    [cards],
  );

  const categories = useMemo(() => {
    const seen = new Map<
      string,
      { readonly id: string; readonly name: string; readonly slug: string }
    >();

    for (const card of cards) {
      if (card.category !== null && !seen.has(card.category.id)) {
        seen.set(card.category.id, card.category);
      }
    }

    return Array.from(seen.values());
  }, [cards]);

  const [currentCustomer, setCurrentCustomer] = useState<CurrentCustomer | null>(null);
  const [authBusy, setAuthBusy] = useState(false);
  const [authError, setAuthError] = useState('');
  const [profileBusy, setProfileBusy] = useState(false);
  const [profileError, setProfileError] = useState('');
  const [passwordBusy, setPasswordBusy] = useState(false);
  const [passwordError, setPasswordError] = useState('');
  const [loyaltyBalance, setLoyaltyBalance] = useState<LoyaltyStanding | null>(null);

  // Whether anyone is already signed in, revalidated against the session
  // cookie rather than assumed from anything stored in the browser.
  useEffect(() => {
    let cancelled = false;

    getCurrentCustomer()
      .then((customer) => {
        if (!cancelled) {
          setCurrentCustomer(customer);
        }
      })
      .catch(() => undefined);

    return () => {
      cancelled = true;
    };
  }, []);

  // The real points/coupon panel only makes sense for a signed-in customer -
  // fetched fresh whenever that changes, never assumed to persist across one.
  useEffect(() => {
    if (currentCustomer === null) {
      setLoyaltyBalance(null);

      return;
    }

    let cancelled = false;

    getOwnLoyalty()
      .then((standing) => {
        if (!cancelled) {
          setLoyaltyBalance(standing);
        }
      })
      .catch(() => undefined);

    return () => {
      cancelled = true;
    };
  }, [currentCustomer]);

  const [cart, setCart] = useState<CartState>({});
  const [favorites, setFavorites] = useState<readonly string[]>([]);
  const [hydrated, setHydrated] = useState(false);

  const [categoryFilter, setCategoryFilter] = useState<CategoryFilter>('all');
  const [search, setSearch] = useState('');

  const [publicCoupons, setPublicCoupons] = useState<readonly PublicCoupon[]>([]);
  const [couponsBusy, setCouponsBusy] = useState(false);
  const [couponsError, setCouponsError] = useState('');
  const couponsRequested = useRef(false);

  /*
   * Fetched the first time the offers tab is opened, not on every visit to
   * the home screen: most customers come for breakfast, and a list of codes
   * nobody asked for is a request nobody needed. Once loaded it stays, so
   * leaving the tab and coming back is instant.
   */
  useEffect(() => {
    if (categoryFilter !== 'promo' || couponsRequested.current) {
      return;
    }

    couponsRequested.current = true;
    let cancelled = false;

    setCouponsBusy(true);
    loadPublicCoupons()
      .then((coupons) => {
        if (!cancelled) {
          setPublicCoupons(coupons);
          setCouponsError('');
        }
      })
      .catch((error: unknown) => {
        if (cancelled) {
          return;
        }
        // Asking again is worth allowing: this one failed, and the tab is
        // useless until it succeeds.
        couponsRequested.current = false;
        setCouponsError(
          error instanceof CouponApiError ? error.message : 'Không tải được danh sách ưu đãi.',
        );
      })
      .finally(() => {
        if (!cancelled) {
          setCouponsBusy(false);
        }
      });

    return () => {
      cancelled = true;
    };
  }, [categoryFilter]);

  const [modal, setModal] = useState<ModalView | null>(null);
  const [drawerOpen, setDrawerOpen] = useState(false);
  const [checkoutBusy, setCheckoutBusy] = useState(false);
  const [checkoutError, setCheckoutError] = useState('');
  const [toastMessage, setToastMessage] = useState('');
  const toastTimer = useRef<ReturnType<typeof setTimeout> | undefined>(undefined);

  // Restore after mount: the server render has no localStorage, so reading it
  // during render would make the first client paint disagree with the markup.
  useEffect(() => {
    setCart(readCart());
    setFavorites(asFavorites(readStored(FAVORITES_KEY)));
    setHydrated(true);
  }, []);

  useEffect(() => {
    if (!hydrated) {
      return;
    }
    writeCart(cart);
    try {
      window.localStorage.setItem(FAVORITES_KEY, JSON.stringify(favorites));
    } catch {
      // Storage unavailable: the session keeps working in memory.
    }
  }, [cart, favorites, hydrated]);

  useEffect(() => () => clearTimeout(toastTimer.current), []);

  const toast = useCallback((message: string) => {
    setToastMessage(message);
    clearTimeout(toastTimer.current);
    toastTimer.current = setTimeout(() => setToastMessage(''), 2500);
  }, []);

  const lines = useMemo<readonly CartLine[]>(() => {
    const result: CartLine[] = [];

    for (const [key, quantity] of Object.entries(cart)) {
      const { menuItemId, optionIds } = parseCartKey(key);
      const item = itemsById.get(menuItemId);

      if (item === undefined || quantity <= 0) {
        continue;
      }

      const chosen = resolveSelection(item.modifierGroups, optionIds);

      if (chosen === null) {
        continue;
      }

      const card = cardsByProductId.get(item.productId);
      const displayName =
        card === undefined || card.options.length <= 1
          ? item.productName
          : `${item.productName} · ${item.variantName}`;

      result.push({
        key,
        item,
        quantity,
        displayName,
        optionIds,
        toppings: chosen.map((option) => option.name).join(', '),
        unitPrice: chosen.reduce((sum, option) => sum + option.priceDelta, item.price),
      });
    }

    return result;
  }, [cart, itemsById, cardsByProductId]);

  const orderItems = useMemo(
    () =>
      lines.map((line) => ({
        menuItemId: line.item.id,
        quantity: line.quantity,
        ...(line.optionIds.length === 0 ? {} : { modifierOptionIds: line.optionIds }),
      })),
    [lines],
  );
  const coupon = useCoupon(orderItems, toast);

  const totals = useMemo<CartTotals>(() => {
    let subtotal = 0;
    let count = 0;
    for (const line of lines) {
      subtotal += line.unitPrice * line.quantity;
      count += line.quantity;
    }
    const discount = Math.min(coupon.discount, subtotal);

    return {
      subtotal,
      count,
      discount,
      total: subtotal - discount,
      discountPending: coupon.pending,
    };
  }, [lines, coupon.discount, coupon.pending]);

  // About to buy: ask again rather than wait for the next minute.
  const openDish = modal?.kind === 'product' ? modal.productId : '';
  const checkingOut = modal?.kind === 'checkout';

  useEffect(() => {
    if (openDish !== '' || checkingOut || drawerOpen) {
      refreshMenu();
    }
  }, [openDish, checkingOut, drawerOpen, refreshMenu]);

  // The menu can change under a customer who is looking at it.
  const previousItems = useRef(itemsById);

  useEffect(() => {
    const before = previousItems.current;
    previousItems.current = itemsById;

    // Nothing moved, or this is the first menu arriving.
    if (before === itemsById || before.size === 0) {
      return;
    }

    if (modal?.kind === 'product' && !cardsByProductId.has(modal.productId)) {
      setModal(null);
      toast('Món này không còn trong thực đơn');
    }

    const changed = Object.keys(cart).find(
      (key) => lineState(before, key) !== lineState(itemsById, key),
    );

    if (changed === undefined) {
      return;
    }
    // The same basket can now be worth a different discount.
    coupon.refresh();

    if (modal?.kind === 'checkout' && lines.length === 0) {
      setModal(null);
    }
    const name = before.get(parseCartKey(changed).menuItemId)?.productName ?? 'Một món';
    toast(`${name} vừa thay đổi, hãy xem lại giỏ hàng`);
  }, [itemsById, cardsByProductId, cart, modal, lines.length, coupon.refresh, toast]);

  // A category whose last dish left the menu would otherwise show an empty list.
  useEffect(() => {
    if (
      !menuBusy &&
      categoryFilter !== 'all' &&
      categoryFilter !== 'promo' &&
      !categories.some((category) => category.id === categoryFilter)
    ) {
      setCategoryFilter('all');
    }
  }, [menuBusy, categoryFilter, categories]);

  /**
   * Which of the two kinds of basket this is, or null while it is empty.
   *
   * One order has one collection day, and today's tray cannot share it with a
   * dish that takes two days to make - so a basket is all of one kind. The
   * server refuses a mixed one outright; this is what keeps a customer from
   * reaching that refusal at the end of checkout.
   */
  const cartSaleMode = useMemo<SaleMode | null>(() => lines[0]?.item.saleMode ?? null, [lines]);

  /** Days of notice this basket needs: the most any dish in it asks for. */
  const cartNoticeDays = useMemo(
    () => lines.reduce((most, line) => Math.max(most, line.item.preorderLeadDays ?? 0), 0),
    [lines],
  );

  /**
   * The earliest day this basket can be collected (`Y-m-d`), or '' when it is
   * today's food and needs no date at all.
   */
  const earliestCollection = useMemo(
    () =>
      cartNoticeDays === 0 || serviceDate === ''
        ? ''
        : earliestCollectionDate(serviceDate, cartNoticeDays),
    [cartNoticeDays, serviceDate],
  );

  /** Adds a specific sellable variant directly - what the variant picker calls once a choice is made. */
  const addMenuItem = useCallback(
    (menuItemId: string, quantity = 1, optionIds: readonly string[] = []) => {
      const item = itemsById.get(menuItemId);

      if (item === undefined) {
        return;
      }

      if (cartSaleMode !== null && cartSaleMode !== item.saleMode) {
        toast(
          item.saleMode === 'PREORDER'
            ? 'Món đặt trước cần đặt riêng. Hãy đặt xong đơn hiện tại trước nhé.'
            : 'Giỏ hàng đang là đơn đặt trước. Món bán trong ngày cần đặt riêng.',
        );

        return;
      }

      const key = cartKey(menuItemId, optionIds);
      setCart((current) => ({ ...current, [key]: (current[key] ?? 0) + quantity }));
      toast(`Đã thêm ${item.productName} vào giỏ hàng`);
    },
    [itemsById, cartSaleMode, toast],
  );

  /** Adds a dish card: straight to the cart with one option, or opens the dish to choose with more than one. */
  const addToCart = useCallback(
    (card: MenuProductCard) => {
      const [onlyOption] = card.options;

      if (onlyOption === undefined) {
        return;
      }
      // A dish with toppings opens too, even optional ones: the picker is
      // the only place a customer learns they exist.
      if (card.options.length === 1 && card.modifierGroups.length === 0) {
        addMenuItem(onlyOption.id);

        return;
      }
      setModal({ kind: 'product', productId: card.productId });
    },
    [addMenuItem],
  );

  /**
   * "Mua ngay": into the cart, then straight to checkout. Does not go through
   * `openCheckout`, whose empty-cart guard still sees the cart from before
   * this add. Checkout covers the whole cart, not only this dish.
   */
  const buyNow = useCallback(
    (menuItemId: string, quantity: number, optionIds: readonly string[] = []) => {
      addMenuItem(menuItemId, quantity, optionIds);
      setDrawerOpen(false);
      setModal({ kind: 'checkout' });
    },
    [addMenuItem],
  );

  const changeQuantity = useCallback((key: CartKey, delta: number) => {
    setCart((current) => {
      const next = { ...current };
      const quantity = Math.max(0, (next[key] ?? 0) + delta);
      if (quantity === 0) {
        delete next[key];
      } else {
        next[key] = quantity;
      }

      return next;
    });
  }, []);

  const clearCart = useCallback(() => {
    if (totals.count === 0) {
      return;
    }
    if (!window.confirm('Xóa toàn bộ giỏ hàng?')) {
      return;
    }
    setCart({});
    coupon.reset();
  }, [totals.count, coupon.reset]);

  const toggleFavorite = useCallback((productId: string) => {
    setFavorites((current) =>
      current.includes(productId)
        ? current.filter((id) => id !== productId)
        : [...current, productId],
    );
  }, []);

  const openCheckout = useCallback(() => {
    if (totals.count === 0) {
      toast('Hãy chọn món trước khi đặt hàng');

      return;
    }
    setDrawerOpen(false);
    setModal({ kind: 'checkout' });
  }, [totals.count, toast]);

  /**
   * Real checkout: `POST /orders`. The server reprices every line from the
   * live menu and works out the discount itself (CLAUDE.md section 6);
   * `expectedTotalAmount` is only the total the customer was shown, so a stale
   * cart surfaces as PRICE_CHANGED rather than silently charging another.
   */
  const placeOrder = useCallback(
    async (draft: CheckoutDraft) => {
      setCheckoutBusy(true);
      setCheckoutError('');
      try {
        const confirmation = await createOrder(
          {
            ...draft,
            items: orderItems,
            couponCode: coupon.acceptedCode,
            expectedTotalAmount: totals.total,
          },
          newIdempotencyKey(),
        );

        setCart({});
        coupon.reset();
        setModal({ kind: 'order-confirmed', confirmation });
        toast('Đặt hàng thành công!');
        // The order took portions off the tray.
        refreshMenu(true);
      } catch (error) {
        setCheckoutError(authErrorMessage(error));
        coupon.refresh();
        // A refused order usually means the menu moved: show the new prices.
        refreshMenu(true);
      } finally {
        setCheckoutBusy(false);
      }
    },
    [
      orderItems,
      totals.total,
      coupon.acceptedCode,
      coupon.reset,
      coupon.refresh,
      refreshMenu,
      toast,
    ],
  );

  /** Demo redemption: a local-only preview against the real balance, never sent to the server. */
  const updateProfile = useCallback(
    async (name: string) => {
      setProfileBusy(true);
      setProfileError('');
      try {
        const customer = await updateOwnProfile(name);
        setCurrentCustomer(customer);
        toast('Đã cập nhật hồ sơ');
      } catch (error) {
        setProfileError(authErrorMessage(error));
      } finally {
        setProfileBusy(false);
      }
    },
    [toast],
  );

  const changePassword = useCallback(
    async (currentPassword: string, newPassword: string) => {
      setPasswordBusy(true);
      setPasswordError('');
      try {
        await changeOwnPassword(currentPassword, newPassword);
        toast('Đã đổi mật khẩu');
      } catch (error) {
        setPasswordError(authErrorMessage(error));
      } finally {
        setPasswordBusy(false);
      }
    },
    [toast],
  );

  const login = useCallback(
    async (phone: string, password: string) => {
      setAuthBusy(true);
      setAuthError('');
      try {
        const customer = await loginCustomer(phone, password);
        setCurrentCustomer(customer);
        setModal(null);
        toast(`Xin chào, ${customer.name}!`);
      } catch (error) {
        setAuthError(authErrorMessage(error));
      } finally {
        setAuthBusy(false);
      }
    },
    [toast],
  );

  const register = useCallback(
    async (fullName: string, phone: string, password: string) => {
      setAuthBusy(true);
      setAuthError('');
      try {
        const customer = await registerCustomer(fullName, phone, password);
        setCurrentCustomer(customer);
        setModal(null);
        toast(`Chào mừng ${customer.name} đến với Bếp nhà mình!`);
      } catch (error) {
        setAuthError(authErrorMessage(error));
      } finally {
        setAuthBusy(false);
      }
    },
    [toast],
  );

  const logout = useCallback(() => {
    // A shared phone must not go on hearing about the previous person's orders.
    turnOffPush()
      .then(() => logoutCustomer())
      .catch(() => undefined)
      .finally(() => {
        setCurrentCustomer(null);
        setModal(null);
        toast('Đã đăng xuất');
      });
  }, [toast]);

  const closeLayers = useCallback(() => {
    setModal(null);
    setDrawerOpen(false);
    setAuthError('');
    setProfileError('');
    setPasswordError('');
    setCheckoutError('');
  }, []);

  /**
   * The dishes the menu is showing.
   *
   * `'promo'` is not among the filters: that tile shows discount codes, not
   * food, and the screen renders `OffersSection` instead of a product grid.
   * It used to be treated as `'all'` here, which is why tapping "Ưu đãi"
   * looked like it did nothing but re-draw the menu.
   */
  const visibleCards = useMemo(() => {
    const needle = search.trim().toLocaleLowerCase('vi');

    return cards.filter(
      (card) =>
        (categoryFilter === 'all' || card.category?.id === categoryFilter) &&
        card.name.toLocaleLowerCase('vi').includes(needle),
    );
  }, [cards, categoryFilter, search]);

  /**
   * "Dùng mã" on the offers tab: into the cart's code field, then straight to
   * the server for a price.
   *
   * The cart drawer opens with it, because applying a code to a basket the
   * customer cannot see is a change with no visible effect - and when the
   * cart is empty, the drawer is where the answer ("sẽ được tính khi giỏ có
   * món") is written.
   */
  const applyCouponCode = useCallback(
    (code: string) => {
      coupon.applyCode(code);
      setDrawerOpen(true);
    },
    [coupon.applyCode],
  );

  return {
    menuBusy,
    menuError,
    categories,
    cardsByProductId,
    lines,
    totals,
    favorites,
    couponInput: coupon.input,
    couponMessage: coupon.message,
    publicCoupons,
    couponsBusy,
    couponsError,
    categoryFilter,
    search,
    modal,
    drawerOpen,
    toastMessage,
    visibleCards,
    serviceDate,
    cartSaleMode,
    cartNoticeDays,
    earliestCollection,
    currentCustomer,
    authBusy,
    authError,
    profileBusy,
    profileError,
    passwordBusy,
    passwordError,
    loyaltyBalance,
    checkoutBusy,
    checkoutError,
    setCouponInput: coupon.setInput,
    setCategoryFilter,
    setSearch,
    setModal,
    setDrawerOpen,
    addToCart,
    addMenuItem,
    buyNow,
    changeQuantity,
    clearCart,
    toggleFavorite,
    applyCoupon: coupon.apply,
    applyCouponCode,
    openCheckout,
    placeOrder,
    closeLayers,
    toast,
    login,
    register,
    logout,
    updateProfile,
    changePassword,
  };
}

export type Storefront = ReturnType<typeof useStorefront>;
