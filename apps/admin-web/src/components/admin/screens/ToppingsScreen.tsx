'use client';

import { useCallback, useEffect, useState } from 'react';

import { listToppingGroups, saveToppingGroup, type ToppingGroup } from '@/lib/modifiers-api';
import { money } from '@/lib/money';

import { IconPlus } from '../icons';
import { PageHeading } from '../primitives';
import { ToppingGroupDialog } from '../toppings/ToppingGroupDialog';

/** "Bắt buộc · chọn 1", "Tùy chọn · tối đa 3". */
function ruleLabel(group: ToppingGroup): string {
  const base = group.minSelect === 0 ? 'Tùy chọn' : `Bắt buộc · ít nhất ${group.minSelect}`;

  return group.maxSelect === null ? base : `${base} · tối đa ${group.maxSelect}`;
}

export function ToppingsScreen() {
  const [groups, setGroups] = useState<readonly ToppingGroup[]>([]);
  const [busy, setBusy] = useState(true);
  const [error, setError] = useState('');
  // null: closed. 'new': an empty form.
  const [editing, setEditing] = useState<ToppingGroup | 'new' | null>(null);

  const load = useCallback(async () => {
    setBusy(true);
    try {
      setGroups(await listToppingGroups());
      setError('');
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : 'Không tải được danh sách topping.');
    } finally {
      setBusy(false);
    }
  }, []);

  useEffect(() => {
    void load();
  }, [load]);

  const close = useCallback(() => setEditing(null), []);

  return (
    <>
      <PageHeading
        title="Topping"
        description="Tạo nhóm tùy chọn, rồi gắn vào món ở màn Thực đơn."
        actions={
          <button type="button" className="btn btn-primary" onClick={() => setEditing('new')}>
            <IconPlus size={15} /> Tạo nhóm topping
          </button>
        }
      />

      {error === '' ? (
        <section className="panel">
          <div className="panel-title">
            <h3>Nhóm topping ({groups.length})</h3>
            <span className="panel-note" aria-live="polite">
              {busy ? 'Đang tải...' : ''}
            </span>
          </div>

          {groups.length === 0 ? (
            <div className="empty">
              <strong>{busy ? 'Đang tải...' : 'Chưa có nhóm topping nào'}</strong>
              {busy ? 'Vui lòng đợi trong giây lát.' : 'Bấm "Tạo nhóm topping" để bắt đầu.'}
            </div>
          ) : (
            groups.map((group) => (
              <div className="coupon" key={group.id}>
                <div>
                  <strong>
                    {group.name}
                    {group.status === 'DRAFT' ? <span className="status">Tạm ẩn</span> : null}
                  </strong>
                  <small>{ruleLabel(group)}</small>
                  <small>
                    {group.options
                      .map(
                        (option) =>
                          `${option.name} (+${money(option.priceDelta)})${
                            option.isAvailable ? '' : ' - hết'
                          }`,
                      )
                      .join(', ')}
                  </small>
                </div>
                <button type="button" className="btn" onClick={() => setEditing(group)}>
                  Sửa
                </button>
              </div>
            ))
          )}
        </section>
      ) : (
        <div className="panel empty">
          <strong>Không tải được danh sách topping</strong>
          {error}
        </div>
      )}

      {editing === null ? null : (
        <ToppingGroupDialog
          editing={editing === 'new' ? null : editing}
          onCancel={close}
          onSave={async (draft) => {
            await saveToppingGroup(editing === 'new' ? null : editing.id, draft);
            close();
            await load();
          }}
        />
      )}
    </>
  );
}
