/**
 * The menu item form: one definition of a draft and one validator, shared by
 * the "add" and the "edit" dialog.
 *
 * Kept apart from both so the two cannot drift - which they already had: the
 * edit dialog accepted a price and a portion count while the add dialog was a
 * placeholder, so there was no agreement anywhere about what a valid menu item
 * is. This module is that agreement, and it is the piece the Catalog module's
 * Form Requests have to match when the API lands (CLAUDE.md section 6: the
 * server revalidates, the client never decides).
 */

import type { FoodIconName } from '@/components/admin/icons';
import type { MenuProduct, SaleMode } from '@/lib/menu-api';
import { money } from '@/lib/money';

/** Thumbnail choices, labelled for the dialog's select. */
export const FOOD_ICON_CHOICES: readonly {
  readonly value: FoodIconName;
  readonly label: string;
}[] = [
  { value: 'banh-mi', label: 'Bánh mì' },
  { value: 'xoi', label: 'Xôi' },
  { value: 'pho', label: 'Bún / Phở' },
  { value: 'drink', label: 'Đồ uống' },
  { value: 'combo', label: 'Combo' },
  { value: 'gift', label: 'Khác' },
];

/**
 * What a card shows: an uploaded photo, or an icon standing in for one.
 *
 * One or the other, never both. Keeping both would mean two sources of truth
 * for the same square of the card, and they would drift the first time someone
 * uploaded a photo without clearing the icon.
 */
export type ProductImageKind = 'icon' | 'photo';

/** What the inputs hold: strings, because that is what an `<input>` gives. */
export interface ProductFormValues {
  readonly name: string;
  readonly cat: string;
  /** What the customer reads about the dish. Empty means none. */
  readonly description: string;
  readonly imageKind: ProductImageKind;
  readonly icon: FoodIconName;
  /** The uploaded photo's URL, present only while `imageKind` is 'photo'. */
  readonly imageUrl: string | null;
  readonly price: string;
  /** Giá vốn. Empty means not recorded. */
  readonly cost: string;
  readonly stock: string;
  readonly capacity: string;
  /**
   * Which of the two things this dish is: a portion off today's tray, or a
   * dish made to order. It decides whether the portion fields above are
   * asked for at all, and whether `leadDays` is.
   */
  readonly saleMode: SaleMode;
  /** Days of notice for a preorder dish. Ignored while selling from the tray. */
  readonly leadDays: string;
}

/**
 * A menu item that passed validation, ready to be stored.
 *
 * `isAvailable` is deliberately not the form's business: whether the shop is
 * taking orders for a dish right now is an operational switch, and a price
 * edit must not move it (`menu-api.ts` decides what to carry over).
 */
export type ProductDraft = Omit<MenuProduct, 'id' | 'productId' | 'variantName' | 'isAvailable'> & {
  /** Undefined leaves the stored cost alone; null records "not known". */
  readonly costPrice?: number | null;
  /** Undefined leaves the stored description alone; null removes it. */
  readonly description?: string | null;
  /** Undefined leaves the dish's topping groups as they are. */
  readonly modifierGroupIds?: readonly string[];
};

export type ProductFieldErrors = Partial<Record<keyof ProductFormValues, string>>;

export type ProductFormResult =
  | { readonly ok: true; readonly draft: ProductDraft }
  | { readonly ok: false; readonly errors: ProductFieldErrors };

export const MAX_PRICE = 100_000_000;
export const MAX_PORTIONS = 10_000;
export const MAX_NAME_LENGTH = 120;
export const MAX_CATEGORY_LENGTH = 60;
/** Matches the `description` rule of the API's product request. */
export const MAX_DESCRIPTION_LENGTH = 2000;

/** Matches `MenuItem::MAX_PREORDER_LEAD_DAYS` on the API. */
export const MAX_LEAD_DAYS = 30;

/** What "đặt trước" starts at, and the shop's own example: chả ốc, two days. */
export const DEFAULT_LEAD_DAYS = 2;

export const EMPTY_PRODUCT_FORM: ProductFormValues = {
  name: '',
  cat: '',
  description: '',
  imageKind: 'icon',
  icon: 'banh-mi',
  imageUrl: null,
  price: '',
  cost: '',
  stock: '',
  capacity: '',
  saleMode: 'TODAY',
  leadDays: String(DEFAULT_LEAD_DAYS),
};

export function productFormValues(product: MenuProduct): ProductFormValues {
  return {
    name: product.name,
    cat: product.cat,
    // Not on the menu record either; the dialog fills it from the catalogue.
    description: '',
    // A dish that has a photo opens on the photo; one that never had opens on
    // the icon it is already showing.
    imageKind: product.imageUrl === null ? 'icon' : 'photo',
    icon: product.icon,
    imageUrl: product.imageUrl,
    price: String(product.price),
    // Not on the menu record; the dialog fills it from the catalogue.
    cost: '',
    stock: String(product.stock),
    capacity: String(product.capacity),
    saleMode: product.saleMode,
    // A tray dish opens on the usual two days, so switching it over does not
    // start from an empty field - it is never read until it does.
    leadDays: String(product.preorderLeadDays ?? DEFAULT_LEAD_DAYS),
  };
}

/** Collapses the whitespace a pasted name usually carries. */
function normalise(value: string): string {
  return value.trim().replace(/\s+/g, ' ');
}

/**
 * Digits only, on purpose.
 *
 * `Number()` is too generous to validate with: it reads `''` and `'  '` as 0,
 * `'1e3'` as 1000 and `'12.00'` as 12, and `Number.isInteger` then waves all
 * three through. The previous edit dialog did exactly that, so submitting an
 * empty price field silently saved a price of 0đ.
 */
