/**
 * Checkout: `POST /orders`, and `GET /payment-methods` for what a store
 * accepts. Session-or-guest, like `api-client.ts` already handles - a guest
 * checkout needs no sign-in at all.
 */
import { api } from './api-client';

export type FulfillmentType = 'PICKUP' | 'DELIVERY';
export type PaymentMethod = 'CASH' | 'BANK_TRANSFER';

export interface CreateOrderLine {
  readonly menuItemId: string;
  readonly quantity: number;
  readonly note?: string;
  /** Ids only: the server names and prices them. */
  readonly modifierOptionIds?: readonly string[];
}

export interface CreateOrderInput {
  readonly fulfillmentType: FulfillmentType;
  readonly paymentMethod: PaymentMethod;
  readonly contactName: string;
  readonly contactPhone: string;
  readonly deliveryAddressLine?: string;
  /**
   * The day a preordered order will be collected, `Y-m-d` in the store's own
   * calendar. Absent for food off today's tray, which needs no date.
   */
  readonly collectionDate?: string;
  /** "Không rau, ít đường" - the whole order's instruction, for the kitchen. */
  readonly note?: string;
  readonly items: readonly CreateOrderLine[];
  readonly couponCode?: string;
  /** A consent check against the server's own total - never an input to pricing. */
  readonly expectedTotalAmount: number;
}

/**
 * What the checkout form itself supplies.
 *
 * The three fields left out come from the cart, not from anything the
 * customer types into the form, and `placeOrder` adds them: the lines, the
 * accepted coupon code and the total the screen was showing.
 */
export type CheckoutDraft = Omit<CreateOrderInput, 'items' | 'couponCode' | 'expectedTotalAmount'>;

interface ApiMoney {
  readonly amount: string;
  readonly currency: string;
}

interface ApiOrderItem {
  readonly id: string;
  readonly product_name: string;
  readonly variant_name: string;
  readonly quantity: number;
  readonly unit_price: ApiMoney;
  readonly line_total: ApiMoney;
  readonly modifiers?: readonly { readonly option_name: string }[];
}

interface ApiOrder {
  readonly id: string;
  readonly order_code: string;
  readonly status: string;
  readonly fulfillment_type: FulfillmentType;
  readonly contact: {
    readonly name: string;
    readonly phone: string;
    readonly email: string | null;
  };
  readonly delivery_address_line: string | null;
  readonly note: string | null;
  readonly items: readonly ApiOrderItem[];
  readonly totals: {
    readonly subtotal: ApiMoney;
    readonly discount: ApiMoney;
    readonly delivery_fee: ApiMoney;
    readonly total: ApiMoney;
  };
  readonly created_at: string;
}

interface ApiBankTransferInstructions {
  readonly transfer_reference: string;
  readonly amount: ApiMoney;
  readonly bank: {
    readonly bin: string | null;
    readonly name: string | null;
    readonly account_number: string | null;
    readonly account_name: string | null;
  };
  readonly qr_payload: string | null;
  readonly expires_at: string | null;
}

interface ApiCashInstructions {
  readonly collect_at: 'PICKUP_COUNTER' | 'ON_DELIVERY';
  readonly note: string | null;
}

interface ApiOrderPayment {
  readonly payment: { readonly method: PaymentMethod; readonly status: string };
  readonly bank_transfer: ApiBankTransferInstructions | null;
  readonly cash: ApiCashInstructions | null;
}

interface ApiOrderCreated {
  readonly order: ApiOrder;
  readonly payment: ApiOrderPayment;
  readonly guest_order_token: string | null;
}

export interface OrderLine {
  readonly productName: string;
  readonly variantName: string;
  readonly quantity: number;
  readonly unitPrice: number;
  readonly lineTotal: number;
  readonly modifierNames: readonly string[];
}

export interface BankTransferInstructions {
  readonly transferReference: string;
  readonly amount: number;
  readonly bankBin: string | null;
  readonly bankName: string | null;
  readonly accountNumber: string | null;
  readonly accountName: string | null;
  readonly qrPayload: string | null;
}

