'use client';

import { useMemo, useState } from 'react';

import { useIdentity } from '@/hooks/useIdentity';
import { useIngredients } from '@/hooks/useInventory';
import { ApiError } from '@/lib/api-client';
import {
  INGREDIENT_TYPE_LABELS,
  createIngredient,
  updateIngredient,
  type Ingredient,
  type IngredientDraft,
  type Unit,
} from '@/lib/inventory-api';
import { quantity } from '@/lib/numbers';
import { canManageMenu } from '@/lib/session-api';

import { useAdminData } from '../AdminDataProvider';
import { IconPlus } from '../icons';
import { PageHeading } from '../primitives';
import { IngredientFormDialog } from '../stock/IngredientFormDialog';
import { StockEmpty, StockError, StockSkeleton } from '../stock/states';

/**
 * What the shop stocks.
 *
 * Shows no quantity: that belongs to the ledger and is on the overview and
 * the ledger screens. Two screens reporting the same stock figure is how
 * they start disagreeing, so this one is deliberately about what a thing IS.
 */
export function IngredientsScreen() {
  const identity = useIdentity();
  const { notify } = useAdminData();
  const { data, status, error, reload } = useIngredients();
  const [query, setQuery] = useState('');
  const [editing, setEditing] = useState<Ingredient | null>(null);
  const [adding, setAdding] = useState(false);
  const [saving, setSaving] = useState(false);

  // `catalog.manage` is the grant that decides what is sold and for how
  // much; stocking is the same decision one step earlier.
  const canManage = identity !== null && canManageMenu(identity.role);

  const ingredients = data?.ingredients ?? [];
  const units = data?.units ?? [];
  const unitsById = useMemo(() => new Map(units.map((unit) => [unit.id, unit] as const)), [units]);

  const needle = query.trim().toLocaleLowerCase('vi');
  const visible = ingredients.filter(
    (row) =>
      row.name.toLocaleLowerCase('vi').includes(needle) ||
      row.code.toLocaleLowerCase('vi').includes(needle),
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
      reload();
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

  return (
    <div className="stock-screen">
      <PageHeading
        title="Nguyên liệu"
        description="Danh mục những thứ cửa hàng mua, giữ và chế biến."
        actions={
          canManage ? (
            <button type="button" className="btn btn-primary" onClick={() => setAdding(true)}>
              <IconPlus size={15} /> Thêm nguyên liệu
            </button>
          ) : null
        }
      />

      {status === 'error' ? (
        <StockError message={error} onRetry={reload} />
      ) : status === 'loading' && data === null ? (
        <StockSkeleton />
      ) : ingredients.length === 0 ? (
        <StockEmpty title="Chưa có nguyên liệu nào">
          {canManage
            ? 'Thêm nguyên liệu đầu tiên để bắt đầu ghi nhận nhập kho và giá vốn.'
            : 'Hãy nhờ chủ cửa hàng hoặc quản lý thêm nguyên liệu.'}
        </StockEmpty>
      ) : (
        <>
          <div className="search-row">
            <input
              className="search"
              type="search"
              placeholder="Tìm tên hoặc mã nguyên liệu..."
              aria-label="Tìm nguyên liệu"
              value={query}
              onChange={(event) => setQuery(event.target.value)}
            />
          </div>

          <p className="stock-count" aria-live="polite">
            Hiển thị {visible.length}/{ingredients.length} nguyên liệu
          </p>

          {visible.length === 0 ? (
            <StockEmpty title="Không có nguyên liệu nào phù hợp">
              Thử một từ khoá khác, hoặc xoá ô tìm kiếm.
            </StockEmpty>
          ) : (
            <div className="table-wrap">
              <table className="data-table stock-table">
                <thead>
                  <tr>
                    <th>MÃ</th>
                    <th>TÊN</th>
                    <th>PHÂN LOẠI</th>
                    <th>ĐƠN VỊ</th>
                    <th>TỒN TỐI THIỂU</th>
                    {canManage ? <th /> : null}
                  </tr>
                </thead>
                <tbody>
                  {visible.map((row) => (
                    <IngredientRow
                      key={row.id}
                      row={row}
                      unit={unitsById.get(row.base_unit_id)}
                      canManage={canManage}
                      onEdit={() => setEditing(row)}
                    />
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </>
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
  unit,
  canManage,
  onEdit,
}: {
  readonly row: Ingredient;
  readonly unit: Unit | undefined;
  readonly canManage: boolean;
  readonly onEdit: () => void;
}) {
  return (
    <tr>
      <td>
        <strong>{row.code}</strong>
      </td>
      <td>
        <strong>{row.name}</strong>
        {row.status === 'ARCHIVED' ? <span className="status gone">Ngừng dùng</span> : null}
      </td>
      <td>{INGREDIENT_TYPE_LABELS[row.type]}</td>
      <td>{unit?.name ?? '—'}</td>
      <td className="num">
        {row.min_stock === null ? (
          // No threshold means this ingredient never warns, and saying so
          // beats printing a 0 that looks like a decision.
          <span className="dim">chưa đặt</span>
        ) : (
          quantity(row.min_stock)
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
