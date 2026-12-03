'use client';

import Link from 'next/link';
import { useState } from 'react';

import type { ProfitData } from '@/hooks/useProfitReport';
import { moneyFromString } from '@/lib/numbers';
import {
  formatRatio,
  summariseProfit,
  type ProductProfit,
  type ProfitReport,
  type ProfitSummary,
} from '@/lib/profit-api';

/** Dishes shown before "xem tất cả". */
const PRODUCT_PREVIEW = 8;

export interface ProfitOverviewProps {
  readonly profit: ProfitData;
  readonly rangeLabel: string;
}

/**
 * Lãi hay lỗ for the chosen window, and which dishes it came from.
 *
 * The headline never states a profit the data cannot support: it says
 * "ước tính" when today's costs stood in for missing ones, and "chưa xác định"
 * when some dishes have no cost at all.
 */
export function ProfitOverview({ profit, rangeLabel }: ProfitOverviewProps) {
  const { report, error } = profit;

  return (
    <section className="panel profit-panel" aria-labelledby="profit-title">
      <div className="panel-head">
        <div>
          <h2 id="profit-title">Lãi / lỗ trong kỳ</h2>
          <p className="panel-sub">{rangeLabel}</p>
        </div>
        <Link className="panel-link" href="/expenses">
          Ghi chi phí <span aria-hidden="true">→</span>
        </Link>
      </div>

      {error === '' ? null : (
        <p className="dash-warning" role="status">
          {report === null ? error : `Số liệu có thể chưa mới nhất: ${error}`}{' '}
          <button type="button" className="table-action" onClick={profit.reload}>
            Thử lại
          </button>
        </p>
      )}

      {report === null ? (
        error === '' ? (
          <p className="panel-empty" role="status">
            Đang tính lãi lỗ…
          </p>
        ) : null
      ) : (
        <ProfitBody report={report} />
      )}
    </section>
  );
}

function headline(summary: ProfitSummary): { title: string; value: string; note: string } {
  const net = moneyFromString(summary.netProfit);
  const prefix = summary.certainty === 'estimated' ? 'Ước tính ' : '';

  switch (summary.outcome) {
    case 'idle':
      return { title: 'Chưa có số liệu', value: '—', note: 'Kỳ này chưa có doanh thu và chi phí.' };
    case 'unknown':
      return {
        title: 'Chưa xác định được lãi lỗ',
        value: `≤ ${net}`,
        note: 'Còn món chưa có giá vốn, nên lợi nhuận thực tế thấp hơn hoặc bằng số này.',
      };
    case 'loss':
      return {
        title: `${prefix}Đang lỗ`,
        value: net,
        note:
          summary.certainty === 'incomplete'
            ? 'Còn món chưa có giá vốn, nên mức lỗ thực tế có thể lớn hơn.'
            : 'Giá vốn và chi phí cao hơn doanh thu.',
      };
    case 'even':
      return { title: `${prefix}Hòa vốn`, value: net, note: 'Doanh thu vừa đủ bù chi phí.' };
    case 'profit':
      return {
        title: `${prefix}Đang lãi`,
        value: `+${net}`,
        note: 'Lợi nhuận sau giá vốn và chi phí vận hành.',
      };
  }
}

