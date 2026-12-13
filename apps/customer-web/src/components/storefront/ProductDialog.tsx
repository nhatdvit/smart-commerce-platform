'use client';

import { useEffect, useId, useRef, useState } from 'react';

import {
  earliestCollectionDate,
  formatCollectionDate,
  type MenuProductCard,
  type ModifierGroup,
} from '@/lib/menu-api';
import { money } from '@/lib/money';

import { IconBolt, IconCalendar, IconCart, IconLeaf, IconScooter, IconShield } from './icons';
import { ProductPlaceholder } from './ProductPlaceholder';

/** Far above any real order; only stops a held-down button running away. */
const MAX_QUANTITY = 99;

interface ProductDialogProps {
  readonly card: MenuProductCard;
  /** The store's own today (`Y-m-d`), for a preorder's first collection day. */
  readonly serviceDate: string;
  readonly onClose: () => void;
  readonly onAddToCart: (
    menuItemId: string,
    quantity: number,
    optionIds: readonly string[],
  ) => void;
  readonly onBuyNow: (menuItemId: string, quantity: number, optionIds: readonly string[]) => void;
}

/** "Bắt buộc · chọn 1", "Tùy chọn · tối đa 3": the rule, before it is broken. */
function selectionRule(group: ModifierGroup): string {
  const { minSelect, maxSelect } = group;

  if (minSelect === 0) {
    return maxSelect === null ? 'Tùy chọn' : `Tùy chọn · tối đa ${maxSelect}`;
  }
  if (maxSelect === minSelect) {
    return `Bắt buộc · chọn ${minSelect}`;
  }

  return maxSelect === null
    ? `Bắt buộc · ít nhất ${minSelect}`
    : `Bắt buộc · chọn ${minSelect}–${maxSelect}`;
}

interface ToppingGroupProps {
  readonly group: ModifierGroup;
  readonly chosen: readonly string[];
  readonly name: string;
  readonly onChange: (chosen: readonly string[]) => void;
}

/**
 * One question. Radios when exactly one answer is required, checkboxes
 * otherwise - an optional single choice stays a checkbox so it can be undone.
 */
function ToppingGroup({ group, chosen, name, onChange }: ToppingGroupProps) {
  const radio = group.minSelect === 1 && group.maxSelect === 1;
  const full = group.maxSelect !== null && chosen.length >= group.maxSelect;

  function toggle(optionId: string) {
    if (radio) {
      onChange([optionId]);
    } else if (chosen.includes(optionId)) {
      onChange(chosen.filter((id) => id !== optionId));
    } else if (group.maxSelect === 1) {
      onChange([optionId]);
    } else if (!full) {
      onChange([...chosen, optionId]);
    }
  }

  return (
    <fieldset className="pd-options">
      <legend>
        {group.name}
        <small className="pd-rule">{selectionRule(group)}</small>
      </legend>
      {group.helpText === null ? null : <p className="pd-help">{group.helpText}</p>}
      {group.options.map((option) => {
        const checked = chosen.includes(option.id);
        // At the ceiling the rest go quiet, except where picking swaps.
        const disabled =
          !option.isAvailable || (!radio && !checked && full && group.maxSelect !== 1);

        return (
          <label
            key={option.id}
            className={[
              'pd-option',
              checked ? 'is-selected' : '',
              disabled ? 'is-disabled' : '',
            ].join(' ')}
          >
            <input
              type={radio ? 'radio' : 'checkbox'}
              name={name}
              checked={checked}
              disabled={disabled}
              onChange={() => toggle(option.id)}
            />
            <span>{option.name}</span>
            <small>
              {!option.isAvailable
                ? 'Hết'
                : option.priceDelta === 0
                  ? 'Miễn phí'
                  : `+ ${money(option.priceDelta)}`}
            </small>
          </label>
        );
      })}
    </fieldset>
  );
}

/**
 * Everything about one dish: its photo whole, its options, how many.
 *
 * Shows only what the menu actually knows. Ratings, units sold, a struck-out
 * "was" price and extra photos have no source yet, and a made-up one would
 * read to a customer as fact.
 */
