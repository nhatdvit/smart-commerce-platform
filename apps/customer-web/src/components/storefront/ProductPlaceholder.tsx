import { CategoryIcon, FoodIcon } from './icons';

interface ProductPlaceholderProps {
  /** The icon picked for the dish in admin; `gift` is admin's "Khác". */
  readonly icon: string | null;
  readonly categorySlug: string | null;
  readonly size: number;
  /** Which square it stands in for; sets the box it is centred inside. */
  readonly variant: 'card' | 'thumb' | 'detail';
}

/**
 * What a dish shows when it has no photo.
 *
 * The icon sits centred in a box the same shape as the photo it replaces, so
 * a grid with a missing picture still reads as a grid. "Khác" (or nothing)
 * says nothing about the dish, and drawn literally it is a gift box - which
 * reads as a promotion - so those fall back to the dish's category instead.
 */
export function ProductPlaceholder({ icon, categorySlug, size, variant }: ProductPlaceholderProps) {
  return (
    <div className={`photo-fallback is-${variant}`}>
      {icon === null || icon === 'gift' ? (
        <CategoryIcon slug={categorySlug ?? ''} size={size} />
      ) : (
        <FoodIcon name={icon} size={size} />
      )}
    </div>
  );
}
