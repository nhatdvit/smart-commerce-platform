'use client';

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
import { moneyFromString, quantity } from '@/lib/numbers';
import { canManageMenu } from '@/lib/session-api';

import { useAdminData } from '../AdminDataProvider';
import { IconPlus } from '../icons';
import { PageHeading } from '../primitives';
import { ReceiptFormDialog } from '../stock/ReceiptFormDialog';
import { StockEmpty, StockError, StockSkeleton } from '../stock/states';

/**
 * Goods receiving.
 *
 * A receipt is a draft until someone commits it, and committing is the
 * moment a purchase becomes stock: units are converted, freight is spread
 * across the lines, and the weighted average cost is recalculated. The
 * screen makes that two deliberate steps rather than one, because that is
 * how a delivery actually arrives - typed in first, checked against the
 * goods second.
 */
export function PurchaseReceiptsScreen() {
  const identity = useIdentity();
  const { notify } = useAdminData();
  const { data, status, error, reload } = useReceipts();
  const [creating, setCreating] = useState(false);
  const [busyId, setBusyId] = useState<string | null>(null);

  const canManage = identity !== null && canManageMenu(identity.role);
  const receipts = data?.receipts ?? [];

  async function create(draft: ReceiptDraft): Promise<void> {
    setBusyId('new');
    try {
      await createReceipt(draft);
      notify('Đã tạo phiếu nhập nháp. Kiểm tra rồi bấm Ghi sổ.');
      setCreating(false);
      reload();
    } catch (cause: unknown) {
      notify(describe(cause, 'Không tạo được phiếu nhập.'));
    } finally {
      setBusyId(null);
    }
  }

  async function post(receipt: PurchaseReceipt): Promise<void> {
    setBusyId(receipt.id);
    try {
      await postReceipt(receipt.id);
      notify(`Đã ghi sổ ${receipt.code}. Tồn kho và giá vốn đã cập nhật.`);
      reload();
    } catch (cause: unknown) {
      // The server's message is the useful one here: it names the line whose
      // units could not be converted, which a generic failure would hide.
      notify(describe(cause, 'Không ghi sổ được phiếu nhập.'));
    } finally {
      setBusyId(null);
    }
  }

  return (
    <div className="stock-screen">
      <PageHeading
        title="Nhập kho"
        description="Ghi lại hàng đã mua. Ghi sổ là lúc tồn kho và giá vốn thay đổi."
        actions={
          canManage ? (
            <button type="button" className="btn btn-primary" onClick={() => setCreating(true)}>
              <IconPlus size={15} /> Tạo phiếu nhập
            </button>
          ) : null
        }
      />

      {status === 'error' ? (
        <StockError message={error} onRetry={reload} />
      ) : status === 'loading' && data === null ? (
        <StockSkeleton />
      ) : receipts.length === 0 ? (
        <StockEmpty title="Chưa có phiếu nhập nào">
          {canManage
            ? 'Tạo phiếu nhập đầu tiên để ghi nhận hàng đã mua và tính giá vốn.'
            : 'Chưa có phiếu nhập nào được ghi nhận.'}
        </StockEmpty>
      ) : (
        <div className="table-wrap">
          <table className="data-table stock-table">
            <thead>
              <tr>
                <th>MÃ PHIẾU</th>
                <th>TRẠNG THÁI</th>
                <th>SỐ DÒNG</th>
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
                  </td>
                  <td>
                    {/* Status carries its own word, never colour alone. */}
                    <span className={`status ${receipt.status === 'POSTED' ? 'done' : 'wait'}`}>
                      {RECEIPT_STATUS_LABELS[receipt.status]}
                    </span>
                  </td>
                  <td className="num">{receipt.items.length}</td>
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
                        // A posted receipt is never edited: its figures are
                        // what the shop paid, and ledger entries derive from
                        // them. A correction is a reversing entry.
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

      {creating ? (
        <ReceiptFormDialog
          ingredients={data?.ingredients ?? []}
          units={data?.units ?? []}
          busy={busyId === 'new'}
          onCancel={() => setCreating(false)}
          onSave={(draft) => void create(draft)}
        />
      ) : null}
    </div>
  );
}

function describe(cause: unknown, fallback: string): string {
  return cause instanceof ApiError ? (cause.body?.message ?? fallback) : fallback;
}

/** Exported for the overview screen's "recently received" summary. */
export function receiptLineCount(receipt: PurchaseReceipt): string {
  return quantity(String(receipt.items.length));
}