export interface CashInstructions {
  readonly collectAt: 'PICKUP_COUNTER' | 'ON_DELIVERY';
}

/** The shape every "here's how to pay" view needs - a fresh checkout and a past order's own `GET .../payment` alike. */
export interface OrderPaymentInfo {
  readonly paymentMethod: PaymentMethod;
  readonly paymentStatus: string;
  readonly bankTransfer: BankTransferInstructions | null;
  readonly cash: CashInstructions | null;
}

export interface OrderConfirmation extends OrderPaymentInfo {
  readonly orderId: string;
  readonly orderCode: string;
  readonly status: string;
  readonly createdAt: string;
  readonly contactName: string;
  /** What the customer asked for in writing, as the server stored it. */
  readonly note: string | null;
  readonly items: readonly OrderLine[];
  readonly total: number;
  /** Only for a guest checkout - needed to read this order back later. */
  readonly guestOrderToken: string | null;
}

function toAmount(money: ApiMoney): number {
  return parseInt(money.amount, 10);
}

function toOrderPayment(payment: ApiOrderPayment): OrderPaymentInfo {
  return {
    paymentMethod: payment.payment.method,
    paymentStatus: payment.payment.status,
    bankTransfer:
      payment.bank_transfer === null
        ? null
        : {
            transferReference: payment.bank_transfer.transfer_reference,
            amount: toAmount(payment.bank_transfer.amount),
            bankBin: payment.bank_transfer.bank.bin,
            bankName: payment.bank_transfer.bank.name,
            accountNumber: payment.bank_transfer.bank.account_number,
            accountName: payment.bank_transfer.bank.account_name,
            qrPayload: payment.bank_transfer.qr_payload,
          },
    cash: payment.cash === null ? null : { collectAt: payment.cash.collect_at },
  };
}

function toConfirmation(data: ApiOrderCreated): OrderConfirmation {
  const { order } = data;

  return {
    orderId: order.id,
    orderCode: order.order_code,
    status: order.status,
    createdAt: order.created_at,
    contactName: order.contact.name,
    note: order.note,
    items: order.items.map((item) => ({
      productName: item.product_name,
      variantName: item.variant_name,
      quantity: item.quantity,
      unitPrice: toAmount(item.unit_price),
      lineTotal: toAmount(item.line_total),
      modifierNames: (item.modifiers ?? []).map((modifier) => modifier.option_name),
    })),
    total: toAmount(order.totals.total),
    ...toOrderPayment(data.payment),
    guestOrderToken: data.guest_order_token,
  };
}

/**
 * How to pay for an order already placed - the same instructions checkout
 * itself returns, re-fetched for "Đơn hàng của tôi" so a customer who closed
 * the confirmation screen can still get back to the QR and report a
 * transfer. A signed-in customer needs no guest token, the session cookie
 * already proves ownership; a guest would pass `guestOrderToken` exactly as
 * `reportTransfer` does.
 */
export async function getOrderPayment(
  orderId: string,
  guestOrderToken: string | null = null,
): Promise<OrderPaymentInfo> {
  const headers = guestOrderToken === null ? undefined : { 'X-Guest-Order-Token': guestOrderToken };
  const data = await api.get<ApiOrderPayment>(`/orders/${orderId}/payment`, headers);

  return toOrderPayment(data);
}

export interface CouponQuote {
  readonly code: string;
  readonly discount: number;
}

interface ApiOrderQuote {
  readonly coupon: { readonly code: string };
  readonly totals: { readonly discount: ApiMoney };
}

/** What the server would take off this basket. Uses nothing up. */
export async function quoteOrder(
  couponCode: string,
  items: readonly CreateOrderLine[],
): Promise<CouponQuote> {
  const data = await api.post<ApiOrderQuote>('/orders/quote', {
    coupon_code: couponCode,
    items: items.map((line) => ({
      menu_item_id: line.menuItemId,
      quantity: line.quantity,
      ...(line.modifierOptionIds === undefined
        ? {}
        : { modifier_option_ids: line.modifierOptionIds }),
    })),
  });

  return { code: data.coupon.code, discount: toAmount(data.totals.discount) };
}

