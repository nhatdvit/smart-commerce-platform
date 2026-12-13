/**
 * The home screen's data layer: today's real menu, from `GET /menus/today`.
 *
 * No authentication and no credentials - the endpoint is public, and nothing
 * here ever sends a cookie or a token. `storefrontEnv.apiBaseUrl` is relative,
 * so this resolves against the gateway's own origin, same as the images the
 * API returns (see the note on `storefrontEnv`).
 */

import { storefrontEnv } from './env';

export class MenuApiError extends Error {}

interface ApiMoney {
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
    readonly slug: string;
    readonly description: string | null;
    readonly image_url: string | null;
    readonly icon: string | null;
    readonly category: ApiCategory | null;
  };
  readonly variant: {
    readonly id: string;
    readonly name: string;
    readonly sku: string | null;
  };
  readonly price: ApiMoney;
  readonly is_available: boolean;
  readonly sale_mode?: SaleMode;
  readonly preorder_lead_days?: number | null;
  readonly available_quantity: number | null;
  readonly daily_capacity: number | null;
  readonly sort_order: number;
  readonly modifier_groups?: readonly ApiModifierGroup[];
}

interface ApiModifierGroup {
  readonly id: string;
  readonly name: string;
  readonly help_text: string | null;
  readonly min_select: number;
  readonly max_select: number | null;
  readonly options: readonly {
    readonly id: string;
    readonly name: string;
    readonly price_delta: ApiMoney;
    readonly is_available: boolean;
  }[];
}

interface ApiTodayMenu {
  readonly store_id: string;
  readonly menu_id: string;
  readonly name: string;
  readonly service_date: string;
  readonly timezone: string;
  readonly items: readonly ApiMenuItem[];
}

/**
 * How a dish is sold, as the store configured it.
 *
 * `TODAY` is on the tray this morning: a limited number of portions, collected
 * today. `PREORDER` is made for the order and is on sale every day of the
 * year, but needs `preorderLeadDays` days of notice - chả ốc cannot be had for
 * breakfast tomorrow. The whole arrangement of the menu follows from this, and
 * so does whether checkout asks for a collection date.
 */
export type SaleMode = 'TODAY' | 'PREORDER';

/** One topping a customer may add. `priceDelta` is integer đồng, per portion. */
export interface ModifierOption {
  readonly id: string;
  readonly name: string;
  readonly priceDelta: number;
  /** False when the kitchen has run out: shown greyed, not hidden. */
  readonly isAvailable: boolean;
}

/** A question a dish asks. Required when `minSelect` is at least one. */
export interface ModifierGroup {
  readonly id: string;
  readonly name: string;
  readonly helpText: string | null;
  readonly minSelect: number;
  /** Null means no ceiling. */
  readonly maxSelect: number | null;
  readonly options: readonly ModifierOption[];
}

/**
 * The chosen options that exist on this dish, or null when the choice no
 * longer satisfies the dish's groups - an option was retired, or a question
 * became required after the line went into the cart. Sold-out options are
 * kept: checkout names the one that ran out, which beats a line vanishing.
 */
export function resolveSelection(
  groups: readonly ModifierGroup[],
  optionIds: readonly string[],
): readonly ModifierOption[] | null {
  const chosen: ModifierOption[] = [];

  for (const group of groups) {
    const picked = group.options.filter((option) => optionIds.includes(option.id));

    if (
      picked.length < group.minSelect ||
      (group.maxSelect !== null && picked.length > group.maxSelect)
    ) {
      return null;
    }
    chosen.push(...picked);
  }

  return chosen.length === new Set(optionIds).size ? chosen : null;
}

/** One sellable variant of a dish, exactly as a cart line will reference it. */
export interface MenuItem {
  readonly id: string;
  readonly productId: string;
  readonly variantId: string;
  readonly productName: string;
  readonly description: string | null;
  readonly imageUrl: string | null;
  readonly icon: string | null;
  readonly category: ApiCategory | null;
  readonly variantName: string;
  /** Integer đồng. */
  readonly price: number;
  readonly isAvailable: boolean;
  /**
   * Portions left on today's tray, or null when this dish is not counted.
   *
   * Not a second opinion on `isAvailable`: the server already flips that to
   * false when the last portion goes (`MenuItem::withPortionsTaken`), so a
   * counted item at zero is always unavailable too. This is here only so the
   * card can say "còn 3 suất" while there are few left.
   */
  readonly availableQuantity: number | null;
  readonly sortOrder: number;
  readonly saleMode: SaleMode;
  /** Days of notice this dish needs; null when it is sold off today's tray. */
  readonly preorderLeadDays: number | null;
  /** The toppings this dish offers; empty for most dishes. */
  readonly modifierGroups: readonly ModifierGroup[];
}

