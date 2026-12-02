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
import {
  composition,
  consumptionRanks,
  inboundValue,
  outboundValue,
  shelfValue,
  sparkPoints,
  valueHistory,
  type Slice,
} from '@/lib/stock-view';

import {
  IconAlert,
  IconBoxes,
  IconDownload,
  IconPlus,
  IconTrendUp,
  IconWallet,
  IconXCircle,
} from '../icons';
import { PageHeading } from '../primitives';
import { StockCard } from '../stock/StockCard';
import { StockEmpty, StockError, StockSkeleton } from '../stock/states';

/** How many of the newest movements the overview shows. */
const RECENT_LIMIT = 5;

/**
 * The slice colours, in the order the ring draws them.
 *
 * Six fixed hues rather than a generated ramp, because the legend beside the
 * ring carries every label and percentage as text - the colour is a pointer
 * from one to the other, not the information itself. Every one of them is
 * only ever a fill, never a background for text, so none of them has a
 * contrast requirement to meet.
 */
const SLICE_COLOURS = ['#14243b', '#f5b82e', '#5b8def', '#2f9e6e', '#9b6fd0', '#9aa5b5'] as const;

/**
 * The shelf at a glance, in V5's dashboard shape.
 *
 * Six tiles, then three panels - the value of the shelf over time, what that
 * value is made of, and the warnings to act on - then the shortfall list
 * beside the consumption ranking, then recent activity.
 *
 * Every figure is read or derived from the ledger. Where V5's prototype used
 * fixed numbers (its `conic-gradient` was a literal set of percentages) the
 * shape is kept and the data is computed; see `lib/stock-view.ts`.
 *
 * What V5 shows and this does not: ingredient photos (`image_url` is null for
 * every row and there is no upload endpoint) and the "Xuất / điều chỉnh"
 * action, because no endpoint records a manual adjustment yet. A control that
 * cannot do what it says is the dead button the dashboard audit named.
 */
