/**
 * Lãi hay lỗ for one window: `GET /admin/reports/profit`.
 *
 * The server does all of the arithmetic. What is decided here is only which of
 * its figures may be headlined, because that depends on how much of the cost of
 * goods is actually known: a profit computed while dishes have no recorded cost
 * looks exact and overstates what the shop earned.
 */

import { api } from './api-client';

interface Money {
  readonly amount: string;
  readonly currency: string;
}

export interface ProfitReport {
  readonly range: { readonly first_day: string; readonly last_day: string };
  readonly revenue: Money;
  readonly order_count: number;
  readonly cogs: Money;
  readonly gross_profit: Money;
  readonly gross_margin_ratio: number | null;
  readonly expenses: {
    readonly total: Money;
    readonly uncategorised: Money;
    readonly record_count: number;
    readonly allocated_record_count: number;
    readonly by_category: readonly {
      readonly category_id: string;
      readonly name: string;
      readonly amount: Money;
    }[];
  };
  readonly net_profit: Money;
  readonly net_margin_ratio: number | null;
  readonly is_profitable: boolean | null;
  readonly estimate: {
    readonly cogs: Money;
    readonly gross_profit: Money;
    readonly net_profit: Money;
  };
  readonly cost_coverage: {
    readonly line_count: number;
    readonly costed_line_count: number;
    readonly uncosted_line_count: number;
    readonly unestimable_line_count: number;
    readonly ratio: number | null;
    readonly is_complete: boolean;
    readonly uncosted_product_names: readonly string[];
  };
  readonly products: readonly ProductProfit[];
}

export interface ProductProfit {
  readonly variant_id: string | null;
  readonly product_name: string;
  readonly variant_name: string;
  readonly quantity: number;
  readonly revenue: Money;
  readonly cogs: Money | null;
  readonly profit: Money | null;
  readonly margin_ratio: number | null;
  readonly cost_is_complete: boolean;
  readonly cost_is_estimated: boolean;
  readonly unknown_quantity: number;
}

export function loadProfitReport(
  fromIso: string,
  toIso: string,
  signal?: AbortSignal,
): Promise<ProfitReport> {
  const query = new URLSearchParams({ from: fromIso, to: toIso });

  return api.get<ProfitReport>(`/admin/reports/profit?${query}`, signal);
}

/**
 * - `exact`: every sold line carries the cost it was sold at.
 * - `estimated`: some lines are valued at today's cost.
 * - `incomplete`: some dishes have no cost at all, so no result can be stated.
 */
export type ProfitCertainty = 'exact' | 'estimated' | 'incomplete';

export type ProfitOutcome = 'profit' | 'loss' | 'even' | 'unknown' | 'idle';

export interface ProfitSummary {
  readonly certainty: ProfitCertainty;
  readonly outcome: ProfitOutcome;
  readonly cogs: string;
  readonly grossProfit: string;
  readonly netProfit: string;
}

export function summariseProfit(report: ProfitReport): ProfitSummary {
  const coverage = report.cost_coverage;
  const certainty: ProfitCertainty = coverage.is_complete
    ? 'exact'
    : coverage.unestimable_line_count === 0
      ? 'estimated'
      : 'incomplete';

  // Beyond exact, the estimate is the closer figure: the snapshot-only one
  // counts every uncosted dish as costing nothing.
  const figures =
    certainty === 'exact'
      ? { cogs: report.cogs, gross: report.gross_profit, net: report.net_profit }
      : {
          cogs: report.estimate.cogs,
          gross: report.estimate.gross_profit,
          net: report.estimate.net_profit,
        };

  const net = Number(figures.net.amount);
  let outcome: ProfitOutcome;

  if (report.is_profitable === null) {
    outcome = 'idle';
  } else if (net < 0) {
    // A loss even before the unknown costs are counted is still a loss.
    outcome = 'loss';
  } else if (certainty === 'incomplete') {
    outcome = 'unknown';
  } else {
    outcome = net === 0 ? 'even' : 'profit';
  }

  return {
    certainty,
    outcome,
    cogs: figures.cogs.amount,
    grossProfit: figures.gross.amount,
    netProfit: figures.net.amount,
  };
}

/** "32,5%", or a dash when there is nothing to take a share of. */
export function formatRatio(value: number | null): string {
  return value === null ? '—' : `${String(Math.round(value * 1000) / 10).replace('.', ',')}%`;
}