export interface TodayMenu {
  readonly storeId: string;
  readonly menuId: string;
  readonly name: string;
  readonly serviceDate: string;
  readonly timezone: string;
  readonly items: readonly MenuItem[];
}

/** Integer đồng from the transport string (CLAUDE.md section 6). */
function toAmount(money: ApiMoney): number {
  return Number.parseInt(money.amount, 10);
}

function toMenuItem(item: ApiMenuItem): MenuItem {
  const saleMode: SaleMode = item.sale_mode === 'PREORDER' ? 'PREORDER' : 'TODAY';

  return {
    saleMode,
    preorderLeadDays: saleMode === 'PREORDER' ? (item.preorder_lead_days ?? null) : null,
    id: item.id,
    productId: item.product.id,
    variantId: item.variant.id,
    productName: item.product.name,
    description: item.product.description,
    imageUrl: item.product.image_url,
    icon: item.product.icon,
    category: item.product.category,
    variantName: item.variant.name,
    price: toAmount(item.price),
    isAvailable: item.is_available,
    availableQuantity: item.available_quantity,
    sortOrder: item.sort_order,
    modifierGroups: (item.modifier_groups ?? []).map((group) => ({
      id: group.id,
      name: group.name,
      helpText: group.help_text,
      minSelect: group.min_select,
      maxSelect: group.max_select,
      options: group.options.map((option) => ({
        id: option.id,
        name: option.name,
        priceDelta: toAmount(option.price_delta),
        isAvailable: option.is_available,
      })),
    })),
  };
}

/**
 * What a customer can order right now.
 *
 * `null` means the store has nothing on sale - not an error the screen must
 * explain away, just an empty menu. A real failure (network down, server
 * error) throws `MenuApiError` instead.
 */
export async function loadTodayMenu(): Promise<TodayMenu | null> {
  let response: Response;

  try {
    response = await fetch(`${storefrontEnv.apiBaseUrl}/menus/today`, {
      headers: { Accept: 'application/json' },
      // Asked again precisely to learn what changed; a cached copy would not say.
      cache: 'no-store',
    });
  } catch {
    throw new MenuApiError('Không kết nối được máy chủ.');
  }

  if (response.status === 404) {
    return null;
  }

  if (!response.ok) {
    throw new MenuApiError('Không tải được thực đơn.');
  }

  const data = (await response.json()) as ApiTodayMenu;

  return {
    storeId: data.store_id,
    menuId: data.menu_id,
    name: data.name,
    serviceDate: data.service_date,
    timezone: data.timezone,
    items: data.items.map(toMenuItem),
  };
}

/** One dish, with every variant a customer may choose between (packaged weight, size...). */
export interface MenuProductCard {
  readonly productId: string;
  readonly name: string;
  readonly description: string | null;
  readonly imageUrl: string | null;
  readonly icon: string | null;
  readonly category: ApiCategory | null;
  /** Only the variants still on sale; see `isSoldOut`. */
  readonly options: readonly MenuItem[];
  /** True when every variant of this dish is unavailable right now. */
  readonly isSoldOut: boolean;
  /**
   * How the dish is sold, read from its first variant.
   *
   * A product-level fact, like its name and photo: a shop configures "chả ốc"
   * as a preorder dish, not its 250g pack separately from its 1kg pack. Taking
   * the first variant's answer keeps one card from claiming to be two things.
   */
  readonly saleMode: SaleMode;
  /** Days of notice, when this dish is a preorder; null otherwise. */
  readonly preorderLeadDays: number | null;
  /**
   * Portions left of this dish, when that is one unambiguous number.
   *
   * Null unless exactly one variant is on sale and it is counted. Two packaged
   * weights have two separate counts, and "còn 3 suất" above a card offering
   * both would not say which - so a card with a choice of options says nothing
   * rather than picking one of the two numbers to show.
   */
  readonly remainingPortions: number | null;
  /** A product-level fact too: every variant asks the same questions. */
  readonly modifierGroups: readonly ModifierGroup[];
}

/**
 * Groups menu items back into dishes.
 *
 * The menu is a flat list of sellable variants - "Chả ốc 250g" and "Chả ốc
 * 1kg" are two different rows, each with its own id and price, because that is
 * what a cart line actually references. A customer does not browse it that
 * way: one dish, one card, a picker for the packaged weight. This is the one
 * reshaping step between the two.
 */