export function StockOverviewScreen() {
  const identity = useIdentity();
  const { data, status, error, reload } = useStockOverview();
  const showMoney = identity !== null && canSeeMoney(identity.role);
  const canManage = identity !== null && canManageMenu(identity.role);

  const balances = data?.balances ?? [];
  const movements = data?.movements ?? [];

  const low = balances.filter((row) => row.is_low);
  const out = balances.filter(
    (row) => row.quantity.startsWith('-') || Number.parseFloat(row.quantity) === 0,
  );

  const total = shelfValue(balances);
  const slices = composition(balances);
  const ranks = consumptionRanks(movements);
  const history = valueHistory(movements, total);

  // Three of the six tiles are money, so a viewer without
  // `inventory.cost.read` sees three - and the grid has to be told, or it
  // keeps six columns for three cards.
  const cardCount = showMoney ? 6 : 3;

  return (
    <div className="stock-screen">
      <PageHeading
        title="Tồn kho nguyên liệu"
        description="Theo dõi tồn kho, cảnh báo nguyên liệu và hiệu quả sử dụng."
        actions={
          canManage ? (
            <>
              <Link className="btn" href="/stock/ingredients">
                <IconPlus size={15} /> Thêm nguyên liệu
              </Link>
              <Link className="btn btn-primary" href="/stock/receipts">
                <IconDownload size={15} /> Nhập kho
              </Link>
            </>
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
          <div className={`stock-cards ${cardCount === 6 ? 'is-six' : 'is-three'}`}>
            {showMoney ? (
              <StockCard
                title="Giá trị tồn kho"
                value={moneyFromString(String(total))}
                foot="Theo giá vốn bình quân"
                icon={<IconWallet size={17} />}
              />
            ) : null}
            <StockCard
              title="Tổng nguyên liệu"
              value={balances.length}
              foot="Đang quản lý"
              icon={<IconBoxes size={17} />}
            />
            <StockCard
              title="Sắp hết hàng"
              value={low.length}
              foot={low.length === 0 ? 'Chưa có cảnh báo nào' : 'Cần nhập thêm'}
              icon={<IconAlert size={17} />}
              tone="warn"
            />
            <StockCard
              title="Hết hàng"
              value={out.length}
              foot="Tồn kho bằng hoặc dưới 0"
              icon={<IconXCircle size={17} />}
              tone="danger"
            />
            {showMoney ? (
              <StockCard
                title="Giá trị nhập kho"
                value={moneyFromString(String(inboundValue(movements)))}
                foot="Theo nhật ký"
                icon={<IconDownload size={17} />}
              />
            ) : null}
            {showMoney ? (
              <StockCard
                title="Giá trị xuất kho"
                value={moneyFromString(String(outboundValue(movements)))}
                foot="Theo nhật ký"
                icon={<IconTrendUp size={17} />}
              />
            ) : null}
          </div>

          <div className="stock-dash-top">
            <section className="panel" aria-labelledby="stock-trend-heading">
              <h2 id="stock-trend-heading" className="stock-panel-title">
                Biến động giá trị tồn kho
              </h2>
              {showMoney ? (
                <ValueChart series={history} />
              ) : (
                <p className="stock-note">Cần quyền xem giá vốn để thấy giá trị tồn kho.</p>
              )}
            </section>

            <section className="panel" aria-labelledby="stock-mix-heading">
              <h2 id="stock-mix-heading" className="stock-panel-title">
                Cơ cấu giá trị tồn kho
              </h2>
              {showMoney ? (
                <CompositionRing slices={slices} total={total} />
              ) : (
                <p className="stock-note">Cần quyền xem giá vốn để thấy cơ cấu tồn kho.</p>
              )}
            </section>

            <section className="panel" aria-labelledby="stock-warn-heading">
              <h2 id="stock-warn-heading" className="stock-panel-title">
                Cảnh báo cần xử lý ({low.length})
              </h2>
              {low.length === 0 ? (
                <p className="stock-note">Không có cảnh báo tồn kho.</p>
              ) : (
                <div>
                  {low.map((row) => (
                    <div className="stock-alert-row" key={row.ingredient_id}>
                      <div>
                        <b>{row.ingredient_name}</b>
                        <p>
                          Còn {quantityWithUnit(row.quantity, row.base_unit_code)}
                          {row.min_stock === null ? '' : ` · Tối thiểu ${quantity(row.min_stock)}`}
                        </p>
                      </div>
                      <span className="stock-tag is-low">Sắp hết</span>
                    </div>
                  ))}
                </div>
              )}
              <div className="stock-panel-foot">
                <Link className="btn" href="/stock/ingredients">
                  Xem nguyên liệu →
                </Link>
              </div>
            </section>
          </div>

          <div className="stock-dash-bottom">
            <section className="panel" aria-labelledby="stock-restock-heading">
              <h2 id="stock-restock-heading" className="stock-panel-title">
                Nguyên liệu cần bổ sung ({low.length})
              </h2>
              {low.length === 0 ? (
                <p className="stock-note">Mọi nguyên liệu đang trên mức tồn tối thiểu.</p>
              ) : (
                <RestockTable rows={low} canManage={canManage} />
              )}
            </section>

            <section className="panel" aria-labelledby="stock-consumed-heading">
              <h2 id="stock-consumed-heading" className="stock-panel-title">
                Top nguyên liệu tiêu hao
              </h2>
              {!showMoney ? (
                <p className="stock-note">Cần quyền xem giá vốn để thấy giá trị tiêu hao.</p>
              ) : ranks.length === 0 ? (
                <p className="stock-note">Chưa có giao dịch xuất kho nào.</p>
              ) : (
                <>
                  <div className="stock-ranks">
                    {ranks.map((row, index) => (
                      <div key={row.label}>
                        <div className="stock-rank-head">
                          <b>
                            {index + 1}. {row.label}
                          </b>
                          <b>{moneyFromString(String(row.value))}</b>
                        </div>
                        <span className="stock-rank-track" aria-hidden="true">
                          <span style={{ width: `${row.share}%` }} />
                        </span>
                      </div>
                    ))}
                  </div>
                  <p className="stock-subtle">Theo giá trị xuất kho đã ghi nhận trong nhật ký.</p>
                </>
              )}
            </section>
          </div>

          <section className="panel" aria-labelledby="stock-recent-heading">
            <div className="panel-head">
              <h2 id="stock-recent-heading" className="stock-panel-title">
                Hoạt động kho gần đây
              </h2>
              <Link className="panel-link" href="/stock/ledger">
                Nhật ký đầy đủ →
              </Link>
            </div>
            {movements.length === 0 ? (
              <p className="stock-note">Chưa có giao dịch kho nào.</p>
            ) : (
              <MovementTable
                movements={movements.slice(0, RECENT_LIMIT)}
                showMoney={showMoney}
                compact
              />
            )}
          </section>
        </>
      )}
    </div>
  );
}