function ProfitBody({ report }: { readonly report: ProfitReport }) {
  const summary = summariseProfit(report);
  const coverage = report.cost_coverage;
  const { expenses } = report;
  const head = headline(summary);
  const revenue = Number(report.revenue.amount);
  const ratioOf = (amount: string): number | null =>
    revenue === 0 || summary.certainty === 'incomplete' ? null : Number(amount) / revenue;

  return (
    <>
      <div className="profit-top">
        <div className={`profit-result is-${summary.outcome}`}>
          <span>{head.title}</span>
          <strong>{head.value}</strong>
          <small>{head.note}</small>
        </div>

        <dl className="profit-statement">
          <div>
            <dt>Doanh thu</dt>
            <dd>{moneyFromString(report.revenue.amount)}</dd>
          </div>
          <div>
            <dt>− Giá vốn hàng bán</dt>
            <dd>{moneyFromString(summary.cogs)}</dd>
          </div>
          <div className="is-subtotal">
            <dt>
              = Lãi gộp <em>{formatRatio(ratioOf(summary.grossProfit))}</em>
            </dt>
            <dd>{moneyFromString(summary.grossProfit)}</dd>
          </div>
          <div>
            <dt>− Chi phí vận hành</dt>
            <dd>{moneyFromString(expenses.total.amount)}</dd>
          </div>
          <div className="is-total">
            <dt>
              = Lợi nhuận <em>{formatRatio(ratioOf(summary.netProfit))}</em>
            </dt>
            <dd>{moneyFromString(summary.netProfit)}</dd>
          </div>
        </dl>

        <div className="profit-expenses">
          <h3>Chi phí theo nhóm</h3>
          {expenses.record_count === 0 ? (
            <p>
              Chưa ghi khoản chi nào cho kỳ này. <Link href="/expenses">Thêm chi phí</Link> để lợi
              nhuận không bị tính cao hơn thực tế.
            </p>
          ) : (
            <ul>
              {expenses.by_category.map((line) => (
                <li key={line.category_id}>
                  <span>{line.name}</span>
                  <b>{moneyFromString(line.amount.amount)}</b>
                </li>
              ))}
              {Number(expenses.uncategorised.amount) === 0 ? null : (
                <li>
                  <span>Chưa phân nhóm</span>
                  <b>{moneyFromString(expenses.uncategorised.amount)}</b>
                </li>
              )}
            </ul>
          )}
          {expenses.allocated_record_count === 0 ? null : (
            <small>
              {expenses.allocated_record_count} khoản được chia đều theo ngày, chỉ tính phần thuộc
              kỳ này.
            </small>
          )}
        </div>
      </div>

      {coverage.is_complete ? null : (
        <p className="dash-warning" role="status">
          {coverage.uncosted_line_count}/{coverage.line_count} dòng đơn không có giá vốn lúc bán
          {coverage.unestimable_line_count === 0
            ? ', đang tạm tính theo giá vốn hiện tại.'
            : `, trong đó ${coverage.unestimable_line_count} nhóm món chưa có giá vốn nào.`}{' '}
          Món cần bổ sung: {coverage.uncosted_product_names.join(', ')}.{' '}
          <Link href="/menu">Nhập giá vốn</Link>
        </p>
      )}

      {report.products.length === 0 ? null : <ProductProfitTable products={report.products} />}

      <p className="panel-note">
        Tiền mua nguyên liệu đã nằm trong giá vốn của món, không ghi thêm vào chi phí vận hành.
        Doanh thu tính theo đơn đã tiếp nhận, kể cả đơn chưa thu tiền. Bảng theo món tính trước mã
        giảm giá của đơn.
      </p>
    </>
  );
}

function ProductProfitTable({ products }: { readonly products: readonly ProductProfit[] }) {
  const [expanded, setExpanded] = useState(false);
  const visible = expanded ? products : products.slice(0, PRODUCT_PREVIEW);

  return (
    <>
      <div className="table-wrap profit-table">
        <table className="data-table">
          <caption className="sr-only">Lãi theo từng món, món lãi nhiều nhất đứng đầu</caption>
          <thead>
            <tr>
              <th>MÓN</th>
              <th>SỐ BÁN</th>
              <th>DOANH THU</th>
              <th>GIÁ VỐN</th>
              <th>LÃI GỘP</th>
              <th>BIÊN LÃI</th>
            </tr>
          </thead>
          <tbody>
            {visible.map((line) => (
              <ProductRow
                key={`${line.variant_id}|${line.product_name}|${line.variant_name}`}
                line={line}
              />
            ))}
          </tbody>
        </table>
      </div>
      {products.length <= PRODUCT_PREVIEW ? null : (
        <button type="button" className="table-action" onClick={() => setExpanded(!expanded)}>
          {expanded ? 'Thu gọn' : `Xem tất cả ${products.length} món`}
        </button>
      )}
    </>
  );
}

function ProductRow({ line }: { readonly line: ProductProfit }) {
  const known = line.unknown_quantity === 0;
  const losing = line.profit !== null && Number(line.profit.amount) < 0;

  return (
    <tr>
      <td>
        <strong>{line.product_name}</strong>
        {line.variant_name === '' || line.variant_name === 'Mặc định' ? null : (
          <span className="cell-sub"> {line.variant_name}</span>
        )}
        {known ? null : (
          <span className="cell-sub warn"> · {line.unknown_quantity} phần chưa có giá vốn</span>
        )}
        {line.cost_is_estimated ? <span className="cell-sub"> · tạm tính</span> : null}
      </td>
      <td>{line.quantity}</td>
      <td>{moneyFromString(line.revenue.amount)}</td>
      {/* A partly known cost would overstate the profit, so neither is shown. */}
      <td>{known && line.cogs !== null ? moneyFromString(line.cogs.amount) : '—'}</td>
      <td className={losing ? 'is-loss' : undefined}>
        {known && line.profit !== null ? moneyFromString(line.profit.amount) : '—'}
        {known && losing ? <span className="cell-sub warn"> lỗ</span> : null}
      </td>
      <td>{formatRatio(known ? line.margin_ratio : null)}</td>
    </tr>
  );
}