/** A fresh key for one checkout attempt - a new one per submit, including a retry after a genuine failure. */
export function newIdempotencyKey(): string {
  return crypto.randomUUID();
}

export async function createOrder(
  input: CreateOrderInput,
  idempotencyKey: string,
): Promise<OrderConfirmation> {
  const body = {
    fulfillment_type: input.fulfillmentType,
    payment_method: input.paymentMethod,
    contact: { name: input.contactName, phone: input.contactPhone },
    ...(input.deliveryAddressLine === undefined
      ? {}
      : { delivery_address_line: input.deliveryAddressLine }),
    ...(input.collectionDate === undefined || input.collectionDate === ''
      ? {}
      : { collection_date: input.collectionDate }),
    ...(input.note === undefined ? {} : { note: input.note }),
    items: input.items.map((line) => ({
      menu_item_id: line.menuItemId,
      quantity: line.quantity,
      ...(line.note === undefined ? {} : { note: line.note }),
      ...(line.modifierOptionIds === undefined
        ? {}
        : { modifier_option_ids: line.modifierOptionIds }),
    })),
    expected_total_amount: String(input.expectedTotalAmount),
    ...(input.couponCode === undefined ? {} : { coupon_code: input.couponCode }),
  };

  const data = await api.post<ApiOrderCreated>('/orders', body, {
    'Idempotency-Key': idempotencyKey,
  });

  return toConfirmation(data);
}

interface ApiOrderLinePreview {
  readonly product_name: string;
  readonly variant_name: string;
  readonly quantity: number;
  readonly modifiers?: readonly string[];
}

interface ApiOrderSummary {
  readonly id: string;
  readonly order_code: string;
  readonly status: string;
  readonly payment_status: string | null;
  readonly payment_method: PaymentMethod | null;
  readonly fulfillment_type: FulfillmentType;
  readonly total: ApiMoney;
  readonly item_count: number;
  readonly unit_count: number;
  readonly note: string | null;
  readonly items: readonly ApiOrderLinePreview[];
  readonly placed_at: string | null;
  readonly created_at: string;
}

interface ApiMyOrderPage {
  readonly items: readonly ApiOrderSummary[];
  readonly next_cursor: string | null;
  readonly has_more: boolean;
}

export interface OrderLinePreview {
  readonly productName: string;
  readonly variantName: string;
  readonly quantity: number;
  readonly modifierNames: readonly string[];
}

export interface MyOrderSummary {
  readonly id: string;
  readonly orderCode: string;
  readonly status: string;
  readonly paymentStatus: string | null;
  readonly paymentMethod: PaymentMethod | null;
  readonly fulfillmentType: FulfillmentType;
  readonly total: number;
  /** What the customer asked for when they ordered; null when they asked nothing. */
  readonly note: string | null;
  readonly items: readonly OrderLinePreview[];
  readonly placedAt: string | null;
  readonly createdAt: string;
}

export interface MyOrdersPage {
  readonly items: readonly MyOrderSummary[];
  readonly nextCursor: string | null;
  readonly hasMore: boolean;
}

/** A signed-in customer's own order history - `GET /customer/orders`, newest first. */
export async function listMyOrders(cursor?: string): Promise<MyOrdersPage> {
  const query = cursor === undefined ? '' : `?cursor=${encodeURIComponent(cursor)}`;
  const data = await api.get<ApiMyOrderPage>(`/customer/orders${query}`);

  return {
    items: data.items.map((order) => ({
      id: order.id,
      orderCode: order.order_code,
      status: order.status,
      paymentStatus: order.payment_status,
      paymentMethod: order.payment_method,
      fulfillmentType: order.fulfillment_type,
      total: toAmount(order.total),
      note: order.note,
      items: order.items.map((item) => ({
        productName: item.product_name,
        variantName: item.variant_name,
        quantity: item.quantity,
        modifierNames: item.modifiers ?? [],
      })),
      placedAt: order.placed_at,
      createdAt: order.created_at,
    })),
    nextCursor: data.next_cursor,
    hasMore: data.has_more,
  };
}

