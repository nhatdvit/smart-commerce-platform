'use client';

import { useEffect, useState } from 'react';

import type { Ingredient, ReceiptDraft, ReceiptLineDraft, Unit } from '@/lib/inventory-api';
import { moneyFromString } from '@/lib/numbers';

import { IconClose, IconPlus } from '../icons';

/**
 * A goods receipt, typed in on the page rather than in a dialog.
 *
 * V5 moves this out of the modal, and it is right to: a delivery of ten
 * lines inside a dialog means a scroll container inside a scroll container,
 * and the running total - the thing being checked against the invoice -
 * scrolls out of sight exactly when it is needed. On the page the total
 * column can stay put while the lines grow.
 *
 * The running total is a courtesy, computed in the browser so the operator
 * can sanity-check the invoice. It is NOT sent: the server recomputes
 * subtotal and total from the lines and rejects a request that supplies
 * them, because a header that disagrees with its own lines is worse than one
 * that is merely absent.
 */

const QUANTITY = /^\d{1,14}(\.\d{1,4})?$/;
const PRICE = /^\d{1,14}(\.\d{1,6})?$/;
const WHOLE_DONG = /^\d{1,12}$/;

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

/** Preview arithmetic only - see the note above about who owns the real total. */
function lineAmount(line: Line): number {
  const amount = Number(line.quantity) * Number(line.unitPrice);

  return Number.isFinite(amount) ? amount : 0;
}

