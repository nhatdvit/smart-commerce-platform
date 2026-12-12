/**
 * What the menu screen shows, derived from what the API returned.
 *
 * Pure functions over `MenuProduct[]`, kept out of the components so the
 * screen's rules - what counts as "sold out", which dish matches a search,
 * how the grid is ordered - can be read and reasoned about in one place
 * instead of being spread across JSX (CLAUDE.md section 12).
 *
 * Everything here works on the full menu the API already sent in one
 * response: `GET /admin/menus` returns the menu with every item, so filtering
 * and sorting on the client is complete, not a partial view of a paged list.
 * If the menu ever outgrows one response this module is where that assumption
 * has to be revisited.
 */

import { isLowStock, isPreorder, isSoldOut, type MenuProduct } from './menu-api';

/**
 * A dish's sellability, as one value.
 *
 * `UNTRACKED` exists because "this dish is not counted in portions" and "we
 * made forty and sold them all" are opposite facts that the old screen
 * rendered identically, as a red "Còn 0/0 suất". The API says which is which
 * by sending `null` rather than `0`; a shop whose 26 drinks are untracked was
 * reading its whole menu as sold out.
 *
 * `PREORDER` is there for the same kind of reason: a dish made to order has no
 * tray and so no portions, and without a state of its own every one of them
 * would file under `UNTRACKED` beside the bottled drinks - which says nothing
 * about the only thing that matters for it, the days of notice.
 */
export type MenuAvailability = 'SELLING' | 'LOW' | 'SOLD_OUT' | 'UNTRACKED' | 'PREORDER';

export const AVAILABILITY_LABELS: Readonly<Record<MenuAvailability, string>> = {
  SELLING: 'Đang bán',
  LOW: 'Sắp hết',
  SOLD_OUT: 'Hết hàng',
  UNTRACKED: 'Không giới hạn suất',
  PREORDER: 'Đặt trước',
};

/**
 * Order matters: it is the order the summary bar lists the states in, chosen
 * so the ones needing attention come first.
 */
export const AVAILABILITY_ORDER: readonly MenuAvailability[] = [
  'SELLING',
  'LOW',
  'SOLD_OUT',
  'UNTRACKED',
  'PREORDER',
];

/**
 * Which of the four states a dish is in.
 *
 * `portionsTracked` is tested first and wins over `stock === 0`: a dish the
 * API sent no portion figures for is sold without a daily limit, not sold
 * out. The lower branches defer to the shared `isLowStock` / `isSoldOut` so
 * this screen, the inventory screen and the dashboard cannot disagree about
 * where "nearly out" begins.
 *
 * An explicit `0` is left to `isSoldOut`, which is right: the kitchen writing
 * down zero prepared portions IS the dish being unavailable today.
 */
export function availabilityOf(product: MenuProduct): MenuAvailability {
  /*
   * A dish made to order is either taking orders or paused; it cannot run low
   * or run out, so the portion branches below never apply to it. A paused one
   * reads as "Hết hàng" because that is what a customer is told, rather than a
   * sixth state saying the same thing in staff words.
   */
  if (isPreorder(product)) {
    return product.isAvailable ? 'PREORDER' : 'SOLD_OUT';
  }

  if (!product.portionsTracked) {
    return 'UNTRACKED';
  }

  if (isSoldOut(product)) {
    return 'SOLD_OUT';
  }

  return isLowStock(product) ? 'LOW' : 'SELLING';
}

export type MenuSort = 'sale' | 'category' | 'name' | 'price-desc' | 'price-asc' | 'stock';

export const SORT_LABELS: Readonly<Record<MenuSort, string>> = {
  sale: 'Cách bán',
  category: 'Danh mục',
  name: 'Tên A → Z',
  'price-desc': 'Giá cao → thấp',
  'price-asc': 'Giá thấp → cao',
  stock: 'Suất còn lại',
};

/** The orderings a kitchen account may choose; the price ones are not offered. */
export const SORTS_WITHOUT_MONEY: readonly MenuSort[] = ['sale', 'category', 'name', 'stock'];

export const ALL_SORTS: readonly MenuSort[] = [
  'sale',
  'category',
  'name',
  'price-desc',
  'price-asc',
  'stock',
];

/** The two blocks "Cách bán" splits the menu into, in reading order. */
const SALE_GROUPS: readonly { readonly key: string; readonly title: string }[] = [
  { key: 'TODAY', title: 'Bán trong ngày' },
  { key: 'PREORDER', title: 'Đặt trước (làm theo đơn)' },
];

/** What the toolbar and the summary bar currently ask for. */
export interface MenuFilters {
  readonly query: string;
  /** A category name, or `null` for every category. */
  readonly category: string | null;
  /** A state to narrow to, or `null` for every state. */
  readonly availability: MenuAvailability | null;
  readonly sort: MenuSort;
}

/**
 * Opens on "Cách bán", not on the category list.
 *
 * The first question this screen is opened to answer is which dishes are on
 * sale today and which are made to order - a shop owner setting up the morning
 * needs the two apart before anything else. Category order is one click away.
 */
export const DEFAULT_FILTERS: MenuFilters = {
  query: '',
  category: null,
  availability: null,
  sort: 'sale',
};

export function hasActiveFilters(filters: MenuFilters): boolean {
  return filters.query.trim() !== '' || filters.category !== null || filters.availability !== null;
}

