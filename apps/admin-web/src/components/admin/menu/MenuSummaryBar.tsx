'use client';

import { AVAILABILITY_LABELS, AVAILABILITY_ORDER, type MenuAvailability } from '@/lib/menu-view';

export interface MenuSummaryBarProps {
  readonly total: number;
  readonly counts: Readonly<Record<MenuAvailability, number>>;
  readonly active: MenuAvailability | null;
  readonly onToggle: (state: MenuAvailability | null) => void;
}

/**
 * How the menu stands today, and the fastest way to narrow it.
 *
 * Deliberately not a row of metric cards. The inventory screen already counts
 * prepared portions in four tiles; a second set next to it would be two
 * screens reporting the same figures, which is how they start disagreeing.
 * Making each count a filter earns the space instead: the number says what is
 * wrong and the same click shows which dishes are wrong (spec section 2.2).
 *
 * Zero counts stay on screen rather than disappearing. "0 hết hàng" is a real
 * answer a shop wants at a glance, and a strip whose items came and went would
 * move the thing under the pointer between renders.
 */
export function MenuSummaryBar({ total, counts, active, onToggle }: MenuSummaryBarProps) {
  return (
    <div className="menu-summary">
      <p className="menu-summary-total">
        <strong>{total}</strong> món trên thực đơn
      </p>

      <div className="menu-summary-states">
        {AVAILABILITY_ORDER.map((state) => {
          const count = counts[state];
          const selected = active === state;

          return (
            <button
              key={state}
              type="button"
              className={`menu-stat state-${state.toLowerCase()}${selected ? ' is-active' : ''}`}
              aria-pressed={selected}
              // Nothing to narrow to, and a filter that yields an empty grid
              // is a dead end rather than a feature.
              disabled={count === 0 && !selected}
              onClick={() => onToggle(selected ? null : state)}
            >
              <span className="menu-stat-dot" aria-hidden="true" />
              <span className="menu-stat-count">{count}</span>
              <span className="menu-stat-label">{AVAILABILITY_LABELS[state].toLowerCase()}</span>
            </button>
          );
        })}
      </div>
    </div>
  );
}
