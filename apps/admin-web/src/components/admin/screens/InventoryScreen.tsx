'use client';

import {
  isLowStock,
  isSoldOut,
  isSoldToday,
  remainingPercent,
  LOW_STOCK_SHARE,
} from '@/lib/menu-api';

import { useAdminData } from '../AdminDataProvider';
import { IconAlert, IconBoxes, IconCheckCircle, IconPlus, IconXCircle } from '../icons';
import { ProductThumb } from '../ProductThumb';
import { Metric, PageHeading } from '../primitives';

export function InventoryScreen() {
  const { products: everything, openModal, menuBusy, menuError } = useAdminData();

  /*
   * Today's tray only. A dish made to order has no portions to prepare this
   * morning, so counting it here would report a menu of 30 dishes of which 6
   * are permanently at 0/0 - the exact "26 drinks read as sold out" confusion
   * `portionsTracked` was added to end.
   */
  const products = everything.filter(isSoldToday);
  const preorderCount = everything.length - products.length;

  const totalCapacity = products.reduce((sum, product) => sum + product.capacity, 0);
  const totalStock = products.reduce((sum, product) => sum + product.stock, 0);
  const lowCount = products.filter(isLowStock).length;
  const soldOutCount = products.filter(isSoldOut).length;

  return (
    <>
      <PageHeading
        title="Số suất bán hôm nay"
        description={
          preorderCount === 0
            ? 'Số suất mỗi món còn có thể bán trong hôm nay. Nguyên liệu trong kho nằm ở màn Kho nguyên liệu.'
            : `Số suất mỗi món bán trong ngày. ${preorderCount} món đặt trước không tính suất, xem ở màn Thực đơn.`
        }
        actions={
          <button
            type="button"
            className="btn btn-primary"
            disabled={products.length === 0}
            onClick={() => openModal({ kind: 'daily-portions' })}
          >
            <IconPlus size={15} /> Cập nhật số suất
          </button>
        }
      />

      <div className="metrics">
        <Metric
          title="Tổng suất chuẩn bị"
          value={totalCapacity}
          icon={<IconBoxes size={18} />}
          color="#e9f0ff"
          foot={`${products.length} món bán trong ngày`}
        />
        <Metric
          title="Suất còn bán"
          value={totalStock}
          icon={<IconCheckCircle size={18} />}
          color="#e9f8f0"
          foot={totalCapacity === 0 ? 'Chưa ghi số suất hôm nay' : 'Còn lại hôm nay'}
        />
        <Metric
          title="Món sắp hết"
          value={lowCount}
          icon={<IconAlert size={18} />}
          color="#fff0e9"
          foot={`Còn dưới ${Math.round(LOW_STOCK_SHARE * 100)}% số đã chuẩn bị`}
        />
        <Metric
          title="Món hết hàng"
          value={soldOutCount}
          icon={<IconXCircle size={18} />}
          color="#f2f3f6"
          foot={soldOutCount === 0 ? 'Chưa món nào hết' : 'Khách không đặt được'}
        />
      </div>

      {/*
       * A menu that could not be loaded is not an empty menu. Saying so keeps
       * staff from "fixing" it by re-entering a morning that is already there.
       */}
      {menuError === '' ? null : (
        <div className="panel empty">
          <strong>Không tải được thực đơn</strong>
          {menuError}
        </div>
      )}

      {menuError !== '' ? null : products.length === 0 ? (
        <div className="panel empty">
          <strong>{menuBusy ? 'Đang tải thực đơn...' : 'Thực đơn chưa có món nào'}</strong>
          {menuBusy
            ? 'Vui lòng đợi trong giây lát.'
            : 'Thêm món ở màn hình Thực đơn, rồi quay lại đây để ghi số suất chuẩn bị.'}
        </div>
      ) : (
        <div className="inventory-list">
          {products.map((product) => {
            const percent = remainingPercent(product);
            const progressClass = [
              'progress',
              isLowStock(product) ? 'low' : '',
              isSoldOut(product) ? 'empty' : '',
            ]
              .filter((part) => part !== '')
              .join(' ');

            return (
              <div className="inventory-item" key={product.id}>
                <div>
                  <strong>
                    <ProductThumb product={product} size={16} /> {product.name}
                  </strong>
                  <small>{product.cat}</small>
                </div>
                <div
                  className={progressClass}
                  role="img"
                  aria-label={
                    percent === null
                      ? `${product.name}: chưa ghi số suất chuẩn bị`
                      : `${product.name}: còn ${percent}% số suất đã chuẩn bị`
                  }
                >
                  <div style={{ width: `${percent ?? 0}%` }} />
                </div>
                <div>
                  <strong>
                    {product.stock}/{product.capacity}
                  </strong>
                </div>
                <div>
                  <button
                    type="button"
                    className="btn"
                    onClick={() => openModal({ kind: 'stock', itemId: product.id })}
                  >
                    Điều chỉnh
                  </button>
                </div>
              </div>
            );
          })}
        </div>
      )}
    </>
  );
}
