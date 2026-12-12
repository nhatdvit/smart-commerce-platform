import { useId } from 'react';

import { IconTicket } from './icons';

interface CouponEntryProps {
  readonly value: string;
  readonly message: string;
  readonly onChange: (value: string) => void;
  readonly onApply: () => void;
}

/** The discount-code field, shared by the desktop cart panel and the cart drawer. */
export function CouponEntry({ value, message, onChange, onApply }: CouponEntryProps) {
  // Both carts are in the page at once, so a fixed id would not be unique.
  const inputId = useId();

  return (
    <div className="coupon-entry">
      <label htmlFor={inputId}>
        <IconTicket size={15} /> Mã ưu đãi
      </label>
      <div className="coupon-row">
        <input
          id={inputId}
          placeholder="Nhập mã giảm giá"
          value={value}
          onChange={(event) => onChange(event.target.value)}
          onKeyDown={(event) => {
            if (event.key === 'Enter') {
              onApply();
            }
          }}
        />
        <button type="button" onClick={onApply}>
          Áp dụng
        </button>
      </div>
      <small role="status">{message}</small>
    </div>
  );
}