export function ProductDialog({
  card,
  serviceDate,
  onClose,
  onAddToCart,
  onBuyNow,
}: ProductDialogProps) {
  const titleId = useId();
  const optionName = useId();
  const closeButton = useRef<HTMLButtonElement>(null);
  const [selectedId, setSelectedId] = useState(() => card.options[0]?.id ?? '');
  const [quantity, setQuantity] = useState(1);
  const [picks, setPicks] = useState<Readonly<Record<string, readonly string[]>>>({});

  // The menu can refresh while this is open: a pick counts only while still offered.
  const picked = (group: ModifierGroup) =>
    (picks[group.id] ?? []).filter((id) =>
      group.options.some((option) => option.id === id && option.isAvailable),
    );
  const optionIds = card.modifierGroups.flatMap(picked);
  const toppingsPrice = card.modifierGroups
    .flatMap((group) => group.options)
    .filter((option) => optionIds.includes(option.id))
    .reduce((sum, option) => sum + option.priceDelta, 0);
  const unanswered = card.modifierGroups.find((group) => {
    const count = picked(group).length;

    return count < group.minSelect || (group.maxSelect !== null && count > group.maxSelect);
  });

  // '' means it was sold out when opened, so a restock can be picked up. A variant
  // that disappears is never swapped for another one behind the customer's back.
  const selected =
    selectedId === '' ? card.options[0] : card.options.find((option) => option.id === selectedId);
  const basePrice = card.options.reduce<number | null>(
    (min, option) => (min === null || option.price < min ? option.price : min),
    null,
  );

  useEffect(() => {
    closeButton.current?.focus();
  }, []);

  useEffect(() => {
    function onKeyDown(event: KeyboardEvent) {
      if (event.key === 'Escape') {
        onClose();
      }
    }
    window.addEventListener('keydown', onKeyDown);

    return () => window.removeEventListener('keydown', onKeyDown);
  }, [onClose]);

  return (
    <div className="modal modal--product" role="dialog" aria-modal="true" aria-labelledby={titleId}>
      <button
        ref={closeButton}
        type="button"
        className="close pd-close"
        aria-label="Đóng"
        onClick={onClose}
      >
        ✕
      </button>

      <div className="pd-photo">
        {card.imageUrl === null ? (
          <ProductPlaceholder
            icon={card.icon}
            categorySlug={card.category?.slug ?? null}
            size={96}
            variant="detail"
          />
        ) : (
          <>
            {/* Fills the frame around a photo of another shape, without cropping it. */}
            <img className="pd-photo-backdrop" src={card.imageUrl} alt="" aria-hidden="true" />
            <img className="pd-photo-main" src={card.imageUrl} alt={card.name} />
          </>
        )}
      </div>

      <div className="pd-info">
        {card.category === null ? null : <span className="pd-tag">{card.category.name}</span>}
        <h3 id={titleId}>{card.name}</h3>
        <p className="pd-price" aria-live="polite">
          {selected === undefined ? 'Hết hàng' : money(selected.price + toppingsPrice)}
        </p>
        {card.description === null || card.description === '' ? null : (
          <p className="pd-description">{card.description}</p>
        )}

        {/*
         * Said before the dish goes in the cart, not at checkout: a customer
         * choosing chả ốc for tomorrow's breakfast should learn here that it
         * takes two days, and which day is the earliest.
         */}
        {card.saleMode !== 'PREORDER' || card.preorderLeadDays === null ? null : (
          <p className="pd-preorder">
            <IconCalendar size={16} />
            {/*
             * One element for the whole sentence: the box is a flex row, and
             * loose text nodes beside the icon would each become a column of
             * their own, breaking the sentence into pieces.
             */}
            <span>
              Món làm theo đơn: đặt trước <strong>{card.preorderLeadDays} ngày</strong>
              {serviceDate === ''
                ? ''
                : `, nhận từ ${formatCollectionDate(
                    earliestCollectionDate(serviceDate, card.preorderLeadDays),
                  )}`}
              . Đơn đặt trước tách riêng với món bán trong ngày.
            </span>
          </p>
        )}

        {card.options.length > 1 ? (
          <fieldset className="pd-options">
            <legend>Chọn tùy chọn</legend>
            {card.options.map((option) => (
              <label
                key={option.id}
                className={option.id === selected?.id ? 'pd-option is-selected' : 'pd-option'}
              >
                <input
                  type="radio"
                  name={optionName}
                  value={option.id}
                  checked={option.id === selected?.id}
                  onChange={() => setSelectedId(option.id)}
                />
                <span>{option.variantName}</span>
                {basePrice === null || option.price === basePrice ? null : (
                  <small>+ {money(option.price - basePrice)}</small>
                )}
              </label>
            ))}
          </fieldset>
        ) : null}

        {selected === undefined
          ? null
          : card.modifierGroups.map((group) => (
              <ToppingGroup
                key={group.id}
                group={group}
                name={`${optionName}-${group.id}`}
                chosen={picked(group)}
                onChange={(chosen) => setPicks((current) => ({ ...current, [group.id]: chosen }))}
              />
            ))}

        {selected === undefined ? null : (
          <div className="pd-buybar">
            <div className="pd-quantity">
              <div className="pd-stepper">
                <button
                  type="button"
                  aria-label="Giảm số lượng"
                  disabled={quantity <= 1}
                  onClick={() => setQuantity((current) => current - 1)}
                >
                  −
                </button>
                <output aria-label="Số lượng">{quantity}</output>
                <button
                  type="button"
                  aria-label="Tăng số lượng"
                  disabled={quantity >= MAX_QUANTITY}
                  onClick={() => setQuantity((current) => current + 1)}
                >
                  +
                </button>
              </div>
              <p className="pd-subtotal" aria-live="polite">
                Tạm tính <strong>{money((selected.price + toppingsPrice) * quantity)}</strong>
              </p>
            </div>

            {unanswered === undefined ? null : (
              <p className="pd-missing" role="status">
                Vui lòng chọn “{unanswered.name}” để thêm món.
              </p>
            )}

            <div className="pd-actions">
              <button
                type="button"
                className="pd-add"
                disabled={unanswered !== undefined}
                onClick={() => onAddToCart(selected.id, quantity, optionIds)}
              >
                <IconCart size={19} /> Thêm vào giỏ
              </button>
              <button
                type="button"
                className="pd-buy"
                disabled={unanswered !== undefined}
                onClick={() => onBuyNow(selected.id, quantity, optionIds)}
              >
                <IconBolt size={19} /> Mua ngay
              </button>
            </div>
          </div>
        )}

        {/* The same three promises the hero already makes, no new ones. */}
        <ul className="pd-promises">
          <li>
            <IconScooter size={24} />
            Giao nhanh
            <br />
            đúng giờ
          </li>
          <li>
            <IconShield size={24} />
            An toàn
            <br />
            vệ sinh
          </li>
          <li>
            <IconLeaf size={24} />
            Tươi ngon
            <br />
            mỗi ngày
          </li>
        </ul>
      </div>
    </div>
  );
}
