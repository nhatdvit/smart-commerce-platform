/**
 * The inventory screens' data layer.
 *
 * Everything exact stays a string end to end. The API sends quantities and
 * unit costs as decimal strings because they are NUMERIC in PostgreSQL and a
 * JSON number would be parsed as a float; turning them into numbers here
 * would throw that away on the last step, so nothing below calls `Number()`
 * on a quantity or a cost.
 *
 * Money arrives as `{ amount, currency }` for the same reason - see the
 * `Money` schema in the OpenAPI document.
 *
 * Cost fields are OPTIONAL in these types, not nullable. The server omits
 * them entirely for a viewer without `inventory.cost.read` (the kitchen), so
 * the type says "may not be here" rather than "may be null", and a screen
 * cannot render an empty slot where a price should be.
 */

import { api } from './api-client';

export interface ApiMoney {
  readonly amount: string;
  readonly currency: string;
}

export type UnitDimension = 'MASS' | 'VOLUME' | 'COUNT';

export interface Unit {
  readonly id: string;
  readonly code: string;
  readonly name: string;
  readonly dimension: UnitDimension;
  readonly base_unit_id: string | null;
  readonly factor_to_base: string;
  readonly is_base: boolean;
}

export type IngredientType =
  | 'RAW'
  | 'SEMI_FINISHED'
  | 'FINISHED'
  | 'SEASONING'
  | 'PACKAGING'
  | 'CONSUMABLE';

export type InventoryStatus = 'ACTIVE' | 'ARCHIVED';

export interface Ingredient {
  readonly id: string;
  readonly store_id: string;
  readonly category_id: string | null;
  readonly code: string;
  readonly name: string;
  readonly description: string | null;
  readonly type: IngredientType;
  readonly base_unit_id: string;
  readonly purchase_unit_id: string | null;
  readonly min_stock: string | null;
  readonly max_stock: string | null;
  readonly shelf_life_days: number | null;
  readonly storage_condition: string | null;
  readonly default_supplier_id: string | null;
  readonly image_url: string | null;
  readonly status: InventoryStatus;
}

export interface StockBalance {
  readonly ingredient_id: string;
  readonly ingredient_name: string;
  readonly ingredient_code: string;
  readonly base_unit_code: string;
  readonly quantity: string;
  readonly min_stock: string | null;
  readonly is_low: boolean;
  /** Absent for a viewer without `inventory.cost.read`. */
  readonly value_amount?: string;
  readonly average_unit_cost?: string;
}

export type MovementType =
  | 'PURCHASE_IN'
  | 'PRODUCTION_IN'
  | 'ADJUSTMENT_IN'
  | 'RETURN_IN'
  | 'SALE_OUT'
  | 'WASTE_OUT'
  | 'PRODUCTION_OUT'
  | 'ADJUSTMENT_OUT'
  | 'RETURN_OUT';

export interface StockMovement {
  readonly id: string;
  readonly ingredient_id: string;
  readonly ingredient_name: string;
  readonly base_unit_code: string;
  readonly type: MovementType;
  readonly quantity: string;
  readonly balance_after: string;
  readonly reference_type: string | null;
  readonly reference_id: string | null;
  /** Who recorded it. Null for a movement the system posted. */
  readonly actor_name: string | null;
  readonly note: string | null;
  readonly occurred_at: string;
  readonly unit_cost?: string;
  readonly total_cost_amount?: string;
}

export type ReceiptStatus = 'DRAFT' | 'POSTED' | 'CANCELLED';

export interface PurchaseReceiptLine {
  readonly id: string;
  readonly ingredient_id: string;
  readonly quantity: string;
  readonly unit_id: string;
  readonly unit_price: string;
  readonly line_total_amount: ApiMoney;
  readonly base_quantity: string | null;
  readonly landed_cost_amount: ApiMoney | null;
}

export interface PurchaseReceipt {
  readonly id: string;
  readonly code: string;
  readonly supplier_id: string | null;
  readonly status: ReceiptStatus;
  readonly purchased_at: string | null;
  readonly received_at: string | null;
  readonly posted_at: string | null;
  readonly subtotal_amount: ApiMoney;
  readonly discount_amount: ApiMoney;
  readonly shipping_amount: ApiMoney;
  readonly total_amount: ApiMoney;
  readonly note: string | null;
  readonly items: readonly PurchaseReceiptLine[];
}

interface Page<T> {
  readonly items: readonly T[];
  readonly next_cursor: string | null;
  readonly has_more: boolean;
}

interface Listing<T> {
  readonly items: readonly T[];
}

