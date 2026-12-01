'use client';

import Link from 'next/link';
import { useState } from 'react';

import { useIdentity } from '@/hooks/useIdentity';
import { useReceipts } from '@/hooks/useInventory';
import { ApiError } from '@/lib/api-client';
import {
  RECEIPT_STATUS_LABELS,
  createReceipt,
  postReceipt,
  type PurchaseReceipt,
  type ReceiptDraft,
} from '@/lib/inventory-api';
import { moneyFromString } from '@/lib/numbers';
import { canManageMenu, canSeeMoney } from '@/lib/session-api';

import { useAdminData } from '../AdminDataProvider';
import { IconClock, IconDownload, IconReceipt } from '../icons';
import { PageHeading } from '../primitives';
import { ReceiptEntryForm } from '../stock/ReceiptEntryForm';
import { StockCard } from '../stock/StockCard';
import { StockError, StockSkeleton } from '../stock/states';

/**
 * Goods receiving, as V5 shapes it: the entry form IS the screen.
 *
 * A receipt is a draft until someone commits it, and committing is the
 * moment a purchase becomes stock - units are converted, freight is spread
 * across the lines, and the weighted average cost is recalculated. The two
 * buttons are those two steps, because that is how a delivery actually
 * arrives: typed in first, checked against the goods second.
 *
 * "Ghi nhận nhập kho" does both in one go for the common case where the
 * goods are already on the counter, which is why it is the primary action.
 */
