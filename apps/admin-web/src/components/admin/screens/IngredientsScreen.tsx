'use client';

import { useMemo, useState } from 'react';

import { useIdentity } from '@/hooks/useIdentity';
import { useIngredients, useStockOverview } from '@/hooks/useInventory';
import { ApiError } from '@/lib/api-client';
import {
  INGREDIENT_TYPE_LABELS,
  createIngredient,
  updateIngredient,
  type Ingredient,
  type IngredientDraft,
  type IngredientType,
  type StockBalance,
  type Unit,
} from '@/lib/inventory-api';
import { moneyFromString, quantity, unitCost } from '@/lib/numbers';
import { canManageMenu, canSeeMoney } from '@/lib/session-api';
import { downloadCsv, fillAgainstMinimum } from '@/lib/stock-view';

import { useAdminData } from '../AdminDataProvider';
import { IconDownload, IconPlus } from '../icons';
import { PageHeading } from '../primitives';
import { IngredientFormDialog } from '../stock/IngredientFormDialog';
import { StatusTag, stockState } from '../stock/StatusTag';
import { StockEmpty, StockError, StockSkeleton } from '../stock/states';

/**
 * What the shop stocks, with what is on the shelf beside it.
 *
 * Both numbers come from the one `/stock/balances` read the overview uses,
 * so there is a single source for stock even though two screens show it.
 *
 * V5 groups the list by an ingredient category and puts a photo on each row.
 * Neither is available: `ingredient_categories` exists as a table with no
 * endpoint and no rows, and `image_url` is null everywhere with no upload to
 * fill it. The ingredient's TYPE is real data and answers the same question
 * one level coarser, so the "Nhóm" column and its filter are driven by that
 * instead of being left permanently empty.
 */
