'use client';

import { useId } from 'react';

import { SORT_LABELS, type MenuSort } from '@/lib/menu-view';

export interface MenuToolbarProps {
  readonly query: string;
  readonly onQuery: (value: string) => void;
  readonly sort: MenuSort;
  readonly sorts: readonly MenuSort[];
  readonly onSort: (value: MenuSort) => void;
  readonly categories: readonly string[];
  readonly counts: ReadonlyMap<string, number>;
  readonly activeCategory: string | null;
  readonly onCategory: (value: string | null) => void;
  readonly total: number;
}

/**
 * Search, ordering and the category rail.
 *
 * The categories are chips rather than a `<select>` because a menu has few of
 * them and they carry counts: a rail shows the shape of the menu at a glance
 * and takes one tap, where the dropdown hid both behind two. On a phone the
 * rail scrolls sideways instead of wrapping into four rows of chrome above
 * the content.
 */
export function MenuToolbar({
  query,
  onQuery,
  sort,
  sorts,
  onSort,
  categories,
  counts,
  activeCategory,
  onCategory,
  total,
}: MenuToolbarProps) {
  const sortId = useId();

  return (
    <div className="menu-toolbar">
      <div className="menu-toolbar-row">
        <input
          className="menu-search"
          type="search"
          placeholder="Tìm tên món..."
          aria-label="Tìm tên món"
          value={query}
          onChange={(event) => onQuery(event.target.value)}
        />

        <div className="menu-sort">
          <label htmlFor={sortId}>Sắp xếp</label>
          <select
            id={sortId}
            value={sort}
            onChange={(event) => onSort(event.target.value as MenuSort)}
          >
            {sorts.map((value) => (
              <option key={value} value={value}>
                {SORT_LABELS[value]}
              </option>
            ))}
          </select>
        </div>
      </div>

      <div className="menu-cats" role="group" aria-label="Lọc theo danh mục">
        <button
          type="button"
          className={activeCategory === null ? 'menu-cat is-active' : 'menu-cat'}
          aria-pressed={activeCategory === null}
          onClick={() => onCategory(null)}
        >
          Tất cả <span className="menu-cat-count">{total}</span>
        </button>

        {categories.map((name) => {
          const selected = activeCategory === name;

          return (
            <button
              key={name}
              type="button"
              className={selected ? 'menu-cat is-active' : 'menu-cat'}
              aria-pressed={selected}
              onClick={() => onCategory(selected ? null : name)}
            >
              {name} <span className="menu-cat-count">{counts.get(name) ?? 0}</span>
            </button>
          );
        })}
      </div>
    </div>
  );
}