/** The chart's drawing area inside its viewBox. */
const BOX = { left: 46, right: 536, top: 28, bottom: 174 } as const;

/**
 * What the shelf has been worth, reconstructed backwards from the ledger.
 *
 * Not a trend line over time: the x axis is the last few movements, because
 * that is what the data actually indexes. Labelling it with dates would
 * imply a daily series nobody is storing.
 *
 * The SVG is `aria-hidden` and the same series is given as a sentence
 * underneath, which is what makes a drawn shape answerable by a screen
 * reader without inventing a table of its own.
 */
function ValueChart({ series }: { readonly series: readonly number[] | null }) {
  if (series === null) {
    return (
      <p className="stock-note">Cần ít nhất hai giao dịch kho để dựng lại biến động giá trị tồn.</p>
    );
  }

  const ceiling = Math.max(1, ...series) * 1.15;
  const points = sparkPoints(series, BOX, ceiling);
  const line = points.map((point) => `${point.x.toFixed(1)},${point.y.toFixed(1)}`).join(' ');
  const first = series[0] ?? 0;
  const last = series[series.length - 1] ?? 0;

  return (
    <>
      <svg className="stock-chart" viewBox="0 0 560 210" role="img" aria-hidden="true">
        {[0, 1, 2, 3, 4].map((step) => {
          const y = BOX.top + (step * (BOX.bottom - BOX.top)) / 4;

          return (
            <g key={step}>
              <line className="grid-line" x1={BOX.left} x2={BOX.right} y1={y} y2={y} />
              <text x={0} y={y + 3.5}>
                {Math.round((ceiling * (1 - step / 4)) / 1000)}K
              </text>
            </g>
          );
        })}
        <polygon
          className="area"
          points={`${BOX.left},${BOX.bottom} ${line} ${BOX.right},${BOX.bottom}`}
        />
        <polyline className="line" points={line} />
        {points.map((point, index) => (
          <circle className="dot" key={index} cx={point.x} cy={point.y} r={3.5} />
        ))}
        <text x={BOX.left} y={197}>
          Cũ nhất
        </text>
        <text x={BOX.right - 42} y={197}>
          Hiện tại
        </text>
      </svg>
      <p className="stock-subtle">
        Dựng lại từ {series.length - 1} giao dịch gần nhất: từ {moneyFromString(String(first))} đến{' '}
        {moneyFromString(String(last))}.
      </p>
    </>
  );
}

/**
 * Where the money on the shelf is sitting.
 *
 * The ring is `aria-hidden` and the legend carries the same figures as text,
 * so the colours are decoration over a readable list rather than the only
 * way to read the panel.
 */
function CompositionRing({
  slices,
  total,
}: {
  readonly slices: readonly Slice[];
  readonly total: number;
}) {
  if (slices.length === 0) {
    return <p className="stock-note">Chưa có giá vốn để tính giá trị tồn.</p>;
  }

  let running = 0;
  const stops = slices.map((slice, index) => {
    const start = running;

    running += slice.share;

    return `${SLICE_COLOURS[index % SLICE_COLOURS.length]} ${start.toFixed(2)}% ${running.toFixed(2)}%`;
  });

  return (
    <div className="stock-composition">
      <div
        className="stock-donut"
        aria-hidden="true"
        style={{ background: `conic-gradient(${stops.join(',')})` }}
      >
        <div>
          <b>{moneyFromString(String(total))}</b>
          <small>Tổng giá trị</small>
        </div>
      </div>
      <div className="stock-legend">
        {slices.map((slice, index) => (
          <div className="stock-legend-row" key={slice.label}>
            <span>
              <em
                className="stock-legend-swatch"
                aria-hidden="true"
                style={{ background: SLICE_COLOURS[index % SLICE_COLOURS.length] }}
              />
              <span className="stock-legend-name" title={slice.label}>
                {slice.label}
              </span>
            </span>
            <b>{slice.share.toFixed(1)}%</b>
          </div>
        ))}
      </div>
    </div>
  );
}