function parseWholeNumber(raw: string): number | undefined {
  const trimmed = raw.trim();

  return /^\d{1,9}$/.test(trimmed) ? Number(trimmed) : undefined;
}

/**
 * Validates one menu item against the rest of the menu.
 *
 * `editingId` is the item being changed, excluded from the duplicate-name
 * check so saving an item without renaming it does not collide with itself.
 */
export function validateProductForm(
  values: ProductFormValues,
  products: readonly MenuProduct[],
  editingId?: string,
): ProductFormResult {
  const errors: ProductFieldErrors = {};

  const name = normalise(values.name);
  const cat = normalise(values.cat);
  /*
   * Rows of the same dish share its name, so the duplicate check compares
   * products and not rows: "Chả ốc 500g" must not be refused for colliding
   * with "Chả ốc 250g", which is the same dish in another packaged weight.
   */
  const editingProductId = products.find((product) => product.id === editingId)?.productId;

  if (name === '') {
    errors.name = 'Vui lòng nhập tên món.';
  } else if (name.length > MAX_NAME_LENGTH) {
    errors.name = `Tên món tối đa ${MAX_NAME_LENGTH} ký tự.`;
  } else if (
    products.some(
      (product) =>
        product.productId !== editingProductId &&
        normalise(product.name).toLocaleLowerCase('vi') === name.toLocaleLowerCase('vi'),
    )
  ) {
    errors.name = 'Thực đơn đã có món khác cùng tên.';
  }

  if (cat === '') {
    errors.cat = 'Vui lòng chọn hoặc nhập danh mục.';
  } else if (cat.length > MAX_CATEGORY_LENGTH) {
    errors.cat = `Tên danh mục tối đa ${MAX_CATEGORY_LENGTH} ký tự.`;
  }

  const description = values.description.trim();
  if (description.length > MAX_DESCRIPTION_LENGTH) {
    errors.description = `Mô tả tối đa ${MAX_DESCRIPTION_LENGTH} ký tự.`;
  }

  const price = parseWholeNumber(values.price);
  if (price === undefined) {
    errors.price = 'Giá bán phải là số nguyên đồng, không âm.';
  } else if (price > MAX_PRICE) {
    errors.price = `Giá bán tối đa ${money(MAX_PRICE)}.`;
  }

  const cost = values.cost.trim() === '' ? null : parseWholeNumber(values.cost);
  if (cost === undefined) {
    errors.cost = 'Giá vốn phải là số nguyên đồng, không âm.';
  } else if (cost !== null && cost > MAX_PRICE) {
    errors.cost = `Giá vốn tối đa ${money(MAX_PRICE)}.`;
  }

  /*
   * A preorder dish is made for the order, so it has no tray: the portion
   * fields are not shown for it and not read here, and the days of notice are
   * asked for instead. Validating both at once would demand a portion count
   * for chả ốc that nothing could honestly mean.
   */
  const preorder = values.saleMode === 'PREORDER';

  const capacity = preorder ? 0 : parseWholeNumber(values.capacity);
  if (!preorder) {
    if (capacity === undefined) {
      errors.capacity = 'Số suất chuẩn bị phải là số nguyên, không âm.';
    } else if (capacity > MAX_PORTIONS) {
      errors.capacity = `Số suất chuẩn bị tối đa ${MAX_PORTIONS}.`;
    }
  }

  const stock = preorder ? 0 : parseWholeNumber(values.stock);
  if (!preorder) {
    if (stock === undefined) {
      errors.stock = 'Số suất còn lại phải là số nguyên, không âm.';
    } else if (capacity !== undefined && stock > capacity) {
      errors.stock = 'Số suất còn lại không thể nhiều hơn số suất đã chuẩn bị.';
    }
  }

  let leadDays: number | null = null;
  if (preorder) {
    const parsed = parseWholeNumber(values.leadDays);

    if (parsed === undefined || parsed < 1 || parsed > MAX_LEAD_DAYS) {
      errors.leadDays = `Số ngày đặt trước phải là số nguyên từ 1 đến ${MAX_LEAD_DAYS}.`;
    } else {
      leadDays = parsed;
    }
  }

  // "Ảnh" was chosen but the upload never finished, so there is nothing to
  // save. Falling back to an icon silently would lose what the user asked for.
  if (values.imageKind === 'photo' && values.imageUrl === null) {
    errors.imageUrl = 'Vui lòng tải ảnh lên hoặc chuyển sang dùng icon.';
  }

  if (
    Object.keys(errors).length > 0 ||
    price === undefined ||
    cost === undefined ||
    stock === undefined ||
    capacity === undefined
  ) {
    return { ok: false, errors };
  }

  const showsPhoto = values.imageKind === 'photo';

  return {
    ok: true,
    draft: {
      name,
      cat,
      description: description === '' ? null : description,
      // Exactly one of the two reaches the server, which enforces the same
      // rule: the other is cleared rather than carried along as a leftover.
      icon: values.icon,
      imageUrl: showsPhoto ? values.imageUrl : null,
      price,
      costPrice: cost,
      stock,
      capacity,
      // A tray dish always submits explicit numbers, so one saved through this
      // form is portion-counted from then on - including one that arrived
      // untracked. A preorder dish has nothing to count.
      portionsTracked: !preorder,
      saleMode: values.saleMode,
      preorderLeadDays: leadDays,
    },
  };
}
