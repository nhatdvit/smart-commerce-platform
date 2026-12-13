'use client';

import { useCallback, useEffect, useRef, useState } from 'react';

import { MenuApiError, loadTodayMenu, type MenuItem, type TodayMenu } from '@/lib/menu-api';

/** How often an open, visible app asks whether the menu has changed. */
const POLL_MS = 60_000;

/** Coming back to the app fires several events at once; one request answers them all. */
const MIN_GAP_MS = 2_000;

/** One array, so "nothing on sale" does not read as a new menu on every render. */
const NO_ITEMS: readonly MenuItem[] = [];

/**
 * Today's menu, kept current.
 *
 * An installed app stays in memory for days, so a menu read once at start-up
 * goes stale without anyone noticing. There is no push channel on this hosting
 * (CLAUDE.md section 6), so it is asked for again: when the app comes back to
 * the front or back online, every minute while it is in view, and whenever the
 * customer is about to act on it (`refreshMenu`).
 */
export function useTodayMenu() {
  const [menu, setMenu] = useState<TodayMenu | null>(null);
  const [menuBusy, setMenuBusy] = useState(true);
  const [menuError, setMenuError] = useState('');
  /** The menu on screen as JSON, or null until one has arrived. */
  const shown = useRef<string | null>(null);
  const askedAt = useRef(0);
  const latest = useRef(0);

  const refreshMenu = useCallback((force = false) => {
    const now = Date.now();

    if (!force && now - askedAt.current < MIN_GAP_MS) {
      return;
    }
    askedAt.current = now;
    latest.current += 1;
    const request = latest.current;

    loadTodayMenu()
      .then((next) => {
        // A slower, older answer must not overwrite a newer one.
        if (request !== latest.current) {
          return;
        }
        const signature = JSON.stringify(next);

        // Unchanged is the usual answer, and it should not re-render anything.
        if (signature !== shown.current) {
          shown.current = signature;
          setMenu(next);
        }
        setMenuError('');
        setMenuBusy(false);
      })
      .catch((error: unknown) => {
        if (request !== latest.current) {
          return;
        }
        // A failed refresh keeps the menu already on screen.
        if (shown.current === null) {
          setMenuError(error instanceof MenuApiError ? error.message : 'Không tải được thực đơn.');
        }
        setMenuBusy(false);
      });
  }, []);

  useEffect(() => {
    refreshMenu(true);

    function refreshIfVisible() {
      if (document.visibilityState === 'visible') {
        refreshMenu();
      }
    }

    const timer = setInterval(refreshIfVisible, POLL_MS);

    document.addEventListener('visibilitychange', refreshIfVisible);
    window.addEventListener('focus', refreshIfVisible);
    window.addEventListener('pageshow', refreshIfVisible);
    window.addEventListener('online', refreshIfVisible);

    return () => {
      clearInterval(timer);
      document.removeEventListener('visibilitychange', refreshIfVisible);
      window.removeEventListener('focus', refreshIfVisible);
      window.removeEventListener('pageshow', refreshIfVisible);
      window.removeEventListener('online', refreshIfVisible);
    };
  }, [refreshMenu]);

  return {
    items: menu?.items ?? NO_ITEMS,
    /**
     * The store's own today, as the menu reported it (`Y-m-d`, store timezone).
     *
     * Every collection date is counted from this rather than from the browser's
     * clock: a customer whose phone is on another timezone, or simply wrong,
     * must still be shown the day the shop will say.
     */
    serviceDate: menu?.serviceDate ?? '',
    menuBusy,
    menuError,
    refreshMenu,
  };
}
