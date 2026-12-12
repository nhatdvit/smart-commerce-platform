import type { CurrentCustomer } from '@/lib/auth-api';

import { IconUser } from './icons';

interface MobileAccountButtonProps {
  readonly currentCustomer: CurrentCustomer | null;
  readonly onOpenLogin: () => void;
  readonly onOpenProfile: () => void;
}

/**
 * The account slot of the bottom bar. The header has no room for it on a
 * phone, so this is where a customer sees whether they are signed in, and the
 * way to their orders, password and sign-out (all inside the profile dialog).
 */
export function MobileAccountButton({
  currentCustomer,
  onOpenLogin,
  onOpenProfile,
}: MobileAccountButtonProps) {
  if (currentCustomer === null) {
    return (
      <button type="button" onClick={onOpenLogin}>
        <IconUser size={22} />
        <span>Đăng nhập</span>
      </button>
    );
  }

  // A Vietnamese name ends with the given name, the one people go by.
  const givenName = currentCustomer.name.trim().split(' ').pop() ?? currentCustomer.name;

  return (
    <button
      type="button"
      onClick={onOpenProfile}
      aria-label={`Tài khoản của ${currentCustomer.name}`}
    >
      <i className="mobile-avatar" aria-hidden="true">
        {(givenName[0] ?? '?').toLocaleUpperCase('vi')}
      </i>
      <span>{givenName}</span>
    </button>
  );
}