/**
 * Folds a Vietnamese string to something a search box can match loosely.
 *
 * `toLocaleLowerCase('vi')` alone does not help someone typing "banh mi" when
 * the dish is "Bánh mì", which is how a counter actually types under pressure.
 * NFD splits the base letters from their marks, the range strips the marks,
 * and đ/Đ is replaced by hand because it is a distinct letter rather than a d
 * with a diacritic, so decomposition leaves it alone.
 */
export function foldVietnamese(value: string): string {
  return value
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '')
    .replace(/đ/g, 'd')
    .replace(/Đ/g, 'D')
    .toLowerCase();
}

/** Dish names and their categories, deduplicated, in menu order. */
export function categoriesOf(products: readonly MenuProduct[]): readonly string[] {
  return [...new Set(products.map((product) => product.cat))];
}

/** How many dishes sit in each category. */
export function categoryCounts(products: readonly MenuProduct[]): ReadonlyMap<string, number> {
  const counts = new Map<string, number>();

  for (const product of products) {
    counts.set(product.cat, (counts.get(product.cat) ?? 0) + 1);
  }

  return counts;
}

/** How many dishes are in each of the four states. */
export function availabilityCounts(
  products: readonly MenuProduct[],
): Readonly<Record<MenuAvailability, number>> {
  const counts: Record<MenuAvailability, number> = {
    SELLING: 0,
    LOW: 0,
    SOLD_OUT: 0,
    UNTRACKED: 0,
    PREORDER: 0,
  };

  for (const product of products) {
    counts[availabilityOf(product)] += 1;
  }

  return counts;
}

/**
 * Where each category sits in the menu the shop arranged.
 *
 * First appearance in the API's order, which is `sort_order` on the menu
 * items - the shop's own sequence, not the alphabet. The chip rail is built
 * from the same order, so the rail and the groups below it always read the
 * same way round.
 */
function categoryRank(products: readonly MenuProduct[]): ReadonlyMap<string, number> {
  const rank = new Map<string, number>();

  for (const product of products) {
    if (!rank.has(product.cat)) {
      rank.set(product.cat, rank.size);
    }
  }

  return rank;
}

function compare(
  a: MenuProduct,
  b: MenuProduct,
  sort: MenuSort,
  rank: ReadonlyMap<string, number>,
): number {
  switch (sort) {
    case 'sale':
      // Today's tray first, then the dishes made to order; inside each, the
      // shop's own category order, so the blocks read like the menu does.
      return (
        Number(isPreorder(a)) - Number(isPreorder(b)) ||
        (rank.get(a.cat) ?? 0) - (rank.get(b.cat) ?? 0) ||
        a.name.localeCompare(b.name, 'vi')
      );
    case 'name':
      return a.name.localeCompare(b.name, 'vi');
    case 'price-desc':
      return b.price - a.price;
    case 'price-asc':
      return a.price - b.price;
    case 'stock':
      // Most left first; a dish nobody prepared has nothing to compare, so it
      // sorts to the bottom rather than tying with a genuinely sold-out one.
      return b.stock - a.stock;
    case 'category':
      return (rank.get(a.cat) ?? 0) - (rank.get(b.cat) ?? 0) || a.name.localeCompare(b.name, 'vi');
  }
}

/**
 * The dishes to show, filtered and ordered.
 *
 * A category that no longer exists - the last dish in it was just archived -
 * is treated as no filter at all rather than as a filter matching nothing, so
 * the grid and the chip rail cannot disagree about what is on screen.
 */
export function visibleProducts(
  products: readonly MenuProduct[],
  filters: MenuFilters,
): readonly MenuProduct[] {
  const needle = foldVietnamese(filters.query.trim());
  const rank = categoryRank(products);
  const category =
    filters.category !== null && rank.has(filters.category) ? filters.category : null;

  return products
    .filter((product) => {
      if (category !== null && product.cat !== category) {
        return false;
      }

      if (filters.availability !== null && availabilityOf(product) !== filters.availability) {
        return false;
      }

      return needle === '' || foldVietnamese(product.name).includes(needle);
    })
    .slice()
    .sort((a, b) => compare(a, b, filters.sort, rank));
}

/** One rendered block of the grid. */
export interface MenuGroupData {
  readonly key: string;
  readonly title: string;
  readonly products: readonly MenuProduct[];
}

/**
 * Splits the visible dishes into the blocks the screen renders.
 *
 * Two orderings group: "Danh mục" by category, and "Cách bán" into today's
 * tray and the dishes made to order - the two questions a shop owner opens
 * this screen to answer. Under any other sort the grouping would fight the
 * order the user asked for, so everything lands in one unlabelled block.
 */
export function groupProducts(
  products: readonly MenuProduct[],
  sort: MenuSort,
): readonly MenuGroupData[] {
  if (sort === 'sale') {
    return SALE_GROUPS.map((group) => ({
      ...group,
      products: products.filter(
        (product) => (isPreorder(product) ? 'PREORDER' : 'TODAY') === group.key,
      ),
    })).filter((group) => group.products.length > 0);
  }

  if (sort !== 'category') {
    return products.length === 0 ? [] : [{ key: 'all', title: '', products }];
  }

  const groups = new Map<string, MenuProduct[]>();

  for (const product of products) {
    const existing = groups.get(product.cat);

    if (existing === undefined) {
      groups.set(product.cat, [product]);
    } else {
      existing.push(product);
    }
  }

  return [...groups.entries()].map(([title, items]) => ({
    key: title,
    title,
    products: items,
  }));
}
