'use client';

import Link from 'next/link';

import { useIdentity } from '@/hooks/useIdentity';
import { useStockOverview } from '@/hooks/useInventory';
import {
  MOVEMENT_TYPE_LABELS,
  isInbound,
  type StockBalance,
  type StockMovement,
} from '@/lib/inventory-api';
import { moneyFromString, quantity, quantityWithUnit } from '@/lib/numbers';
import { canManageMenu, canSeeMoney } from '@/lib/session-api';

import { IconAlert, IconBoxes, IconDownload, IconXCircle } from '../icons';
import { Metric, PageHeading } from '../primitives';
import { StockEmpty, StockError, StockSkeleton } from '../stock/states';

/** How many of the newest movements the overview shows. */
const RECENT_LIMIT = 8;

/**
 * The shelf at a glance.
 *
 * Answers the three questions a shop opens this screen with: what is the
 * stock worth, what is running out, and what moved recently. Everything is
 * read from the ledger - there is no figure here that someone typed in.
 */
export function StockOverviewScreen() {
  const identity = useIdentity();
  const { data, status, error, reload } = useStockOverview();
  const showMoney = identity !== null && canSeeMoney(identity.role);
  // Receiving goods needs the same grant as deciding what is stocked. The
  // kitchen would be refused at the endpoint, so it is not offered the way in.
  const canReceive = identity !== null && canManageMenu(identity.role);

  const balances = data?.balances ?? [];
  const movements = data?.movements ?? [];

  const low = balances.filter((row) => row.is_low);
  const negative = balances.filter((row) => row.quantity.startsWith('-'));

  // Summed as whole đồng from the string the API sent. Only shown to a
  // viewer the server actually gave the figures to.
  const totalValue = balances.reduce(
    (sum, row) =>
      sum + (row.value_amount === undefined ? 0 : Number.parseInt(row.value_amount, 10)),
    0,
  );

  return (
    <div className="stock-screen">
      <PageHeading
        title="Tổng quan kho"
        description="Giá trị tồn, nguyên liệu sắp hết và những gì vừa xuất nhập."
        actions={
          canReceive ? (
            <Link className="btn btn-primary" href="/stock/receipts">
              <IconDownload size={15} /> Nhập kho
            </Link>
          ) : null
        }
      />

      {status === 'error' ? (
        <StockError message={error} onRetry={reload} />
      ) : status === 'loading' && data === null ? (
        <StockSkeleton />
      ) : balances.length === 0 ? (
        <StockEmpty title="Kho chưa có nguyên liệu nào">
          Thêm nguyên liệu ở màn <Link href="/stock/ingredients">Nguyên liệu</Link>, rồi tạo phiếu
          nhập để ghi số lượng thực tế.
        </StockEmpty>
      ) : (
        <>
          <div className="metrics">
            {showMoney ? (
              <Metric
                title="Giá trị tồn kho"
                value={moneyFromString(String(totalValue))}
                icon={<IconBoxes size={18} />}
                color="#e9f0ff"
                foot={`${balances.length} nguyên liệu đang dùng`}
              />
            ) : null}
            <Metric
              title="Sắp hết"
              value={low.length}
              icon={<IconAlert size={18} />}
              color="#fff0e9"
              foot={low.length === 0 ? 'Chưa có cảnh báo nào' : 'Dưới ngưỡng tồn tối thiểu'}
            />
            <Metric
              title="Tồn âm"
              value={negative.length}
              icon={<IconXCircle size={18} />}
              color="#fdeaea"
              /*
               * Negative stock is allowed by design - inventory records and
               * never blocks a sale - so this is a prompt to check the data,
               * not an error the shop did something wrong.
               */
              foot={
                negative.length === 0
                  ? 'Sổ sách khớp thực tế'
                  : 'Thiếu phiếu nhập hoặc công thức sai'
              }
            />
          </div>

          {low.length === 0 ? null : (
            <section className="panel" aria-labelledby="stock-low-heading">
              <div className="panel-head">
                <h2 id="stock-low-heading">Cần mua thêm</h2>
                <Link className="panel-link" href="/stock/ingredients">
                  Xem tất cả →
                </Link>
              </div>
              <ul className="stock-low-list">
                {low.map((row) => (
                  <LowRow key={row.ingredient_id} row={row} />
                ))}
              </ul>
            </section>
          )}

          <section className="panel" aria-labelledby="stock-recent-heading">
            <div className="panel-head">
              <h2 id="stock-recent-heading">Xuất nhập gần đây</h2>
              <Link className="panel-link" href="/stock/ledger">
                Nhật ký đầy đủ →
              </Link>
            </div>
            {movements.length === 0 ? (
              <p className="stock-note">Chưa có giao dịch kho nào.</p>
            ) : (
              <ul className="stock-move-list">
                {movements.slice(0, RECENT_LIMIT).map((move) => (
                  <MovementRow key={move.id} move={move} showMoney={showMoney} />
                ))}
              </ul>
            )}
          </section>
        </>
      )}
    </div>
  );
}

function LowRow({ row }: { readonly row: StockBalance }) {
  return (
    <li className="stock-low-row">
      <span className="stock-low-name" title={row.ingredient_name}>
        {row.ingredient_name}
      </span>
      <span className="stock-low-figures">
        <b>{quantityWithUnit(row.quantity, row.base_unit_code)}</b>
        {row.min_stock === null ? null : <small>tối thiểu {quantity(row.min_stock)}</small>}
      </span>
    </li>
  );
}

function MovementRow({
  move,
  showMoney,
}: {
  readonly move: StockMovement;
  readonly showMoney: boolean;
}) {
  const inbound = isInbound(move.type);

  return (
    <li className="stock-move-row">
      {/* The direction is a word and an icon, never colour alone. */}
      <span className={inbound ? 'stock-move-tag is-in' : 'stock-move-tag is-out'}>
        {MOVEMENT_TYPE_LABELS[move.type]}
      </span>
      <span className="stock-move-name" title={move.ingredient_name}>
        {move.ingredient_name}
      </span>
      <span className="stock-move-qty">{quantity(move.quantity)}</span>
      {showMoney && move.total_cost_amount !== undefined ? (
        <span className="stock-move-cost">{moneyFromString(move.total_cost_amount)}</span>
      ) : null}
    </li>
  );
}
