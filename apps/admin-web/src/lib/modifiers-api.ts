/**
 * Modifier groups ("topping"): `/admin/modifier-groups`.
 *
 * Money is integer đồng here and a string on the wire (CLAUDE.md section 6).
 * The server owns every rule; the form's checks only save a round trip.
 */
import { api } from './api-client';

export type CatalogStatus = 'DRAFT' | 'ACTIVE' | 'ARCHIVED';

export interface ToppingOption {
  readonly id: string | null;
  readonly name: string;
  readonly priceDelta: number;
  /** Undefined without the cost permission; null when not recorded. */
  readonly costPrice?: number | null;
  readonly isAvailable: boolean;
}

export interface ToppingGroup {
  readonly id: string;
  readonly name: string;
  readonly helpText: string | null;
  readonly minSelect: number;
  readonly maxSelect: number | null;
  readonly status: CatalogStatus;
  /** Retired options are left out: they are history, not something to edit. */
  readonly options: readonly ToppingOption[];
}

export interface ToppingGroupDraft {
  readonly name: string;
  readonly helpText: string | null;
  readonly minSelect: number;
  readonly maxSelect: number | null;
  readonly status: CatalogStatus;
  readonly options: readonly ToppingOption[];
}

interface Money {
  readonly amount: string;
}

interface ApiGroup {
  readonly id: string;
  readonly name: string;
  readonly help_text: string | null;
  readonly min_select: number;
  readonly max_select: number | null;
  readonly status: CatalogStatus;
  readonly options: readonly {
    readonly id: string;
    readonly name: string;
    readonly price_delta: Money;
    readonly cost_price?: Money | null;
    readonly is_available: boolean;
    readonly status: CatalogStatus;
  }[];
}

function toGroup(group: ApiGroup): ToppingGroup {
  return {
    id: group.id,
    name: group.name,
    helpText: group.help_text,
    minSelect: group.min_select,
    maxSelect: group.max_select,
    status: group.status,
    options: group.options
      .filter((option) => option.status !== 'ARCHIVED')
      .map((option) => ({
        id: option.id,
        name: option.name,
        priceDelta: Number.parseInt(option.price_delta.amount, 10),
        ...(option.cost_price === undefined
          ? {}
          : {
              costPrice:
                option.cost_price === null ? null : Number.parseInt(option.cost_price.amount, 10),
            }),
        isAvailable: option.is_available,
      })),
  };
}

function toBody(draft: ToppingGroupDraft) {
  return {
    name: draft.name,
    help_text: draft.helpText,
    min_select: draft.minSelect,
    max_select: draft.maxSelect,
    status: draft.status,
    options: draft.options.map((option) => ({
      ...(option.id === null ? {} : { id: option.id }),
      name: option.name,
      price_delta_amount: String(option.priceDelta),
      // Omitted keeps what is stored; null records "not known".
      ...(option.costPrice === undefined
        ? {}
        : {
            cost_price_amount: option.costPrice === null ? null : String(option.costPrice),
          }),
      is_available: option.isAvailable,
      status: 'ACTIVE',
    })),
  };
}

/** Every group of the store that has not been retired. */
export async function listToppingGroups(): Promise<readonly ToppingGroup[]> {
  const data = await api.get<{ readonly items: readonly ApiGroup[] }>(
    '/admin/modifier-groups?status=DRAFT,ACTIVE',
  );

  return data.items.map(toGroup);
}

export async function saveToppingGroup(id: string | null, draft: ToppingGroupDraft): Promise<void> {
  if (id === null) {
    await api.post('/admin/modifier-groups', toBody(draft));
  } else {
    await api.put(`/admin/modifier-groups/${id}`, toBody(draft));
  }
}
