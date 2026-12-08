'use client';

import { useId, useState, type ReactNode } from 'react';
import Link from 'next/link';

import type { CurrentCustomer, LoyaltyStanding } from '@/lib/auth-api';
import { formatCollectionDate, type MenuProductCard } from '@/lib/menu-api';
import {
  type CheckoutDraft,
  type FulfillmentType,
  type OrderConfirmation,
  type PaymentMethod,
} from '@/lib/order-api';
import { ORDER_STATUS_LABELS } from '@/lib/order-status-labels';

import { IconBag, IconCheckCircle, IconGift, IconLogout, IconShield, IconUser } from './icons';
import { ProductDialog } from './ProductDialog';
import { BankTransferPanel, CopyButton, TransferReportForm } from './payment-widgets';
import { PushOptIn } from './PushOptIn';
import { CartTotalsRows } from './CartContents';
import type { CartTotals, ModalView } from './use-storefront';

interface ModalShellProps {
  readonly title: string;
  /** Optional leading icon, shown before the title. */
  readonly icon?: ReactNode;
  readonly onClose: () => void;
  readonly children: ReactNode;
}

function ModalShell({ title, icon, onClose, children }: ModalShellProps) {
  const titleId = useId();

  return (
    <div className="modal" role="dialog" aria-modal="true" aria-labelledby={titleId}>
      <div className="modal-head">
        <h3 id={titleId}>
          {icon} {title}
        </h3>
        <button type="button" className="close" onClick={onClose}>
          ✕
        </button>
      </div>
      <div>{children}</div>
    </div>
  );
}

interface CheckoutFormProps {
  readonly totals: CartTotals;
  readonly busy: boolean;
  readonly error: string;
  readonly currentCustomer: CurrentCustomer | null;
  /** Days of notice this basket needs; 0 for food off today's tray. */
  readonly noticeDays: number;
  /** The first day this basket may be collected (`Y-m-d`); '' when it is today's. */
  readonly earliestCollection: string;
  readonly onPlace: (draft: CheckoutDraft) => void;
  readonly onInvalid: (message: string) => void;
}

/** Matches `note` on CreateOrderRequest; the server refuses anything longer. */
const NOTE_MAX_LENGTH = 500;

