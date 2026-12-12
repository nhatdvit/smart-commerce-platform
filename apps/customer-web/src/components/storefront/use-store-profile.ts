'use client';

import { useEffect, useState } from 'react';

import { loadStoreProfile, type StoreProfile } from '@/lib/store-api';

/**
 * The shop's contact details for the footer, or null until they arrive - and
 * null for good if they never do.
 *
 * Its own hook rather than a few more lines in `useStorefront`: nothing else
 * on the page reads it, it has no loading or error state anyone renders, and
 * that hook is already the largest file on the storefront.
 */
export function useStoreProfile(): StoreProfile | null {
  const [profile, setProfile] = useState<StoreProfile | null>(null);

  useEffect(() => {
    let cancelled = false;

    loadStoreProfile()
      .then((loaded) => {
        if (!cancelled) {
          setProfile(loaded);
        }
      })
      .catch(() => {
        // Not worth a message: see `store-api.ts`.
      });

    return () => {
      cancelled = true;
    };
  }, []);

  return profile;
}
