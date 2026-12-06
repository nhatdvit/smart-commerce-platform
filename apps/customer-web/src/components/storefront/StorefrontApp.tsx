'use client';

import { useEffect } from 'react';

import { CartDrawer } from './CartDrawer';
import { CategoryBar } from './CategoryBar';
import { DeliveryBanner } from './DeliveryBanner';
import { FloatingCartButton } from './FloatingCartButton';
import { HeroSection } from './HeroSection';
import { MobileAccountButton } from './MobileAccountButton';
import { ModalLayer } from './ModalLayer';
import { OffersSection } from './OffersSection';
import { ProductSections } from './ProductSections';
import { SidePanels } from './SidePanels';
import { SiteHeader } from './SiteHeader';
import { IconGift, IconHome, IconLeaf, IconMenuList, IconScooter, IconStar } from './icons';
import { revealStart, scrollToSection, scrollToTop } from './scroll';
import { usePinnedHeader } from './use-pinned-header';
import { useScrollLock } from './use-scroll-lock';
import { useStorefront } from './use-storefront';

/**
 * The Bếp nhà mình storefront, ported from the delivered HTML/CSS/JS prototype.
 *
 * It is one scrolling page, exactly as designed: the category bar and the
 * "see all" links filter the sections in place rather than navigating, so the
 * whole screen is a single client component tree.
 *
 * The menu, sign-in/registration and a signed-in customer's own loyalty
 * balance are real now. Cart and checkout are still the delivered demo
 * behaviour, held in the browser: there is no cart or order endpoint yet for
 * them to call.
 */
