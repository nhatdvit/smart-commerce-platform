/**
 * The menu screen's data layer: the designed contract on one side, the shape
 * the screens render on the other.
 *
 * Why the mapping exists at all. The API models what the business models:
 * products are master data, and a MENU decides what is sold, at which price,
 * with how many portions left today. The screen shows one card per dish with a
 * price and a portion count, which is a menu item joined to its product. This
 * module is that join, in one place, so no screen has to know it.
 *
 * Two API calls make up one "add a dish", and deliberately so: creating a
 * product does not put it on sale, a menu does. The alternative - an endpoint
 * that creates and lists in one step - would bake the food vertical into the
 * catalog, which is exactly what CLAUDE.md section 16 keeps apart so packaged
 * goods and retail stay possible.
 */

import type { FoodIconName } from '@/components/admin/icons';

import { api } from './api-client';

/**
 * How a dish is sold, as the Menu module defines it.
 *
 * `TODAY` is this morning's tray: counted in portions, collected today.
 * `PREORDER` is made to order and needs `preorderLeadDays` days of notice -
 * chả ốc is on sale every day of the year, but never for this morning. The
 * portion fields mean nothing for it, which is why the screens that show
 * today's numbers filter on `isSoldToday`.
 */
export type SaleMode = 'TODAY' | 'PREORDER';

export const SALE_MODE_LABELS: Readonly<Record<SaleMode, string>> = {
  TODAY: 'Bán trong ngày',
  PREORDER: 'Đặt trước',
};

/**
 * What the dashboard screens render: one row per sellable line of the menu.
 *
 * `id` is the MENU ITEM's UUID, not the product's, because that is what a row
 * actually is. A product with several packaged weights - chả ốc at 250g, 500g
 * and 1kg - is three menu items at three prices, and keying rows by the
 * product made all three the same row: opening "Sửa" on the 1kg row showed the
 * 250g one, saving it flattened every weight to that price, and React saw
 * duplicate keys. `productId` is kept beside it for the catalogue calls that
 * genuinely mean the product (its name, photo and cost are shared by all three).
 */
export interface MenuProduct {
  readonly id: string;
  /** The catalogue product behind this row; shared by its sibling rows. */
  readonly productId: string;
  readonly name: string;
  readonly cat: string;
  /** The icon shown when there is no photo. */
  readonly icon: FoodIconName;
  /** An uploaded photo, or null when the dish shows its icon instead. */
  readonly imageUrl: string | null;
  /** Integer đồng, as the API sends it. */
  readonly price: number;
  /** Portions still sellable today. Zero when `portionsTracked` is false. */
  readonly stock: number;
  /** Portions prepared today. Zero when `portionsTracked` is false. */
  readonly capacity: number;
  /**
   * Whether this dish is counted in portions at all.
   *
   * The API sends `null` - not `0` - for a dish that is sold without a daily
   * limit, such as a bottled drink. The two mean opposite things: `0` is "we
   * have run out", `null` is "there is nothing to run out of". `stock` and
   * `capacity` collapse both to zero so the screens that only ever show a
   * number keep working, which is exactly why this flag has to travel with
   * them - without it a shop with 26 untracked drinks reads as 26 sold-out
   * dishes.
   */
  readonly portionsTracked: boolean;
  /**
   * Which packaged weight or size this row sells, as the catalogue names it.
   *
   * `DEFAULT_VARIANT_NAME` for a dish that comes one way, which is most of
   * them; `250g` / `500g` / `1kg` for one that does not. It is the only thing
   * that tells three rows of chả ốc apart on screen.
   */
  readonly variantName: string;
  /** Off today's tray, or made to order with notice. */
  readonly saleMode: SaleMode;
  /** Days of notice a preorder dish needs; null for a tray dish. */
  readonly preorderLeadDays: number | null;
  /**
   * The staff switch, as the API holds it.
   *
   * For a tray dish it follows the portions and adds little. For a preorder
   * dish it is the only thing that says whether the shop is taking orders at
   * all, because there are no portions to read it from.
   */
  readonly isAvailable: boolean;
}

/**
 * What this admin calls the one variant a dish has when it has only one.
 *
 * Written by `createMenuProduct` and recognised by `variantLabel`, which is
 * why it is a constant rather than the same string typed in three places.
 */
export const DEFAULT_VARIANT_NAME = 'Mặc định';

/**
 * The packaged weight to show beside a dish's name, or null when there is
 * nothing worth saying - a dish sold one way needs no label.
 */
