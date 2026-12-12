'use client';

import { useCallback, useEffect, useState } from 'react';

import { useIdentity } from '@/hooks/useIdentity';
import { today, toInputValue, DEFAULT_TIMEZONE } from '@/lib/dashboard-range';
import { storeTimeZone } from '@/lib/dashboard-api';
import {
  deleteExpense,
  loadExpenseCategories,
  loadExpenses,
  saveExpense,
  type Expense,
  type ExpenseCategory,
  type ExpenseDraft,
} from '@/lib/expenses-api';
import { moneyFromString } from '@/lib/numbers';
import { canSeeFinance } from '@/lib/session-api';

import { useAdminData } from '../AdminDataProvider';
import { ExpenseFormDialog } from '../finance/ExpenseFormDialog';
import { IconPlus } from '../icons';
import { PageHeading } from '../primitives';

/** "2026-12-03" -> "03/12/2026". */
function dayLabel(value: string): string {
  return value.split('-').reverse().join('/');
}

/** First and last day of a "YYYY-MM" month. */
function monthBounds(month: string): readonly [string, string] {
  const [year = 0, index = 1] = month.split('-').map(Number);
  const last = new Date(Date.UTC(year, index, 0)).getUTCDate();

  return [`${month}-01`, `${month}-${String(last).padStart(2, '0')}`];
}

function errorMessage(error: unknown, fallback: string): string {
  return error instanceof Error ? error.message : fallback;
}

/**
 * The expense book: what the shop spends outside the cost of its dishes.
 *
 * This is the other half of the profit figure on the dashboard. Without it the
 * report shows gross profit and calls it what was earned.
 */
export function ExpensesScreen() {
  const identity = useIdentity();
  const allowed = identity !== null && canSeeFinance(identity.role);

  if (identity === null) {
    return null;
  }

  return allowed ? (
    <ExpenseBook />
  ) : (
    <>
      <PageHeading title="Chi phí vận hành" />
      <p className="notice">Chỉ chủ cửa hàng và quản lý được xem chi phí.</p>
    </>
  );
}