export function PurchaseReceiptsScreen() {
  const identity = useIdentity();
  const { notify } = useAdminData();
  const { data, status, error, reload } = useReceipts();
  const [busy, setBusy] = useState<'draft' | 'post' | null>(null);
  const [busyId, setBusyId] = useState<string | null>(null);

  const canManage = identity !== null && canManageMenu(identity.role);
  const showMoney = identity !== null && canSeeMoney(identity.role);
  const receipts = data?.receipts ?? [];

  const posted = receipts.filter((receipt) => receipt.status === 'POSTED');
  const drafts = receipts.filter((receipt) => receipt.status === 'DRAFT');
  const postedTotal = posted.reduce(
    (sum, receipt) => sum + Number.parseInt(receipt.total_amount.amount, 10),
    0,
  );

  /**
   * Creates the receipt, and commits it when asked.
   *
   * Posting is a second request on purpose. The receipt exists either way -
   * if committing fails because a line's units cannot be converted, what was
   * typed in is already saved as a draft and can be fixed, rather than
   * thrown away with the error.
   */
  async function submit(draft: ReceiptDraft, commit: boolean): Promise<void> {
    setBusy(commit ? 'post' : 'draft');
    try {
      const created = await createReceipt(draft);

      if (!commit) {
        notify(`Đã lưu phiếu nháp ${created.code}. Kiểm tra rồi bấm Ghi sổ.`);
        reload();

        return;
      }

      await postReceipt(created.id);
      notify(`Đã ghi sổ ${created.code}. Tồn kho và giá vốn đã cập nhật.`);
      reload();
    } catch (cause: unknown) {
      // The server's message is the useful one here: it names the line whose
      // units could not be converted, which a generic failure would hide.
      notify(describe(cause, 'Không ghi nhận được phiếu nhập.'));
    } finally {
      setBusy(null);
    }
  }

  async function post(receipt: PurchaseReceipt): Promise<void> {
    setBusyId(receipt.id);
    try {
      await postReceipt(receipt.id);
      notify(`Đã ghi sổ ${receipt.code}. Tồn kho và giá vốn đã cập nhật.`);
      reload();
    } catch (cause: unknown) {
      notify(describe(cause, 'Không ghi sổ được phiếu nhập.'));
    } finally {
      setBusyId(null);
    }
  }

  return (
    <div className="stock-screen">
      <PageHeading
        title="Nhập kho"
        description="Tạo phiếu nhập nguyên liệu. Ghi sổ là lúc tồn kho và giá vốn thay đổi."
      />

      {/*
       * V5's tab row. "Xuất kho" is not among them: no endpoint records a
       * manual issue or adjustment yet, so the third tab would open nothing.
       */}
      <div className="stock-tabs">
        <button type="button" className="btn is-current" aria-current="page">
          <IconDownload size={15} /> Nhập kho
        </button>
        <Link className="btn" href="/stock/ledger">
          <IconClock size={15} /> Lịch sử giao dịch
        </Link>
      </div>

      {status === 'error' ? (
        <StockError message={error} onRetry={reload} />
      ) : status === 'loading' && data === null ? (
        <StockSkeleton />
      ) : (
        <>
          <div className="stock-cards is-three">
            <StockCard
              title="Tổng nhập kho"
              value={showMoney ? moneyFromString(String(postedTotal)) : posted.length}
              foot={showMoney ? 'Các phiếu đã ghi sổ' : 'Phiếu đã ghi sổ'}
              icon={<IconDownload size={17} />}
            />
            <StockCard
              title="Phiếu đã ghi sổ"
              value={posted.length}
              foot="Đã vào tồn kho và giá vốn"
              icon={<IconReceipt size={17} />}
            />
            {/*
             * V5 counts suppliers in this third tile. There is a suppliers
             * table but no endpoint and no rows yet, so it would always read
             * 0. Drafts waiting to be checked is the figure this screen can
             * answer truthfully, and the one somebody would act on.
             */}
            <StockCard
              title="Phiếu nháp"
              value={drafts.length}
              foot={drafts.length === 0 ? 'Không có phiếu chờ' : 'Chờ kiểm tra rồi ghi sổ'}
              icon={<IconClock size={17} />}
              tone={drafts.length === 0 ? 'neutral' : 'warn'}
            />
          </div>

          {canManage ? (
            <ReceiptEntryForm
              ingredients={data?.ingredients ?? []}
              units={data?.units ?? []}
              busy={busy}
              onSubmit={(draft, commit) => void submit(draft, commit)}
            />
          ) : null}

          <section className="panel" aria-labelledby="receipt-history-heading">
            <div className="panel-head">
              <h2 id="receipt-history-heading" className="stock-panel-title">
                Lịch sử nhập kho gần đây
              </h2>
              <Link className="panel-link" href="/stock/ledger">
                Nhật ký kho →
              </Link>
            </div>

            {receipts.length === 0 ? (
              <p className="stock-note">
                Chưa có phiếu nhập nào. Phiếu đầu tiên sẽ hiện ở đây sau khi lưu.
              </p>
            ) : (
              <div className="table-wrap">
                <table className="data-table stock-table">
                  <thead>
                    <tr>
                      <th>MÃ PHIẾU</th>
                      <th>NGÀY NHẬP</th>
                      <th>TRẠNG THÁI</th>
                      <th>SỐ DÒNG</th>
                      <th>TIỀN HÀNG</th>
                      <th>CHIẾT KHẤU</th>
                      <th>VẬN CHUYỂN</th>
                      <th>TỔNG CỘNG</th>
                      {canManage ? <th /> : null}
                    </tr>
                  </thead>
                  <tbody>
                    {receipts.map((receipt) => (
                      <tr key={receipt.id}>
                        <td>
                          <strong>{receipt.code}</strong>
                          {receipt.note === null ? null : (
                            <small className="cell-sub">{receipt.note}</small>
                          )}
                        </td>
                        <td>
                          {receipt.purchased_at === null ? (
                            <span className="dim">—</span>
                          ) : (
                            receipt.purchased_at.slice(0, 10)
                          )}
                        </td>
                        <td>
                          {/* Status carries its own word, never colour alone. */}
                          <span
                            className={`status ${receipt.status === 'POSTED' ? 'done' : 'wait'}`}
                          >
                            {RECEIPT_STATUS_LABELS[receipt.status]}
                          </span>
                        </td>
                        <td className="num">{receipt.items.length}</td>
                        <td className="num">{moneyFromString(receipt.subtotal_amount.amount)}</td>
                        <td className="num">{moneyFromString(receipt.discount_amount.amount)}</td>
                        <td className="num">{moneyFromString(receipt.shipping_amount.amount)}</td>
                        <td className="num">
                          <strong>{moneyFromString(receipt.total_amount.amount)}</strong>
                        </td>
                        {canManage ? (
                          <td>
                            {receipt.status === 'DRAFT' ? (
                              <button
                                type="button"
                                className="btn btn-primary"
                                disabled={busyId !== null}
                                onClick={() => void post(receipt)}
                              >
                                {busyId === receipt.id ? 'Đang ghi sổ…' : 'Ghi sổ'}
                              </button>
                            ) : (
                              // A posted receipt is never edited: its figures
                              // are what the shop paid, and ledger entries
                              // derive from them. A correction is a reversing
                              // entry.
                              <span className="dim">đã khoá</span>
                            )}
                          </td>
                        ) : null}
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </section>
        </>
      )}
    </div>
  );
}

function describe(cause: unknown, fallback: string): string {
  return cause instanceof ApiError ? (cause.body?.message ?? fallback) : fallback;
}