/** Prefilled from the signed-in customer's own profile, still editable - someone else may be picking up the order. */
function CheckoutForm({
  totals,
  busy,
  error,
  currentCustomer,
  noticeDays,
  earliestCollection,
  onPlace,
  onInvalid,
}: CheckoutFormProps) {
  const [name, setName] = useState(currentCustomer?.name ?? '');
  const [phone, setPhone] = useState(currentCustomer?.phone ?? '');
  const [fulfillmentType, setFulfillmentType] = useState<FulfillmentType>('PICKUP');
  const [address, setAddress] = useState('');
  const [method, setMethod] = useState<PaymentMethod>('CASH');
  /*
   * A preordered basket opens on the first day it can be had, which is the
   * answer most customers want and the only one that is certainly valid. It
   * stays editable for someone who wants it later.
   */
  const [collectionDate, setCollectionDate] = useState(earliestCollection);
  const [note, setNote] = useState('');
  const [showErrors, setShowErrors] = useState(false);

  const needsDate = noticeDays > 0;
  const trimmedName = name.trim();
  const trimmedPhone = phone.trim();
  const trimmedAddress = address.trim();
  const trimmedNote = note.trim();

  /*
   * One message per field, so a rejected submit says which field it means.
   * Kept no stricter than CreateOrderRequest on the server, which only
   * requires a delivery address to be present: a short but real address
   * ("Flc", a building name) failed a five-character minimum here and the
   * toast never said which field it meant.
   */
  const nameError =
    trimmedName.length >= 2 ? '' : 'Vui lòng nhập tên người nhận (ít nhất 2 ký tự).';
  const phoneError = /^[0-9+().\s-]{9,15}$/.test(trimmedPhone)
    ? ''
    : 'Số điện thoại chưa hợp lệ (9-15 ký tự).';
  const addressError =
    fulfillmentType === 'PICKUP' || trimmedAddress !== '' ? '' : 'Vui lòng nhập địa chỉ giao hàng.';
  /*
   * The same rule the server enforces, said here first: a dish made to order
   * cannot be collected before it can be made. The server checks it again in
   * the store's own timezone and refuses, so this is a courtesy, not the
   * guarantee (CLAUDE.md section 6).
   */
  const dateError = !needsDate
    ? ''
    : collectionDate === ''
      ? 'Vui lòng chọn ngày nhận hàng.'
      : earliestCollection !== '' && collectionDate < earliestCollection
        ? `Món đặt trước cần ${noticeDays} ngày, sớm nhất là ${formatCollectionDate(earliestCollection)}.`
        : '';
  const firstError =
    [nameError, phoneError, addressError, dateError].find((message) => message !== '') ?? '';

  function submit() {
    if (busy) {
      return;
    }
    if (firstError !== '') {
      setShowErrors(true);
      onInvalid(firstError);

      return;
    }
    onPlace({
      contactName: trimmedName,
      contactPhone: trimmedPhone,
      fulfillmentType,
      paymentMethod: method,
      // Omitted rather than sent empty, so a blank box stores NULL.
      ...(fulfillmentType === 'DELIVERY' ? { deliveryAddressLine: trimmedAddress } : {}),
      // Only a basket that needs notice carries a day; the server refuses one
      // that should have had it anyway.
      ...(needsDate ? { collectionDate } : {}),
      ...(trimmedNote === '' ? {} : { note: trimmedNote }),
    });
  }

  return (
    <>
      {!needsDate ? null : (
        <div className="form-row">
          <label htmlFor="collectionDate">Ngày nhận hàng *</label>
          <input
            id="collectionDate"
            type="date"
            min={earliestCollection === '' ? undefined : earliestCollection}
            aria-invalid={showErrors && dateError !== ''}
            value={collectionDate}
            onChange={(event) => setCollectionDate(event.target.value)}
          />
          <p className="form-hint-note">
            Đơn có món làm theo đơn: cần đặt trước {noticeDays} ngày
            {earliestCollection === ''
              ? ''
              : `, sớm nhất là ${formatCollectionDate(earliestCollection)}`}
            .
          </p>
          {showErrors && dateError !== '' ? <p className="form-error">{dateError}</p> : null}
        </div>
      )}
      <div className="form-row">
        <label htmlFor="customerName">Tên người nhận *</label>
        <input
          id="customerName"
          maxLength={100}
          placeholder="Họ và tên"
          aria-invalid={showErrors && nameError !== ''}
          value={name}
          onChange={(event) => setName(event.target.value)}
        />
        {showErrors && nameError !== '' ? <p className="form-error">{nameError}</p> : null}
      </div>
      <div className="form-row">
        <label htmlFor="customerPhone">Số điện thoại *</label>
        <input
          id="customerPhone"
          inputMode="tel"
          maxLength={15}
          placeholder="09xxxxxxxx"
          aria-invalid={showErrors && phoneError !== ''}
          value={phone}
          onChange={(event) => setPhone(event.target.value)}
        />
        {showErrors && phoneError !== '' ? <p className="form-error">{phoneError}</p> : null}
      </div>
      <div className="form-row">
        <label htmlFor="fulfillmentType">Hình thức nhận hàng</label>
        <select
          id="fulfillmentType"
          value={fulfillmentType}
          onChange={(event) =>
            setFulfillmentType(event.target.value === 'DELIVERY' ? 'DELIVERY' : 'PICKUP')
          }
        >
          <option value="PICKUP">Nhận tại quán</option>
          <option value="DELIVERY">Giao hàng</option>
        </select>
      </div>
      {fulfillmentType === 'DELIVERY' ? (
        <div className="form-row">
          <label htmlFor="deliveryAddress">Địa chỉ giao hàng *</label>
          <input
            id="deliveryAddress"
            maxLength={255}
            placeholder="Số nhà, đường, phường/xã..."
            aria-invalid={showErrors && addressError !== ''}
            value={address}
            onChange={(event) => setAddress(event.target.value)}
          />
          {showErrors && addressError !== '' ? <p className="form-error">{addressError}</p> : null}
        </div>
      ) : null}
      <div className="form-row">
        <label htmlFor="payMethod">Phương thức thanh toán</label>
        <select
          id="payMethod"
          value={method}
          onChange={(event) =>
            setMethod(event.target.value === 'BANK_TRANSFER' ? 'BANK_TRANSFER' : 'CASH')
          }
        >
          <option value="CASH">Tiền mặt khi nhận hàng</option>
          <option value="BANK_TRANSFER">Chuyển khoản VietQR</option>
        </select>
      </div>
      {/*
       * The whole order's instruction for the kitchen and the counter - "không
       * rau", "ít đường", "giao trước 7h". Optional, and never a place to
       * change what was ordered or what it costs: the server reprices every
       * line from the live menu and ignores anything written here.
       */}
      <div className="form-row">
        <label htmlFor="orderNote">Ghi chú cho đơn hàng</label>
        <textarea
          id="orderNote"
          rows={3}
          maxLength={NOTE_MAX_LENGTH}
          placeholder="VD: Không rau, ít đường, giao trước 7h..."
          value={note}
          onChange={(event) => setNote(event.target.value)}
        />
        <p className="form-hint">
          Không bắt buộc. {note.length}/{NOTE_MAX_LENGTH} ký tự.
        </p>
      </div>
      {error === '' ? null : <p className="notice">{error}</p>}
      <CartTotalsRows totals={totals} />
      <button
        className="btn btn-yellow"
        type="button"
        disabled={busy || totals.discountPending}
        onClick={submit}
      >
        {busy ? 'Đang xử lý...' : 'Xác nhận đặt món →'}
      </button>
    </>
  );
}

