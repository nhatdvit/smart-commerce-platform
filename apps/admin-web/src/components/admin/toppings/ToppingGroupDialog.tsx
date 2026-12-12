'use client';

import { useEffect, useId, useState } from 'react';

import { ApiError } from '@/lib/api-client';
import type { ToppingGroup, ToppingGroupDraft } from '@/lib/modifiers-api';

interface Row {
  readonly key: string;
  readonly id: string | null;
  name: string;
  price: string;
  cost: string;
  isAvailable: boolean;
}

const WHOLE_DONG = /^\d{1,9}$/;

function emptyRow(): Row {
  return { key: crypto.randomUUID(), id: null, name: '', price: '0', cost: '', isAvailable: true };
}

export function ToppingGroupDialog({
  editing,
  onCancel,
  onSave,
}: {
  readonly editing: ToppingGroup | null;
  readonly onCancel: () => void;
  readonly onSave: (draft: ToppingGroupDraft) => Promise<void>;
}) {
  const titleId = useId();
  const [name, setName] = useState(editing?.name ?? '');
  const [helpText, setHelpText] = useState(editing?.helpText ?? '');
  const [required, setRequired] = useState((editing?.minSelect ?? 0) > 0);
  const [min, setMin] = useState(String(Math.max(editing?.minSelect ?? 1, 1)));
  const [max, setMax] = useState(
    editing === null || editing.maxSelect === null ? '' : String(editing.maxSelect),
  );
  const [active, setActive] = useState(editing?.status !== 'DRAFT');
  const [rows, setRows] = useState<readonly Row[]>(() =>
    editing === null
      ? [emptyRow()]
      : editing.options.map((option) => ({
          key: option.id ?? crypto.randomUUID(),
          id: option.id,
          name: option.name,
          price: String(option.priceDelta),
          cost: typeof option.costPrice === 'number' ? String(option.costPrice) : '',
          isAvailable: option.isAvailable,
        })),
  );
  // A viewer without the cost permission gets no cost at all; the form then
  // neither shows nor sends it, so a save cannot wipe what it could not read.
  const showCost = editing === null || editing.options.some((o) => o.costPrice !== undefined);
  const [failure, setFailure] = useState('');
  const [saving, setSaving] = useState(false);

  useEffect(() => {
    function onKey(event: KeyboardEvent): void {
      if (event.key === 'Escape') {
        onCancel();
      }
    }
    window.addEventListener('keydown', onKey);

    return () => window.removeEventListener('keydown', onKey);
  }, [onCancel]);

  function change(key: string, patch: Partial<Row>): void {
    setRows((current) => current.map((row) => (row.key === key ? { ...row, ...patch } : row)));
  }

  function problem(): string {
    if (name.trim() === '') return 'Vui lòng nhập tên nhóm.';
    if (rows.length === 0) return 'Nhóm cần ít nhất một lựa chọn.';
    if (rows.some((row) => row.name.trim() === '')) return 'Mỗi lựa chọn cần có tên.';
    if (rows.some((row) => !WHOLE_DONG.test(row.price.trim()))) {
      return 'Giá thêm phải là số nguyên đồng, không âm.';
    }
    if (rows.some((row) => row.cost.trim() !== '' && !WHOLE_DONG.test(row.cost.trim()))) {
      return 'Giá vốn phải là số nguyên đồng, không âm.';
    }
    const least = required ? Number(min) : 0;
    if (required && (!/^\d+$/.test(min) || least < 1 || least > rows.length)) {
      return `Số lựa chọn tối thiểu phải từ 1 đến ${rows.length}.`;
    }
    if (max !== '' && (!/^\d+$/.test(max) || Number(max) < Math.max(least, 1))) {
      return 'Số tối đa phải từ 1 và không nhỏ hơn số tối thiểu.';
    }

    return '';
  }

  async function submit(): Promise<void> {
    const found = problem();
    if (found !== '') {
      setFailure(found);

      return;
    }
    setSaving(true);
    setFailure('');
    try {
      await onSave({
        name: name.trim(),
        helpText: helpText.trim() === '' ? null : helpText.trim(),
        minSelect: required ? Number(min) : 0,
        maxSelect: max === '' ? null : Number(max),
        status: active ? 'ACTIVE' : 'DRAFT',
        options: rows.map((row) => ({
          id: row.id,
          name: row.name.trim(),
          priceDelta: Number(row.price),
          ...(showCost ? { costPrice: row.cost.trim() === '' ? null : Number(row.cost) } : {}),
          isAvailable: row.isAvailable,
        })),
      });
    } catch (error) {
      const fields = error instanceof ApiError ? Object.values(error.fieldErrors()) : [];
      setFailure(
        fields[0] ?? (error instanceof Error ? error.message : 'Không lưu được nhóm topping.'),
      );
      setSaving(false);
    }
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
            void submit();
          }}
        >
          <h2 id={titleId}>{editing === null ? 'Tạo nhóm topping' : 'Sửa nhóm topping'}</h2>

          <div className="modal-body">
            <label className="form-field">
              <span>Tên nhóm</span>
              <input
                autoFocus
                maxLength={120}
                placeholder="VD: Topping, Nhân bánh, Mức đá"
                value={name}
                onChange={(event) => setName(event.target.value)}
              />
            </label>

            <label className="form-field">
              <span>Gợi ý cho khách (không bắt buộc)</span>
              <input
                maxLength={160}
                value={helpText}
                onChange={(event) => setHelpText(event.target.value)}
              />
            </label>

            <label className="topping-check">
              <input
                type="checkbox"
                checked={required}
                onChange={(event) => setRequired(event.target.checked)}
              />
              Bắt buộc khách phải chọn
            </label>

            <div className="form-row">
              {required ? (
                <label className="form-field">
                  <span>Chọn ít nhất</span>
                  <input inputMode="numeric" value={min} onChange={(e) => setMin(e.target.value)} />
                </label>
              ) : null}
              <label className="form-field">
                <span>Chọn tối đa (trống = không giới hạn)</span>
                <input inputMode="numeric" value={max} onChange={(e) => setMax(e.target.value)} />
              </label>
            </div>

            <fieldset className="topping-rows">
              <legend>Các lựa chọn</legend>
              {rows.map((row, index) => (
                <div className="topping-row" key={row.key}>
                  <input
                    aria-label={`Tên lựa chọn ${index + 1}`}
                    maxLength={120}
                    placeholder="VD: Thêm trứng"
                    value={row.name}
                    onChange={(event) => change(row.key, { name: event.target.value })}
                  />
                  <input
                    aria-label={`Giá thêm của lựa chọn ${index + 1}`}
                    inputMode="numeric"
                    placeholder="Giá thêm"
                    value={row.price}
                    onChange={(event) => change(row.key, { price: event.target.value })}
                  />
                  {showCost ? (
                    <input
                      aria-label={`Giá vốn của lựa chọn ${index + 1}`}
                      inputMode="numeric"
                      placeholder="Giá vốn"
                      value={row.cost}
                      onChange={(event) => change(row.key, { cost: event.target.value })}
                    />
                  ) : null}
                  <label className="topping-check">
                    <input
                      type="checkbox"
                      checked={row.isAvailable}
                      onChange={(event) => change(row.key, { isAvailable: event.target.checked })}
                    />
                    Còn
                  </label>
                  <button
                    type="button"
                    className="btn"
                    aria-label={`Xóa lựa chọn ${index + 1}`}
                    disabled={rows.length === 1}
                    onClick={() => setRows((current) => current.filter((r) => r.key !== row.key))}
                  >
                    ✕
                  </button>
                </div>
              ))}
              <button
                type="button"
                className="btn"
                onClick={() => setRows((current) => [...current, emptyRow()])}
              >
                + Thêm lựa chọn
              </button>
            </fieldset>

            <label className="topping-check">
              <input
                type="checkbox"
                checked={active}
                onChange={(event) => setActive(event.target.checked)}
              />
              Hiện cho khách
            </label>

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
