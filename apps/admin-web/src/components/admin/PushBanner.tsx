'use client';

import type { StaffPush } from './use-staff-push';

export function PushBanner({ push }: { readonly push: StaffPush }) {
  if (!push.offer) {
    return null;
  }

  return (
    <div className="push-banner" role="status">
      {push.state === 'needs-install' ? (
        <span>
          Muốn nhận thông báo đơn mới trên iPhone: bấm <strong>Chia sẻ</strong> →{' '}
          <strong>Thêm vào MH chính</strong>, rồi mở trang quản trị từ biểu tượng đó.
        </span>
      ) : (
        <>
          <span>Nhận thông báo đơn mới trên thiết bị này, kể cả khi không mở trang.</span>
          <button
            type="button"
            className="btn btn-primary"
            disabled={push.busy}
            onClick={push.enable}
          >
            {push.busy ? 'Đang bật...' : 'Bật thông báo'}
          </button>
        </>
      )}
      <button type="button" className="btn" onClick={push.dismiss}>
        Để sau
      </button>
    </div>
  );
}