export function groupIntoCards(items: readonly MenuItem[]): readonly MenuProductCard[] {
  const order: string[] = [];
  const byProduct = new Map<string, MenuItem[]>();

  for (const item of items) {
    const existing = byProduct.get(item.productId);

    if (existing === undefined) {
      byProduct.set(item.productId, [item]);
      order.push(item.productId);
    } else {
      existing.push(item);
    }
  }

  const cards: MenuProductCard[] = [];

  for (const productId of order) {
    const variants = byProduct.get(productId) ?? [];
    const first = variants[0];

    if (first === undefined) {
      continue;
    }

    const options = variants.filter((variant) => variant.isAvailable);
    const onlyOption = options.length === 1 ? options[0] : undefined;

    cards.push({
      productId,
      name: first.productName,
      description: first.description,
      imageUrl: first.imageUrl,
      icon: first.icon,
      category: first.category,
      options,
      isSoldOut: options.length === 0,
      saleMode: first.saleMode,
      preorderLeadDays: first.preorderLeadDays,
      remainingPortions: onlyOption?.availableQuantity ?? null,
      modifierGroups: first.modifierGroups,
    });
  }

  return cards;
}

/** The heading a dish with no category of its own sits under. */
const UNCATEGORISED = 'Món khác';

/** One heading on the menu and the dishes under it. */
export interface MenuCategorySection {
  /** The category id, or '' for the dishes that have no category. */
  readonly key: string;
  readonly name: string;
  /** Picks the heading's icon; '' for the uncategorised block. */
  readonly slug: string;
  /** In sale order: what can be bought now first, sold out last. */
  readonly cards: readonly MenuProductCard[];
  /** How many of them can actually be ordered right now. */
  readonly availableCount: number;
}

/**
 * The menu as a customer reads it: one block per category, in sale order.
 *
 * Two rules, both asked for and both about not wasting a reader's attention
 * on food they cannot have:
 *
 *  - Within a block, everything on sale comes before everything sold out.
 *  - A block with nothing left in it sinks below the blocks that still have
 *    something, rather than sitting at the top because the menu happens to
 *    list it first.
 *
 * Both sorts are stable, so inside each group the store's own `sort_order`
 * still decides - the arrangement a shop set up is never silently reshuffled.
 * Dishes with no category go last under one heading, which is also where a
 * store that has never set up categories ends up: one plain list, as before.
 */
export function groupIntoCategorySections(
  cards: readonly MenuProductCard[],
): readonly MenuCategorySection[] {
  const order: string[] = [];
  const byCategory = new Map<string, MenuProductCard[]>();

  for (const card of cards) {
    const key = card.category?.id ?? '';
    const existing = byCategory.get(key);

    if (existing === undefined) {
      byCategory.set(key, [card]);
      order.push(key);
    } else {
      existing.push(card);
    }
  }

  const sections: MenuCategorySection[] = [];

  for (const key of order) {
    const group = byCategory.get(key) ?? [];
    const first = group[0];

    if (first === undefined) {
      continue;
    }

    sections.push({
      key,
      name: key === '' ? UNCATEGORISED : (first.category?.name ?? UNCATEGORISED),
      slug: first.category?.slug ?? '',
      cards: [
        ...group.filter((card) => !card.isSoldOut),
        ...group.filter((card) => card.isSoldOut),
      ],
      availableCount: group.filter((card) => !card.isSoldOut).length,
    });
  }

  // `sort` is stable in every engine this ships to (ES2019), so this only
  // moves the empty blocks down and leaves the rest in the store's own order.
  return sections.sort((left, right) => {
    const emptiness = Number(left.availableCount === 0) - Number(right.availableCount === 0);

    return emptiness !== 0 ? emptiness : Number(left.key === '') - Number(right.key === '');
  });
}

/**
 * The earliest day a dish needing `leadDays` of notice can be collected.
 *
 * Counted from the menu's own `service_date` - the store's today, in the
 * store's timezone, as the server reported it - so this says the same thing
 * checkout will say, without the browser's clock or timezone coming into it.
 * Plain `Y-m-d` arithmetic in UTC for the same reason.
 */
export function earliestCollectionDate(serviceDate: string, leadDays: number): string {
  const at = new Date(`${serviceDate}T00:00:00Z`);

  if (Number.isNaN(at.getTime())) {
    return serviceDate;
  }

  at.setUTCDate(at.getUTCDate() + leadDays);

  return at.toISOString().slice(0, 10);
}

/** `2026-12-09` as `09/12/2026`, the way a Vietnamese customer reads a date. */
export function formatCollectionDate(isoDate: string): string {
  const [year, month, day] = isoDate.split('-');

  return year === undefined || month === undefined || day === undefined
    ? isoDate
    : `${day}/${month}/${year}`;
}