export function StorefrontApp() {
  const store = useStorefront();
  const layerOpen = store.drawerOpen || store.modal !== null;
  const headerPinned = usePinnedHeader('hero');

  // The page behind a layer must not scroll, and Escape closes the drawer and
  // the modal - both behaviours of the delivered design.
  useScrollLock(layerOpen);

  useEffect(() => {
    if (!layerOpen) {
      return;
    }

    function onKeyDown(event: KeyboardEvent) {
      if (event.key === 'Escape') {
        store.closeLayers();
      }
    }

    document.addEventListener('keydown', onKeyDown);

    return () => {
      document.removeEventListener('keydown', onKeyDown);
    };
  }, [layerOpen, store.closeLayers]);

  return (
    <>
      <SiteHeader
        search={store.search}
        cartCount={store.totals.count}
        pinned={headerPinned}
        currentCustomer={store.currentCustomer}
        onSearchChange={store.setSearch}
        onOpenCart={() => store.setDrawerOpen(true)}
        onOpenLogin={() => store.setModal({ kind: 'login' })}
        onOpenProfile={() => store.setModal({ kind: 'profile' })}
      />

      <main className="page" id="top">
        <HeroSection />

        <div className="main-column">
          <CategoryBar
            categories={store.categories}
            active={store.categoryFilter}
            // A tab: the list below changes under the bar. The page only moves
            // when the reader is far down the old list, back to the new one's start.
            onSelect={(category) => {
              store.setCategoryFilter(category);
              revealStart('menu');
            }}
          />

          {/*
           * "Ưu đãi" is not a category: it lists the discount codes the store
           * advertises, so it replaces the product grid rather than filtering
           * it. Checked before the menu's own states, because a menu that
           * failed to load says nothing about whether the codes did.
           */}
          {store.categoryFilter === 'promo' ? (
            <OffersSection
              coupons={store.publicCoupons}
              busy={store.couponsBusy}
              error={store.couponsError}
              onUse={store.applyCouponCode}
            />
          ) : store.menuError !== '' ? (
            <div className="notice">{store.menuError}</div>
          ) : store.menuBusy ? (
            <div id="menu">
              <p className="notice">Đang tải thực đơn...</p>
            </div>
          ) : (
            <ProductSections
              cards={store.visibleCards}
              favorites={store.favorites}
              onAdd={store.addToCart}
              onToggleFavorite={store.toggleFavorite}
              onSeeAll={store.setCategoryFilter}
              onViewProduct={(productId) => store.setModal({ kind: 'product', productId })}
              categoryFilter={store.categoryFilter}
            />
          )}

          <section className="why">
            <div>
              <IconScooter size={26} /> <strong>Giao nhanh</strong>
              <small>Đúng giờ, đúng món</small>
            </div>
            <div>
              <IconLeaf size={26} /> <strong>Tươi ngon</strong>
              <small>Chế biến mỗi ngày</small>
            </div>
            <div>
              <IconGift size={26} /> <strong>Tích điểm</strong>
              <small>Đổi món miễn phí</small>
            </div>
          </section>
        </div>

        <SidePanels
          lines={store.lines}
          totals={store.totals}
          currentCustomer={store.currentCustomer}
          loyaltyBalance={store.loyaltyBalance}
          couponInput={store.couponInput}
          couponMessage={store.couponMessage}
          onCouponInputChange={store.setCouponInput}
          onApplyCoupon={store.applyCoupon}
          onChangeQuantity={store.changeQuantity}
          onClearCart={store.clearCart}
          onCheckout={store.openCheckout}
          onOpenRewards={() => store.setModal({ kind: 'rewards' })}
          onOpenLogin={() => store.setModal({ kind: 'login' })}
        />

        <DeliveryBanner />
      </main>

      <footer className="site-footer">
        <div className="site-footer-grid">
          <div className="site-footer-brand">
            <strong>Bếp nhà mình</strong>
            <p>
              Món ngon nhà làm - đồ ăn sáng, bánh mì, xôi, bún phở và chả đặc sản, chuẩn bị mỗi
              ngày.
            </p>
          </div>

          {store.categories.length === 0 ? null : (
            <nav className="site-footer-links" aria-label="Danh mục sản phẩm">
              <h3>Danh mục</h3>
              <ul>
                {store.categories.map((category) => (
                  <li key={category.id}>
                    <button
                      type="button"
                      onClick={() => {
                        store.setCategoryFilter(category.id);
                        scrollToSection('menu');
                      }}
                    >
                      {category.name}
                    </button>
                  </li>
                ))}
              </ul>
            </nav>
          )}
        </div>

        <p className="site-footer-bottom">© 2026 Bếp nhà mình</p>
      </footer>

      <FloatingCartButton count={store.totals.count} onOpen={() => store.setDrawerOpen(true)} />

      <div className="mobile-bar">
        <button type="button" onClick={scrollToTop}>
          <IconHome size={22} />
          <span>Trang chủ</span>
        </button>
        <button type="button" onClick={() => scrollToSection('menu')}>
          <IconMenuList size={22} />
          <span>Thực đơn</span>
        </button>
        <button
          type="button"
          onClick={() =>
            store.setModal({ kind: store.currentCustomer === null ? 'login' : 'rewards' })
          }
        >
          <IconStar size={22} />
          <span>Tích điểm</span>
        </button>
        <MobileAccountButton
          currentCustomer={store.currentCustomer}
          onOpenLogin={() => store.setModal({ kind: 'login' })}
          onOpenProfile={() => store.setModal({ kind: 'profile' })}
        />
      </div>

      {layerOpen ? (
        <div className="overlay" role="presentation" onClick={store.closeLayers} />
      ) : null}

      {store.drawerOpen ? (
        <CartDrawer
          lines={store.lines}
          totals={store.totals}
          couponInput={store.couponInput}
          couponMessage={store.couponMessage}
          onCouponInputChange={store.setCouponInput}
          onApplyCoupon={store.applyCoupon}
          onChangeQuantity={store.changeQuantity}
          onCheckout={store.openCheckout}
          onClose={store.closeLayers}
        />
      ) : null}

      {store.modal === null ? null : (
        <ModalLayer
          view={store.modal}
          totals={store.totals}
          loyaltyBalance={store.loyaltyBalance}
          cardsByProductId={store.cardsByProductId}
          currentCustomer={store.currentCustomer}
          authBusy={store.authBusy}
          authError={store.authError}
          profileBusy={store.profileBusy}
          profileError={store.profileError}
          passwordBusy={store.passwordBusy}
          passwordError={store.passwordError}
          checkoutBusy={store.checkoutBusy}
          checkoutError={store.checkoutError}
          onClose={store.closeLayers}
          onAddMenuItem={(menuItemId, quantity) => {
            store.addMenuItem(menuItemId, quantity);
            store.closeLayers();
          }}
          onBuyNow={store.buyNow}
          onPlaceOrder={(
            contactName,
            contactPhone,
            fulfillmentType,
            paymentMethod,
            deliveryAddressLine,
          ) =>
            void store.placeOrder(
              contactName,
              contactPhone,
              fulfillmentType,
              paymentMethod,
              deliveryAddressLine,
            )
          }
          onInvalidCheckout={(message) => store.toast(message)}
          onLogin={(phone, password) => void store.login(phone, password)}
          onRegister={(fullName, phone, password) => void store.register(fullName, phone, password)}
          onUpdateName={(name) => void store.updateProfile(name)}
          onChangePassword={(current, next) => void store.changePassword(current, next)}
          onLogout={store.logout}
          onToast={store.toast}
        />
      )}

      <div
        className={store.toastMessage === '' ? 'toast' : 'toast show'}
        role="status"
        aria-live="polite"
      >
        {store.toastMessage}
      </div>
    </>
  );
}
