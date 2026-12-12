'use client';

import { useEffect, useId, useState, type ReactNode } from 'react';

import { ApiError } from '@/lib/api-client';
import {
  createExpenseCategory,
  type Expense,
  type ExpenseCategory,
  type ExpenseDraft,
} from '@/lib/expenses-api';

const NEW_CATEGORY = 'new';

interface Values {
  description: string;
  amount: string;
  incurredOn: string;
  categoryId: string;
  categoryName: string;
  spread: boolean;
  periodStart: string;
  periodEnd: string;
  note: string;
}

/** Keyed by the API's field names, so a 422 lands under the right input. */
type Errors = Partial<Record<string, string>>;

function initial(editing: Expense | null, defaultDay: string): Values {
  return {
    description: editing?.description ?? '',
    amount: editing?.total_amount.amount ?? '',
    incurredOn: editing?.incurred_on ?? defaultDay,
    categoryId: editing?.category_id ?? '',
    categoryName: '',
    spread: editing !== null && editing.period_start !== null,
    periodStart: editing?.period_start ?? '',
    periodEnd: editing?.period_end ?? '',
    note: editing?.note ?? '',
  };
}

export function ExpenseFormDialog({
  editing,
  categories,
  defaultDay,
  onCancel,
  onSave,
  onCategoryCreated,
}: {
  readonly editing: Expense | null;
  readonly categories: readonly ExpenseCategory[];
  readonly defaultDay: string;
  readonly onCancel: () => void;
  readonly onSave: (draft: ExpenseDraft) => Promise<void>;
  readonly onCategoryCreated: (category: ExpenseCategory) => void;
}) {
  const [values, setValues] = useState<Values>(() => initial(editing, defaultDay));
  const [errors, setErrors] = useState<Errors>({});
  const [failure, setFailure] = useState('');
  const [saving, setSaving] = useState(false);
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

  function set<K extends keyof Values>(key: K, value: Values[K]): void {
    setValues((current) => ({ ...current, [key]: value }));
    setErrors({});
  }

  /** Ticking the box proposes the whole month the money was paid in. */
  function toggleSpread(spread: boolean): void {
    const [year = 0, month = 1] = values.incurredOn.split('-').map(Number);
    const prefix = values.incurredOn.slice(0, 7);
    const last = new Date(Date.UTC(year, month, 0)).getUTCDate();

    setValues((current) => ({
      ...current,
      spread,
      periodStart: current.periodStart || (prefix === '' ? '' : `${prefix}-01`),
      periodEnd: current.periodEnd || (prefix === '' ? '' : `${prefix}-${last}`),
    }));
    setErrors({});
  }

  function validate(): Errors {
    const found: Errors = {};

    if (values.description.trim() === '') {
      found.description = 'Vui lòng nhập nội dung khoản chi.';
    }

    if (!/^\d{1,11}$/.test(values.amount.trim()) || Number(values.amount) <= 0) {
      found.total_amount = 'Số tiền phải là số nguyên đồng, lớn hơn 0.';
    }

    if (values.incurredOn === '') {
      found.incurred_on = 'Vui lòng chọn ngày chi.';
    }

    if (values.categoryId === NEW_CATEGORY && values.categoryName.trim() === '') {
      found.name = 'Vui lòng nhập tên nhóm chi phí.';
    }

    if (values.spread) {
      if (values.periodStart === '') {
        found.period_start = 'Vui lòng nhập ngày bắt đầu.';
      }

      if (values.periodEnd === '' || values.periodEnd < values.periodStart) {
        found.period_end = 'Ngày kết thúc phải từ ngày bắt đầu trở đi.';
      }
    }

    return found;
  }

  async function submit(): Promise<void> {
    const found = validate();

    if (Object.keys(found).length > 0) {
      setErrors(found);

      return;
    }

    setSaving(true);
    setFailure('');

    try {
      let categoryId = values.categoryId;

      if (categoryId === NEW_CATEGORY) {
        const created = await createExpenseCategory(values.categoryName.trim());
        categoryId = created.id;
        // Selected at once: a retry after a failed save must not create it twice.
        onCategoryCreated(created);
        setValues((current) => ({ ...current, categoryId: created.id }));
      }

      await onSave({
        category_id: categoryId === '' ? null : categoryId,
        description: values.description.trim(),
        total_amount: values.amount.trim(),
        incurred_on: values.incurredOn,
        period_start: values.spread ? values.periodStart : null,
        period_end: values.spread ? values.periodEnd : null,
        note: values.note.trim() === '' ? null : values.note.trim(),
      });
    } catch (error) {
      setErrors(error instanceof ApiError ? error.fieldErrors() : {});
      setFailure(error instanceof Error ? error.message : 'Không lưu được khoản chi.');
      setSaving(false);
    }
  }

  // An archived heading stays pickable only on the expense already filed there.
  const choices = categories.filter(
    (category) => category.status === 'ACTIVE' || category.id === editing?.category_id,
  );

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
            void submit();
          }}
        >
          <h2 id={titleId}>{editing === null ? 'Thêm khoản chi' : 'Sửa khoản chi'}</h2>

          {/* The fields scroll, the title and the buttons stay put, so the
              save button is reachable on a phone. */}
          <div className="modal-body">
            <Field label="Nội dung" error={errors.description}>
              <input
                autoFocus
                maxLength={200}
                placeholder="VD: Tiền thuê mặt bằng tháng 12"
                value={values.description}
                onChange={(event) => set('description', event.target.value)}
              />
            </Field>

            <div className="form-row">
              <Field label="Số tiền (VND)" error={errors.total_amount}>
                <input
                  inputMode="numeric"
                  placeholder="5000000"
                  value={values.amount}
                  onChange={(event) => set('amount', event.target.value)}
                />
              </Field>
              <Field label="Ngày chi" error={errors.incurred_on}>
                <input
                  type="date"
                  value={values.incurredOn}
                  onChange={(event) => set('incurredOn', event.target.value)}
                />
              </Field>
            </div>

            <Field label="Nhóm chi phí" error={errors.category_id}>
              <select
                value={values.categoryId}
                onChange={(event) => set('categoryId', event.target.value)}
              >
                <option value="">Chưa phân nhóm</option>
                {choices.map((category) => (
                  <option key={category.id} value={category.id}>
                    {category.name}
                  </option>
                ))}
                <option value={NEW_CATEGORY}>+ Tạo nhóm mới…</option>
              </select>
            </Field>

            {values.categoryId !== NEW_CATEGORY ? null : (
              <Field label="Tên nhóm mới" error={errors.name}>
                <input
                  maxLength={120}
                  value={values.categoryName}
                  onChange={(event) => set('categoryName', event.target.value)}
                />
              </Field>
            )}

            <label className="expense-check">
              <input
                type="checkbox"
                checked={values.spread}
                onChange={(event) => toggleSpread(event.target.checked)}
              />
              Chia đều cho nhiều ngày (tiền thuê, lương tháng…)
            </label>

            {!values.spread ? null : (
              <div className="form-row">
                <Field label="Từ ngày" error={errors.period_start}>
                  <input
                    type="date"
                    value={values.periodStart}
                    onChange={(event) => set('periodStart', event.target.value)}
                  />
                </Field>
                <Field label="Đến ngày" error={errors.period_end}>
                  <input
                    type="date"
                    value={values.periodEnd}
                    onChange={(event) => set('periodEnd', event.target.value)}
                  />
                </Field>
              </div>
            )}

            <Field label="Ghi chú" error={errors.note}>
              <input
                maxLength={1000}
                value={values.note}
                onChange={(event) => set('note', event.target.value)}
              />
            </Field>

            {failure === '' ? null : (
              <p className="field-error" role="alert">
                {failure}
              </p>
            )}
          </div>

          <div className="modal-actions">
            <button type="button" className="btn" onClick={onCancel}>
              Đóng
            </button>
            <button type="submit" className="btn btn-primary" disabled={saving}>
              {saving ? 'Đang lưu…' : 'Lưu'}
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
  children,
}: {
  readonly label: string;
  readonly error?: string;
  readonly children: ReactNode;
}) {
  return (
    <label className="form-field">
      <span>{label}</span>
      {children}
      {error === undefined ? null : <small className="field-error">{error}</small>}
    </label>
  );
}