export function variantLabel(product: MenuProduct): string | null {
  const name = product.variantName.trim();

  return name === '' || name === DEFAULT_VARIANT_NAME ? null : name;
}

/** Sold from today's tray - what every "hôm nay" figure is about. */
export function isSoldToday(product: MenuProduct): boolean {
  return product.saleMode === 'TODAY';
}

/** Made to order, with notice. */
export function isPreorder(product: MenuProduct): boolean {
  return product.saleMode === 'PREORDER';
}

/**
 * When a dish counts as "nearly out".
 *
 * A share of what was prepared, not a flat number: eight portions left of ten
 * is nearly out, eight of eighty is a normal morning. Named once and shared,
 * so the inventory screen, the dashboard's capacity panel and its alerts
 * cannot disagree about what "low" means (CLAUDE.md section 12).
 */
export const LOW_STOCK_SHARE = 0.2;

/** Percentage of prepared portions still sellable. Null when none were prepared. */
export function remainingPercent(product: MenuProduct): number | null {
  if (product.capacity <= 0) {
    // Dividing by zero rendered `NaN%` as a bar width, which the browser
    // silently ignored - the bar simply never moved.
    return null;
  }

  return Math.min(100, Math.round((product.stock / product.capacity) * 100));
}

/**
 * Not sellable right now.
 *
 * A tray dish runs out of portions; a preorder dish cannot, so for it this is
 * the staff switch alone. Reading `stock === 0` for both would file every
 * preorder dish under "hết hàng" the moment it was configured.
 */
export function isSoldOut(product: MenuProduct): boolean {
  return isPreorder(product) ? !product.isAvailable : product.stock === 0;
}

export function isLowStock(product: MenuProduct): boolean {
  const percent = remainingPercent(product);

  return !isSoldOut(product) && percent !== null && percent <= LOW_STOCK_SHARE * 100;
}

/**
 * The same dish plus what the API needs to change it.
 *
 * Kept out of `MenuProduct` so a draft built from a form cannot accidentally
 * carry stale server ids. There is no `menuItemId` here: that is `id`, and two
 * fields holding the same value is how they start disagreeing.
 */
export interface MenuProductRecord extends MenuProduct {
  readonly variantId: string;
}

const FOOD_ICONS: readonly FoodIconName[] = ['banh-mi', 'xoi', 'pho', 'drink', 'combo', 'gift'];

const UNCATEGORISED = 'Chưa phân loại';

/** Portions default to zero rather than null: the card shows a number. */
const PORTIONS_FALLBACK = 0;

interface Money {
  readonly amount: string;
  readonly currency: string;
}

interface ApiCategory {
  readonly id: string;
  readonly name: string;
  readonly slug: string;
}

interface ApiMenuItem {
  readonly id: string;
  readonly product: {
    readonly id: string;
    readonly name: string;
    readonly icon: string | null;
    readonly image_url: string | null;
    readonly category: ApiCategory | null;
  };
  readonly variant: { readonly id: string; readonly name: string };
  readonly price: Money;
  readonly is_available: boolean;
  readonly sale_mode?: SaleMode;
  readonly preorder_lead_days?: number | null;
  readonly available_quantity: number | null;
  readonly daily_capacity: number | null;
  readonly sort_order?: number;
}

export interface ApiMenu {
  readonly id: string;
  readonly name: string;
  readonly status: string;
  readonly items: readonly ApiMenuItem[];
}

interface ApiProduct {
  readonly id: string;
  readonly name: string;
  readonly category_id: string | null;
  readonly category: ApiCategory | null;
  readonly description: string | null;
  readonly icon: string | null;
  readonly image_url: string | null;
  readonly status: string;
  readonly variants: readonly {
    readonly id: string;
    readonly name: string;
    readonly base_price: Money;
    /** Absent without the cost permission; null when not recorded. */
    readonly cost_price?: Money | null;
    readonly status: string;
  }[];
  readonly modifier_group_ids?: readonly string[];
}

interface Page<T> {
  readonly items: readonly T[];
  readonly next_cursor: string | null;
  readonly has_more: boolean;
}