interface AuthFormProps {
  readonly busy: boolean;
  readonly error: string;
  readonly onLogin: (phone: string, password: string) => void;
  readonly onRegister: (fullName: string, phone: string, password: string) => void;
}

/** Phone + password, registering or signing in - see `RegisterRequest`/`LoginRequest` on the backend. */
function AuthForm({ busy, error, onLogin, onRegister }: AuthFormProps) {
  const [mode, setMode] = useState<'login' | 'register'>('login');
  const [fullName, setFullName] = useState('');
  const [phone, setPhone] = useState('');
  const [password, setPassword] = useState('');

  function submit() {
    if (busy) {
      return;
    }
    if (mode === 'login') {
      onLogin(phone.trim(), password);
    } else {
      onRegister(fullName.trim(), phone.trim(), password);
    }
  }

  return (
    <>
      {mode === 'register' ? (
        <div className="form-row">
          <label htmlFor="authFullName">Họ và tên</label>
          <input
            id="authFullName"
            maxLength={150}
            placeholder="Họ và tên"
            value={fullName}
            onChange={(event) => setFullName(event.target.value)}
          />
        </div>
      ) : null}
      <div className="form-row">
        <label htmlFor="authPhone">Số điện thoại</label>
        <input
          id="authPhone"
          inputMode="tel"
          maxLength={20}
          placeholder="09xxxxxxxx"
          value={phone}
          onChange={(event) => setPhone(event.target.value)}
        />
      </div>
      <div className="form-row">
        <label htmlFor="authPassword">Mật khẩu</label>
        <input
          id="authPassword"
          type="password"
          maxLength={255}
          placeholder="Tối thiểu 8 ký tự"
          value={password}
          onChange={(event) => setPassword(event.target.value)}
        />
      </div>
      {error === '' ? null : <p className="notice">{error}</p>}
      <button className="btn btn-yellow" type="button" disabled={busy} onClick={submit}>
        {mode === 'login' ? 'Đăng nhập' : 'Đăng ký'} →
      </button>
      <p className="modal-note">
        {mode === 'login' ? (
          <>
            Chưa có tài khoản?{' '}
            <button type="button" className="link-button" onClick={() => setMode('register')}>
              Đăng ký ngay
            </button>
          </>
        ) : (
          <>
            Đã có tài khoản?{' '}
            <button type="button" className="link-button" onClick={() => setMode('login')}>
              Đăng nhập
            </button>
          </>
        )}
      </p>
    </>
  );
}

interface ProfileFormProps {
  readonly customer: CurrentCustomer;
  readonly profileBusy: boolean;
  readonly profileError: string;
  readonly passwordBusy: boolean;
  readonly passwordError: string;
  readonly onUpdateName: (name: string) => void;
  readonly onChangePassword: (currentPassword: string, newPassword: string) => void;
  readonly onLogout: () => void;
}

