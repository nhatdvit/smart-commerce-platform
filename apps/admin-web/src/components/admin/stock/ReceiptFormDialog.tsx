'use client';

import { useEffect, useId, useState } from 'react';

import type { Ingredient, ReceiptDraft, ReceiptLineDraft, Unit } from '@/lib/inventory-api';
import { moneyFromString } from '@/lib/numbers';

import { IconPlus, IconXCircle } from '../icons';

/**
 * A goods receipt, typed in line by line.
 *
 * The first multi-row form in this admin app, so the row state lives in an
 * array and errors are keyed by row index rather than by field name - the
 * existing `lib/*-form.ts` validators all assume one flat object and could
 * not express "line 3 has no quantity".
 *
 * The running total shown at the bottom is a courtesy, computed in the
 * browser so the operator can sanity-check the invoice. It is NOT sent: the
 * server recomputes subtotal and total from the lines and rejects a request
 * that tries to supply them, because a header that disagrees with its own
 * lines is worse than one that is merely absent.
 */

const QUANTITY = /^\d{1,14}(\.\d{1,4})?$/;
const PRICE = /^\d{1,14}(\.\d{1,6})?$/;

interface Line {
  ingredientId: string;
  quantity: string;
  unitId: string;
  unitPrice: string;
}

type LineErrors = Partial<Record<keyof Line, string>>;

function emptyLine(ingredients: readonly Ingredient[], units: readonly Unit[]): Line {
  const first = ingredients[0];

  return {
    ingredientId: first?.id ?? '',
    quantity: '',
    // Prefill with what the ingredient is normally bought in, falling back to
    // the unit it is stocked in.
    unitId: first?.purchase_unit_id ?? first?.base_unit_id ?? units[0]?.id ?? '',
    unitPrice: '',
  };
}

