/**
 * The arithmetic behind the inventory screens, kept out of the components.
 *
 * Everything here derives from what the API already sent. Nothing is
 * invented, nothing is typed in, and none of it is a second source for a
 * figure the server owns - the point of putting it in one file is that the
 * same derivation cannot drift between the overview and the ledger.
 *
 * Money is whole dong, so a JS number holds it exactly up to 2^53 - about
 * nine thousand billion billion dong. Quantities are NOT handled here: those
 * stay decimal strings end to end (see `numbers.ts` for why).
 */

import { isInbound, type StockBalance, type StockMovement } from './inventory-api';

/** Whole dong, signed by direction: inbound adds to the shelf's value. */
export function signedValue(move: StockMovement): number {
  if (move.total_cost_amount === undefined) {
    return 0;
  }

  // The server stores the magnitude and keeps the direction in the type, so
  // the sign is applied here rather than read off the amount. A movement
  // whose type said "in" while its amount said "out" is unrepresentable.
  const amount = Number.parseInt(move.total_cost_amount, 10);

  return isInbound(move.type) ? amount : -amount;
}

/** What came in, in dong, over the movements given. */
export function inboundValue(movements: readonly StockMovement[]): number {
  return movements
    .filter((move) => isInbound(move.type))
    .reduce((sum, move) => sum + signedValue(move), 0);
}

/** What went out, in dong, as a positive figure. */
export function outboundValue(movements: readonly StockMovement[]): number {
  return -movements
    .filter((move) => !isInbound(move.type))
    .reduce((sum, move) => sum + signedValue(move), 0);
}

/** The total the shelf is worth right now, from the balances. */
export function shelfValue(balances: readonly StockBalance[]): number {
  return balances.reduce(
    (sum, row) =>
      sum + (row.value_amount === undefined ? 0 : Number.parseInt(row.value_amount, 10)),
    0,
  );
}

/**
 * What the shelf was worth after each of the last few movements.
 *
 * Read backwards from today: today's total minus the newest movement's value
 * is what the shelf held before it, and so on. That is a real reconstruction
 * rather than a drawn curve, and it is exact because every movement carries
 * the amount it was itself valued at - an inbound at what was paid, an
 * outbound at the average it was held at.
 *
 * Returned oldest-first, so the series reads left to right. Null when there
 * is nothing to reconstruct from, which the caller shows as a note rather
 * than as a flat line that would look like a quiet week.
 *
 * @param movements newest first, as the API returns them
 */
export function valueHistory(
  movements: readonly StockMovement[],
  currentValue: number,
  steps = 8,
): readonly number[] | null {
  const window = movements.slice(0, steps);

  if (window.length < 2) {
    return null;
  }

  const series = [currentValue];

  for (const move of window) {
    series.unshift((series[0] ?? 0) - signedValue(move));
  }

  return series;
}

export interface Slice {
  readonly label: string;
  readonly value: number;
  readonly share: number;
}

/**
 * Where the money on the shelf is sitting, biggest first.
 *
 * The delivered design groups this by ingredient category. There is an
 * `ingredient_categories` table but no endpoint and no rows, so the slices
 * are per ingredient instead - the same question answered one level finer,
 * rather than a chart of empty groups.
 *
 * Everything past `top` is folded into one "Khác" slice, because a donut
 * with twenty segments answers nothing.
 */
export function composition(balances: readonly StockBalance[], top = 5): readonly Slice[] {
  const ranked = balances
    .filter((row) => row.value_amount !== undefined)
    .map((row) => ({
      label: row.ingredient_name,
      value: Number.parseInt(row.value_amount ?? '0', 10),
    }))
    .filter((row) => row.value > 0)
    .sort((a, b) => b.value - a.value);

  const total = ranked.reduce((sum, row) => sum + row.value, 0);

  if (total === 0) {
    return [];
  }

  const head = ranked.slice(0, top);
  const rest = ranked.slice(top).reduce((sum, row) => sum + row.value, 0);
  const slices = rest > 0 ? [...head, { label: 'Khác', value: rest }] : head;

  return slices.map((row) => ({ ...row, share: (row.value / total) * 100 }));
}