/** What each ingredient type is called on screen. */
export const INGREDIENT_TYPE_LABELS: Readonly<Record<IngredientType, string>> = {
  RAW: 'Nguyên liệu thô',
  SEMI_FINISHED: 'Bán thành phẩm',
  FINISHED: 'Thành phẩm',
  SEASONING: 'Gia vị',
  PACKAGING: 'Bao bì',
  CONSUMABLE: 'Vật tư tiêu hao',
};

export const RECEIPT_STATUS_LABELS: Readonly<Record<ReceiptStatus, string>> = {
  DRAFT: 'Nháp',
  POSTED: 'Đã ghi sổ',
  CANCELLED: 'Đã huỷ',
};

export const MOVEMENT_TYPE_LABELS: Readonly<Record<MovementType, string>> = {
  PURCHASE_IN: 'Nhập mua',
  PRODUCTION_IN: 'Nhập sản xuất',
  ADJUSTMENT_IN: 'Điều chỉnh tăng',
  RETURN_IN: 'Nhập trả lại',
  SALE_OUT: 'Xuất bán',
  WASTE_OUT: 'Hao hụt',
  PRODUCTION_OUT: 'Xuất sản xuất',
  ADJUSTMENT_OUT: 'Điều chỉnh giảm',
  RETURN_OUT: 'Xuất trả lại',
};

/** True when a movement adds to the shelf; the sign is in the quantity too. */
export function isInbound(type: MovementType): boolean {
  return type.endsWith('_IN');
}

export async function loadUnits(signal?: AbortSignal): Promise<readonly Unit[]> {
  return (await api.get<Listing<Unit>>('/admin/units', signal)).items;
}

export async function loadIngredients(signal?: AbortSignal): Promise<readonly Ingredient[]> {
  // One page of 100 is the whole shelf for a shop this size; the cursor is
  // there in the contract for when it is not.
  return (await api.get<Page<Ingredient>>('/admin/ingredients?limit=100', signal)).items;
}

export async function loadBalances(signal?: AbortSignal): Promise<readonly StockBalance[]> {
  return (await api.get<Listing<StockBalance>>('/admin/stock/balances', signal)).items;
}

export async function loadMovements(
  ingredientId?: string,
  signal?: AbortSignal,
): Promise<readonly StockMovement[]> {
  const query = ingredientId === undefined ? '' : `&ingredient_id=${ingredientId}`;

  return (await api.get<Listing<StockMovement>>(`/admin/stock/movements?limit=100${query}`, signal))
    .items;
}

export async function loadReceipts(signal?: AbortSignal): Promise<readonly PurchaseReceipt[]> {
  return (await api.get<Page<PurchaseReceipt>>('/admin/purchase-receipts?limit=50', signal)).items;
}

/** What the ingredient form sends. Strings, because the API wants decimals. */
export interface IngredientDraft {
  readonly code: string;
  readonly name: string;
  readonly type: IngredientType;
  readonly base_unit_id: string;
  readonly min_stock: string | null;
  readonly shelf_life_days: number | null;
  readonly status: InventoryStatus;
}

export async function createIngredient(draft: IngredientDraft): Promise<Ingredient> {
  return api.post<Ingredient>('/admin/ingredients', draft);
}

export async function updateIngredient(id: string, draft: IngredientDraft): Promise<Ingredient> {
  return api.put<Ingredient>(`/admin/ingredients/${id}`, draft);
}

export interface ReceiptLineDraft {
  readonly ingredient_id: string;
  readonly quantity: string;
  readonly unit_id: string;
  readonly unit_price: string;
}

export interface ReceiptDraft {
  readonly discount_amount: number;
  readonly shipping_amount: number;
  /** Date only, `YYYY-MM-DD`, as the operator typed it. */
  readonly purchased_at: string | null;
  readonly note: string | null;
  readonly items: readonly ReceiptLineDraft[];
}

export async function createReceipt(draft: ReceiptDraft): Promise<PurchaseReceipt> {
  return api.post<PurchaseReceipt>('/admin/purchase-receipts', draft);
}

/**
 * Commits a draft to stock.
 *
 * The idempotency key is derived from the receipt rather than generated
 * fresh: if the browser retries, or the operator double-clicks, the second
 * request must be recognised as the same one. A random key per click would
 * make every click a new request, which is the opposite of what is wanted
 * here - a delivery must not be counted twice.
 */
export async function postReceipt(id: string): Promise<PurchaseReceipt> {
  return api.post<PurchaseReceipt>(`/admin/purchase-receipts/${id}/post`, undefined, {
    'Idempotency-Key': `receipt-post-${id}`,
  });
}