/** A dish as the form produced it, before the server has seen it. */
export interface MenuProductDraft {
  readonly name: string;
  readonly cat: string;
  readonly icon: FoodIconName;
  readonly imageUrl: string | null;
  readonly price: number;
  readonly stock: number;
  readonly capacity: number;
  /** How it is sold; the portions above are ignored for `PREORDER`. */
  readonly saleMode: SaleMode;
  readonly preorderLeadDays: number | null;
  /**
   * Giá vốn per portion. Undefined leaves the stored figure alone, null clears
   * it back to "not recorded" - which is not the same as zero.
   */
  readonly costPrice?: number | null;
  /**
   * What the customer reads about the dish, shared by all its weights.
   * Undefined keeps the stored text; null removes it.
   */
  readonly description?: string | null;
  /** Topping groups the dish asks, in order. Undefined leaves them alone. */
  readonly modifierGroupIds?: readonly string[];
}

/** The variant field for a cost the draft has something to say about. */
function costFields(draft: MenuProductDraft): { cost_price_amount?: string | null } {
  if (draft.costPrice === undefined) {
    return {};
  }

  return { cost_price_amount: draft.costPrice === null ? null : String(draft.costPrice) };
}

/**
 * The catalogue product behind a menu row, with every variant it has.
 *
 * There is no `GET /admin/products/{id}`, so this searches by name and picks
 * the id out of the page - the same walk the cost field has always done.
 *
 * It matters beyond the cost: a product PUT **archives every variant it does
 * not list**, so a save that sent only the edited weight would quietly retire
 * the other two. Anything that writes a product therefore reads it first, and
 * throws rather than guessing when it cannot.
 */
async function loadProduct(productId: string, name: string): Promise<ApiProduct> {
  let cursor: string | null = null;

  do {
    const query = new URLSearchParams({ q: name, limit: '100' });

    if (cursor !== null) {
      query.set('cursor', cursor);
    }

    const page: Page<ApiProduct> = await api.get<Page<ApiProduct>>(`/admin/products?${query}`);
    const product = page.items.find((candidate) => candidate.id === productId);

    if (product !== undefined) {
      return product;
    }

    cursor = page.has_more ? page.next_cursor : null;
  } while (cursor !== null);

  throw new Error('Không tìm thấy món trong danh mục.');
}

/**
 * What one dish currently costs the shop, in whole đồng; null when nobody has
 * recorded it.
 *
 * Asked for separately because the menu does not carry it: cost is catalogue
 * data, gated by its own permission. Throws when the answer cannot be had, so a
 * form never mistakes "could not read" for "no cost" and saves over it.
 */
export async function loadCostPrice(
  productId: string,
  name: string,
  variantId?: string,
): Promise<number | null> {
  const product = await loadProduct(productId, name);
  const variant =
    variantId === undefined
      ? product.variants[0]
      : (product.variants.find((candidate) => candidate.id === variantId) ?? product.variants[0]);

  if (variant === undefined) {
    throw new Error('Không tìm thấy món trong danh mục.');
  }

  if (variant.cost_price === undefined) {
    throw new Error('Tài khoản này không được xem giá vốn.');
  }

  return variant.cost_price === null ? null : toAmount(variant.cost_price);
}

/** Which topping groups a dish currently asks. Throws when it cannot be read. */
export async function loadToppingGroupIds(
  productId: string,
  name: string,
): Promise<readonly string[]> {
  return (await loadProduct(productId, name)).modifier_group_ids ?? [];
}

/** The attachment field, only when the form has something to say about it. */
function toppingFields(draft: MenuProductDraft): { modifier_group_ids?: readonly string[] } {
  return draft.modifierGroupIds === undefined ? {} : { modifier_group_ids: draft.modifierGroupIds };
}

/**
 * The dish's description, which the menu does not carry. Throws when it cannot
 * be read, so a form never mistakes that for "no description" and clears it.
 */
export async function loadDescription(productId: string, name: string): Promise<string | null> {
  return (await loadProduct(productId, name)).description;
}

function toIcon(value: string | null): FoodIconName {
  return FOOD_ICONS.find((icon) => icon === value) ?? 'gift';
}

/**
 * Integer đồng from the transport string.
 *
 * `Number` rather than `BigInt` because these are displayed, not summed: the
 * largest price the server accepts is a hundred million, far inside a safe
 * integer. The API's string form is still the contract (CLAUDE.md section 6).
 */
function toAmount(money: Money): number {
  return Number.parseInt(money.amount, 10);
}