export function ReceiptEntryForm({
  ingredients,
  units,
  busy,
  onSubmit,
}: {
  readonly ingredients: readonly Ingredient[];
  readonly units: readonly Unit[];
  /** Which button is working, so only that one shows its own progress. */
  readonly busy: 'draft' | 'post' | null;
  readonly onSubmit: (draft: ReceiptDraft, commit: boolean) => void;
}) {
  const [lines, setLines] = useState<Line[]>(() => [emptyLine(ingredients, units)]);
  const [discount, setDiscount] = useState('0');
  const [shipping, setShipping] = useState('0');
  const [purchasedAt, setPurchasedAt] = useState('');
  const [note, setNote] = useState('');
  const [errors, setErrors] = useState<LineErrors[]>([]);
  const [formError, setFormError] = useState('');

  // Today, set after hydration rather than in the initial state: these pages
  // are pre-rendered, and a date computed on the server would not match the
  // one computed in a browser in another timezone.
  useEffect(() => {
    const now = new Date();
    const local = new Date(now.getTime() - now.getTimezoneOffset() * 60_000);

    setPurchasedAt(local.toISOString().slice(0, 10));
  }, []);

  // A first line cannot be built until the ingredients have loaded, so it is
  // filled in once they arrive.
  useEffect(() => {
    setLines((current) =>
      current.length === 1 && current[0]?.ingredientId === '' && ingredients.length > 0
        ? [emptyLine(ingredients, units)]
        : current,
    );
  }, [ingredients, units]);

  function setLine(index: number, patch: Partial<Line>): void {
    setLines((current) =>
      current.map((line, position) => (position === index ? { ...line, ...patch } : line)),
    );
    setErrors((current) => current.map((entry, position) => (position === index ? {} : entry)));
  }

  function pickIngredient(index: number, ingredientId: string): void {
    const chosen = ingredients.find((row) => row.id === ingredientId);

    // Changing the ingredient moves the unit with it: a price per kg of beef
    // left on a line that now says "paper boxes" is the kind of error that
    // posts quietly and shows up a week later in the cost report.
    setLine(index, {
      ingredientId,
      unitId: chosen?.purchase_unit_id ?? chosen?.base_unit_id ?? '',
    });
  }

  const subtotal = lines.reduce((sum, line) => sum + lineAmount(line), 0);
  const discountAmount = WHOLE_DONG.test(discount.trim()) ? Number(discount.trim()) : 0;
  const shippingAmount = WHOLE_DONG.test(shipping.trim()) ? Number(shipping.trim()) : 0;
  const grand = subtotal - discountAmount + shippingAmount;
  const filled = lines.filter((line) => line.ingredientId !== '' && line.quantity.trim() !== '');

  function build(commit: boolean): void {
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

    if (!WHOLE_DONG.test(discount.trim()) || !WHOLE_DONG.test(shipping.trim())) {
      setFormError('Chiết khấu và chi phí vận chuyển phải là số nguyên đồng.');

      return;
    }

    // Caught here rather than at the server, which would reject the whole
    // receipt with a CHECK violation: a total below zero is not a receipt.
    if (discountAmount > subtotal) {
      setFormError('Chiết khấu không được lớn hơn tổng tiền hàng.');

      return;
    }

    const items: ReceiptLineDraft[] = lines.map((line) => ({
      ingredient_id: line.ingredientId,
      quantity: line.quantity.trim(),
      unit_id: line.unitId,
      unit_price: line.unitPrice.trim(),
    }));

    setErrors([]);
    setFormError('');
    onSubmit(
      {
        discount_amount: discountAmount,
        shipping_amount: shippingAmount,
        purchased_at: purchasedAt === '' ? null : purchasedAt,
        note: note.trim() === '' ? null : note.trim(),
        items,
      },
      commit,
    );
  }

  return (
    <div className="stock-entry">
      <div className="stock-entry-col">
        <section className="panel" aria-labelledby="receipt-head-heading">
          <h2 id="receipt-head-heading" className="stock-panel-title">
            Thông tin phiếu nhập
          </h2>
          <div className="stock-fields is-two">
            <label className="stock-field">
              Mã phiếu
              {/*
               * V5 shows a generated code here. The server owns it - it is
               * sequential per store and has to be unique - so the field says
               * so instead of displaying a number the receipt will not get.
               */}
              <input type="text" value="Tự sinh khi lưu" readOnly aria-readonly="true" />
            </label>
            <label className="stock-field">
              Ngày nhập
              <input
                type="date"
                value={purchasedAt}
                onChange={(event) => setPurchasedAt(event.target.value)}
              />
            </label>
          </div>
          <div className="stock-fields is-one" style={{ marginTop: 'var(--sp-4)' }}>
            <label className="stock-field">
              Ghi chú
              <input
                type="text"
                placeholder="Nhập nguyên liệu phục vụ sản xuất"
                maxLength={2000}
                value={note}
                onChange={(event) => setNote(event.target.value)}
              />
            </label>
          </div>
          {/*
           * V5 also asks for a supplier and a destination warehouse. Neither
           * is portable: `suppliers` is a table with no endpoint and no rows,
           * so the field would have nothing to pick from, and there is one
           * stock location per store by design - a warehouse selector would
           * be a control with a single option.
           */}
          <p className="stock-subtle">
            Nhà cung cấp và kho nhập chưa có trong hệ thống, sẽ bổ sung khi có danh mục nhà cung
            cấp.
          </p>
        </section>

        <section className="panel" aria-labelledby="receipt-lines-heading">
          <div className="panel-head">
            <h2 id="receipt-lines-heading" className="stock-panel-title">
              Danh sách nguyên liệu
            </h2>
            <button
              type="button"
              className="btn"
              onClick={() => setLines((current) => [...current, emptyLine(ingredients, units)])}
            >
              <IconPlus size={15} /> Thêm nguyên liệu
            </button>
          </div>

          <div className="table-wrap">
            <table className="data-table stock-table stock-entry-table">
              <thead>
                <tr>
                  <th>NGUYÊN LIỆU</th>
                  <th>ĐƠN VỊ NHẬP</th>
                  <th>SỐ LƯỢNG</th>
                  <th>ĐƠN GIÁ</th>
                  <th>THÀNH TIỀN</th>
                  <th />
                </tr>
              </thead>
              <tbody>
                {lines.map((line, index) => {
                  const entry = errors[index] ?? {};

                  return (
                    <tr key={index}>
                      <td>
                        <select
                          aria-label={`Nguyên liệu dòng ${index + 1}`}
                          aria-invalid={entry.ingredientId !== undefined}
                          value={line.ingredientId}
                          onChange={(event) => pickIngredient(index, event.target.value)}
                        >
                          <option value="">— Chọn nguyên liệu —</option>
                          {ingredients.map((row) => (
                            <option key={row.id} value={row.id}>
                              {row.name}
                            </option>
                          ))}
                        </select>
                        {entry.ingredientId === undefined ? null : (
                          <small className="field-error">{entry.ingredientId}</small>
                        )}
                      </td>
                      <td>
                        <select
                          aria-label={`Đơn vị nhập dòng ${index + 1}`}
                          aria-invalid={entry.unitId !== undefined}
                          value={line.unitId}
                          onChange={(event) => setLine(index, { unitId: event.target.value })}
                        >
                          <option value="">—</option>
                          {units.map((unit) => (
                            <option key={unit.id} value={unit.id}>
                              {unit.code}
                            </option>
                          ))}
                        </select>
                        {entry.unitId === undefined ? null : (
                          <small className="field-error">{entry.unitId}</small>
                        )}
                      </td>
                      <td>
                        <input
                          className="is-figure"
                          type="text"
                          inputMode="decimal"
                          aria-label={`Số lượng dòng ${index + 1}`}
                          aria-invalid={entry.quantity !== undefined}
                          value={line.quantity}
                          onChange={(event) => setLine(index, { quantity: event.target.value })}
                        />
                        {entry.quantity === undefined ? null : (
                          <small className="field-error">{entry.quantity}</small>
                        )}
                      </td>
                      <td>
                        <input
                          className="is-figure"
                          type="text"
                          inputMode="decimal"
                          aria-label={`Đơn giá dòng ${index + 1}`}
                          aria-invalid={entry.unitPrice !== undefined}
                          value={line.unitPrice}
                          onChange={(event) => setLine(index, { unitPrice: event.target.value })}
                        />
                        {entry.unitPrice === undefined ? null : (
                          <small className="field-error">{entry.unitPrice}</small>
                        )}
                      </td>
                      <td className="num">{moneyFromString(lineAmount(line).toFixed(0))}</td>
                      <td>
                        <button
                          type="button"
                          className="receipt-line-remove"
                          aria-label={`Xoá dòng ${index + 1}`}
                          disabled={lines.length === 1}
                          onClick={() =>
                            setLines((current) =>
                              current.filter((_, position) => position !== index),
                            )
                          }
                        >
                          <IconClose size={14} />
                        </button>
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>
        </section>
      </div>

      <div className="stock-entry-col stock-entry-side">
        <section className="panel" aria-labelledby="receipt-total-heading">
          <h2 id="receipt-total-heading" className="stock-panel-title">
            Tổng giá trị nhập kho
          </h2>
          <div className="stock-total-row">
            Tổng tiền hàng <b>{moneyFromString(subtotal.toFixed(0))}</b>
          </div>
          <div className="stock-fields is-one">
            <label className="stock-field">
              Chiết khấu (đ)
              <input
                className="is-figure"
                type="text"
                inputMode="numeric"
                value={discount}
                onChange={(event) => setDiscount(event.target.value)}
              />
              {/*
               * The two notes are deliberately parallel: freight is added to
               * the cost of the goods and a discount is taken off it, both
               * spread across the lines in proportion when the receipt is
               * posted. Together they say why the landed cost of a line is
               * not simply its invoice line.
               */}
              <small className="stock-field-note">
                Trừ vào giá vốn, phân bổ theo giá trị từng dòng khi ghi sổ.
              </small>
            </label>
            <label className="stock-field">
              Chi phí vận chuyển (đ)
              <input
                className="is-figure"
                type="text"
                inputMode="numeric"
                value={shipping}
                onChange={(event) => setShipping(event.target.value)}
              />
              <small className="stock-field-note">
                Cộng vào giá vốn, phân bổ theo giá trị từng dòng khi ghi sổ.
              </small>
            </label>
          </div>
          <div className="stock-totalbox">
            <span>Tổng thanh toán</span>
            <strong>{moneyFromString(grand.toFixed(0))}</strong>
          </div>
        </section>

        <section className="panel stock-check" aria-labelledby="receipt-check-heading">
          <h2 id="receipt-check-heading" className="stock-panel-title">
            Kiểm tra &amp; xác nhận
          </h2>
          <p aria-live="polite">
            {filled.length === 0
              ? 'Thêm nguyên liệu để bắt đầu'
              : `${filled.length} nguyên liệu trong phiếu`}
          </p>
          <p>Kiểm tra số lượng và đơn giá trước khi ghi sổ.</p>
          {/*
           * The two steps are the point, not a formality: creating the
           * receipt records what the invoice said, and posting it is what
           * moves stock and recalculates cost. A posted receipt is never
           * edited afterwards.
           */}
          <p>
            <strong>Ghi nhận nhập kho</strong> sẽ cập nhật tồn kho và giá vốn bình quân ngay. Phiếu
            đã ghi sổ không sửa được.
          </p>
          {formError === '' ? null : (
            <p className="stock-form-error" role="alert">
              {formError}
            </p>
          )}
        </section>

        <section className="panel">
          <div className="stock-entry-actions">
            <button
              type="button"
              className="btn"
              disabled={busy !== null}
              onClick={() => build(false)}
            >
              {busy === 'draft' ? 'Đang lưu…' : 'Lưu nháp'}
            </button>
            <button
              type="button"
              className="btn btn-primary"
              disabled={busy !== null}
              onClick={() => build(true)}
            >
              {busy === 'post' ? 'Đang ghi sổ…' : 'Ghi nhận nhập kho'}
            </button>
          </div>
        </section>
      </div>
    </div>
  );
}
