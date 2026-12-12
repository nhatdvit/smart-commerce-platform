'use client';

import QRCode from 'qrcode';
import { useEffect, useState } from 'react';

import { PageHeading } from '../primitives';

/** What the QR carries besides the address, so orders from it can be told apart later. */
const SOURCE = 'qr';

/** Pixel width of the PNG a person downloads: sharp enough to print at A5. */
const DOWNLOAD_WIDTH = 1024;

function withSource(address: string): string | null {
  try {
    const url = new URL(address);

    if (url.protocol !== 'https:' && url.protocol !== 'http:') {
      return null;
    }
    if (!url.searchParams.has('src')) {
      url.searchParams.set('src', SOURCE);
    }

    return url.toString();
  } catch {
    return null;
  }
}

const FILE_NAME = 'ma-qr-cua-hang.png';

/**
 * Saves the PNG. A `download` link on a data: URL is ignored by iPhone Safari
 * and by in-app browsers, so the image goes through a Blob instead: the share
 * sheet on a touch device (which offers "Lưu hình ảnh"), a plain download
 * elsewhere.
 */
async function saveQrImage(dataUrl: string): Promise<void> {
  const blob = await (await fetch(dataUrl)).blob();
  const file = new File([blob], FILE_NAME, { type: 'image/png' });
  const touch = window.matchMedia('(pointer: coarse)').matches;

  if (touch && typeof navigator.canShare === 'function' && navigator.canShare({ files: [file] })) {
    try {
      await navigator.share({ files: [file] });
    } catch (error) {
      // Closing the sheet is not a failure.
      if (!(error instanceof DOMException && error.name === 'AbortError')) {
        throw error;
      }
    }

    return;
  }

  const url = URL.createObjectURL(blob);
  const link = document.createElement('a');

  link.href = url;
  link.download = FILE_NAME;
  document.body.appendChild(link);
  link.click();
  link.remove();
  // After the browser has started the download.
  window.setTimeout(() => URL.revokeObjectURL(url), 10_000);
}

/**
 * The shop's QR code: scanning it opens the storefront, where the page then
 * offers to add itself to the home screen. The code only holds a link.
 */
export function QrCodeScreen() {
  const [address, setAddress] = useState('');
  const [dataUrl, setDataUrl] = useState<string | null>(null);
  const [downloadFailed, setDownloadFailed] = useState(false);

  // The storefront lives at the origin's root, the dashboard under a path.
  useEffect(() => {
    setAddress(window.location.origin + '/');
  }, []);

  const target = withSource(address);

  useEffect(() => {
    if (target === null) {
      setDataUrl(null);

      return;
    }

    let cancelled = false;

    QRCode.toDataURL(target, { width: DOWNLOAD_WIDTH, margin: 2, errorCorrectionLevel: 'M' })
      .then((url) => {
        if (!cancelled) {
          setDataUrl(url);
        }
      })
      .catch(() => {
        if (!cancelled) {
          setDataUrl(null);
        }
      });

    return () => {
      cancelled = true;
    };
  }, [target]);

  const insecure = target !== null && target.startsWith('http:');
  const local = target !== null && /\/\/(localhost|127\.0\.0\.1)/.test(target);

  return (
    <>
      <PageHeading
        title="Mã QR cửa hàng"
        description="In ra dán tại quầy: khách quét bằng camera là mở thẳng trang đặt món."
      />

      <div className="panel qr-panel">
        <label className="form-field">
          <span>Địa chỉ trang đặt món</span>
          <input
            type="url"
            inputMode="url"
            value={address}
            onChange={(event) => setAddress(event.target.value)}
            placeholder="https://tenmiencuaban.vn/"
          />
          <small className="field-hint">
            Mặc định là tên miền đang mở trang quản trị. Sửa nếu trang đặt món ở địa chỉ khác.
          </small>
          {address !== '' && target === null ? (
            <small className="field-error">Địa chỉ không hợp lệ.</small>
          ) : null}
          {insecure ? (
            <small className="field-error">
              Địa chỉ không dùng https: khách sẽ không cài được ứng dụng vào màn hình chính.
            </small>
          ) : null}
          {local ? (
            <small className="field-error">
              Đây là địa chỉ nội bộ: điện thoại của khách sẽ không mở được.
            </small>
          ) : null}
        </label>

        <div className="qr-preview">
          {dataUrl === null ? (
            <p className="panel-note">Nhập địa chỉ hợp lệ để tạo mã.</p>
          ) : (
            <img src={dataUrl} width={260} height={260} alt={`Mã QR mở ${target}`} />
          )}
        </div>

        <div className="qr-actions">
          <button
            type="button"
            className="btn btn-primary"
            disabled={dataUrl === null}
            onClick={() => {
              if (dataUrl !== null) {
                setDownloadFailed(false);
                saveQrImage(dataUrl).catch(() => setDownloadFailed(true));
              }
            }}
          >
            Tải ảnh PNG
          </button>
          <button
            type="button"
            className="btn"
            disabled={dataUrl === null}
            onClick={() => window.print()}
          >
            In
          </button>
        </div>

        {downloadFailed ? (
          <p className="field-error" role="alert">
            Chưa tải được. Hãy nhấn giữ (hoặc chuột phải) vào ảnh QR rồi chọn Lưu ảnh.
          </p>
        ) : null}

        <ul className="qr-notes">
          <li>
            Khách quét bằng camera điện thoại sẽ mở trang đặt món, rồi thấy lời mời thêm vào màn
            hình chính.
          </li>
          <li>
            iPhone phải mở bằng Safari mới thêm được. Nếu khách quét bằng Zalo hoặc Facebook, trang
            sẽ nhắc mở lại bằng Safari.
          </li>
        </ul>
      </div>
    </>
  );
}
