'use client';

import { useEffect, useMemo, useRef, useState, type ReactNode } from 'react';

import { money } from '@/lib/money';
import {
  MAX_BULK_ORDERS,
  ORDER_ACTION_LABELS,
  PAYMENT_STATUS_LABELS,
  forwardStatus,
  itemsSummary,
  timeLabel,
  type AdminOrder,
  type BulkRefusedOrder,
  type OrderStatus,
} from '@/lib/orders-api';

import { useAdminData } from '../AdminDataProvider';
import { IconCheckCircle, IconClock, IconDownload, IconReceipt, IconXCircle } from '../icons';
import { PageHeading } from '../primitives';

type StatusGroup = 'all' | 'placed' | 'working' | 'completed' | 'cancelled';

/**
 * The design's four buckets, mapped onto the real eight-status machine.
 *
 * `PENDING_PAYMENT` reads as "chờ xác nhận" here, alongside `PLACED`: a
 * customer still waiting for anything from the shop is the same bucket to a
 * glance, even though only `PLACED` can actually be confirmed from this
 * screen (the forward-status button understands that distinction; the badge
 * does not need to). Keeping it out of every bucket left the four totals
 * short of the real count and a status on screen that matched none of the
 * four tabs - confusing rather than simple, the opposite of the point.
 */
const GROUP_STATUSES: Readonly<Record<Exclude<StatusGroup, 'all'>, readonly OrderStatus[]>> = {
  placed: ['PENDING_PAYMENT', 'PLACED'],
  working: ['CONFIRMED', 'PREPARING', 'READY'],
  completed: ['COMPLETED'],
  cancelled: ['CANCELLED', 'EXPIRED'],
};

const GROUP_LABELS: Readonly<Record<StatusGroup, string>> = {
  all: 'Tất cả',
  placed: 'Chờ xác nhận',
  working: 'Đã xác nhận',
  completed: 'Hoàn thành',
  cancelled: 'Đã hủy',
};

const GROUP_TONE: Readonly<Record<Exclude<StatusGroup, 'all'>, string>> = {
  placed: 'waiting',
  working: 'preparing',
  completed: 'done',
  cancelled: 'cancelled',
};

/** The `?status=` a dashboard link may arrive with; anything else is ignored. */
function requestedGroup(search: string): StatusGroup | null {
  const value = new URLSearchParams(search).get('status');

  return value === 'placed' || value === 'working' || value === 'completed' || value === 'cancelled'
    ? value
    : null;
}

function groupFor(status: OrderStatus): Exclude<StatusGroup, 'all'> {
  if (status === 'PENDING_PAYMENT' || status === 'PLACED') {
    return 'placed';
  }
  if (status === 'COMPLETED') {
    return 'completed';
  }
  if (status === 'CANCELLED' || status === 'EXPIRED') {
    return 'cancelled';
  }

  return 'working';
}

/**
 * The simplified, four-word status this screen shows - never the real eight-
 * value label. The order detail dialog still shows the real one: a line cook
 * needs to tell `PREPARING` from `READY`, a queue row does not.
 */
function SimpleStatusBadge({ status }: { readonly status: OrderStatus }) {
  const group = groupFor(status);

  return <span className={`status ${GROUP_TONE[group]}`}>{GROUP_LABELS[group]}</span>;
}

type SortOption = 'newest' | 'pickup' | 'oldest';

function toSort(value: string): SortOption {
  return value === 'pickup' || value === 'oldest' ? value : 'newest';
}

function pickupTime(order: AdminOrder): number {
  const iso = order.scheduledAt ?? order.placedAt ?? order.createdAt;
  if (iso === null) {
    return Number.POSITIVE_INFINITY;
  }
  const at = new Date(iso).getTime();

  return Number.isNaN(at) ? Number.POSITIVE_INFINITY : at;
}

/**
 * Milliseconds to wait before searching.
 *
 * Long enough that typing "bánh mì" is one request rather than seven, short
 * enough that it still feels like typing.
 */
const SEARCH_DEBOUNCE_MS = 300;

/**
 * The order the bulk bar lists its buttons in: the order an order travels.
 * A selection can mix statuses, and "Hoàn thành" before "Xác nhận" would read
 * backwards.
 */