interface ApiOrderDetailItem {
  readonly product_id: string;
  readonly variant_id: string;
  readonly product_name: string;
  readonly variant_name: string;
  readonly quantity: number;
  readonly modifiers?: readonly { readonly option_id: string | null }[];
}

interface ApiOrderDetail {
  readonly id: string;
  readonly order_code: string;
  readonly status: string;
  readonly items: readonly ApiOrderDetailItem[];
}

export interface OrderDetailLine {
  readonly productId: string;
  readonly variantId: string;
  readonly productName: string;
  readonly variantName: string;
  readonly quantity: number;
  readonly modifierOptionIds: readonly string[];
}

export interface OrderDetail {
  readonly id: string;
  readonly orderCode: string;
  readonly status: string;
  readonly items: readonly OrderDetailLine[];
}

/** The full order, including `product_id`/`variant_id` per line - what "Đặt lại" needs to match against today's live menu. */
export async function getOrder(orderId: string): Promise<OrderDetail> {
  const data = await api.get<ApiOrderDetail>(`/orders/${orderId}`);

  return {
    id: data.id,
    orderCode: data.order_code,
    status: data.status,
    items: data.items.map((item) => ({
      productId: item.product_id,
      variantId: item.variant_id,
      productName: item.product_name,
      variantName: item.variant_name,
      quantity: item.quantity,
      modifierOptionIds: (item.modifiers ?? []).flatMap((modifier) =>
        modifier.option_id === null ? [] : [modifier.option_id],
      ),
    })),
  };
}

/**
 * Self-service cancel - only before the kitchen starts (`CancelOrder`'s own
 * doc comment on the backend). The server is the one source of truth for
 * whether this succeeded; this only returns the new status for the caller to
 * reflect locally.
 */
export async function cancelOrder(orderId: string, reason?: string): Promise<string> {
  const body = reason === undefined || reason.trim() === '' ? {} : { reason: reason.trim() };
  const data = await api.post<{ readonly status: string }>(`/orders/${orderId}/cancel`, body);

  return data.status;
}

/**
 * "I have transferred", with an optional receipt photo - a notification
 * only, never proof of payment (CLAUDE.md section 6, decision dated
 * 2026-11-24). `guestOrderToken` is `confirmation.guestOrderToken`, exactly
 * as `GET /orders/{order}/payment` would need it; a signed-in customer needs
 * none, the session cookie already proves ownership.
 *
 * @return the server's own `customer_reported_at`, to show back immediately
 */
export async function reportTransfer(
  orderId: string,
  guestOrderToken: string | null,
  receipt: File | null,
): Promise<string | null> {
  const form = new FormData();
  if (receipt !== null) {
    form.append('receipt', receipt);
  }

  const headers = guestOrderToken === null ? undefined : { 'X-Guest-Order-Token': guestOrderToken };

  const data = await api.upload<{
    readonly payment: { readonly customer_reported_at: string | null };
  }>(`/orders/${orderId}/payment/report-transfer`, form, headers);

  return data.payment.customer_reported_at;
}

export interface PaymentMethodOption {
  readonly method: PaymentMethod;
  readonly enabled: boolean;
  readonly label: string;
  readonly unavailableReason: string | null;
}

interface ApiPaymentMethodOption {
  readonly method: PaymentMethod;
  readonly enabled: boolean;
  readonly label: string;
  readonly unavailable_reason: string | null;
}

export async function loadPaymentMethods(): Promise<readonly PaymentMethodOption[]> {
  const data = await api.get<{ readonly items: readonly ApiPaymentMethodOption[] }>(
    '/payment-methods',
  );

  return data.items.map((item) => ({
    method: item.method,
    enabled: item.enabled,
    label: item.label,
    unavailableReason: item.unavailable_reason,
  }));
}