/**
 * What to buy, and how much of it.
 *
 * "Đề xuất nhập" is the shortfall against the shop's own minimum - arithmetic
 * on two numbers it already set, not a forecast. Nothing here predicts
 * demand; that needs consumption history the shop does not have yet.
 */
function RestockTable({
  rows,
  canManage,
}: {
  readonly rows: readonly StockBalance[];
  readonly canManage: boolean;
}) {
  return (
    <div className="table-wrap">
      <table className="data-table stock-table">
        <thead>
          <tr>
            <th>NGUYÊN LIỆU</th>
            <th>TỒN KHO</th>
            <th>TỐI THIỂU</th>
            <th>ĐỀ XUẤT NHẬP</th>
            {canManage ? <th /> : null}
          </tr>
        </thead>
        <tbody>
          {rows.map((row) => {
            const have = Number.parseFloat(row.quantity);
            const minimum = row.min_stock === null ? 0 : Number.parseFloat(row.min_stock);
            const short = Math.max(0, minimum - have);

            return (
              <tr key={row.ingredient_id}>
                <td>
                  <strong>{row.ingredient_name}</strong>
                  <small className="cell-sub">{row.ingredient_code}</small>
                </td>
                <td className="num">{quantityWithUnit(row.quantity, row.base_unit_code)}</td>
                <td className="num">
                  {row.min_stock === null ? (
                    <span className="dim">chưa đặt</span>
                  ) : (
                    quantity(row.min_stock)
                  )}
                </td>
                <td className="num">
                  {/* Back through the same formatter as every other
                      quantity, rather than through Intl: these screens are
                      pre-rendered and hydrated, and two ICU data sets would
                      disagree about the group separator. */}
                  <strong>{quantityWithUnit(short.toFixed(4), row.base_unit_code)}</strong>
                </td>
                {canManage ? (
                  <td>
                    <Link className="table-action" href="/stock/receipts">
                      Nhập kho →
                    </Link>
                  </td>
                ) : null}
              </tr>
            );
          })}
        </tbody>
      </table>
    </div>
  );
}

/** The ledger table, shared by the overview and the ledger screen. */
export function MovementTable({
  movements,
  showMoney,
  compact = false,
}: {
  readonly movements: readonly StockMovement[];
  readonly showMoney: boolean;
  readonly compact?: boolean;
}) {
  return (
    <div className="table-wrap">
      <table className="data-table stock-table">
        <thead>
          <tr>
            <th>THỜI GIAN</th>
            <th>LOẠI GIAO DỊCH</th>
            <th>NGUYÊN LIỆU</th>
            <th>BIẾN ĐỘNG</th>
            <th>TỒN SAU</th>
            {showMoney ? <th>GIÁ TRỊ</th> : null}
            <th>THAM CHIẾU</th>
            {compact ? null : <th>NGƯỜI THỰC HIỆN</th>}
          </tr>
        </thead>
        <tbody>
          {movements.map((move) => (
            <tr key={move.id}>
              <td>{move.occurred_at.slice(0, 16).replace('T', ' ')}</td>
              <td>
                <span className={isInbound(move.type) ? 'stock-tag is-in' : 'stock-tag is-out'}>
                  {MOVEMENT_TYPE_LABELS[move.type]}
                </span>
              </td>
              <td>
                <strong>{move.ingredient_name}</strong>
              </td>
              {/* The sign is already in the value and is not reconstructed
                  from the type, so the two cannot disagree. */}
              <td className="num">{quantityWithUnit(move.quantity, move.base_unit_code)}</td>
              <td className="num">{quantity(move.balance_after)}</td>
              {showMoney ? (
                <td className="num">
                  {move.total_cost_amount === undefined
                    ? '—'
                    : moneyFromString(move.total_cost_amount)}
                </td>
              ) : null}
              <td>
                {move.reference_type === null ? (
                  <span className="dim">—</span>
                ) : (
                  <span className="cell-sub">{move.reference_type}</span>
                )}
              </td>
              {compact ? null : (
                <td>
                  {/* Null for a movement the system posted, and said so
                      rather than guessing at a name. */}
                  {move.actor_name ?? <span className="dim">hệ thống</span>}
                </td>
              )}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}