/** A signed-in customer's own name, password and sign-out - see `ProfileController` on the backend. */
function ProfileForm({
  customer,
  profileBusy,
  profileError,
  passwordBusy,
  passwordError,
  onUpdateName,
  onChangePassword,
  onLogout,
}: ProfileFormProps) {
  const [name, setName] = useState(customer.name);
  const [currentPassword, setCurrentPassword] = useState('');
  const [newPassword, setNewPassword] = useState('');
  const nameChanged = name.trim() !== customer.name && name.trim() !== '';
  const initial = (customer.name.trim()[0] ?? '?').toLocaleUpperCase('vi');

  return (
    <>
      <div className="profile-identity">
        <span className="profile-avatar" aria-hidden="true">
          {initial}
        </span>
        <div>
          <strong>{customer.name}</strong>
          <small>{customer.phone}</small>
        </div>
      </div>

      <Link href="/orders" className="btn btn-outline btn-centered">
        <IconBag size={17} /> Đơn hàng của tôi
      </Link>

      <div className="form-row">
        <label htmlFor="profileName">Họ và tên</label>
        <input
          id="profileName"
          maxLength={150}
          value={name}
          onChange={(event) => setName(event.target.value)}
        />
      </div>
      {profileError === '' ? null : <p className="notice">{profileError}</p>}
      <button
        className="btn btn-yellow"
        type="button"
        disabled={profileBusy || !nameChanged}
        onClick={() => onUpdateName(name.trim())}
      >
        Lưu thay đổi →
      </button>

      <div className="profile-section">
        <h4 className="modal-subheading">
          <IconShield size={15} /> Đổi mật khẩu
        </h4>
        <div className="form-row">
          <label htmlFor="profileCurrentPassword">Mật khẩu hiện tại</label>
          <input
            id="profileCurrentPassword"
            type="password"
            maxLength={255}
            value={currentPassword}
            onChange={(event) => setCurrentPassword(event.target.value)}
          />
        </div>
        <div className="form-row">
          <label htmlFor="profileNewPassword">Mật khẩu mới</label>
          <input
            id="profileNewPassword"
            type="password"
            maxLength={255}
            placeholder="Tối thiểu 8 ký tự"
            value={newPassword}
            onChange={(event) => setNewPassword(event.target.value)}
          />
        </div>
        {passwordError === '' ? null : <p className="notice">{passwordError}</p>}
        <button
          type="button"
          className="btn btn-outline btn-centered"
          disabled={passwordBusy || currentPassword === '' || newPassword === ''}
          onClick={() => {
            onChangePassword(currentPassword, newPassword);
            setCurrentPassword('');
            setNewPassword('');
          }}
        >
          Đổi mật khẩu
        </button>
      </div>

      <button
        type="button"
        className="btn btn-danger-outline btn-centered logout-button"
        onClick={onLogout}
      >
        <IconLogout size={17} /> Đăng xuất
      </button>
    </>
  );
}

type ConfirmStepState = 'done' | 'active' | 'pending';

/**
 * Four display steps over the real order/payment state - never a status of
 * its own (CLAUDE.md section 6: order state and payment state stay separate
 * machines). The second step's label is whatever `confirmation.status`
 * actually is right now, so it reads correctly whichever status an order is
 * created in; only "paid" and "completed" are inferred, from the real
 * payment/order fields.
 */
function confirmSteps(
  confirmation: OrderConfirmation,
): readonly { readonly label: string; readonly state: ConfirmStepState }[] {
  const paid = confirmation.paymentStatus === 'PAID';
  const completed = confirmation.status === 'COMPLETED';

  return [
    { label: 'Đã đặt hàng', state: 'done' },
    {
      label: ORDER_STATUS_LABELS[confirmation.status] ?? confirmation.status,
      state: paid || completed ? 'done' : 'active',
    },
    { label: 'Đã thanh toán', state: paid ? 'done' : 'pending' },
    { label: 'Hoàn thành', state: completed ? 'done' : 'pending' },
  ];
}

/**
 * The one-line payment summary at the bottom - cash never needs a "chờ xác
 * nhận" state since nothing is collected until pickup/delivery; bank
 * transfer reads `transferReported` (set the moment this tab's own report
 * succeeds) ahead of a page reload actually bringing back `PROCESSING`.
 */
function paymentStatusText(confirmation: OrderConfirmation, transferReported: boolean): string {
  if (confirmation.paymentMethod === 'CASH') {
    return confirmation.cash?.collectAt === 'ON_DELIVERY'
      ? 'Tiền mặt khi nhận hàng giao tới'
      : 'Tiền mặt khi nhận hàng tại quán';
  }
  if (confirmation.paymentStatus === 'PAID') {
    return 'Đã thanh toán';
  }
  if (transferReported || confirmation.paymentStatus === 'PROCESSING') {
    return 'Chờ xác nhận thanh toán';
  }

  return 'Chưa thanh toán';
}

interface OrderConfirmedProps {
  readonly confirmation: OrderConfirmation;
  readonly onClose: () => void;
  readonly onToast: (message: string) => void;
}

