'use client';

import { useState } from 'react';

import { useIdentity } from '@/hooks/useIdentity';
import { useIngredients, useMovements } from '@/hooks/useInventory';
import { MOVEMENT_TYPE_LABELS, isInbound, type MovementType } from '@/lib/inventory-api';
import { moneyFromString } from '@/lib/numbers';
import { canSeeMoney } from '@/lib/session-api';
import { downloadCsv, inboundValue, outboundValue } from '@/lib/stock-view';

import { IconDownload, IconSettings, IconTrendUp } from '../icons';
import { PageHeading } from '../primitives';
import { StockCard } from '../stock/StockCard';
import { StockEmpty, StockError, StockSkeleton } from '../stock/states';
import { MovementTable } from './StockOverviewScreen';

/** The direction filter V5 offers, in the API's own terms. */
const DIRECTIONS = [
  { value: '', label: 'Tất cả giao dịch' },
  { value: 'in', label: 'Nhập kho' },
  { value: 'out', label: 'Xuất kho' },
  { value: 'adjust', label: 'Điều chỉnh' },
] as const;

/** An adjustment is either direction, so it is matched by name, not by sign. */
function isAdjustment(type: MovementType): boolean {
  return type === 'ADJUSTMENT_IN' || type === 'ADJUSTMENT_OUT';
}

/**
 * Every change to the shelf, newest first, with V5's three summary tiles
 * above it.
 *
 * Append-only: no edit, no delete, because a correction is another movement.
 * That is what lets any balance be explained by replaying the rows that
 * produced it, and it is why this screen is read-only.
 *
 * V5 puts a "Ghi nhận biến động" button here. It is not ported: no endpoint
 * records a manual adjustment yet, and a button that cannot do what it says
 * is worse than its absence. The movement types are already in the contract,
 * so this is a screen waiting on an endpoint rather than on a decision.
 */
export function StockLedgerScreen() {
  const identity = useIdentity();
  const [ingredientId, setIngredientId] = useState<string | null>(null);
  const [direction, setDirection] = useState('');
  const [query, setQuery] = useState('');
  const { data: catalogue } = useIngredients();
  const { data, status, error, reload } = useMovements(ingredientId);

  const showMoney = identity !== null && canSeeMoney(identity.role);
  const ingredients = catalogue?.ingredients ?? [];
  const movements = data ?? [];

  const inbound = movements.filter((move) => isInbound(move.type));
  const outbound = movements.filter((move) => !isInbound(move.type));
  const adjustments = movements.filter((move) => isAdjustment(move.type));

  const needle = query.trim().toLocaleLowerCase('vi');
  const visible = movements.filter((move) => {
    if (direction === 'in' && !isInbound(move.type)) {
      return false;
    }

    if (direction === 'out' && isInbound(move.type)) {
      return false;
    }

    if (direction === 'adjust' && !isAdjustment(move.type)) {
      return false;
    }

    return (
      needle === '' ||
      move.ingredient_name.toLocaleLowerCase('vi').includes(needle) ||
      MOVEMENT_TYPE_LABELS[move.type].toLocaleLowerCase('vi').includes(needle)
    );
  });

  function exportCsv(): void {
    const head = ['Thời gian', 'Loại giao dịch', 'Nguyên liệu', 'Biến động', 'Đơn vị', 'Tồn sau'];

    downloadCsv('nhat-ky-kho.csv', [
      showMoney ? [...head, 'Giá trị', 'Tham chiếu', 'Người thực hiện'] : [...head, 'Tham chiếu'],
      ...visible.map((move) => [
        move.occurred_at,
        MOVEMENT_TYPE_LABELS[move.type],
        move.ingredient_name,
        move.quantity,
        move.base_unit_code,
        move.balance_after,
        ...(showMoney
          ? [move.total_cost_amount ?? '', move.reference_type ?? '', move.actor_name ?? 'hệ thống']
          : [move.reference_type ?? '']),
      ]),
    ]);
  }

  return (
    <div className="stock-screen">
      <PageHeading
        title="Nhật ký nhập xuất"
        description="Theo dõi toàn bộ giao dịch nhập, xuất và điều chỉnh kho."
      />

      {status === 'error' ? (
        <StockError message={error} onRetry={reload} />
      ) : status === 'loading' && data === null ? (
        <StockSkeleton />
      ) : (
        <>
          {/* Three tiles either way. Without `inventory.cost.read` the first
              two lead with the number of movements instead of their value,
              rather than leaving a lone tile in a three-column row. */}
          <div className="stock-cards is-three">
            <StockCard
              title="Nhập kho"
              value={showMoney ? moneyFromString(String(inboundValue(movements))) : inbound.length}
              foot={showMoney ? `${inbound.length} giao dịch` : 'Giao dịch nhập kho'}
              icon={<IconDownload size={17} />}
            />
            <StockCard
              title="Xuất kho"
              value={
                showMoney ? moneyFromString(String(outboundValue(movements))) : outbound.length
              }
              foot={showMoney ? `${outbound.length} giao dịch` : 'Giao dịch xuất kho'}
              icon={<IconTrendUp size={17} />}
            />
            <StockCard
              title="Điều chỉnh"
              value={adjustments.length}
              foot="Giao dịch điều chỉnh"
              icon={<IconSettings size={17} />}
              tone={adjustments.length === 0 ? 'neutral' : 'warn'}
            />
          </div>

          <section className="panel">
            <div className="stock-toolbar">
              <input
                className="search"
                type="search"
                placeholder="Tìm nguyên liệu, loại giao dịch..."
                aria-label="Tìm trong nhật ký"
                value={query}
                onChange={(event) => setQuery(event.target.value)}
              />
              <select
                className="filter"
                aria-label="Lọc theo nguyên liệu"
                value={ingredientId ?? ''}
                onChange={(event) =>
                  setIngredientId(event.target.value === '' ? null : event.target.value)
                }
              >
                <option value="">Tất cả nguyên liệu</option>
                {ingredients.map((item) => (
                  <option key={item.id} value={item.id}>
                    {item.name}
                  </option>
                ))}
              </select>
              <select
                className="filter"
                aria-label="Lọc theo chiều giao dịch"
                value={direction}
                onChange={(event) => setDirection(event.target.value)}
              >
                {DIRECTIONS.map((option) => (
                  <option key={option.value} value={option.value}>
                    {option.label}
                  </option>
                ))}
              </select>
              <button
                type="button"
                className="btn"
                onClick={exportCsv}
                disabled={visible.length === 0}
              >
                <IconDownload size={15} /> Xuất CSV
              </button>
            </div>

            {visible.length === 0 ? (
              <StockEmpty title="Chưa có giao dịch phù hợp">
                {movements.length === 0
                  ? 'Ghi sổ một phiếu nhập để tạo giao dịch đầu tiên.'
                  : 'Thử bỏ bộ lọc hoặc đổi từ khoá tìm kiếm.'}
              </StockEmpty>
            ) : (
              <>
                <p className="stock-count" aria-live="polite">
                  Hiển thị {visible.length}/{movements.length} giao dịch
                </p>
                <MovementTable movements={visible} showMoney={showMoney} />
              </>
            )}
          </section>
        </>
      )}
    </div>
  );
}