function toMenuProduct(item: ApiMenuItem): MenuProductRecord {
  const saleMode: SaleMode = item.sale_mode === 'PREORDER' ? 'PREORDER' : 'TODAY';

  return {
    // The row is the menu item; the product is what it sells.
    id: item.id,
    productId: item.product.id,
    name: item.product.name,
    cat: item.product.category?.name ?? UNCATEGORISED,
    icon: toIcon(item.product.icon),
    imageUrl: item.product.image_url,
    price: toAmount(item.price),
    stock: item.available_quantity ?? PORTIONS_FALLBACK,
    capacity: item.daily_capacity ?? item.available_quantity ?? PORTIONS_FALLBACK,
    portionsTracked: item.available_quantity !== null || item.daily_capacity !== null,
    saleMode,
    preorderLeadDays: saleMode === 'PREORDER' ? (item.preorder_lead_days ?? null) : null,
    isAvailable: item.is_available,
    variantName: item.variant.name,
    variantId: item.variant.id,
  };
}

/**
 * The photo-or-icon pair, as the API wants it.
 *
 * Exactly one is set and the other is explicitly null — not omitted — so a
 * save actually clears what the dish stopped showing. The server enforces the
 * same rule and refuses a payload carrying both.
 */
function imageFields(draft: MenuProductDraft): { image_url: string | null; icon: string | null } {
  return draft.imageUrl === null
    ? { image_url: null, icon: draft.icon }
    : { image_url: draft.imageUrl, icon: null };
}

/**
 * The least a menu line needs to be written back.
 *
 * Structural on purpose: a stored record satisfies it, and so does a line
 * assembled from a freshly created product, without either having to pretend
 * to be the other.
 */
interface MenuItemWrite {
  readonly variantId: string;
  readonly price: number;
  readonly stock: number;
  readonly capacity: number;
  readonly saleMode: SaleMode;
  readonly preorderLeadDays: number | null;
  readonly isAvailable: boolean;
}

/**
 * The item payload for a menu replacement, carrying today's counts unchanged.
 *
 * A preorder dish sends no counts at all and keeps its own switch: it has no
 * tray, so `stock > 0` would read as "hết hàng" and take it off sale the first
 * time anything else on the menu was saved. The server holds the same rule
 * (`menu_items_preorder_is_uncounted`).
 */
function toItemPayload(record: MenuItemWrite, index: number) {
  const sale =
    record.saleMode === 'PREORDER'
      ? {
          sale_mode: 'PREORDER' as const,
          preorder_lead_days: record.preorderLeadDays,
          is_available: record.isAvailable,
          available_quantity: null,
          daily_capacity: null,
        }
      : {
          sale_mode: 'TODAY' as const,
          preorder_lead_days: null,
          is_available: record.stock > 0,
          available_quantity: record.stock,
          daily_capacity: record.capacity,
        };

  return {
    variant_id: record.variantId,
    selling_price_amount: String(record.price),
    sort_order: index,
    ...sale,
  };
}

export interface MenuSnapshot {
  readonly menu: ApiMenu;
  readonly products: readonly MenuProductRecord[];
}

/**
 * The menu's own identity, for screens that show it above the dishes.
 *
 * Separate from `MenuSnapshot` because it is what a screen may render, not
 * what a write needs: handing a component the whole `ApiMenu` would invite it
 * to read `items` and build a second, divergent idea of the menu alongside
 * `products`.
 */
export interface MenuInfo {
  readonly name: string;
  /** `DRAFT` | `ACTIVE` | `ARCHIVED`, as the Menu module defines them. */
  readonly status: string;
}

/** What a menu's status is called on screen. */
export const MENU_STATUS_LABELS: Readonly<Record<string, string>> = {
  ACTIVE: 'đang áp dụng',
  DRAFT: 'bản nháp, chưa áp dụng',
  ARCHIVED: 'đã ngừng áp dụng',
};

/**
 * Loads the store's menu and the dishes on it.
 *
 * The store comes from the host the request arrives on, never from the client,
 * so there is no store id to pass.
 */
export async function loadMenu(): Promise<MenuSnapshot> {
  const page = await api.get<Page<ApiMenu>>('/admin/menus');
  const menu = page.items[0];

  if (menu === undefined) {
    throw new Error('Cửa hàng này chưa có thực đơn nào.');
  }

  // The list endpoint already returns each menu with its items, so one call is
  // enough; the single-menu read exists for a deep link, not for this screen.
  return { menu, products: menu.items.map(toMenuProduct) };
}

/**
 * Adds a dish: create the product, then list it on the menu.
 *
 * The menu write is a full replacement, as designed, so the current items are
 * sent back with the new one appended.
 */
