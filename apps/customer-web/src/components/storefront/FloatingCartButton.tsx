import { IconCart } from './icons';

interface FloatingCartButtonProps {
  readonly count: number;
  readonly onOpen: () => void;
}

/**
 * The cart, held in the bottom-right corner so it stays one tap away however
 * far down the menu the customer is.
 */
export function FloatingCartButton({ count, onOpen }: FloatingCartButtonProps) {
  return (
    <button
      type="button"
      className="cart-fab"
      aria-label={`Mở giỏ hàng, ${count} món`}
      onClick={onOpen}
    >
      <IconCart size={26} />
      {count === 0 ? null : <b aria-hidden="true">{count}</b>}
    </button>
  );
}
