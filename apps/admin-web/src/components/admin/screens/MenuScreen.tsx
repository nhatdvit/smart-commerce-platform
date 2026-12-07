'use client';

import { useMemo, useState } from 'react';

import { useIdentity } from '@/hooks/useIdentity';
import { MENU_STATUS_LABELS } from '@/lib/menu-api';
import {
  ALL_SORTS,
  DEFAULT_FILTERS,
  SORTS_WITHOUT_MONEY,
  availabilityCounts,
  categoriesOf,
  categoryCounts,
  groupProducts,
  hasActiveFilters,
  visibleProducts,
  type MenuFilters,
} from '@/lib/menu-view';
import { canManageMenu, canSeeMoney } from '@/lib/session-api';

import { useAdminData } from '../AdminDataProvider';
import { IconPlus } from '../icons';
import { MenuGroup } from '../menu/MenuGroup';
import { MenuProductCard } from '../menu/MenuProductCard';
import { MenuSummaryBar } from '../menu/MenuSummaryBar';
import { MenuToolbar } from '../menu/MenuToolbar';
import { MenuEmptyState, MenuErrorState, MenuNoMatchState, MenuSkeleton } from '../menu/states';
import { PageHeading } from '../primitives';

/**
 * The menu: what this store sells today, for how much, and what a customer
 * cannot order right now.
 *
 * The dish counts live on the inventory screen; this one deliberately stops
 * at "sellable or not" and links through, so the two screens are not two
 * answers to the same question (docs/specifications/admin-menu-redesign.md).
 *
 * Everything shown comes from the single `GET /admin/menus` read the shell
 * already performs, so the filtering and ordering below operate on the whole
 * menu rather than on a page of it.
 */
export function MenuScreen() {
  const { products, menuInfo, openModal, menuError, menuBusy, reloadMenu } = useAdminData();
  const identity = useIdentity();
  const [filters, setFilters] = useState<MenuFilters>(DEFAULT_FILTERS);

  /*
   * Until `/me` answers, offer only what every role may do. `useIdentity`
   * resolves to an anonymous identity rather than staying null on failure,
   * so this is a brief first paint, not a permanent lockout - and erring
   * towards hiding is the right way round for a screen that shows prices.
   */
  const showMoney = identity !== null && canSeeMoney(identity.role);
  const canManage = identity !== null && canManageMenu(identity.role);

  const categories = useMemo(() => categoriesOf(products), [products]);
  const catCounts = useMemo(() => categoryCounts(products), [products]);
  const stateCounts = useMemo(() => availabilityCounts(products), [products]);

  const visible = useMemo(() => visibleProducts(products, filters), [products, filters]);
  const groups = useMemo(() => groupProducts(visible, filters.sort), [visible, filters.sort]);

  // A kitchen account is never offered an ordering it cannot see the key for.
  const sorts = showMoney ? ALL_SORTS : SORTS_WITHOUT_MONEY;

  const addProduct = () => openModal({ kind: 'add-product' });
  const clearFilters = () => setFilters(DEFAULT_FILTERS);

  const subtitle =
    menuInfo === null
      ? 'Cấu hình món bán trong ngày, món đặt trước, giá và tình trạng còn hàng.'
      : `${menuInfo.name} · ${MENU_STATUS_LABELS[menuInfo.status] ?? menuInfo.status.toLowerCase()}`;

  // Nothing has arrived yet and nothing has failed: the first load.
  const booting = products.length === 0 && menuBusy && menuError === '';

  return (
    <div className="menu-screen">
      <PageHeading
        title="Thực đơn & món ăn"
        description={subtitle}
        actions={
          canManage ? (
            <button type="button" className="btn btn-primary" onClick={addProduct}>
              <IconPlus size={15} /> Thêm món mới
            </button>
          ) : null
        }
      />

      {/*
       * A menu that could not be loaded is not an empty menu. Saying so keeps
       * a staff member from "fixing" it by re-adding every dish on top of
       * whatever is really stored.
       */}
      {menuError !== '' ? (
        <MenuErrorState message={menuError} onRetry={reloadMenu} />
      ) : booting ? (
        <MenuSkeleton />
      ) : products.length === 0 ? (
        <MenuEmptyState onAdd={canManage ? addProduct : null} />
      ) : (
        <div className={menuBusy ? 'menu-body is-busy' : 'menu-body'}>
          {menuBusy ? (
            <span className="menu-progress" role="status" aria-label="Đang lưu thay đổi" />
          ) : null}

          <MenuSummaryBar
            total={products.length}
            counts={stateCounts}
            active={filters.availability}
            onToggle={(availability) => setFilters((current) => ({ ...current, availability }))}
          />

          <MenuToolbar
            query={filters.query}
            onQuery={(query) => setFilters((current) => ({ ...current, query }))}
            sort={filters.sort}
            sorts={sorts}
            onSort={(sort) => setFilters((current) => ({ ...current, sort }))}
            categories={categories}
            counts={catCounts}
            activeCategory={filters.category}
            onCategory={(category) => setFilters((current) => ({ ...current, category }))}
            total={products.length}
          />

          <p className="menu-count" aria-live="polite">
            Hiển thị {visible.length}/{products.length} món
            {hasActiveFilters(filters) ? ' theo bộ lọc hiện tại' : ''}
          </p>

          {visible.length === 0 ? (
            <MenuNoMatchState onClear={clearFilters} />
          ) : (
            groups.map((group) => (
              <MenuGroup key={group.key} title={group.title} count={group.products.length}>
                {group.products.map((product) => (
                  <MenuProductCard
                    key={product.id}
                    product={product}
                    canSeeMoney={showMoney}
                    canManage={canManage}
                    onEdit={() => openModal({ kind: 'product', itemId: product.id })}
                    onStock={() => openModal({ kind: 'stock', itemId: product.id })}
                    onDelete={() => openModal({ kind: 'delete-product', itemId: product.id })}
                  />
                ))}
              </MenuGroup>
            ))
          )}
        </div>
      )}
    </div>
  );
}