export async function createMenuProduct(
  snapshot: MenuSnapshot,
  draft: MenuProductDraft,
): Promise<MenuSnapshot> {
  const product = await api.post<ApiProduct>('/admin/products', {
    name: draft.name,
    status: 'ACTIVE',
    category_name: draft.cat,
    description: draft.description ?? null,
    ...imageFields(draft),
    ...toppingFields(draft),
    variants: [
      // One default variant: the form offers one price, so inventing sizes
      // nobody asked for would be worse than honest.
      {
        name: DEFAULT_VARIANT_NAME,
        base_price_amount: String(draft.price),
        ...costFields(draft),
        status: 'ACTIVE',
      },
    ],
  });

  const variant = product.variants[0];

  if (variant === undefined) {
    throw new Error('Máy chủ trả về món không có mức giá nào.');
  }

  return replaceMenu(snapshot, [
    ...snapshot.products.map(toItemPayload),
    toItemPayload(
      {
        variantId: variant.id,
        price: draft.price,
        stock: draft.stock,
        capacity: draft.capacity,
        saleMode: draft.saleMode,
        preorderLeadDays: draft.preorderLeadDays,
        // A dish put on the menu as a preorder is one the shop is taking
        // orders for; pausing it afterwards is its own action.
        isAvailable: true,
      },
      snapshot.products.length,
    ),
  ]);
}

/**
 * Saves an edit: the product's own fields, then this row's price and portions.
 *
 * The variant price is updated as well as the menu price. They are different
 * things - one is the catalogue default, the other is what this store charges -
 * but the form shows one field, so the honest reading is that both change.
 *
 * `itemId` is the row being edited, and only that row's menu line changes. Its
 * siblings - the other packaged weights of the same product - keep their own
 * prices and portions, while the product's shared fields (name, category,
 * photo) change for all of them, which is what sharing a product means.
 */
export async function updateMenuProduct(
  snapshot: MenuSnapshot,
  itemId: string,
  draft: MenuProductDraft,
): Promise<MenuSnapshot> {
  const current = snapshot.products.find((product) => product.id === itemId);

  if (current === undefined) {
    throw new Error('Món này không còn trong thực đơn.');
  }

  const stored = await loadProduct(current.productId, current.name);

  await api.put<ApiProduct>(`/admin/products/${current.productId}`, {
    name: draft.name,
    status: 'ACTIVE',
    category_name: draft.cat,
    // Always sent: when the form could not read it, the text read just now
    // goes back, so a save never removes what it did not show.
    description: draft.description === undefined ? stored.description : draft.description,
    ...imageFields(draft),
    ...toppingFields(draft),
    /*
     * Every variant the product has, not just the edited one: an omitted
     * variant is archived by the server, which would take the other packaged
     * weights off sale. Each keeps its own name and price; only the row being
     * edited takes the form's price and cost.
     */
    variants: stored.variants.map((variant) =>
      variant.id === current.variantId
        ? {
            id: variant.id,
            name: variant.name,
            base_price_amount: String(draft.price),
            ...costFields(draft),
            status: 'ACTIVE',
          }
        : {
            id: variant.id,
            name: variant.name,
            base_price_amount: variant.base_price.amount,
            status: variant.status,
          },
    ),
  });

  return replaceMenu(
    snapshot,
    snapshot.products.map((product, index) =>
      product.id === itemId
        ? toItemPayload(
            {
              ...product,
              ...draft,
              /*
               * A dish that was already a preorder keeps its switch: editing a
               * price must not quietly start taking orders for one the shop has
               * paused. A dish only now becoming a preorder starts taking them,
               * whatever its old portion count said.
               */
              isAvailable: isPreorder(product) ? product.isAvailable : true,
            },
            index,
          )
        : toItemPayload(product, index),
    ),
  );
}

/**
 * Removes a dish by archiving the product.
 *
 * Never a hard delete: a dish that has been ordered has to stay readable, so
 * the product keeps its row with status ARCHIVED and the menu stops offering
 * it (CLAUDE.md sections 6 and 7). The menu item row survives too.
 *
 * The whole dish goes, every packaged weight of it: a product cannot be
 * archived for one weight only, and the dialog says so before it is used.
 */
