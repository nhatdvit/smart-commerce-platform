/** The shop's operating expenses: `/admin/expenses` and its categories. */

import { api } from './api-client';

export interface Expense {
  readonly id: string;
  readonly category_id: string | null;
  readonly category_name: string | null;
  readonly description: string;
  readonly total_amount: { readonly amount: string; readonly currency: string };
  readonly incurred_on: string;
  readonly period_start: string | null;
  readonly period_end: string | null;
  readonly is_allocated: boolean;
  readonly allocation_days: number;
  readonly note: string | null;
  readonly recorded_by_name: string | null;
}

export interface ExpenseCategory {
  readonly id: string;
  readonly name: string;
  readonly sort_order: number;
  readonly status: 'ACTIVE' | 'ARCHIVED';
}

export interface ExpenseDraft {
  readonly category_id: string | null;
  readonly description: string;
  /** Whole đồng as a string, as the API requires. */
  readonly total_amount: string;
  readonly incurred_on: string;
  readonly period_start: string | null;
  readonly period_end: string | null;
  readonly note: string | null;
}

export interface ExpensePage {
  readonly items: readonly Expense[];
  readonly next_cursor: string | null;
  readonly has_more: boolean;
}

/** Expenses PAID between two civil dates, newest first. */
export function loadExpenses(
  from: string,
  to: string,
  cursor?: string,
  signal?: AbortSignal,
): Promise<ExpensePage> {
  const query = new URLSearchParams({ from, to, limit: '100' });

  if (cursor !== undefined) {
    query.set('cursor', cursor);
  }

  return api.get<ExpensePage>(`/admin/expenses?${query}`, signal);
}

export async function loadExpenseCategories(): Promise<readonly ExpenseCategory[]> {
  return (
    await api.get<{ readonly items: readonly ExpenseCategory[] }>('/admin/expense-categories')
  ).items;
}

export function createExpenseCategory(name: string): Promise<ExpenseCategory> {
  return api.post<ExpenseCategory>('/admin/expense-categories', { name });
}

export function saveExpense(draft: ExpenseDraft, id?: string): Promise<Expense> {
  return id === undefined
    ? api.post<Expense>('/admin/expenses', draft)
    : api.put<Expense>(`/admin/expenses/${id}`, draft);
}

export function deleteExpense(id: string): Promise<void> {
  return api.delete(`/admin/expenses/${id}`);
}
