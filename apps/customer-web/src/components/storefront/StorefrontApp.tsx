'use client';

import { useCallback, useEffect, useState } from 'react';

import { CartDrawer } from './CartDrawer';
import { CategoryBar } from './CategoryBar';
import { DeliveryBanner } from './DeliveryBanner';
import { FloatingCartButton } from './FloatingCartButton';
import { HeroSection } from './HeroSection';
import { MobileAccountButton } from './MobileAccountButton';
import { InstallBanner } from './InstallBanner';
import { ModalLayer } from './ModalLayer';
import { OffersSection } from './OffersSection';
import { ProductSections } from './ProductSections';
import { SidePanels } from './SidePanels';
import { SiteFooter } from './SiteFooter';
import { SiteHeader } from './SiteHeader';
import { IconGift, IconHome, IconLeaf, IconMenuList, IconScooter, IconStar } from './icons';
import type { NavTarget } from './nav';
import { revealStart, scrollToSection, scrollToTop } from './scroll';
import { usePinnedHeader } from './use-pinned-header';
import { useStoreProfile } from './use-store-profile';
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
  const storeProfile = useStoreProfile();
  const layerOpen = store.drawerOpen || store.modal !== null;
  const headerPinned = usePinnedHeader('hero');

  /*
   * Which section the reader asked for last, so the header nav and the mobile
   * bar both show where they are. Driven by taps alone, deliberately: the
   * page scrolls smoothly, and an IntersectionObserver watching the sections
   * would fire part-way through that animation and move the highlight off the
   * item just tapped.
   */
  const [activeNav, setActiveNav] = useState<NavTarget>('top');

  const navigate = useCallback((target: NavTarget) => {
    setActiveNav(target);
    if (target === 'top') {
      scrollToTop();
    } else {
      scrollToSection(target);
    }
  }, []);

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
        activeNav={activeNav}
        onSearchChange={store.setSearch}
        onNavigate={navigate}
        onOpenCart={() => store.setDrawerOpen(true)}
        onOpenLogin={() => store.setModal({ kind: 'login' })}
        onOpenProfile={() => store.setModal({ kind: 'profile' })}
      />

      <main className="page" id="top">
        {/* Above the hero, which is tall enough on a phone to push this off the first screen. */}
        <InstallBanner />
        <HeroSection />

        <div className="main-column">
          <CategoryBar
            categories={store.categories}
            active={store.categoryFilter}
            // A tab: the list below changes under the bar. The page only moves
            // when the reader is far down the old list, back to the new one's start.
            onSelect={(category) => {
              store.setCategoryFilter(category);
              setActiveNav('menu');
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
              serviceDate={store.serviceDate}
              onAdd={store.addToCart}
              onToggleFavorite={store.toggleFavorite}
              onViewProduct={(productId) => store.setModal({ kind: 'product', productId })}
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

      <SiteFooter
        categories={store.categories}
        profile={storeProfile}
        onSelectCategory={(categoryId) => {
          store.setCategoryFilter(categoryId);
          navigate('menu');
        }}
      />

      <FloatingCartButton count={store.totals.count} onOpen={() => store.setDrawerOpen(true)} />

      {/*
       * The same two destinations as the header nav above, so a tap here
       * highlights the row AND the header item. "Tích điểm" and the account
       * button open a layer rather than going anywhere - the rewards panel
       * the header scrolls to is `display: none` at this width - so neither
       * takes the current-item state.
       */}
      <div className="mobile-bar">
        <button
          type="button"
          className={activeNav === 'top' ? 'mobile-bar-active' : undefined}
          aria-current={activeNav === 'top' ? true : undefined}
          onClick={() => navigate('top')}
        >
          <IconHome size={22} />
          <span>Trang chủ</span>
        </button>
        <button
          type="button"
          className={activeNav === 'menu' ? 'mobile-bar-active' : undefined}
          aria-current={activeNav === 'menu' ? true : undefined}
          onClick={() => navigate('menu')}
        >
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
          earliestCollection={store.earliestCollection}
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
          cartNoticeDays={store.cartNoticeDays}
          earliestCollection={store.earliestCollection}
          serviceDate={store.serviceDate}
          onClose={store.closeLayers}
          onAddMenuItem={(menuItemId, quantity, optionIds) => {
            store.addMenuItem(menuItemId, quantity, optionIds);
            store.closeLayers();
          }}
          onBuyNow={store.buyNow}
          onPlaceOrder={(draft) => void store.placeOrder(draft)}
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