export async function archiveMenuProduct(
  snapshot: MenuSnapshot,
  itemId: string,
): Promise<MenuSnapshot> {
  const current = snapshot.products.find((product) => product.id === itemId);

  if (current === undefined) {
    throw new Error('Món này không còn trong thực đơn.');
  }

  const stored = await loadProduct(current.productId, current.name);

  await api.put<ApiProduct>(`/admin/products/${current.productId}`, {
    name: current.name,
    status: 'ARCHIVED',
    category_name: current.cat,
    description: stored.description,
    ...imageFields(current),
    // Named one by one rather than left to be archived by omission: the same
    // list the server would infer, said out loud.
    variants: stored.variants.map((variant) => ({
      id: variant.id,
      name: variant.name,
      base_price_amount: variant.base_price.amount,
      status: 'ARCHIVED',
    })),
  });

  return loadMenu();
}

/** Sets today's remaining portions on one dish. */
export async function saveMenuProductStock(
  snapshot: MenuSnapshot,
  itemId: string,
  stock: number,
): Promise<MenuSnapshot> {
  const current = snapshot.products.find((product) => product.id === itemId);

  if (current === undefined) {
    throw new Error('Món này không còn trong thực đơn.');
  }

  const item = await api.put<ApiMenuItem>(`/admin/menu-items/${current.id}/availability`, {
    is_available: stock > 0,
    available_quantity: stock,
    // Raised when more portions are cooked than were planned; a kitchen that
    // made twenty more should not have to edit the menu to say so.
    daily_capacity: Math.max(current.capacity, stock),
  });

  const updated = toMenuProduct(item);

  return {
    menu: snapshot.menu,
    products: snapshot.products.map((product) => (product.id === itemId ? updated : product)),
  };
}

/**
 * Starts or stops taking orders for a preorder dish.
 *
 * The switch is the whole of its availability - there is no tray to empty - so
 * this sends `is_available` alone and says nothing about portions, which the
 * API reads as "leave the kitchen's numbers alone".
 */
export async function saveMenuProductAvailability(
  snapshot: MenuSnapshot,
  itemId: string,
  isAvailable: boolean,
): Promise<MenuSnapshot> {
  const current = snapshot.products.find((product) => product.id === itemId);

  if (current === undefined) {
    throw new Error('Món này không còn trong thực đơn.');
  }

  const item = await api.put<ApiMenuItem>(`/admin/menu-items/${current.id}/availability`, {
    is_available: isAvailable,
  });

  const updated = toMenuProduct(item);

  return {
    menu: snapshot.menu,
    products: snapshot.products.map((product) => (product.id === itemId ? updated : product)),
  };
}

/** One line of the morning prep sheet. `itemId` is the menu row, not the product. */
export interface PreparedPortions {
  readonly itemId: string;
  /** Portions made today. Zero marks the dish sold out. */
  readonly prepared: number;
}

/**
 * Records the morning prep for several dishes at once.
 *
 * One request, applied as one transaction by the server: a kitchen that wrote
 * down forty bánh mì and thirty xôi meant both, and a half-applied sheet would
 * show portions nobody made. That is also why this does not loop over
 * `saveMenuProductStock` - a closed tab in the middle would leave the shop
 * half-prepared.
 *
 * It sets both of a dish's numbers, which is only right at the start of
 * service. Selling eight bánh mì is `saveMenuProductStock`.
 */
export async function saveDailyPortions(
  snapshot: MenuSnapshot,
  lines: readonly PreparedPortions[],
): Promise<MenuSnapshot> {
  const payload = lines.map((line) => {
    const current = snapshot.products.find((product) => product.id === line.itemId);

    if (current === undefined) {
      throw new Error('Có món không còn trong thực đơn, vui lòng tải lại trang.');
    }

    return { id: current.id, prepared_quantity: line.prepared };
  });

  const response = await api.put<{ readonly items: readonly ApiMenuItem[] }>(
    '/admin/menu-items/daily-portions',
    { items: payload },
  );

  // Keyed by the menu row the server answered about, not by its product: two
  // weights of one dish are two rows and must not overwrite each other.
  const updated = new Map(response.items.map((item) => [item.id, toMenuProduct(item)] as const));

  return {
    menu: snapshot.menu,
    products: snapshot.products.map((product) => updated.get(product.id) ?? product),
  };
}

async function replaceMenu(
  snapshot: MenuSnapshot,
  items: readonly ReturnType<typeof toItemPayload>[],
): Promise<MenuSnapshot> {
  const menu = await api.put<ApiMenu>(`/admin/menus/${snapshot.menu.id}`, {
    name: snapshot.menu.name,
    status: 'ACTIVE',
    schedules: [],
    items,
  });

  return { menu, products: menu.items.map(toMenuProduct) };
}