export function IngredientsScreen() {
  const identity = useIdentity();
  const { notify } = useAdminData();
  const catalogue = useIngredients();
  const shelf = useStockOverview();
  const [query, setQuery] = useState('');
  const [type, setType] = useState('');
  const [editing, setEditing] = useState<Ingredient | null>(null);
  const [adding, setAdding] = useState(false);
  const [saving, setSaving] = useState(false);

  const canManage = identity !== null && canManageMenu(identity.role);
  const showMoney = identity !== null && canSeeMoney(identity.role);

  const ingredients = catalogue.data?.ingredients ?? [];
  const units = catalogue.data?.units ?? [];
  const balances = shelf.data?.balances ?? [];

  const balanceById = useMemo(
    () => new Map(balances.map((row) => [row.ingredient_id, row] as const)),
    [balances],
  );
  const unitsById = useMemo(() => new Map(units.map((unit) => [unit.id, unit] as const)), [units]);

  // Only the types actually in use, with their counts - a filter listing six
  // types for a shop that stocks two is a menu of dead ends.
  const typesInUse = useMemo(() => {
    const counts = new Map<IngredientType, number>();

    for (const row of ingredients) {
      counts.set(row.type, (counts.get(row.type) ?? 0) + 1);
    }

    return [...counts.entries()].sort((a, b) => b[1] - a[1]);
  }, [ingredients]);

  const needle = query.trim().toLocaleLowerCase('vi');
  const visible = ingredients.filter(
    (row) =>
      (type === '' || row.type === type) &&
      (row.name.toLocaleLowerCase('vi').includes(needle) ||
        row.code.toLocaleLowerCase('vi').includes(needle)),
  );

  async function save(draft: IngredientDraft): Promise<void> {
    setSaving(true);
    try {
      if (editing === null) {
        await createIngredient(draft);
        notify('Đã thêm nguyên liệu.');
      } else {
        await updateIngredient(editing.id, draft);
        notify('Đã cập nhật nguyên liệu.');
      }
      setAdding(false);
      setEditing(null);
      catalogue.reload();
      shelf.reload();
    } catch (cause: unknown) {
      // The server's own message, which names the field that clashed - a
      // generic "save failed" would hide "mã này đã tồn tại".
      notify(
        cause instanceof ApiError
          ? (cause.body?.message ?? 'Không lưu được nguyên liệu.')
          : 'Không lưu được nguyên liệu.',
      );
    } finally {
      setSaving(false);
    }
  }

  /**
   * The rows on screen, as a file.
   *
   * Built from what is displayed, filter included, rather than from a new
   * endpoint: the figures are exactly the ones being looked at, and no
   * server work is needed to be truthful about that.
   */
  function exportCsv(): void {
    const head = ['Mã', 'Tên', 'Loại', 'Đơn vị', 'Tồn kho', 'Tồn tối thiểu'];
    const rows = visible.map((row) => {
      const balance = balanceById.get(row.id);

      return [
        row.code,
        row.name,
        INGREDIENT_TYPE_LABELS[row.type],
        unitsById.get(row.base_unit_id)?.code ?? '',
        balance === undefined ? '0' : balance.quantity,
        row.min_stock ?? '',
        ...(showMoney ? [balance?.average_unit_cost ?? '', balance?.value_amount ?? ''] : []),
      ];
    });

    downloadCsv('nguyen-lieu.csv', [
      showMoney ? [...head, 'Giá vốn TB', 'Giá trị tồn'] : head,
      ...rows,
    ]);
  }

  const status = catalogue.status;

  return (
    <div className="stock-screen">
      <PageHeading
        title="Danh sách nguyên liệu"
        description="Quản lý nguyên liệu, theo dõi tồn kho và giá vốn."
        actions={
          canManage ? (
            <button type="button" className="btn btn-primary" onClick={() => setAdding(true)}>
              <IconPlus size={15} /> Thêm nguyên liệu
            </button>
          ) : null
        }
      />

      {status === 'error' ? (
        <StockError message={catalogue.error} onRetry={catalogue.reload} />
      ) : status === 'loading' && catalogue.data === null ? (
        <StockSkeleton />
      ) : ingredients.length === 0 ? (
        <StockEmpty title="Chưa có nguyên liệu nào">
          {canManage
            ? 'Thêm nguyên liệu đầu tiên để bắt đầu ghi nhận nhập kho và giá vốn.'
            : 'Hãy nhờ chủ cửa hàng hoặc quản lý thêm nguyên liệu.'}
        </StockEmpty>
      ) : (
        <section className="panel">
          <div className="stock-toolbar">
            <input
              className="search"
              type="search"
              placeholder="Tìm tên, mã nguyên liệu..."
              aria-label="Tìm nguyên liệu"
              value={query}
              onChange={(event) => setQuery(event.target.value)}
            />
            <select
              className="filter"
              aria-label="Lọc theo loại nguyên liệu"
              value={type}
              onChange={(event) => setType(event.target.value)}
            >
              <option value="">Tất cả loại · {ingredients.length}</option>
              {typesInUse.map(([value, count]) => (
                <option key={value} value={value}>
                  {INGREDIENT_TYPE_LABELS[value]} · {count}
                </option>
              ))}
            </select>
            <button type="button" className="btn" onClick={exportCsv}>
              <IconDownload size={15} /> Xuất CSV
            </button>
          </div>

          <p className="stock-count" aria-live="polite">
            Hiển thị {visible.length}/{ingredients.length} nguyên liệu
          </p>

          {visible.length === 0 ? (
            <StockEmpty title="Không có nguyên liệu nào phù hợp">
              Thử một từ khoá khác, bỏ bộ lọc, hoặc xoá ô tìm kiếm.
            </StockEmpty>
          ) : (
            <div className="table-wrap">
              <table className="data-table stock-table">
                <thead>
                  <tr>
                    <th>NGUYÊN LIỆU</th>
                    <th>LOẠI</th>
                    <th>ĐƠN VỊ</th>
                    <th>TỒN KHO</th>
                    <th>TỒN TỐI THIỂU</th>
                    {showMoney ? <th>GIÁ VỐN TB</th> : null}
                    {showMoney ? <th>GIÁ TRỊ TỒN</th> : null}
                    <th>TRẠNG THÁI</th>
                    {canManage ? <th /> : null}
                  </tr>
                </thead>
                <tbody>
                  {visible.map((row) => (
                    <IngredientRow
                      key={row.id}
                      row={row}
                      balance={balanceById.get(row.id)}
                      unit={unitsById.get(row.base_unit_id)}
                      showMoney={showMoney}
                      canManage={canManage}
                      onEdit={() => setEditing(row)}
                    />
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </section>
      )}

      {adding || editing !== null ? (
        <IngredientFormDialog
          units={units}
          editing={editing}
          busy={saving}
          onCancel={() => {
            setAdding(false);
            setEditing(null);
          }}
          onSave={(draft) => void save(draft)}
        />
      ) : null}
    </div>
  );
}

function IngredientRow({
  row,
  balance,
  unit,
  showMoney,
  canManage,
  onEdit,
}: {
  readonly row: Ingredient;
  readonly balance: StockBalance | undefined;
  readonly unit: Unit | undefined;
  readonly showMoney: boolean;
  readonly canManage: boolean;
  readonly onEdit: () => void;
}) {
  const state = balance === undefined ? 'out' : stockState(balance);
  const fill = balance === undefined ? null : fillAgainstMinimum(balance.quantity, row.min_stock);

  return (
    <tr>
      <td>
        <strong>{row.name}</strong>
        <small className="cell-sub">{row.code}</small>
      </td>
      <td>{INGREDIENT_TYPE_LABELS[row.type]}</td>
      <td>{unit?.name ?? '—'}</td>
      <td className="num">
        {balance === undefined ? '0' : quantity(balance.quantity)}
        {/* V5's in-cell bar. Decoration over the number beside it, which is
            why it is hidden from assistive tech: it shows headroom against
            twice the shop's own minimum, and the status word in the last
            column is what actually carries the state. */}
        {fill === null ? null : (
          <span className={`stock-bar-track is-${state}`} aria-hidden="true">
            <span style={{ width: `${fill}%` }} />
          </span>
        )}
      </td>
      <td className="num">
        {row.min_stock === null ? (
          // No threshold means this ingredient never warns, and saying so
          // beats printing a 0 that looks like a decision.
          <span className="dim">chưa đặt</span>
        ) : (
          quantity(row.min_stock)
        )}
      </td>
      {showMoney ? (
        <td className="num">
          {balance?.average_unit_cost === undefined ? (
            <span className="dim">—</span>
          ) : (
            unitCost(balance.average_unit_cost, balance.base_unit_code)
          )}
        </td>
      ) : null}
      {showMoney ? (
        <td className="num">
          <strong>
            {balance?.value_amount === undefined ? '—' : moneyFromString(balance.value_amount)}
          </strong>
        </td>
      ) : null}
      <td>
        {balance === undefined ? (
          <span className="stock-tag is-out">Hết hàng</span>
        ) : (
          <StatusTag row={balance} />
        )}
      </td>
      {canManage ? (
        <td>
          <button type="button" className="table-action" onClick={onEdit}>
            Sửa →
          </button>
        </td>
      ) : null}
    </tr>
  );
}
