'use client';

import type { StockBalance } from '@/lib/inventory-api';

/**
 * Đủ hàng / Sắp hết / Hết hàng, as the delivered design words them.
 *
 * Derived here from the balance rather than sent by the server, because it
 * is a presentation of two numbers the server already sent - quantity and
 * the shop's own minimum - and a third field would be a second place for
 * those to disagree.
 *
 * The tint never carries the meaning alone: every tag has its word inside it.
 */
export function stockState(row: StockBalance): 'ok' | 'low' | 'out' {
  // A negative shelf counts as out, not as a fourth state: inventory records
  // rather than blocks, so going below zero is still "you cannot serve this".
  if (row.quantity.startsWith('-') || Number.parseFloat(row.quantity) === 0) {
    return 'out';
  }

  return row.is_low ? 'low' : 'ok';
}

const LABELS = {
  ok: 'Đủ hàng',
  low: 'Sắp hết',
  out: 'Hết hàng',
} as const;

export function StatusTag({ row }: { readonly row: StockBalance }) {
  const state = stockState(row);

  return <span className={`stock-tag is-${state}`}>{LABELS[state]}</span>;
}
