'use client';

import { useState } from 'react';

import { useIdentity } from '@/hooks/useIdentity';
import { useIngredients, useMovements } from '@/hooks/useInventory';
import { MOVEMENT_TYPE_LABELS, isInbound } from '@/lib/inventory-api';
import { moneyFromString, quantity, unitCost } from '@/lib/numbers';
import { canSeeMoney } from '@/lib/session-api';

import { PageHeading } from '../primitives';
import { StockEmpty, StockError, StockSkeleton } from '../stock/states';

/**
 * Every change to the shelf, newest first.
 *
 * Append-only: there is no edit here and no delete, because a correction is
 * another movement. That is what lets any balance be explained by replaying
 * the rows that produced it, and it is why this screen is read-only.
 */
export function StockLedgerScreen() {
  const identity = useIdentity();
  const [ingredientId, setIngredientId] = useState<string | null>(null);
  const { data: catalogue } = useIngredients();
  const { data, status, error, reload } = useMovements(ingredientId);

  const showMoney = identity !== null && canSeeMoney(identity.role);
  const movements = data ?? [];
  const ingredients = catalogue?.ingredients ?? [];

  return (
    <div className="stock-screen">
      <PageHeading
        title="Nhật ký nhập xuất"
        description="Mọi thay đổi tồn kho, mới nhất trước. Chỉ xem, không sửa được."
      />

      <div className="search-row">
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
      </div>

      {status === 'error' ? (
        <StockError message={error} onRetry={reload} />
      ) : status === 'loading' && data === null ? (
        <StockSkeleton />
      ) : movements.length === 0 ? (
        <StockEmpty title="Chưa có giao dịch kho nào">
          {ingredientId === null
            ? 'Ghi sổ một phiếu nhập để tạo giao dịch đầu tiên.'
            : 'Nguyên liệu này chưa phát sinh xuất nhập.'}
        </StockEmpty>
      ) : (
        <div className="table-wrap">
          <table className="data-table stock-table">
            <thead>
              <tr>
                <th>THỜI ĐIỂM</th>
                <th>NGUYÊN LIỆU</th>
                <th>LOẠI</th>
                <th>SỐ LƯỢNG</th>
                <th>TỒN SAU</th>
                {showMoney ? <th>GIÁ VỐN</th> : null}
                <th>CHỨNG TỪ</th>
              </tr>
            </thead>
            <tbody>
              {movements.map((move) => (
                <tr key={move.id}>
                  <td>{move.occurred_at.slice(0, 16).replace('T', ' ')}</td>
                  <td>
                    <strong>{move.ingredient_name}</strong>
                  </td>
                  <td>
                    <span
                      className={
                        isInbound(move.type) ? 'stock-move-tag is-in' : 'stock-move-tag is-out'
                      }
                    >
                      {MOVEMENT_TYPE_LABELS[move.type]}
                    </span>
                  </td>
                  {/* The sign is already in the value; it is not reconstructed
                      from the type, so the two can never disagree. */}
                  <td className="num">{quantity(move.quantity)}</td>
                  <td className="num">{quantity(move.balance_after)}</td>
                  {showMoney ? (
                    <td className="num">
                      {move.total_cost_amount === undefined
                        ? '—'
                        : moneyFromString(move.total_cost_amount)}
                      {move.unit_cost === undefined ? null : (
                        <>
                          <br />
                          <small className="dim">
                            {unitCost(move.unit_cost, move.base_unit_code)}
                          </small>
                        </>
                      )}
                    </td>
                  ) : null}
                  <td>
                    {move.reference_type === null ? (
                      <span className="dim">—</span>
                    ) : (
                      <span className="cell-sub">{move.reference_type}</span>
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </div>
  );
}
