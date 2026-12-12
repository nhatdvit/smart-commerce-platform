'use client';

import { useEffect, useId, useState } from 'react';

import {
  INGREDIENT_TYPE_LABELS,
  type Ingredient,
  type IngredientDraft,
  type IngredientType,
  type Unit,
} from '@/lib/inventory-api';

/**
 * Add or edit one ingredient.
 *
 * A local dialog rather than an entry in `AdminModals`: that file is a single
 * 2.500-line switch over every modal in the app, and these screens are
 * already deliberately outside the shared provider it reads from.
 *
 * Validation here is shape only - required, numeric, in range. Whether the
 * values make sense together is the server's answer, because a seeder and a
 * future import have to be held to the same rules. The server's message is
 * what the caller shows on failure.
 */

const DECIMAL = /^\d{1,14}(\.\d{1,4})?$/;

interface Values {
  code: string;
  name: string;
  type: IngredientType;
  baseUnitId: string;
  minStock: string;
  shelfLifeDays: string;
}

type Errors = Partial<Record<keyof Values, string>>;

function initial(editing: Ingredient | null, units: readonly Unit[]): Values {
  return {
    code: editing?.code ?? '',
    name: editing?.name ?? '',
    type: editing?.type ?? 'RAW',
    // Grams by default: Vietnamese recipes are written in grams, and a base
    // unit smaller than any realistic portion keeps conversions whole.
    baseUnitId: editing?.base_unit_id ?? units.find((unit) => unit.code === 'g')?.id ?? '',
    minStock: editing?.min_stock === null || editing === null ? '' : trimZeros(editing.min_stock),
    shelfLifeDays:
      editing?.shelf_life_days === null || editing === null ? '' : String(editing.shelf_life_days),
  };
}

/** "500.0000" -> "500", so an edit does not show padding nobody typed. */
function trimZeros(value: string): string {
  return value.includes('.') ? value.replace(/0+$/, '').replace(/\.$/, '') : value;
}

