'use client';

import { useCallback, useEffect, useState, type ReactNode } from 'react';

import { useIdentity } from '@/hooks/useIdentity';
import { ApiError } from '@/lib/api-client';
import { canEditStoreProfile } from '@/lib/session-api';
import {
  SOCIAL_CHANNELS,
  draftFromProfile,
  loadStoreProfile,
  saveStoreProfile,
  type SocialChannel,
  type StoreProfileDraft,
} from '@/lib/store-api';

import { useAdminData } from '../AdminDataProvider';
import { PageHeading } from '../primitives';

/** Keyed by the API's field names, so a 422 lands under the right input. */
type Errors = Partial<Record<string, string>>;

const EMPTY_DRAFT: StoreProfileDraft = {
  phone: '',
  email: '',
  address: '',
  addressNote: '',
  links: { facebook: '', zalo: '', tiktok: '', instagram: '', youtube: '' },
};

/** What the storefront labels each channel, and what an owner may paste into it. */
const CHANNEL_FIELDS: Readonly<
  Record<
    SocialChannel,
    { readonly label: string; readonly placeholder: string; readonly hint: string }
  >
> = {
  facebook: {
    label: 'Facebook',
    placeholder: 'facebook.com/bepnhaminh',
    hint: 'Địa chỉ trang Facebook của quán.',
  },
  zalo: {
    label: 'Zalo',
    placeholder: '0901234567 hoặc zalo.me/0901234567',
    hint: 'Có thể nhập số điện thoại Zalo, hệ thống tự tạo liên kết zalo.me.',
  },
  tiktok: {
    label: 'TikTok',
    placeholder: 'tiktok.com/@bepnhaminh',
    hint: 'Địa chỉ kênh TikTok của quán.',
  },
  instagram: {
    label: 'Instagram',
    placeholder: 'instagram.com/bepnhaminh',
    hint: 'Để trống nếu quán không dùng.',
  },
  youtube: {
    label: 'YouTube',
    placeholder: 'youtube.com/@bepnhaminh',
    hint: 'Để trống nếu quán không dùng.',
  },
};

/** The API field a link box reports its error under. */
function linkField(channel: SocialChannel): string {
  return `${channel}_url`;
}

/**
 * "Thông tin cửa hàng": the phone, email, address and social accounts the
 * customer storefront shows in its footer.
 *
 * A page rather than a dialog: nine fields and a live explanation of what each
 * is for are more than a modal holds comfortably, and an owner opens this once
 * to set it up and rarely again.
 *
 * Owner-only to change, and the screen says so rather than hiding: a manager
 * who opens it sees what the customers see, with the boxes locked and a line
 * saying why. The server enforces the same split (`store.update`), so the
 * locked boxes are a courtesy, not the control.
 */