const BULK_TARGET_ORDER: readonly OrderStatus[] = ['CONFIRMED', 'PREPARING', 'READY', 'COMPLETED'];

/**
 * Whether the operator can move this order forward from the list.
 *
 * The same hint the detail dialog uses to decide whether to show its button;
 * the server still decides for real, and a stale row comes back as a refusal.
 */
function isMovable(order: AdminOrder): boolean {
  return forwardStatus(order.status) !== undefined;
}

/**
 * A checkbox that can be "some of them" - the select-all header.
 *
 * `indeterminate` is a DOM property with no HTML attribute, so it has to be
 * set from an effect rather than rendered.
 */
function SelectAllBox({
  checked,
  indeterminate,
  disabled,
  onChange,
}: {
  readonly checked: boolean;
  readonly indeterminate: boolean;
  readonly disabled: boolean;
  readonly onChange: () => void;
}) {
  const ref = useRef<HTMLInputElement>(null);

  useEffect(() => {
    if (ref.current !== null) {
      ref.current.indeterminate = indeterminate;
    }
  }, [indeterminate]);

  return (
    <input
      ref={ref}
      type="checkbox"
      className="row-check"
      aria-label="Chọn tất cả đơn có thể chuyển trạng thái"
      checked={checked}
      disabled={disabled}
      onChange={onChange}
    />
  );
}

interface StatProps {
  readonly group: Exclude<StatusGroup, 'all'>;
  readonly tone: string;
  readonly icon: ReactNode;
  readonly value: ReactNode;
  readonly active: boolean;
  readonly onToggle: (group: StatusGroup) => void;
}

function OrderStat({ group, tone, icon, value, active, onToggle }: StatProps) {
  return (
    <button
      type="button"
      className={active ? 'order-stat is-active' : 'order-stat'}
      onClick={() => onToggle(active ? 'all' : group)}
    >
      <span className={tone === '' ? 'order-stat-icon' : `order-stat-icon ${tone}`}>{icon}</span>
      <span className="order-stat-info">
        <span className="order-stat-name">{GROUP_LABELS[group]}</span>
        <strong>{value}</strong>
      </span>
      <span className="order-stat-arrow">›</span>
    </button>
  );
}