export function IngredientFormDialog({
  units,
  editing,
  busy,
  onCancel,
  onSave,
}: {
  readonly units: readonly Unit[];
  readonly editing: Ingredient | null;
  readonly busy: boolean;
  readonly onCancel: () => void;
  readonly onSave: (draft: IngredientDraft) => void;
}) {
  const [values, setValues] = useState<Values>(() => initial(editing, units));
  const [errors, setErrors] = useState<Errors>({});
  const titleId = useId();

  // Escape closes, like every other dialog in the admin shell.
  useEffect(() => {
    function onKey(event: KeyboardEvent): void {
      if (event.key === 'Escape') {
        onCancel();
      }
    }

    window.addEventListener('keydown', onKey);

    return () => window.removeEventListener('keydown', onKey);
  }, [onCancel]);

  function set<K extends keyof Values>(key: K, value: Values[K]): void {
    setValues((current) => ({ ...current, [key]: value }));
    setErrors((current) => ({ ...current, [key]: undefined }));
  }

  function submit(): void {
    const found: Errors = {};
    const code = values.code.trim();
    const name = values.name.trim();

    if (!/^[A-Za-z0-9_-]{2,32}$/.test(code)) {
      found.code = 'Mã gồm 2–32 ký tự chữ, số, gạch ngang hoặc gạch dưới.';
    }

    if (name === '') {
      found.name = 'Vui lòng nhập tên nguyên liệu.';
    }

    if (values.baseUnitId === '') {
      found.baseUnitId = 'Vui lòng chọn đơn vị tính.';
    }

    if (values.minStock.trim() !== '' && !DECIMAL.test(values.minStock.trim())) {
      found.minStock = 'Ngưỡng tồn phải là số, tối đa 4 chữ số thập phân.';
    }

    if (values.shelfLifeDays.trim() !== '' && !/^\d{1,4}$/.test(values.shelfLifeDays.trim())) {
      found.shelfLifeDays = 'Hạn sử dụng là số ngày nguyên dương.';
    }

    if (Object.keys(found).length > 0) {
      setErrors(found);

      return;
    }

    onSave({
      code,
      name,
      type: values.type,
      base_unit_id: values.baseUnitId,
      min_stock: values.minStock.trim() === '' ? null : values.minStock.trim(),
      shelf_life_days:
        values.shelfLifeDays.trim() === '' ? null : Number.parseInt(values.shelfLifeDays, 10),
      status: editing?.status ?? 'ACTIVE',
    });
  }

  return (
    <div className="modal-backdrop open" role="presentation" onClick={onCancel}>
      <div
        className="modal"
        role="dialog"
        aria-modal="true"
        aria-labelledby={titleId}
        onClick={(event) => event.stopPropagation()}
      >
        <form
          className="modal-form"
          noValidate
          onSubmit={(event) => {
            event.preventDefault();
            submit();
          }}
        >
          <h2 id={titleId}>{editing === null ? 'Thêm nguyên liệu' : 'Sửa nguyên liệu'}</h2>

          {/* The fields scroll, the title and the buttons stay put, so the
              save button is reachable on a phone. */}
          <div className="modal-body">
            <div className="form-row">
              <Field label="Mã nguyên liệu" error={errors.code}>
                <input
                  value={values.code}
                  onChange={(event) => set('code', event.target.value)}
                  aria-invalid={errors.code !== undefined}
                  placeholder="THIT-GA"
                />
              </Field>
              <Field label="Phân loại">
                <select
                  value={values.type}
                  onChange={(event) => set('type', event.target.value as IngredientType)}
                >
                  {Object.entries(INGREDIENT_TYPE_LABELS).map(([value, label]) => (
                    <option key={value} value={value}>
                      {label}
                    </option>
                  ))}
                </select>
              </Field>
            </div>

            <Field label="Tên nguyên liệu" error={errors.name}>
              <input
                value={values.name}
                onChange={(event) => set('name', event.target.value)}
                aria-invalid={errors.name !== undefined}
                placeholder="Thịt gà"
              />
            </Field>

            <div className="form-row">
              <Field
                label="Đơn vị tính cơ sở"
                error={errors.baseUnitId}
                hint="Đơn vị mọi giao dịch kho quy về. Không đổi được sau khi đã có phát sinh."
              >
                <select
                  value={values.baseUnitId}
                  onChange={(event) => set('baseUnitId', event.target.value)}
                  aria-invalid={errors.baseUnitId !== undefined}
                >
                  <option value="">— chọn —</option>
                  {units.map((unit) => (
                    <option key={unit.id} value={unit.id}>
                      {unit.name} ({unit.code})
                    </option>
                  ))}
                </select>
              </Field>
              <Field
                label="Tồn tối thiểu"
                error={errors.minStock}
                hint="Để trống nếu không muốn cảnh báo sắp hết."
              >
                <input
                  inputMode="decimal"
                  value={values.minStock}
                  onChange={(event) => set('minStock', event.target.value)}
                  aria-invalid={errors.minStock !== undefined}
                  placeholder="500"
                />
              </Field>
            </div>

            <Field
              label="Hạn sử dụng (ngày)"
              error={errors.shelfLifeDays}
              hint="Để trống nếu nguyên liệu không theo dõi hạn."
            >
              <input
                inputMode="numeric"
                value={values.shelfLifeDays}
                onChange={(event) => set('shelfLifeDays', event.target.value)}
                aria-invalid={errors.shelfLifeDays !== undefined}
                placeholder="7"
              />
            </Field>
          </div>

          <div className="modal-actions">
            <button type="button" className="btn" onClick={onCancel}>
              Đóng
            </button>
            <button type="submit" className="btn btn-primary" disabled={busy}>
              {busy ? 'Đang lưu…' : 'Lưu'}
            </button>
          </div>
        </form>
      </div>
    </div>
  );
}

function Field({
  label,
  error,
  hint,
  children,
}: {
  readonly label: string;
  readonly error?: string;
  readonly hint?: string;
  readonly children: React.ReactNode;
}) {
  return (
    <label className="form-field">
      <span>{label}</span>
      {children}
      {hint === undefined ? null : <small className="field-hint">{hint}</small>}
      {error === undefined ? null : <small className="field-error">{error}</small>}
    </label>
  );
}