export function StoreProfileScreen() {
  const { notify, session } = useAdminData();
  const identity = useIdentity();
  const editable = identity !== null && canEditStoreProfile(identity.role);

  const [draft, setDraft] = useState<StoreProfileDraft>(EMPTY_DRAFT);
  /** What the server last said, so "unsaved changes" is a comparison and not a guess. */
  const [saved, setSaved] = useState<StoreProfileDraft>(EMPTY_DRAFT);
  const [updatedAt, setUpdatedAt] = useState<string | null>(null);
  const [loading, setLoading] = useState(true);
  const [loadError, setLoadError] = useState('');
  const [errors, setErrors] = useState<Errors>({});
  const [failure, setFailure] = useState('');
  const [saving, setSaving] = useState(false);

  const load = useCallback(async (): Promise<void> => {
    setLoading(true);
    setLoadError('');

    try {
      const profile = await loadStoreProfile();
      const loaded = draftFromProfile(profile);

      setDraft(loaded);
      setSaved(loaded);
      setUpdatedAt(profile.updated_at);
    } catch (error) {
      setLoadError(
        error instanceof ApiError && error.status === 403
          ? 'Tài khoản của bạn không có quyền xem thông tin cửa hàng.'
          : error instanceof Error
            ? error.message
            : 'Không tải được thông tin cửa hàng.',
      );
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    // Not before sign-in: the read would only come back 401 and be remembered
    // as a failure the operator never caused.
    if (session === 'signed-in') {
      void load();
    }
  }, [session, load]);

  function setText(key: 'phone' | 'email' | 'address' | 'addressNote', value: string): void {
    setDraft((current) => ({ ...current, [key]: value }));
    setErrors({});
  }

  function setLink(channel: SocialChannel, value: string): void {
    setDraft((current) => ({ ...current, links: { ...current.links, [channel]: value } }));
    setErrors({});
  }

  async function submit(): Promise<void> {
    setSaving(true);
    setFailure('');
    setErrors({});

    try {
      const profile = await saveStoreProfile(draft);
      const next = draftFromProfile(profile);

      // Re-read from the response, not kept as typed: what the form shows
      // after saving is what the storefront will show, including the
      // `https://` the form added and the trimming the server did.
      setDraft(next);
      setSaved(next);
      setUpdatedAt(profile.updated_at);
      notify('Đã lưu thông tin cửa hàng.');
    } catch (error) {
      setErrors(error instanceof ApiError ? error.fieldErrors() : {});
      setFailure(error instanceof Error ? error.message : 'Không lưu được thông tin cửa hàng.');
    } finally {
      setSaving(false);
    }
  }

  const dirty = JSON.stringify(draft) !== JSON.stringify(saved);

  return (
    <>
      <PageHeading
        title="Thông tin cửa hàng"
        description="Số điện thoại, địa chỉ và mạng xã hội hiển thị ở cuối trang của khách hàng."
      />

      {loading ? <p className="panel-note">Đang tải...</p> : null}

      {loadError === '' ? null : (
        <div className="panel">
          <p className="field-error" role="alert">
            {loadError}
          </p>
          <button type="button" className="btn" onClick={() => void load()}>
            Thử lại
          </button>
        </div>
      )}

      {loading || loadError !== '' ? null : (
        <form
          className="panel store-profile"
          noValidate
          onSubmit={(event) => {
            event.preventDefault();
            void submit();
          }}
        >
          {editable || identity === null ? null : (
            <p className="store-profile-lock" role="status">
              Chỉ chủ cửa hàng mới được thay đổi thông tin này. Bạn đang xem đúng nội dung khách
              hàng nhìn thấy.
            </p>
          )}

          <fieldset disabled={!editable || saving}>
            <legend>Liên hệ</legend>
            <div className="form-row">
              <Field label="Số điện thoại" error={errors.phone}>
                <input
                  inputMode="tel"
                  maxLength={20}
                  placeholder="0901 234 567"
                  value={draft.phone}
                  onChange={(event) => setText('phone', event.target.value)}
                />
              </Field>
              <Field label="Email" error={errors.email}>
                <input
                  type="email"
                  maxLength={254}
                  placeholder="hello@bepnhaminh.vn"
                  value={draft.email}
                  onChange={(event) => setText('email', event.target.value)}
                />
              </Field>
            </div>
          </fieldset>

          <fieldset disabled={!editable || saving}>
            <legend>Địa chỉ</legend>
            <Field label="Địa chỉ cửa hàng" error={errors.address}>
              <input
                maxLength={500}
                placeholder="12 Nguyễn Trãi, Quận 1, TP.HCM"
                value={draft.address}
                onChange={(event) => setText('address', event.target.value)}
              />
            </Field>
            <Field
              label="Chỉ đường (không bắt buộc)"
              error={errors.address_note}
              hint="Giúp khách tìm đến quán: hẻm, mốc dễ nhận biết, giờ mở cửa..."
            >
              <input
                maxLength={500}
                placeholder="Hẻm 42, cạnh trường tiểu học"
                value={draft.addressNote}
                onChange={(event) => setText('addressNote', event.target.value)}
              />
            </Field>
          </fieldset>

          <fieldset disabled={!editable || saving}>
            <legend>Mạng xã hội</legend>
            <div className="form-row">
              {SOCIAL_CHANNELS.map((channel) => {
                const field = CHANNEL_FIELDS[channel];

                return (
                  <Field
                    key={channel}
                    label={field.label}
                    error={errors[linkField(channel)]}
                    hint={field.hint}
                  >
                    <input
                      inputMode="url"
                      maxLength={255}
                      placeholder={field.placeholder}
                      value={draft.links[channel]}
                      onChange={(event) => setLink(channel, event.target.value)}
                    />
                  </Field>
                );
              })}
            </div>
          </fieldset>

          {failure === '' ? null : (
            <p className="field-error" role="alert">
              {failure}
            </p>
          )}

          <div className="store-profile-foot">
            <small>
              {updatedAt === null
                ? 'Chưa lưu lần nào.'
                : `Cập nhật lần cuối ${new Date(updatedAt).toLocaleString('vi-VN', {
                    dateStyle: 'short',
                    timeStyle: 'short',
                  })}.`}
            </small>
            {editable ? (
              <div className="store-profile-actions">
                <button
                  type="button"
                  className="btn"
                  disabled={!dirty || saving}
                  onClick={() => {
                    setDraft(saved);
                    setErrors({});
                    setFailure('');
                  }}
                >
                  Hoàn tác
                </button>
                <button type="submit" className="btn btn-primary" disabled={!dirty || saving}>
                  {saving ? 'Đang lưu...' : 'Lưu thay đổi'}
                </button>
              </div>
            ) : null}
          </div>
        </form>
      )}
    </>
  );
}

function Field({
  label,
  error,
  hint,
  children,
}: {
  readonly label: string;
  readonly error?: string | undefined;
  readonly hint?: string;
  readonly children: ReactNode;
}) {
  return (
    <label className="form-field">
      <span>{label}</span>
      {children}
      {error === undefined ? (
        hint === undefined ? null : (
          <small className="field-hint">{hint}</small>
        )
      ) : (
        <small className="field-error">{error}</small>
      )}
    </label>
  );
}