/**
 * Which ingredients the kitchen consumes most of, by value issued.
 *
 * Only outbound movements count: this is what the shop spends, not what it
 * holds. Nothing appears until something has actually been issued, so a shop
 * that has only ever received stock sees an empty panel rather than a ranking
 * of its purchases dressed up as consumption.
 */
export function consumptionRanks(movements: readonly StockMovement[], top = 5): readonly Slice[] {
  const byIngredient = new Map<string, number>();

  for (const move of movements) {
    if (isInbound(move.type)) {
      continue;
    }

    const value = -signedValue(move);

    if (value > 0) {
      byIngredient.set(move.ingredient_name, (byIngredient.get(move.ingredient_name) ?? 0) + value);
    }
  }

  const ranked = [...byIngredient.entries()]
    .map(([label, value]) => ({ label, value }))
    .sort((a, b) => b.value - a.value)
    .slice(0, top);

  const highest = ranked[0]?.value ?? 0;

  // Share is relative to the biggest bar, not to the total: the panel ranks
  // ingredients against each other, and bars scaled to a total nobody shows
  // would all be short and indistinguishable.
  return ranked.map((row) => ({ ...row, share: highest > 0 ? (row.value / highest) * 100 : 0 }));
}

/**
 * How full an ingredient is, against twice its own minimum.
 *
 * Twice the minimum stands in for "comfortably stocked" because the shop has
 * not been asked for a target level - `max_stock` exists on the ingredient
 * but is not set anywhere yet. So the bar is a hint about headroom, which is
 * why the status word beside it, not the bar, carries the meaning.
 *
 * Null when there is no minimum: with no threshold there is nothing to be a
 * proportion of, and a full bar would read as "plenty".
 */
export function fillAgainstMinimum(quantity: string, minStock: string | null): number | null {
  if (minStock === null) {
    return null;
  }

  const have = Number.parseFloat(quantity);
  const minimum = Number.parseFloat(minStock);

  if (!Number.isFinite(have) || !Number.isFinite(minimum)) {
    return null;
  }

  const ceiling = Math.max(minimum * 2, Number.EPSILON);

  return Math.max(0, Math.min(100, (have / ceiling) * 100));
}

/**
 * The SVG path points for a series, in the viewBox the chart declares.
 *
 * Kept here rather than inline in the component so the one tricky bit - a
 * single-point series would divide by zero - has one home.
 */
export function sparkPoints(
  series: readonly number[],
  box: {
    readonly left: number;
    readonly right: number;
    readonly top: number;
    readonly bottom: number;
  },
  ceiling: number,
): readonly { readonly x: number; readonly y: number }[] {
  const span = Math.max(1, series.length - 1);
  const height = box.bottom - box.top;

  return series.map((value, index) => ({
    x: box.left + (index * (box.right - box.left)) / span,
    y: box.bottom - (Math.max(0, value) / Math.max(1, ceiling)) * height,
  }));
}

/**
 * Hands the browser a CSV of what is on screen.
 *
 * Deliberately built from the rows the screen already has rather than from a
 * new endpoint: the figures are the ones being looked at, including the
 * filter that was applied, and no server work is needed to be truthful about
 * that. A BOM goes first or Excel reads the Vietnamese as mojibake.
 */
export function downloadCsv(filename: string, rows: readonly (readonly string[])[]): void {
  const body = rows
    .map((row) => row.map((cell) => `"${cell.replaceAll('"', '""')}"`).join(','))
    .join('\r\n');

  const url = URL.createObjectURL(new Blob(['﻿' + body], { type: 'text/csv;charset=utf-8' }));
  const anchor = document.createElement('a');

  anchor.href = url;
  anchor.download = filename;
  anchor.click();
  URL.revokeObjectURL(url);
}