/**
 * Its own dialog shell, not `ModalShell` - the approved design (vietqr-popup
 * mock) has a header, QR/bank grid and status tracker no other modal needs,
 * so it draws the `.modal` box itself instead of forcing that layout through
 * the generic icon+title header every other modal in this file shares.
 */
function OrderConfirmed({ confirmation, onClose, onToast }: OrderConfirmedProps) {
  const { bankTransfer, cash } = confirmation;
  const titleId = useId();
  const [transferReported, setTransferReported] = useState(false);
  const steps = confirmSteps(confirmation);
  const createdTime = new Date(confirmation.createdAt).toLocaleTimeString('vi-VN', {
    hour: '2-digit',
    minute: '2-digit',
  });

  return (
    <div className="modal confirm-modal" role="dialog" aria-modal="true" aria-labelledby={titleId}>
      <button type="button" className="close confirm-close" aria-label="Đóng" onClick={onClose}>
        ✕
      </button>

      <header className="confirm-head">
        <div className="confirm-badge" aria-hidden="true">
          <IconCheckCircle size={32} />
        </div>
        <div>
          <h3 id={titleId}>Đặt hàng thành công</h3>
          <p>
            Cảm ơn <strong>{confirmation.contactName}</strong>! Đơn hàng đã được ghi nhận.
          </p>
          <div className="confirm-order-chip">
            <span>Mã đơn hàng</span>
            <strong>{confirmation.orderCode}</strong>
            <CopyButton value={confirmation.orderCode} label="Sao chép mã đơn" onToast={onToast} />
          </div>
        </div>
      </header>

      <div className="confirm-body">
        <PushOptIn
          orders={[{ id: confirmation.orderId, guestOrderToken: confirmation.guestOrderToken }]}
        />

        {bankTransfer === null ? null : (
          <section className="confirm-section">
            <h4>Thanh toán chuyển khoản</h4>
            <p className="modal-note">Quét mã bằng app ngân hàng, hoặc chuyển khoản thủ công:</p>

            <BankTransferPanel
              bankTransfer={bankTransfer}
              orderCode={confirmation.orderCode}
              onToast={onToast}
            />

            <p className="confirm-info">
              Sau khi chuyển khoản, vui lòng xác nhận để cửa hàng kiểm tra và xác nhận thanh toán -
              mã QR không phải là bằng chứng đã thanh toán.
            </p>

            <div className="confirm-section-label">XÁC NHẬN THANH TOÁN</div>

            <TransferReportForm
              orderId={confirmation.orderId}
              guestOrderToken={confirmation.guestOrderToken}
              onReported={() => setTransferReported(true)}
            />
          </section>
        )}

        {cash === null ? null : (
          <section className="confirm-section">
            <h4>Thanh toán tiền mặt</h4>
            <p className="modal-note">
              {cash.collectAt === 'ON_DELIVERY'
                ? 'Thanh toán tiền mặt khi nhận hàng giao tới.'
                : 'Thanh toán tiền mặt khi nhận hàng tại quán.'}
            </p>
          </section>
        )}

        {/* Read back from the server's own copy of the order, not from the
            form state, so what is shown is what the kitchen will see. */}
        {confirmation.note === null ? null : (
          <section className="confirm-section">
            <h4>Ghi chú của bạn</h4>
            <p className="confirm-note">{confirmation.note}</p>
          </section>
        )}

        <section className="confirm-section confirm-status">
          <h4>Trạng thái đơn hàng</h4>
          <div className="confirm-steps">
            {steps.map((step, index) => (
              <div key={index} className={`confirm-step is-${step.state}`}>
                <i>{step.state === 'done' ? '✓' : null}</i>
                {step.label}
                {index === 0 ? <small>{createdTime}</small> : null}
              </div>
            ))}
          </div>
          <div className="confirm-payment-status">
            <span>Thanh toán</span>
            <strong>{paymentStatusText(confirmation, transferReported)}</strong>
          </div>
        </section>
      </div>

      <footer className="confirm-foot">
        <button className="btn btn-yellow" type="button" onClick={onClose}>
          Hoàn tất
        </button>
      </footer>
    </div>
  );
}

/**
 * The member's balance, and where to spend it. Redemption happens at the
 * counter, where staff look the member up by phone number and the server takes
 * the points; the storefront has no endpoint that spends them.
 */