export function OrdersScreen() {
  const {
    orders,
    orderCounts,
    ordersBusy,
    ordersError,
    hasMoreOrders,
    loadOrders,
    loadMoreOrders,
    refreshOrders,
    moveOrder,
    moveOrders,
    notify,
    openModal,
  } = useAdminData();

  const [query, setQuery] = useState('');
  const [search, setSearch] = useState('');
  const [group, setGroup] = useState<StatusGroup>('all');
  const [sort, setSort] = useState<SortOption>('newest');
  /** The orders ticked for a bulk move; ids, so a re-read of the list cannot detach them. */
  const [selected, setSelected] = useState<ReadonlySet<string>>(() => new Set());
  /** What the last bulk move refused, kept on screen until it is dismissed or the list changes. */
  const [refused, setRefused] = useState<readonly BulkRefusedOrder[]>([]);
  /*
   * A deep link from the dashboard opens this screen already filtered.
   *
   * Read after mount from `window.location` rather than through
   * `useSearchParams`, which would opt the whole route out of static
   * rendering; and the first list request waits for the answer, so arriving
   * with ?status= costs one request, not two.
   */
  const [groupReady, setGroupReady] = useState(false);

  useEffect(() => {
    const requested = requestedGroup(window.location.search);

    if (requested !== null) {
      setGroup(requested);
    }

    setGroupReady(true);
  }, []);

  useEffect(() => {
    const timer = setTimeout(() => setSearch(query.trim()), SEARCH_DEBOUNCE_MS);

    return () => clearTimeout(timer);
  }, [query]);

  // Filtering happens on the server, not over the loaded page: a busy morning
  // is more orders than one page holds, and a filter that only searched what
  // had already been fetched would quietly hide the rest.
  useEffect(() => {
    if (!groupReady) {
      return;
    }

    // A different list is a different set of rows: a tick on one the operator
    // can no longer see must not still be armed on the bulk bar.
    setSelected(new Set());
    setRefused([]);

    loadOrders({
      statuses: group === 'all' ? undefined : GROUP_STATUSES[group],
      search,
      newestFirst: true,
      limit: 50,
    });
  }, [loadOrders, group, search, groupReady]);

  // Sorting, unlike filtering, is only ever applied to the page already in
  // hand: "giờ nhận gần nhất" has no server-side equivalent to ask for
  // (CLAUDE.md section 12 - no undocumented capability is implied here).
  const displayed = useMemo(() => {
    const copy = [...orders];
    if (sort === 'oldest') {
      copy.reverse();
    } else if (sort === 'pickup') {
      copy.sort((a, b) => pickupTime(a) - pickupTime(b));
    }

    return copy;
  }, [orders, sort]);

  // The poll re-reads the list every few seconds, and an order can change
  // under a tick: another device moved it, or it is no longer something this
  // screen can move. Drop those ticks rather than letting the bar act on a
  // row that has quietly become something else.
  useEffect(() => {
    setSelected((current) => {
      if (current.size === 0) {
        return current;
      }

      const live = new Set(orders.filter(isMovable).map((order) => order.id));
      const kept = [...current].filter((id) => live.has(id));

      return kept.length === current.size ? current : new Set(kept);
    });
  }, [orders]);

  const movable = displayed.filter(isMovable);
  // The API takes one page of orders per request, so that is also the most a
  // single tick-and-press can carry. Say so rather than quietly dropping rows.
  const selectable = movable.slice(0, MAX_BULK_ORDERS);
  const allSelected = selectable.length > 0 && selectable.every((order) => selected.has(order.id));
  const capped = movable.length > MAX_BULK_ORDERS;

  /** What each button on the bulk bar would do: target status -> the ticked orders that go there. */
  const bulkGroups = useMemo(() => {
    const byTarget = new Map<OrderStatus, string[]>();

    for (const order of orders) {
      const target = selected.has(order.id) ? forwardStatus(order.status) : undefined;
      if (target !== undefined) {
        byTarget.set(target, [...(byTarget.get(target) ?? []), order.id]);
      }
    }

    return BULK_TARGET_ORDER.flatMap((target) => {
      const ids = byTarget.get(target);

      return ids === undefined ? [] : [{ target, ids }];
    });
  }, [orders, selected]);

  function toggleOne(orderId: string) {
    setSelected((current) => {
      const next = new Set(current);
      if (!next.delete(orderId)) {
        next.add(orderId);
      }

      return next;
    });
  }

  function toggleAll() {
    setSelected(allSelected ? new Set() : new Set(selectable.map((order) => order.id)));
  }

  function advance(order: AdminOrder) {
    const target = forwardStatus(order.status);
    if (target !== undefined) {
      moveOrder(order.id, target);
    }
  }

  async function moveSelected(target: OrderStatus, ids: readonly string[]) {
    setRefused([]);
    const result = await moveOrders(ids, target);

    // A whole-request failure keeps the ticks, so the operator can press again.
    // Anything else clears them: the orders that moved are now a step further,
    // and a bar that still offered the NEXT step for them would make a second
    // careless press skip a stage of the kitchen's work.
    if (result !== null) {
      setSelected(new Set());
      setRefused(result.failed);
    }
  }

  const placedCount = (orderCounts.PENDING_PAYMENT ?? 0) + (orderCounts.PLACED ?? 0);
  const workingCount =
    (orderCounts.CONFIRMED ?? 0) + (orderCounts.PREPARING ?? 0) + (orderCounts.READY ?? 0);
  // Completed and cancelled totals are not something the server counts
  // (CLAUDE.md: counting every order a store has ever served would grow
  // without bound and answer a question nobody asked) - this is what is
  // actually loaded under the current filter, with the same "+" the panel
  // title already uses to say there is more than this page shows.
  const completedCount = orders.filter((order) => order.status === 'COMPLETED').length;
  const cancelledCount = orders.filter(
    (order) => order.status === 'CANCELLED' || order.status === 'EXPIRED',
  ).length;
  const more = hasMoreOrders ? '+' : '';

  return (
    <>
      <PageHeading
        title="Quản lý đơn hàng"
        description="Theo dõi và xử lý đơn hàng nhanh chóng, rõ ràng."
        actions={
          <button
            type="button"
            className="btn"
            onClick={() => notify('Xuất file sẽ được triển khai cùng màn hình báo cáo.')}
          >
            <IconDownload size={15} /> Xuất danh sách
          </button>
        }
      />

      <div className="order-stats">
        <OrderStat
          group="placed"
          tone=""
          icon={<IconClock size={22} />}
          value={placedCount}
          active={group === 'placed'}
          onToggle={setGroup}
        />
        <OrderStat
          group="working"
          tone="confirmed"
          icon={<IconReceipt size={22} />}
          value={workingCount}
          active={group === 'working'}
          onToggle={setGroup}
        />
        <OrderStat
          group="completed"
          tone="completed"
          icon={<IconCheckCircle size={22} />}
          value={`${completedCount}${more}`}
          active={group === 'completed'}
          onToggle={setGroup}
        />
        <OrderStat
          group="cancelled"
          tone="cancelled"
          icon={<IconXCircle size={22} />}
          value={`${cancelledCount}${more}`}
          active={group === 'cancelled'}
          onToggle={setGroup}
        />
      </div>

      <div className="order-workspace">
        <div className="order-filters">
          <div className="tabs" role="tablist" aria-label="Lọc theo trạng thái">
            {(['all', 'placed', 'working', 'completed', 'cancelled'] as const).map((option) => (
              <button
                key={option}
                type="button"
                className={group === option ? 'selected' : undefined}
                onClick={() => setGroup(option)}
              >
                {GROUP_LABELS[option]}
              </button>
            ))}
          </div>

          <div className="order-tools">
            <input
              className="search"
              placeholder="⌕  Mã đơn, tên khách, món ăn..."
              aria-label="Tìm mã đơn, tên khách, món ăn"
              value={query}
              onChange={(event) => setQuery(event.target.value)}
            />
            <select
              aria-label="Sắp xếp đơn hàng"
              value={sort}
              onChange={(event) => setSort(toSort(event.target.value))}
            >
              <option value="newest">Mới nhất</option>
              <option value="pickup">Giờ nhận gần nhất</option>
              <option value="oldest">Cũ nhất</option>
            </select>
            <button
              type="button"
              className="refresh-orders"
              aria-label="Làm mới danh sách"
              title="Làm mới danh sách"
              onClick={refreshOrders}
              disabled={ordersBusy}
            >
              ↻
            </button>
          </div>
        </div>

        {ordersError !== '' ? (
          <div className="panel empty">
            <strong>Không tải được danh sách đơn</strong>
            {ordersError}
          </div>
        ) : (
          <div className="panel order-table-panel">
            <div className="panel-title order-table-title">
              <h3>Danh sách đơn hàng</h3>
              <span className="panel-note">
                {displayed.length} đơn hàng{hasMoreOrders ? '+' : ''}
              </span>
            </div>
            <div className="table-wrap">
              <table className="data-table orders-table">
                <thead>
                  <tr>
                    <th className="row-check-cell">
                      <SelectAllBox
                        checked={allSelected}
                        indeterminate={selected.size > 0 && !allSelected}
                        disabled={selectable.length === 0 || ordersBusy}
                        onChange={toggleAll}
                      />
                    </th>
                    <th>ĐƠN HÀNG</th>
                    <th>KHÁCH HÀNG / GIỜ NHẬN</th>
                    <th>TỔNG TIỀN</th>
                    <th>TRẠNG THÁI ĐƠN</th>
                    <th>THANH TOÁN</th>
                    <th />
                  </tr>
                </thead>
                <tbody>
                  {displayed.length === 0 ? (
                    <tr>
                      <td colSpan={7} className="orders-empty">
                        {ordersBusy ? 'Đang tải...' : 'Không có đơn hàng phù hợp với bộ lọc.'}
                      </td>
                    </tr>
                  ) : (
                    displayed.map((order) => {
                      const next = forwardStatus(order.status);
                      const ticked = selected.has(order.id);
                      // Past the API's one-batch limit a row is simply not
                      // tickable until something is unticked; it can still be
                      // moved with its own button.
                      const tickable =
                        next !== undefined &&
                        !ordersBusy &&
                        (ticked || selected.size < MAX_BULK_ORDERS);

                      return (
                        <tr key={order.id} className={ticked ? 'is-selected' : undefined}>
                          <td className="row-check-cell">
                            {next === undefined ? null : (
                              <input
                                type="checkbox"
                                className="row-check"
                                aria-label={`Chọn đơn ${order.code}`}
                                checked={ticked}
                                disabled={!tickable}
                                onChange={() => toggleOne(order.id)}
                              />
                            )}
                          </td>
                          <td>
                            <div className="order-id-cell">
                              <span className="order-thumb">
                                <IconReceipt size={18} />
                              </span>
                              <span>
                                <strong>{order.code}</strong>
                                <br />
                                <span className="cell-sub">{itemsSummary(order.items)}</span>
                              </span>
                            </div>
                          </td>
                          <td>
                            <strong>{order.contactName}</strong>
                            <br />
                            <span className="cell-sub">
                              {timeLabel(order.scheduledAt ?? order.placedAt ?? order.createdAt)} ·
                              Hôm nay
                            </span>
                          </td>
                          <td className="amount">{money(order.total)}</td>
                          <td>
                            <SimpleStatusBadge status={order.status} />
                          </td>
                          <td>
                            {order.paymentMethod === null ? (
                              <span className="cell-sub warn">Chưa ghi nhận thanh toán</span>
                            ) : (
                              <>
                                <span
                                  className={
                                    order.paymentStatus === 'PAID'
                                      ? 'status done'
                                      : 'status waiting'
                                  }
                                >
                                  {order.paymentStatus === null
                                    ? 'Chưa thanh toán'
                                    : PAYMENT_STATUS_LABELS[order.paymentStatus]}
                                </span>
                                <br />
                                <span className="cell-sub">
                                  {order.paymentMethod === 'BANK_TRANSFER'
                                    ? 'Chuyển khoản VietQR'
                                    : 'Tiền mặt'}
                                </span>
                              </>
                            )}
                          </td>
                          <td>
                            <div className="row-actions">
                              {next === undefined ? null : (
                                <button
                                  type="button"
                                  className="row-btn primary quick-action"
                                  disabled={ordersBusy}
                                  onClick={() => advance(order)}
                                >
                                  {ORDER_ACTION_LABELS[next]}
                                </button>
                              )}
                              <button
                                type="button"
                                className="row-btn detail-action"
                                onClick={() => openModal({ kind: 'order', orderId: order.id })}
                              >
                                Chi tiết <span>→</span>
                              </button>
                            </div>
                          </td>
                        </tr>
                      );
                    })
                  )}
                </tbody>
              </table>
            </div>

            {hasMoreOrders ? (
              <div className="load-more">
                <button
                  type="button"
                  className="btn"
                  onClick={loadMoreOrders}
                  disabled={ordersBusy}
                >
                  Tải thêm đơn
                </button>
              </div>
            ) : null}
          </div>
        )}

        {refused.length === 0 ? null : (
          <div className="bulk-refused" role="alert">
            <div className="bulk-refused-head">
              <strong>{refused.length} đơn không chuyển được</strong>
              <button type="button" className="btn" onClick={() => setRefused([])}>
                Đóng
              </button>
            </div>
            <ul>
              {refused.map((order) => (
                <li key={order.id}>
                  <strong>{order.code ?? 'Không tìm thấy đơn'}</strong> · {order.message}
                </li>
              ))}
            </ul>
          </div>
        )}

        {bulkGroups.length === 0 ? null : (
          <div className="bulk-bar" role="region" aria-label="Chuyển trạng thái nhiều đơn">
            <div className="bulk-bar-info">
              <strong>Đã chọn {selected.size} đơn</strong>
              {capped ? <small>Tối đa {MAX_BULK_ORDERS} đơn mỗi lần</small> : null}
            </div>
            <div className="bulk-bar-actions">
              {bulkGroups.map(({ target, ids }) => (
                <button
                  key={target}
                  type="button"
                  className="btn btn-primary"
                  disabled={ordersBusy}
                  onClick={() => void moveSelected(target, ids)}
                >
                  {ORDER_ACTION_LABELS[target]} {ids.length} đơn
                </button>
              ))}
              <button
                type="button"
                className="btn"
                disabled={ordersBusy}
                onClick={() => setSelected(new Set())}
              >
                Bỏ chọn
              </button>
            </div>
          </div>
        )}
      </div>
    </>
  );
}