export function ReceiptFormDialog({
  ingredients,
  units,
  busy,
  onCancel,
  onSave,
}: {
  readonly ingredients: readonly Ingredient[];
  readonly units: readonly Unit[];
  readonly busy: boolean;
  readonly onCancel: () => void;
  readonly onSave: (draft: ReceiptDraft) => void;
}) {
  const [lines, setLines] = useState<Line[]>(() => [emptyLine(ingredients, units)]);
  const [shipping, setShipping] = useState('0');
  const [note, setNote] = useState('');
  const [errors, setErrors] = useState<LineErrors[]>([]);
  const [formError, setFormError] = useState('');
  const titleId = useId();

  useEffect(() => {
    function onKey(event: KeyboardEvent): void {
      if (event.key === 'Escape') {
        onCancel();
      }
    }

    window.addEventListener('keydown', onKey);

    return () => window.removeEventListener('keydown', onKey);
  }, [onCancel]);

  function setLine(index: number, patch: Partial<Line>): void {
    setLines((current) =>
      current.map((line, position) => (position === index ? { ...line, ...patch } : line)),
    );
    setErrors((current) => current.map((entry, position) => (position === index ? {} : entry)));
  }

  // Preview only. Computed with Number because this figure is thrown away;
  // the authoritative arithmetic happens on the server in exact integers.
  const preview = lines.reduce((sum, line) => {
    const amount = Number(line.quantity) * Number(line.unitPrice);

    return sum + (Number.isFinite(amount) ? amount : 0);
  }, 0);
  const shippingAmount = /^\d{1,12}$/.test(shipping.trim()) ? Number(shipping.trim()) : 0;

  function submit(): void {
    const found: LineErrors[] = lines.map((line) => {
      const entry: LineErrors = {};

      if (line.ingredientId === '') {
        entry.ingredientId = 'Chọn nguyên liệu.';
      }

      if (!QUANTITY.test(line.quantity.trim()) || Number(line.quantity) <= 0) {
        entry.quantity = 'Số lượng phải lớn hơn 0.';
      }

      if (line.unitId === '') {
        entry.unitId = 'Chọn đơn vị.';
      }

      if (!PRICE.test(line.unitPrice.trim())) {
        entry.unitPrice = 'Đơn giá phải là số.';
      }

      return entry;
    });

    if (found.some((entry) => Object.keys(entry).length > 0)) {
      setErrors(found);
      setFormError('');

      return;
    }

    if (!/^\d{1,12}$/.test(shipping.trim())) {
      setFormError('Chi phí vận chuyển phải là số nguyên đồng.');

      return;
    }

    const items: ReceiptLineDraft[] = lines.map((line) => ({
      ingredient_id: line.ingredientId,
      quantity: line.quantity.trim(),
      unit_id: line.unitId,
      unit_price: line.unitPrice.trim(),
    }));

    onSave({
      shipping_amount: shippingAmount,
      note: note.trim() === '' ? null : note.trim(),
      items,
    });
  }

  return (
    <div className="modal-backdrop open" role="presentation" onClick={onCancel}>
      <div
        className="modal modal-wide"
        role="dialog"
        aria-modal="true"
        aria-labelledby={titleId}
        onClick={(event) => event.stopPropagation()}
      >
        <form
          noValidate
          onSubmit={(event) => {
            event.preventDefault();
            submit();
          }}
        >
          <h2 id={titleId}>Tạo phiếu nhập</h2>
          <p className="field-hint">
            Phiếu được lưu ở trạng thái nháp. Tồn kho và giá vốn chỉ thay đổi khi bấm Ghi sổ.
          </p>

          <div className="receipt-lines">
            {lines.map((line, index) => (
              <fieldset className="receipt-line" key={index}>
                <legend className="sr-only">Dòng {index + 1}</legend>

                <label className="form-field">
                  <span>Nguyên liệu</span>
                  <select
                    value={line.ingredientId}
                    onChange={(event) => setLine(index, { ingredientId: event.target.value })}
                    aria-invalid={errors[index]?.ingredientId !== undefined}
                  >
                    {ingredients.map((item) => (
                      <option key={item.id} value={item.id}>
                        {item.name}
                      </option>
                    ))}
                  </select>
                  {errors[index]?.ingredientId === undefined ? null : (
                    <small className="field-error">{errors[index]?.ingredientId}</small>
                  )}
                </label>

                <label className="form-field">
                  <span>Số lượng</span>
                  <input
                    inputMode="decimal"
                    value={line.quantity}
                    onChange={(event) => setLine(index, { quantity: event.target.value })}
                    aria-invalid={errors[index]?.quantity !== undefined}
                    placeholder="5"
                  />
                  {errors[index]?.quantity === undefined ? null : (
                    <small className="field-error">{errors[index]?.quantity}</small>
                  )}
                </label>

                <label className="form-field">
                  <span>Đơn vị</span>
                  <select
                    value={line.unitId}
                    onChange={(event) => setLine(index, { unitId: event.target.value })}
                    aria-invalid={errors[index]?.unitId !== undefined}
                  >
                    {units.map((unit) => (
                      <option key={unit.id} value={unit.id}>
                        {unit.code}
                      </option>
                    ))}
                  </select>
                </label>

                <label className="form-field">
                  <span>Đơn giá</span>
                  <input
                    inputMode="decimal"
                    value={line.unitPrice}
                    onChange={(event) => setLine(index, { unitPrice: event.target.value })}
                    aria-invalid={errors[index]?.unitPrice !== undefined}
                    placeholder="100000"
                  />
                  {errors[index]?.unitPrice === undefined ? null : (
                    <small className="field-error">{errors[index]?.unitPrice}</small>
                  )}
                </label>

                <button
                  type="button"
                  className="receipt-line-remove"
                  // A receipt with no lines moves no stock, so the last row
                  // cannot be removed.
                  disabled={lines.length === 1}
                  aria-label={`Xoá dòng ${index + 1}`}
                  onClick={() => setLines((current) => current.filter((_, p) => p !== index))}
                >
                  <IconXCircle size={16} />
                </button>
              </fieldset>
            ))}
          </div>

          <button
            type="button"
            className="btn"
            onClick={() => setLines((current) => [...current, emptyLine(ingredients, units)])}
          >
            <IconPlus size={14} /> Thêm dòng
          </button>

          <div className="form-row">
            <label className="form-field">
              <span>Chi phí vận chuyển</span>
              <input
                inputMode="numeric"
                value={shipping}
                onChange={(event) => setShipping(event.target.value)}
                placeholder="0"
              />
              <small className="field-hint">Phân bổ cho các dòng theo tỷ lệ khi ghi sổ.</small>
            </label>
            <label className="form-field">
              <span>Ghi chú</span>
              <input value={note} onChange={(event) => setNote(event.target.value)} />
            </label>
          </div>

          <p className="receipt-total">
            Tạm tính: <strong>{moneyFromString(String(Math.round(preview)))}</strong>
            {shippingAmount > 0 ? (
              <>
                {' + vận chuyển '}
                <strong>{moneyFromString(String(shippingAmount))}</strong>
              </>
            ) : null}
            {/* Said out loud, because the number above is a convenience and
                the server's answer is the one that counts. */}
            <small>Máy chủ tính lại tổng từ các dòng khi lưu.</small>
          </p>

          {formError === '' ? null : <p className="field-error">{formError}</p>}

          <div className="modal-actions">
            <button type="button" className="btn" onClick={onCancel}>
              Đóng
            </button>
            <button
              type="submit"
              className="btn btn-primary"
              disabled={busy || ingredients.length === 0}
            >
              {busy ? 'Đang lưu…' : 'Lưu nháp'}
            </button>
          </div>
        </form>
      </div>
    </div>
  );
}
