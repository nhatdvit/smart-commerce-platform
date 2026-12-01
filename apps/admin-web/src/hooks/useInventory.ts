'use client';

import { useCallback, useEffect, useRef, useState } from 'react';

import { useAdminData } from '@/components/admin/AdminDataProvider';
import { ApiError } from '@/lib/api-client';
import {
  loadBalances,
  loadIngredients,
  loadMovements,
  loadReceipts,
  loadUnits,
  type Ingredient,
  type PurchaseReceipt,
  type StockBalance,
  type StockMovement,
  type Unit,
} from '@/lib/inventory-api';

/**
 * Inventory data, deliberately outside `AdminDataProvider`.
 *
 * That provider is 1.700 lines holding every domain in one context, and its
 * `value` is rebuilt whenever any slice changes - including on the five-second
 * order poll, which means every consumer of the context re-renders every five
 * seconds whatever screen is open. Adding six more domains to it would make
 * that worse for every screen in the app, not only these.
 *
 * So these screens follow the escape hatch the dashboard already had to use
 * (`useDashboardMetrics`): a self-contained hook with its own loading and
 * error state, which unmounts cleanly and re-renders nobody else. The session
 * still comes from the provider, because knowing whether anyone is signed in
 * is genuinely shared.
 */

type Status = 'loading' | 'ready' | 'error';

interface AsyncState<T> {
  readonly data: T | null;
  readonly status: Status;
  readonly error: string;
  readonly reload: () => void;
}

/**
 * One fetch, tied to the session and to the component's life.
 *
 * `reload` bumps a counter rather than calling the loader directly, so a
 * retry goes through exactly the same path as the first attempt - including
 * the abort handling, which a direct call would skip.
 *
 * What varies is passed as a STRING key, not an array. An array literal is a
 * fresh reference on every render, so putting one in the dependency list
 * re-runs the effect, which sets state, which renders again: a fetch loop
 * that only shows itself as a wall of 429s once a rate limiter catches it.
 */
function useAsync<T>(load: (signal: AbortSignal) => Promise<T>, key: string): AsyncState<T> {
  const { session } = useAdminData();
  const [data, setData] = useState<T | null>(null);
  const [status, setStatus] = useState<Status>('loading');
  const [error, setError] = useState('');
  const [attempt, setAttempt] = useState(0);

  // Kept in a ref so a caller passing an inline arrow does not restart the
  // fetch on every render.
  const loader = useRef(load);
  loader.current = load;

  useEffect(() => {
    if (session !== 'signed-in') {
      return;
    }

    const controller = new AbortController();
    setStatus('loading');

    loader
      .current(controller.signal)
      .then((result) => {
        if (!controller.signal.aborted) {
          setData(result);
          setError('');
          setStatus('ready');
        }
      })
      .catch((cause: unknown) => {
        // An aborted read is a screen that moved on, not a failure worth
        // showing anyone.
        if (controller.signal.aborted) {
          return;
        }

        setError(
          cause instanceof ApiError
            ? (cause.body?.message ?? 'Không tải được dữ liệu kho.')
            : 'Không tải được dữ liệu kho.',
        );
        setStatus('error');
      });

    return () => controller.abort();
  }, [session, attempt, key]);

  const reload = useCallback(() => setAttempt((value) => value + 1), []);

  return { data, status, error, reload };
}

export interface OverviewData {
  readonly balances: readonly StockBalance[];
  readonly movements: readonly StockMovement[];
}

export function useStockOverview(): AsyncState<OverviewData> {
  return useAsync<OverviewData>(
    async (signal) => ({
      // Both at once: the overview shows the shelf and what last happened to
      // it, and two sequential round trips would show them a beat apart.
      balances: await loadBalances(signal),
      movements: await loadMovements(undefined, signal),
    }),
    'overview',
  );
}

export interface IngredientsData {
  readonly ingredients: readonly Ingredient[];
  readonly units: readonly Unit[];
}

export function useIngredients(): AsyncState<IngredientsData> {
  return useAsync<IngredientsData>(
    async (signal) => ({
      ingredients: await loadIngredients(signal),
      units: await loadUnits(signal),
    }),
    'ingredients',
  );
}

export interface ReceiptsData {
  readonly receipts: readonly PurchaseReceipt[];
  readonly ingredients: readonly Ingredient[];
  readonly units: readonly Unit[];
}

export function useReceipts(): AsyncState<ReceiptsData> {
  return useAsync<ReceiptsData>(
    async (signal) => ({
      receipts: await loadReceipts(signal),
      ingredients: await loadIngredients(signal),
      units: await loadUnits(signal),
    }),
    'receipts',
  );
}

export function useMovements(ingredientId: string | null): AsyncState<readonly StockMovement[]> {
  return useAsync<readonly StockMovement[]>(
    (signal) => loadMovements(ingredientId ?? undefined, signal),
    ingredientId ?? 'all',
  );
}