function ExpenseBook() {
  const { notify } = useAdminData();
  const [todayValue, setTodayValue] = useState(() => toInputValue(today(DEFAULT_TIMEZONE)));
  const [month, setMonth] = useState(() => todayValue.slice(0, 7));
  const [expenses, setExpenses] = useState<readonly Expense[] | null>(null);
  const [categories, setCategories] = useState<readonly ExpenseCategory[]>([]);
  const [cursor, setCursor] = useState<string | null>(null);
  const [error, setError] = useState('');
  const [dialog, setDialog] = useState<{ readonly editing: Expense | null } | null>(null);
  const [busy, setBusy] = useState(false);
  const [version, setVersion] = useState(0);

  useEffect(() => {
    void storeTimeZone().then((zone) => setTodayValue(toInputValue(today(zone))));
  }, []);

  useEffect(() => {
    const controller = new AbortController();
    const [from, to] = monthBounds(month);

    setError('');
    Promise.all([loadExpenses(from, to, undefined, controller.signal), loadExpenseCategories()])
      .then(([page, headings]) => {
        if (!controller.signal.aborted) {
          setExpenses(page.items);
          setCursor(page.next_cursor);
          setCategories(headings);
        }
      })
      .catch((failure: unknown) => {
        if (!controller.signal.aborted) {
          setExpenses(null);
          setError(errorMessage(failure, 'Không tải được chi phí.'));
        }
      });

    return () => controller.abort();
  }, [month, version]);

  const closeDialog = useCallback(() => setDialog(null), []);
  const reload = (): void => setVersion((value) => value + 1);

  async function loadMore(): Promise<void> {
    if (cursor === null) {
      return;
    }

    const [from, to] = monthBounds(month);

    try {
      const page = await loadExpenses(from, to, cursor);
      setExpenses((current) => [...(current ?? []), ...page.items]);
      setCursor(page.next_cursor);
    } catch (failure) {
      notify(errorMessage(failure, 'Không tải thêm được.'));
    }
  }

  /** Rejects on failure so the dialog can show the server's field messages. */
  async function save(draft: ExpenseDraft): Promise<void> {
    await saveExpense(draft, dialog?.editing?.id);
    notify('Đã lưu khoản chi');
    setDialog(null);
    reload();
  }

  async function remove(expense: Expense): Promise<void> {
    if (!window.confirm(`Xoá khoản chi "${expense.description}"?`)) {
      return;
    }

    setBusy(true);
    try {
      await deleteExpense(expense.id);
      notify('Đã xoá khoản chi');
      reload();
    } catch (failure) {
      notify(errorMessage(failure, 'Không xoá được khoản chi.'));
    } finally {
      setBusy(false);
    }
  }

  // Integer đồng well inside a safe integer for one month of a shop.
  const total = (expenses ?? []).reduce((sum, row) => sum + Number(row.total_amount.amount), 0);

  return (
    <>
      <PageHeading
        title="Chi phí vận hành"
        description="Mặt bằng, lương, điện nước… Tiền mua nguyên liệu đã nằm trong giá vốn món, không ghi lại ở đây."
        actions={
          <button
            type="button"
            className="btn btn-primary"
            onClick={() => setDialog({ editing: null })}
          >
            <IconPlus size={15} /> Thêm khoản chi
          </button>
        }
      />

      <section className="panel">
        <div className="expense-toolbar">
          <label className="form-field">
            <span>Tháng chi</span>
            <input
              type="month"
              value={month}
              onChange={(event) => {
                if (event.target.value !== '') {
                  setExpenses(null);
                  setMonth(event.target.value);
                }
              }}
            />
          </label>
          {expenses === null ? null : (
            <p className="expense-total">
              {cursor === null ? 'Tổng đã chi trong tháng' : 'Tổng các khoản đang hiển thị'}
              <strong>{moneyFromString(String(total))}</strong>
            </p>
          )}
        </div>

        {error !== '' ? (
          <p className="notice" role="alert">
            {error}{' '}
            <button type="button" className="table-action" onClick={reload}>
              Thử lại
            </button>
          </p>
        ) : expenses === null ? (
          <p role="status">Đang tải chi phí…</p>
        ) : (
          <div className="table-wrap">
            <table className="data-table">
              <thead>
                <tr>
                  <th>NGÀY CHI</th>
                  <th>NỘI DUNG</th>
                  <th>NHÓM</th>
                  <th>SỐ TIỀN</th>
                  <th />
                </tr>
              </thead>
              <tbody>
                {expenses.length === 0 ? (
                  <tr>
                    <td colSpan={5} className="empty">
                      Tháng này chưa ghi khoản chi nào
                    </td>
                  </tr>
                ) : (
                  expenses.map((expense) => (
                    <tr key={expense.id}>
                      <td>{dayLabel(expense.incurred_on)}</td>
                      <td>
                        <strong>{expense.description}</strong>
                        {expense.is_allocated &&
                        expense.period_start !== null &&
                        expense.period_end !== null ? (
                          <>
                            <br />
                            <span className="cell-sub">
                              Chia đều {expense.allocation_days} ngày:{' '}
                              {dayLabel(expense.period_start)} – {dayLabel(expense.period_end)}
                            </span>
                          </>
                        ) : null}
                      </td>
                      <td>{expense.category_name ?? 'Chưa phân nhóm'}</td>
                      <td>
                        <strong>{moneyFromString(expense.total_amount.amount)}</strong>
                      </td>
                      <td>
                        <button
                          type="button"
                          className="table-action"
                          onClick={() => setDialog({ editing: expense })}
                        >
                          Sửa
                        </button>{' '}
                        <button
                          type="button"
                          className="table-action danger"
                          disabled={busy}
                          onClick={() => void remove(expense)}
                        >
                          Xoá
                        </button>
                      </td>
                    </tr>
                  ))
                )}
              </tbody>
            </table>
          </div>
        )}

        {cursor === null || expenses === null ? null : (
          <button type="button" className="btn" onClick={() => void loadMore()}>
            Tải thêm
          </button>
        )}
      </section>

      {dialog === null ? null : (
        <ExpenseFormDialog
          editing={dialog.editing}
          categories={categories}
          defaultDay={todayValue}
          onCancel={closeDialog}
          onSave={save}
          onCategoryCreated={(category) => setCategories((current) => [...current, category])}
        />
      )}
    </>
  );
}