function RewardInfo({ balance }: { readonly balance: number }) {
  return (
    <>
      <p>
        Bạn đang có <strong>{balance} điểm</strong>.
      </p>
      <p className="modal-note">
        Để đổi điểm lấy món, vui lòng đọc số điện thoại thành viên cho nhân viên tại quán.
      </p>
    </>
  );
}

interface ModalLayerProps {
  readonly view: ModalView;
  readonly totals: CartTotals;
  readonly loyaltyBalance: LoyaltyStanding | null;
  readonly cardsByProductId: ReadonlyMap<string, MenuProductCard>;
  readonly currentCustomer: CurrentCustomer | null;
  readonly authBusy: boolean;
  readonly authError: string;
  readonly profileBusy: boolean;
  readonly profileError: string;
  readonly passwordBusy: boolean;
  readonly passwordError: string;
  readonly checkoutBusy: boolean;
  readonly checkoutError: string;
  /** Days of notice the basket needs, and the first day it may be collected. */
  readonly cartNoticeDays: number;
  readonly earliestCollection: string;
  /** The store's own today (`Y-m-d`), for a dish dialog's preorder note. */
  readonly serviceDate: string;
  readonly onClose: () => void;
  readonly onAddMenuItem: (
    menuItemId: string,
    quantity: number,
    optionIds: readonly string[],
  ) => void;
  readonly onBuyNow: (menuItemId: string, quantity: number, optionIds: readonly string[]) => void;
  readonly onPlaceOrder: (draft: CheckoutDraft) => void;
  readonly onInvalidCheckout: (message: string) => void;
  readonly onLogin: (phone: string, password: string) => void;
  readonly onRegister: (fullName: string, phone: string, password: string) => void;
  readonly onUpdateName: (name: string) => void;
  readonly onChangePassword: (currentPassword: string, newPassword: string) => void;
  readonly onLogout: () => void;
  readonly onToast: (message: string) => void;
}

export function ModalLayer({
  view,
  totals,
  loyaltyBalance,
  cardsByProductId,
  currentCustomer,
  authBusy,
  authError,
  profileBusy,
  profileError,
  passwordBusy,
  passwordError,
  checkoutBusy,
  checkoutError,
  cartNoticeDays,
  earliestCollection,
  serviceDate,
  onClose,
  onAddMenuItem,
  onBuyNow,
  onPlaceOrder,
  onInvalidCheckout,
  onLogin,
  onRegister,
  onUpdateName,
  onChangePassword,
  onLogout,
  onToast,
}: ModalLayerProps) {
  if (view.kind === 'product') {
    const card = cardsByProductId.get(view.productId);
    if (card === undefined) {
      return null;
    }

    return (
      <ProductDialog
        key={card.productId}
        card={card}
        serviceDate={serviceDate}
        onClose={onClose}
        onAddToCart={onAddMenuItem}
        onBuyNow={onBuyNow}
      />
    );
  }

  if (view.kind === 'checkout') {
    return (
      <ModalShell title="Xác nhận đặt hàng" onClose={onClose}>
        <CheckoutForm
          totals={totals}
          busy={checkoutBusy}
          error={checkoutError}
          currentCustomer={currentCustomer}
          noticeDays={cartNoticeDays}
          earliestCollection={earliestCollection}
          onPlace={onPlaceOrder}
          onInvalid={onInvalidCheckout}
        />
      </ModalShell>
    );
  }

  if (view.kind === 'rewards') {
    return (
      <ModalShell title="Điểm thưởng của bạn" icon={<IconGift size={20} />} onClose={onClose}>
        <RewardInfo balance={loyaltyBalance?.balance ?? 0} />
      </ModalShell>
    );
  }

  if (view.kind === 'login') {
    return (
      <ModalShell title="Tài khoản thành viên" onClose={onClose}>
        <AuthForm busy={authBusy} error={authError} onLogin={onLogin} onRegister={onRegister} />
      </ModalShell>
    );
  }

  if (view.kind === 'profile') {
    if (currentCustomer === null) {
      return null;
    }

    return (
      <ModalShell title="Hồ sơ của bạn" icon={<IconUser size={18} />} onClose={onClose}>
        <ProfileForm
          customer={currentCustomer}
          profileBusy={profileBusy}
          profileError={profileError}
          passwordBusy={passwordBusy}
          passwordError={passwordError}
          onUpdateName={onUpdateName}
          onChangePassword={onChangePassword}
          onLogout={onLogout}
        />
      </ModalShell>
    );
  }

  return <OrderConfirmed confirmation={view.confirmation} onClose={onClose} onToast={onToast} />;
}
