'use client';

import { useCallback, useEffect, useRef, useState } from 'react';

import { apiErrorMessage } from '@/lib/api-error-message';
import { type CreateOrderLine, quoteOrder } from '@/lib/order-api';

/** A burst of quantity taps becomes one request. */
const QUOTE_DELAY_MS = 350;

interface QuoteResult {
  readonly key: string;
  readonly accepted: boolean;
  readonly discount: number;
  readonly message: string;
}

/**
 * The discount code on the cart. The server decides whether a code applies and
 * what it is worth; this only asks again whenever the basket changes, and
 * counts an answer solely for the basket it was given for.
 */
export function useCoupon(items: readonly CreateOrderLine[], toast: (message: string) => void) {
  const [input, setInput] = useState('');
  const [code, setCode] = useState('');
  const [attempt, setAttempt] = useState(0);
  const [result, setResult] = useState<QuoteResult | null>(null);
  const [notice, setNotice] = useState('');
  const announce = useRef(false);

  const requestKey =
    code === '' || items.length === 0 ? '' : JSON.stringify({ code, attempt, items });

  useEffect(() => {
    if (requestKey === '') {
      return;
    }
    const request = JSON.parse(requestKey) as {
      readonly code: string;
      readonly items: readonly CreateOrderLine[];
    };
    let cancelled = false;

    function settle(next: QuoteResult, toastMessage: string) {
      if (cancelled) {
        return;
      }
      setResult(next);
      if (announce.current) {
        announce.current = false;
        toast(toastMessage);
      }
    }

    const timer = setTimeout(() => {
      quoteOrder(request.code, request.items)
        .then((quote) =>
          settle(
            {
              key: requestKey,
              accepted: true,
              discount: quote.discount,
              message: `Đã áp dụng ${quote.code}`,
            },
            'Áp dụng ưu đãi thành công',
          ),
        )
        .catch((error: unknown) => {
          const message = apiErrorMessage(error);
          settle({ key: requestKey, accepted: false, discount: 0, message }, message);
        });
    }, QUOTE_DELAY_MS);

    return () => {
      cancelled = true;
      clearTimeout(timer);
    };
  }, [requestKey, toast]);

  const current = result !== null && result.key === requestKey ? result : null;
  const pending = requestKey !== '' && current === null;

  let message = notice;
  if (code !== '') {
    message =
      requestKey === ''
        ? `Mã ${code} sẽ được tính khi giỏ có món.`
        : (current?.message ?? 'Đang kiểm tra mã…');
  }

  /**
   * Takes a code, fills the field with it and asks the server.
   *
   * Given the code explicitly rather than read from state, because the offers
   * tab applies one the customer never typed: calling `setInput` and then an
   * `apply` that closes over `input` would send the previous value.
   */
  const applyCode = useCallback(
    (raw: string) => {
      const next = raw.trim().toUpperCase();
      setInput(next);
      setCode(next);
      setNotice(next === '' && code !== '' ? 'Đã bỏ mã ưu đãi' : '');
      setAttempt((value) => value + 1);
      announce.current = next !== '';
    },
    [code],
  );

  const apply = useCallback(() => applyCode(input), [applyCode, input]);

  /** Asks again for the same basket: checkout may have just learned the answer changed. */
  const refresh = useCallback(() => setAttempt((value) => value + 1), []);

  const reset = useCallback(() => {
    setInput('');
    setCode('');
    setNotice('');
    setResult(null);
  }, []);

  return {
    input,
    setInput,
    message,
    pending,
    discount: current?.discount ?? 0,
    /** Only a code the server accepted for this very basket goes with the order. */
    acceptedCode: current?.accepted === true ? code : undefined,
    apply,
    applyCode,
    refresh,
    reset,
  };
}
