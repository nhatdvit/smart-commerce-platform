'use client';

import { useCallback, useEffect, useState } from 'react';

import type { DateRange } from '@/lib/dashboard-range';
import { loadProfitReport, type ProfitReport } from '@/lib/profit-api';

const REFRESH_MS = 60_000;

export interface ProfitData {
  /** Always the figures for the range on screen, or null while there are none. */
  readonly report: ProfitReport | null;
  readonly error: string;
  readonly reload: () => void;
}

interface Loaded {
  readonly key: string;
  readonly report: ProfitReport | null;
  readonly error: string;
}

/** `enabled` is false for roles the server would refuse anyway. */
export function useProfitReport(range: DateRange, enabled: boolean): ProfitData {
  const { fromIso, toIso, toMs } = range;
  const key = `${fromIso}|${toIso}`;
  const [loaded, setLoaded] = useState<Loaded>({ key: '', report: null, error: '' });
  const [attempt, setAttempt] = useState(0);

  useEffect(() => {
    if (!enabled) {
      return;
    }

    const controller = new AbortController();

    function load(): void {
      loadProfitReport(fromIso, toIso, controller.signal)
        .then((report) => {
          if (!controller.signal.aborted) {
            setLoaded({ key, report, error: '' });
          }
        })
        .catch((error: unknown) => {
          if (controller.signal.aborted) {
            return;
          }

          const message = error instanceof Error ? error.message : 'Không tải được lãi lỗ.';

          // A failed refresh keeps the figures already read for this range.
          setLoaded((current) => ({
            key,
            report: current.key === key ? current.report : null,
            error: message,
          }));
        });
    }

    load();

    // A window that has already ended is not re-read on a timer.
    const timer =
      toMs > Date.now()
        ? setInterval(() => {
            if (document.visibilityState === 'visible') {
              load();
            }
          }, REFRESH_MS)
        : undefined;

    return () => {
      controller.abort();
      clearInterval(timer);
    };
  }, [enabled, fromIso, toIso, toMs, key, attempt]);

  const reload = useCallback(() => setAttempt((value) => value + 1), []);
  const current = loaded.key === key;

  return {
    report: current ? loaded.report : null,
    error: current ? loaded.error : '',
    reload,
  };
}
