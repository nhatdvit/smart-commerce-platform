# Nguyên liệu, giá vốn & lợi nhuận — Phase 0 (Discovery & Architecture)

> Trạng thái: **§12 đã được chốt ngày 2026-11-30; kiến trúc và lộ trình chờ phê duyệt.**
> Chưa viết một dòng code nghiệp vụ nào.
> Ngày: 2026-11-30.
>
> Ký hiệu dùng xuyên suốt tài liệu:
>
> | Ký hiệu | Nghĩa                                                               |
> | ------- | ------------------------------------------------------------------- |
> | ✅      | **Đã xác minh** bằng cách đọc source / truy vấn DB thật             |
> | ⚠️      | **Giả định** — chưa xác minh được, cần kiểm chứng trước khi dựa vào |
> | 💡      | **Đề xuất kỹ thuật** của tôi                                        |
> | 🔒      | **Cần chủ dự án phê duyệt** trước khi triển khai                    |

---

## 1. Executive Summary

Dự án đang ở tình trạng mà tài liệu và thực tế lệch nhau rất xa, và khoảng lệch
đó nằm đúng chỗ module này định xây.

**Ba phát hiện quyết định phạm vi:**

1. ✅ **Không có module Inventory nào cả.** `CLAUDE.md` §5 liệt kê 16 module;
   thực tế có 8: Catalog, Identity, Loyalty, Menu, Order, Payment, Pricing,
   Store. Inventory, Cart, Fulfillment, Kitchen, Customer, Notification,
   Reporting, Audit (như một module) **chưa tồn tại**.

2. ✅ **Không có gì trừ kho, ở bất kỳ đâu, bao giờ.** `menu_items.available_quantity`
   chỉ là một cuốn sổ tay: nhân viên tự gõ số, và không một dòng code nào giảm
   nó khi có đơn. `CreateOrder.php:40-44` ghi rõ không giữ kho; không có bảng
   `stock_reservations`; không có job hết hạn; `grep` toàn bộ `app/` không có
   một lệnh `decrement(` nào. Nghĩa là **hiện tại hệ thống không biết gì về tồn
   kho**, kể cả ở mức suất ăn.

3. ✅ **`open-decisions.md` §8 đã ghi rõ "Ingredient stock is explicitly deferred"**
   — quản lý nguyên liệu bị hoãn lại có chủ ý. Master prompt này chính là yêu
   cầu đảo ngược quyết định đó. 🔒 Đây là việc đầu tiên cần anh phê duyệt.

**Hệ quả:** đây là dự án **greenfield** trên một nền tảng tốt, không phải một
cuộc refactor. Tin tốt: nền tảng (outbox giao dịch, idempotency, audit, RBAC
theo store, Money value object, kiểm thử trên MariaDB thật) **đã chạy thật**
và tái sử dụng được nguyên vẹn. Tin xấu: toàn bộ 13 module trong master prompt
là 0%, và vài tính năng mà master prompt giả định đã có (topping, combo, modifier)
**cũng không tồn tại**.

💡 **Khuyến nghị quan trọng nhất của tôi: thu hẹp MVP mạnh.** Master prompt mô
tả một ERP F&B đầy đủ (13 module, 24 màn hình, 26 bảng). Cửa hàng hiện tại là
**một cửa hàng, 27 món, 7 danh mục**, và 26/27 món còn chưa bật đếm suất. Xây
đủ 13 module trước khi có người dùng thật sẽ tạo ra một hệ thống mà chính chủ
cửa hàng không nhập nổi dữ liệu để nó chạy. Xem §10 cho lộ trình tôi đề xuất.

---

## 2. Current System Analysis

### 2.1 Module thực tế

| Module      | Có? | Nội dung thực tế                                                    |
| ----------- | --- | ------------------------------------------------------------------- |
| Identity    | ✅  | User, role, permission, store membership, `StorePermissionChecker`  |
| Store       | ✅  | Store, settings, hours, closures, `StoreContext`                    |
| Catalog     | ✅  | Category, Product, ProductVariant                                   |
| Menu        | ✅  | Menu, MenuItem (giá bán, số suất thủ công)                          |
| Order       | ✅  | Order, OrderItem, state machine 8 trạng thái, status history        |
| Payment     | ✅  | Payment, events, discrepancies, VietQR, xác nhận thủ công           |
| Pricing     | ✅  | **Chỉ có CRUD coupon.** Không tính chiết khấu, không tính tổng tiền |
| Loyalty     | ✅  | Ledger điểm, reward, settings                                       |
| Inventory   | ❌  | —                                                                   |
| Reporting   | ❌  | — (dashboard tự gộp số từ `GET /admin/orders`)                      |
| Cart        | ❌  | —                                                                   |
| Fulfillment | ❌  | —                                                                   |
| Kitchen     | ❌  | — (chỉ có permission `kitchen.operate`)                             |

### 2.2 Dữ liệu

✅ **35 bảng**, 19 file migration. Không có bảng nào liên quan đến nguyên liệu,
nhà cung cấp, công thức, sản xuất, chi phí hay báo cáo.

✅ **Tiền: `BIGINT` đồng nguyên**, hậu tố cột `_amount`, `currency CHAR(3)`
mặc định `VND`. Không có cột `DECIMAL`/`NUMERIC`/`float` nào trong toàn bộ
migration. PHP dùng `App\Shared\Domain\ValueObject\Money` (int + currency,
serialize thành chuỗi thập phân).

✅ **Số lượng: `integer` thuần.** Không có khái niệm đơn vị tính ở bất kỳ đâu —
`grep` cho unit/uom/gram/kg/ml/weight chỉ ra văn xuôi trong comment.

✅ **ID: UUID**, `CHAR(36)` không có default ở DB (MariaDB không có
`gen_random_uuid()`), Eloquent sinh
`newUniqueId()` trả `Str::uuid7()`. Mọi bảng nghiệp vụ có `store_id`, nhiều bảng
có FK phức hợp `(id, store_id)` để ép cùng store.

✅ **Ràng buộc tổng tiền nằm ở DB**: ví dụ `order_items` có CHECK
`line_total_amount = (unit_price_amount + modifiers_total_amount) * quantity`.

### 2.3 Những thứ master prompt giả định đã có, nhưng **không có**

| Giả định trong master prompt                           | Thực tế                                                                                                               |
| ------------------------------------------------------ | --------------------------------------------------------------------------------------------------------------------- |
| Topping / modifier                                     | ✅ **Không tồn tại.** `modifier_groups` trả cứng `[]` ở 3 Resource; request `prohibited`                              |
| Combo (như một cấu trúc)                               | ✅ Chỉ là **tên một danh mục và vài sản phẩm** trong seeder                                                           |
| Lịch thực đơn                                          | ✅ `menu_schedules`/`menu_exceptions` **chưa được tạo**; `MenuResource.php:33` trả cứng `[]`                          |
| Chiết khấu / voucher áp vào đơn                        | ✅ `orders.discount_amount` **luôn = 0**; `coupons.redeemed_count` không bao giờ tăng                                 |
| Thuế, phí dịch vụ                                      | ✅ `tax_amount`, `delivery_fee_amount` **luôn = 0**. `open-decisions.md` §9 còn bỏ ngỏ                                |
| Thanh toán nhiều lần / công nợ khách                   | ✅ `open-decisions.md` §12 khuyến nghị MVP **không** cho một đơn nhiều payment                                        |
| Trạng thái đơn `PENDING/CONFIRMED/COMPLETED/CANCELLED` | ✅ Thực tế có **8** trạng thái: `PENDING_PAYMENT, PLACED, CONFIRMED, PREPARING, READY, COMPLETED, CANCELLED, EXPIRED` |

> ⚠️ Master prompt §9 yêu cầu "giữ nguyên bốn trạng thái đơn hàng". Tên và số
> lượng trong prompt không khớp code. Tôi sẽ bám theo code (8 trạng thái) và
> **không đụng vào state machine**.

### 2.4 Nợ kỹ thuật liên quan trực tiếp

| #   | Mức     | Vấn đề                                                                                                                                                       |
| --- | ------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| N1  | **Cao** | ✅ Không có gì trừ kho. Số suất là sổ tay. Bán vượt số suất là chuyện bình thường của hệ thống hiện tại                                                      |
| N2  | **Cao** | ✅ `available_quantity = NULL` (không đếm suất) bị `?? 0` ở frontend biến thành "hết hàng". Đã sửa ở màn Thực đơn (PR #61); **Tổng quan và Số suất vẫn sai** |
| N3  | **Cao** | ✅ `AdminDataProvider.tsx` 1714 dòng, một context duy nhất, poll 5s tạo `value` mới mỗi lần → **mọi màn re-render mỗi 5 giây**                               |
| N4  | TB      | ✅ Không có `EXPIRED` nào được đặt: không có job hết hạn đơn                                                                                                 |
| N5  | TB      | ✅ `products.inventory_tracking` (boolean) tồn tại từ migration Catalog nhưng **không có code nào đọc nó**                                                   |
| N6  | TB      | ✅ `ProductAttributes.ingredients` là `list<string>` văn bản tự do (cho dị ứng/hiển thị) — **trùng tên** với khái niệm Ingredient của module mới             |
| N7  | Thấp    | ✅ `api-client.ts` không có `delete` và `patch`                                                                                                              |

---

## 3. Existing Features — cái gì đang chạy thật

- ✅ Đặt hàng khách lẻ, guest token, idempotency key trên `POST /orders`.
- ✅ Thanh toán CASH + BANK_TRANSFER, VietQR động, khách tự báo đã chuyển,
  nhân viên xác nhận thủ công, ghi `payment_discrepancies` khi lệch tiền
  (`UNDERPAID`/`OVERPAID` + `disposition` KEEP/REFUND/DEBT).
- ✅ Vòng đời đơn 8 trạng thái, lịch sử trạng thái, audit log.
- ✅ Coupon CRUD, Loyalty ledger.
- ✅ Admin web 11 màn hình.

---

## 4. Reusable Components — tái sử dụng được nguyên vẹn

Đây là phần đáng giá nhất của nền tảng hiện tại. **Module mới không được dựng
lại bất kỳ thứ nào dưới đây.**

| Thành phần               | File                                                            | Dùng để làm gì trong module mới                               |
| ------------------------ | --------------------------------------------------------------- | ------------------------------------------------------------- |
| ✅ Transactional outbox  | `Shared/Infrastructure/Outbox/DatabaseOutbox.php`               | Phát `InventoryConsumed`, `ProductionBatchCompleted`… an toàn |
| ✅ Outbox dispatcher     | `DispatchPendingOutboxEvents` + `PublishOutboxEvent`            | Đã chạy mỗi phút, `FOR UPDATE SKIP LOCKED`, 5 lần thử         |
| ✅ Listener pattern      | `Order/Application/Listener/AdvanceOrderOnPaymentConfirmed.php` | Mẫu để ghi COGS khi đơn hoàn thành                            |
| ✅ Idempotency           | `EnsureIdempotency` + `IdempotencyGuard`                        | Bắt buộc cho ghi kho (`idempotent:stock.receive`)             |
| ✅ Audit                 | `RecordsAuditTrail` / `DatabaseAuditTrail`                      | Mọi thao tác kho, giá vốn, chi phí                            |
| ✅ Money                 | `Shared/Domain/ValueObject/Money.php`                           | Tiền (nhưng **không đủ** cho đơn giá — xem §6.2)              |
| ✅ RBAC 2 lớp            | `store.can:<perm>` + Policy qua `Gate::policy`                  | Mẫu phân quyền; `inventory.read/manage` **đã có sẵn**         |
| ✅ `StoreContext`        | `Store/Application/StoreContext.php`                            | Store scoping, không bao giờ lấy store từ payload             |
| ✅ Mẫu test              | `storeWithStaff()` trong `tests/Feature/AdminProductTest.php`   | Feature test theo vai trò, MariaDB thật                       |
| ✅ Architecture test     | `tests/Unit/ArchitectureTest.php`                               | Module mới phải thêm `arch()` cho Domain của mình             |
| ✅ Đăng ký module        | `bootstrap/providers.php`                                       | Thêm provider thủ công; **không cần sửa composer**            |
| ✅ Mẫu hook độc lập (FE) | `hooks/useDashboardMetrics.ts` + `lib/dashboard-api.ts`         | Lối thoát khỏi `AdminDataProvider` — xem §9.1                 |

---

## 5. Business Gaps

Toàn bộ 13 module của master prompt là 0%. Nhưng khoảng cách thật sự không phải
là "thiếu code", mà là **thiếu dữ liệu nền**:

| Câu hỏi của chủ cửa hàng (§4 master prompt) | Chặn bởi                                                   |
| ------------------------------------------- | ---------------------------------------------------------- |
| Còn bao nhiêu nguyên liệu? Giá trị tồn kho? | Toàn bộ: Ingredient + Unit + Inventory ledger              |
| Mỗi món giá vốn bao nhiêu?                  | Ingredient + Unit + Purchase + Recipe + Costing            |
| Một ngày bán được bao nhiêu tiền?           | **Gần như đã có** — dashboard tính từ `GET /admin/orders`  |
| Thực thu bao nhiêu?                         | **Gần như đã có** — từ `payments` đã `PAID`                |
| Khách còn nợ bao nhiêu?                     | ⚠️ `open-decisions.md` §12: MVP không hỗ trợ trả nhiều lần |
| Lợi nhuận gộp?                              | COGS → Recipe + Costing + snapshot lúc đơn hoàn thành      |
| Lợi nhuận trước thuế?                       | Expense module + quyết định thuế (`open-decisions.md` §9)  |
| Món nào bán chạy mà lãi thấp?               | COGS per order item + reporting                            |

---

## 6. Proposed Architecture 💡

### 6.1 Bounded context

Tuân thủ CLAUDE.md §3 (modular monolith, Clean Architecture, 4 lớp). Đề xuất
**4 module mới**, không phải 7 — gộp những thứ không có lý do tách:

| Module mới    | Chứa                                                                                                | Vì sao không tách nhỏ hơn                               |
| ------------- | --------------------------------------------------------------------------------------------------- | ------------------------------------------------------- |
| **Inventory** | Ingredient, Unit, UnitConversion, Supplier, PurchaseReceipt, Ledger, Balance, Lot, Stocktake, Waste | Tất cả đều xoay quanh một sổ cái kho duy nhất           |
| **Recipe**    | Recipe, RecipeVersion, RecipeItem, BOM nhiều cấp                                                    | Vòng đời riêng (versioning), đọc Inventory qua contract |
| **Costing**   | Moving average, cost snapshot, product cost history, COGS                                           | Master prompt §8 yêu cầu **một** engine tập trung       |
| **Finance**   | Expense, ExpenseCategory, báo cáo doanh thu/lợi nhuận                                               | Reporting không có dữ liệu riêng, chỉ tổng hợp          |

Production (sản xuất theo mẻ) 💡 đặt **trong Inventory**, không tách module: một
mẻ sản xuất chính là một cặp giao dịch xuất–nhập kho cộng một công thức.

### 6.2 ✅ Quyết định kỹ thuật lớn nhất: biểu diễn số — đã chốt 2026-11-30

Đây là chỗ nguy hiểm nhất và cần phê duyệt riêng.

✅ **Hiện trạng:** mọi tiền là `BIGINT` đồng nguyên. `open-decisions.md` đã chốt
ngày 2026-11-09: _"Currency representation: Whole VND in BIGINT"_.

**Vấn đề:** giá vốn đơn vị không phải là tiền, nó là **tỷ lệ**. Ví dụ của chính
master prompt: nhập 5kg @100.000đ + 3kg @110.000đ + 2kg @120.000đ → bình quân
107.000đ/kg = **107đ/g**. Trường hợp này tròn. Nhưng 3 lần nhập 100.000đ cho
tổng 7kg → 42.857,142857đ/kg. Nếu ép về số nguyên đồng ở mức **đơn giá**, sai số
nhân lên theo mỗi lần xuất kho và tổng giá trị tồn kho sẽ trôi dần khỏi sổ cái.

💡 **Đề xuất:**

| Loại dữ liệu                             | Kiểu            | Lý do                                             |
| ---------------------------------------- | --------------- | ------------------------------------------------- |
| Tiền thực tế (tổng phiếu, COGS, chi phí) | `BIGINT` đồng   | **Giữ nguyên** quyết định đã chốt                 |
| Đơn giá vốn (`unit_cost`)                | `NUMERIC(18,6)` | Tỷ lệ, không phải tiền. Không làm tròn khi lưu    |
| Số lượng (`quantity`)                    | `NUMERIC(18,4)` | 0,25 kg; 1,5 lít — số nguyên không biểu diễn được |
| Hệ số quy đổi                            | `NUMERIC(18,6)` | 1 khay = 30 quả; 1 lon = 380g                     |

Quy tắc: **làm tròn một lần, ở cuối, khi quy ra tiền thật** (`BIGINT`), theo một
chính sách làm tròn duy nhất được unit test. Giá trị tồn kho lưu cả hai: tổng
`NUMERIC` và tiền `BIGINT` đã làm tròn, có test bất biến giữa hai cái.

🔒 **Cần phê duyệt:** đây là mở rộng quyết định 2026-11-09, không phải đảo ngược.
Nếu anh muốn tuyệt đối chỉ dùng `BIGINT`, phương án thay thế là lưu đơn giá theo
**phần nghìn đồng** (`BIGINT`, đơn vị = 0,001đ) — chính xác tới 3 chữ số, vẫn là
số nguyên. Kém linh hoạt hơn nhưng không phá quy ước.

### 6.3 Nguyên tắc tích hợp

- Module mới **không được** đọc thẳng bảng của Catalog/Menu/Order. Đi qua
  contract xuất khẩu, đúng như Menu đọc Catalog qua `ProvidesVariantSnapshots`.
- ✅ Điểm móc để ghi COGS: `TransitionOrder::handle()` — **đường duy nhất** tới
  `COMPLETED`, đã chạy trong `DB::transaction`, đã ghi audit + outbox. 💡 Không
  sửa class này; **lắng nghe sự kiện `order.status-changed`** qua outbox, đúng
  mẫu `AdvanceOrderOnPaymentConfirmed`. Consumer phải idempotent (giao hàng
  at-least-once).
- ✅ **Trừ kho chạy bất đồng bộ** (§12.3 đã chốt): nghe outbox, trễ tối đa ~1
  phút, **không** sửa `CreateOrder`/`TransitionOrder`. Đây là lý do module này
  không mang rủi ro hồi quy cho luồng đặt hàng.

---

## 7. Proposed Database Design 💡

### 7.1 Phạm vi bảng theo phase

Master prompt đề xuất 26 bảng. 💡 Tôi đề xuất **9 bảng cho Phase 1**, phần còn
lại theo phase:

**Phase 1 (nền tảng kho):**
`units`, `ingredient_categories`, `ingredients`, `ingredient_unit_conversions`,
`suppliers`, `purchase_receipts`, `purchase_receipt_items`,
`inventory_movements`, `inventory_balances`

**Phase 2 (công thức):** `recipes`, `recipe_versions`, `recipe_items`

**Phase 3 (tiêu hao & giá vốn đơn):** `order_item_costs`, `product_cost_histories`

> `inventory_reservations` đã **bị loại** khỏi kế hoạch: §12.3 chốt kho không
> chặn bán, nên không có gì để giữ chỗ.

**Phase 4 (tài chính):** `expense_categories`, `expenses`

**Phase 5:** `production_batches`, `production_batch_inputs`,
`production_batch_outputs`, `stocktakes`, `stocktake_items`, `warehouses`

> `inventory_lots` đã **bị loại** khỏi MVP theo §12.5 (không theo lô, không FEFO).

💡 **Bỏ `warehouses` khỏi MVP.** Một cửa hàng, một kho. Thêm bảng kho ngay từ
đầu buộc mọi truy vấn mang thêm một chiều mà chưa ai dùng. Khi nào có cửa hàng
thứ hai thì thêm, kèm backfill một dòng kho mặc định.

### 7.2 ERD (Phase 1–3)

```mermaid
erDiagram
    stores ||--o{ ingredients : "store_id"
    stores ||--o{ suppliers : "store_id"
    ingredient_categories ||--o{ ingredients : ""
    units ||--o{ ingredients : "base_unit_id"
    ingredients ||--o{ ingredient_unit_conversions : ""
    units ||--o{ ingredient_unit_conversions : "from_unit_id"

    suppliers ||--o{ purchase_receipts : ""
    purchase_receipts ||--o{ purchase_receipt_items : ""
    ingredients ||--o{ purchase_receipt_items : ""

    ingredients ||--o{ inventory_movements : ""
    ingredients ||--|| inventory_balances : "1-1 per store"
    purchase_receipts ||--o{ inventory_movements : "reference"

    product_variants ||--o| recipes : "công thức của biến thể"
    recipes ||--o{ recipe_versions : ""
    recipe_versions ||--o{ recipe_items : ""
    ingredients ||--o{ recipe_items : "nguyên liệu"
    recipe_versions ||--o{ recipe_items : "bán thành phẩm (BOM đa cấp)"

    order_items ||--o| order_item_costs : "snapshot giá vốn"
    recipe_versions ||--o{ order_item_costs : "phiên bản đã dùng"
```

### 7.3 Quy ước bắt buộc (theo nền tảng hiện có)

- `id CHAR(36) PK`, không có default ở DB; Eloquent sinh UUIDv7.
- Mọi bảng có `store_id`, FK `restrictOnDelete`, FK phức hợp `(id, store_id)`
  cho quan hệ cha–con để ép cùng store.
- CHECK constraint viết raw SQL cho enum và cho bất biến số học — đúng như
  `order_items` đang làm.
- `created_at`/`updated_at` `dateTime` (UTC). **Không xoá cứng** bản ghi đã phát
  sinh giao dịch; dùng `status`/`archived_at`.
- `inventory_movements` là **append-only**. Sửa sai bằng giao dịch đảo, không
  bằng `UPDATE`.
- Index: `(store_id, ingredient_id, created_at)` cho ledger;
  `(store_id, status)` cho phiếu nhập.

---

## 8. Business Workflows 💡

### 8.1 Nhập kho

```
DRAFT ──► POSTED ──► (sai thì) ADJUSTMENT / REVERSAL
   └────► CANCELLED
```

Chỉ `POSTED` mới sinh `inventory_movements` (`PURCHASE_IN`) và cập nhật
`inventory_balances` + giá bình quân. Phiếu đã ghi sổ **không sửa trực tiếp**.
Toàn bộ trong một `DB::transaction` + `lockForUpdate` trên `inventory_balances`.

### 8.2 Giá bình quân gia quyền di động

```
avg_cost_mới = (giá_trị_tồn_hiện_tại + giá_trị_nhập) / (số_lượng_tồn + số_lượng_nhập)
```

Tính trên `NUMERIC`, lưu `NUMERIC`. Mỗi lần đổi ghi một dòng
`product_cost_histories` để truy vết.

### 8.3 Ghi COGS khi đơn hoàn thành

```
TransitionOrder → COMPLETED
      │ (cùng transaction) ghi outbox 'order.status-changed'
      ▼
outbox:dispatch (mỗi phút) → PublishOutboxEvent → Listener của Costing
      │
      ▼ idempotent: khoá (order_id) duy nhất trên order_item_costs
  với mỗi order_item: đọc recipe_version đang hiệu lực
      → quy đổi định mức về đơn vị cơ sở
      → ghi inventory_movements SALE_OUT
      → ghi order_item_costs (snapshot đơn giá + tổng)
```

✅ Snapshot là **bắt buộc**: giá nguyên liệu đổi sau đó **không được** làm thay
đổi giá vốn của đơn đã ghi.

### 8.4 Sản xuất theo mẻ (chả ốc, pate — Phase 5)

```
DRAFT → IN_PROGRESS → COMPLETED
  xuất nguyên liệu (PRODUCTION_OUT) tại thời điểm dùng thật
  nhập bán thành phẩm (PRODUCTION_IN) theo sản lượng THỰC TẾ
  đơn giá thành phẩm = tổng chi phí mẻ / sản lượng thực tế
```

Hủy mẻ **không hoàn** nguyên liệu đã chế biến; chỉ hoàn phần chưa dùng.

---

## 9. UI/UX Plan 💡

### 9.1 ⚠️ Cảnh báo kiến trúc frontend — phải xử lý trước khi thêm màn

✅ `AdminDataProvider.tsx` (1714 dòng) giữ **toàn bộ** state của admin trong một
context. `value` được `useMemo` với dependency liệt kê mọi slice, và poll đơn
hàng 5 giây luôn `setOrders(...)` với object mới → **mỗi 5 giây toàn bộ cây
component re-render**, ở bất kỳ màn nào.

Thêm ~8 domain nữa vào đó sẽ đẩy file lên ~3000 dòng và nhân vấn đề lên.

💡 **Đề xuất:** module mới **không dùng `AdminDataProvider`**. Dùng mẫu đã có
sẵn trong repo: `hooks/useDashboardMetrics.ts` + `lib/dashboard-api.ts` — hook
độc lập, tự giữ loading/error, có `AbortSignal`. Đây không phải sáng tạo mới,
đây là lối thoát mà chính dự án đã phải dùng một lần rồi.

### 9.2 Điều hướng

✅ **`/inventory` đã bị chiếm** — đó là màn "Số suất & tồn kho" (suất ăn, không
phải nguyên liệu). 💡 Dùng tiền tố mới để không đụng:

```
NGUYÊN LIỆU & KHO
  /stock              Tổng quan kho
  /stock/ingredients  Nguyên liệu
  /stock/receipts     Nhập kho
  /stock/ledger       Nhật ký nhập xuất
  /stock/suppliers    Nhà cung cấp
CHẾ BIẾN & GIÁ VỐN
  /recipes            Công thức
  /recipes/costs      Giá vốn sản phẩm
TÀI CHÍNH
  /finance/expenses   Chi phí vận hành
  /finance/profit     Doanh thu & lợi nhuận
```

⚠️ `navLabelFor` (`nav.ts:62`) khớp **chính xác** theo `href`; route lồng nhau
sẽ rơi về "Tổng quan". Cần sửa thành khớp theo tiền tố.

### 9.3 Thiếu hụt ở tầng UI phải bù

| Thiếu                      | ✅ Bằng chứng                                        | 💡 Cần làm                                           |
| -------------------------- | ---------------------------------------------------- | ---------------------------------------------------- |
| Format số thập phân/đơn vị | `lib/money.ts` chỉ làm **đồng nguyên**, `Math.round` | Thêm `quantity()` và `unitCost()` formatter          |
| Form nhiều dòng            | Không có tiền lệ; mọi form là một object phẳng       | Recipe Builder cần pattern mảng dòng + lỗi theo dòng |
| `ModalFrame`, `Field`      | **Không được export** khỏi `AdminModals.tsx`         | Tách ra thành primitive dùng chung                   |
| Bảng dữ liệu dùng chung    | Chỉ có `OrdersTable` (chuyên cho đơn)                | Cần `DataTable` tổng quát                            |
| Biểu đồ                    | **Không có thư viện nào**; dashboard vẽ SVG tay      | Tiếp tục SVG tay, hoặc 🔒 xin thêm thư viện          |
| `delete`/`patch`           | `api-client.ts` không có                             | Bổ sung                                              |
| Icon nguyên liệu/kho       | Bộ icon không có                                     | Vẽ thêm vài icon line cùng phong cách                |

### 9.4 Màn hình theo phase

Master prompt liệt kê 24 màn. 💡 Phase 1 chỉ cần **5**: Tổng quan kho, Danh sách
nguyên liệu, Thêm/sửa nguyên liệu, Tạo phiếu nhập, Nhật ký nhập xuất.

---

## 10. Implementation Phases 💡

> Thứ tự này khác master prompt ở một điểm: **Production (mẻ sản xuất) lùi về
> cuối**, vì nó phụ thuộc toàn bộ Ingredient + Unit + Ledger + Recipe. Làm sớm
> sẽ phải sửa lại khi nền móng đổi.

| Phase | Nội dung                                                                                  | Trả lời được câu hỏi gì                       |
| ----- | ----------------------------------------------------------------------------------------- | --------------------------------------------- |
| **1** | Unit, Ingredient, Supplier (tối thiểu), Purchase receipt, Ledger, Balance, Moving average | "Còn bao nhiêu nguyên liệu? Giá trị tồn kho?" |
| **2** | Recipe đơn cấp, Recipe Builder, giá vốn dự kiến, biên lợi nhuận                           | "Mỗi món giá vốn bao nhiêu? Lãi bao nhiêu?"   |
| **3** | Tiêu hao khi đơn hoàn thành, `order_item_costs`, hao hụt, kiểm kê                         | "Lợi nhuận gộp thật sự là bao nhiêu?"         |
| **4** | Expense, báo cáo doanh thu – COGS – lợi nhuận                                             | "Lợi nhuận trước thuế?"                       |
| **5** | Mẻ sản xuất, BOM đa cấp, lot & hạn dùng (FEFO), dự báo mua hàng                           | "Chả ốc một mẻ tốn bao nhiêu?"                |

**Mỗi phase là một vertical slice chạy được**, không phải một tầng kiến trúc.

---

## 11. Task Backlog (Phase 1, chi tiết)

| #     | Task                                                                                                                       | Phụ thuộc  |
| ----- | -------------------------------------------------------------------------------------------------------------------------- | ---------- |
| P1-1  | 🔒 Chốt §12 (quyết định nghiệp vụ) và §6.2 (kiểu số)                                                                       | —          |
| P1-2  | Migration `units` + seeder đơn vị cơ bản (kg, g, l, ml, cái, quả, gói, suất)                                               | P1-1       |
| P1-3  | Migration `ingredient_categories`, `ingredients`, `ingredient_unit_conversions`                                            | P1-2       |
| P1-4  | Module `Inventory`: skeleton 4 lớp, ServiceProvider, đăng ký `bootstrap/providers.php`, `arch()` test                      | P1-3       |
| P1-5  | Domain: `Ingredient`, `Unit`, `Quantity` VO (NUMERIC), `UnitConversion` + unit test quy đổi                                | P1-4       |
| P1-6  | Permission mới (`ingredient.read/manage`, `purchase.manage`…) + gán vai trò                                                | P1-1       |
| P1-7  | API `GET/POST/PUT /admin/ingredients` + Policy + Form Request + Resource                                                   | P1-5, P1-6 |
| P1-8  | Migration `suppliers` + CRUD tối thiểu                                                                                     | P1-4       |
| P1-9  | Migration `purchase_receipts`, `purchase_receipt_items`                                                                    | P1-8       |
| P1-10 | Action `CreatePurchaseReceipt` (DRAFT) + `PostPurchaseReceipt` (transaction, lock, cập nhật balance + avg cost)            | P1-9       |
| P1-11 | Migration `inventory_movements`, `inventory_balances` — **không** CHECK không âm (§12.3: kho được phép âm, âm là cảnh báo) | P1-9       |
| P1-12 | Costing: `MovingAverageCalculator` + unit test (gồm 3 ví dụ của master prompt)                                             | P1-11      |
| P1-13 | Audit + outbox event `PurchaseReceived`, `IngredientCostUpdated`                                                           | P1-10      |
| P1-14 | OpenAPI: thêm operation vào `openapi.yaml`, regenerate `openapi.json`                                                      | P1-7       |
| P1-15 | FE: `lib/inventory-api.ts` + `hooks/useIngredients.ts` (hook độc lập)                                                      | P1-7       |
| P1-16 | FE: formatter `quantity()`/`unitCost()`, primitive `DataTable`, `ModalFrame` export                                        | P1-15      |
| P1-17 | FE: 5 màn hình Phase 1 + nav theo tiền tố                                                                                  | P1-16      |
| P1-18 | Feature test theo vai trò (OWNER/MANAGER/CASHIER/KITCHEN) cho mọi endpoint mới                                             | P1-7       |
| P1-19 | Integration test: nhập 3 lần giá khác nhau → kiểm tra avg cost và balance                                                  | P1-12      |

---

## 12. Quyết định nghiệp vụ — ✅ đã chốt 2026-11-30

Bốn câu chặn nhất đã được chủ dự án trả lời. Tất cả đã ghi vào
`docs/specifications/open-decisions.md` (bảng **Settled**, ngày 2026-11-30) —
đó mới là nơi có thẩm quyền; mục này chỉ tóm tắt và nói hệ quả kỹ thuật.

### 12.1 Mức chi tiết tồn kho — ✅ CHỐT: nguyên liệu + công thức

Đảo ngược `open-decisions.md` §8. Nhưng **số suất vẫn ở trên**: xem 12.2.

### 12.2 Nguồn sự thật — ✅ CHỐT: số suất thắng

`menu_items.available_quantity` là giới hạn cứng. Tồn kho nguyên liệu chỉ
**cảnh báo**, không bao giờ chặn.

> **Vì sao đây là lựa chọn đúng:** công thức của 27 món sẽ được nhập dần trong
> nhiều tuần. Nếu kho nguyên liệu nắm quyền quyết định, một công thức nhập
> thiếu sẽ làm món đó ngừng bán — lỗi dữ liệu biến thành mất doanh thu.

### 12.3 Chặn bán — ✅ CHỐT: chỉ ghi nhận, không chặn

**Hệ quả kỹ thuật, rất lớn và rất tốt:**

- **Không đụng vào `CreateOrder` và `TransitionOrder`.** Luồng đặt hàng đang
  chạy ổn không có rủi ro hồi quy. Rủi ro R4 ở §13 **biến mất**.
- **Không cần `inventory_reservations`**, không cần job hết hạn giữ kho,
  không cần `STOCK_RESERVATION_TTL_MINUTES`. Bỏ được 1 bảng khỏi Phase 3.
- Trừ kho chạy **bất đồng bộ** qua outbox `order.status-changed`, trễ tối đa
  ~1 phút. Chấp nhận được vì không ai chờ nó để bán hàng.
- Kho **được phép âm**. Kho âm là tín hiệu "công thức sai hoặc quên nhập hàng",
  và phải hiện ra như một cảnh báo, không phải một lỗi chặn người dùng.
  CHECK constraint `quantity >= 0` trên `inventory_balances` **bị loại bỏ**
  khỏi task P1-11.

### 12.4 Kiểu số — ✅ CHỐT: NUMERIC

| Dữ liệu                   | Kiểu            |
| ------------------------- | --------------- |
| Đơn giá vốn               | `NUMERIC(18,6)` |
| Số lượng                  | `NUMERIC(18,4)` |
| Hệ số quy đổi             | `NUMERIC(18,6)` |
| Tiền thật (COGS, chi phí) | `BIGINT` đồng   |

Làm tròn **đúng một lần**, ở ranh giới quy ra tiền, theo một chính sách duy
nhất có unit test. Đây là **mở rộng** quyết định 2026-11-09, không phải đảo
ngược: tiền vẫn là `BIGINT` đồng nguyên.

⚠️ Hệ quả ở frontend: `lib/money.ts` chỉ xử lý đồng nguyên và `Math.round`
mọi thứ. Nó **không dùng được** cho đơn giá và số lượng. Task P1-16 phải thêm
`quantity()` và `unitCost()` riêng.

### 12.5 Lot & hạn sử dụng — ✅ CHỐT: không trong MVP

Bỏ `inventory_lots` và FEFO khỏi Phase 1–5. Chỉ cảnh báo hạn ở mức nguyên
liệu (một cột `shelf_life_days` trên `ingredients`). Mọi phép xuất kho giữ
nguyên sự đơn giản: trừ vào một số dư duy nhất theo giá bình quân.

---

## 12bis. Còn lại — 💡 đề xuất của tôi, chưa chặn Phase 1

### 12.6 Vai trò mới — 💡 đề xuất: không thêm vai trò

Thêm permission mới trên 5 vai trò đang có, không tạo `Warehouse Staff` /
`Accountant` cho tới khi có người thật làm đúng việc đó.

| Permission mới      | OWNER | MANAGER | CASHIER | KITCHEN |
| ------------------- | ----- | ------- | ------- | ------- |
| `ingredient.read`   | ✅    | ✅      | ❌      | ✅      |
| `ingredient.manage` | ✅    | ✅      | ❌      | ❌      |
| `purchase.manage`   | ✅    | ✅      | ❌      | ❌      |
| `recipe.read`       | ✅    | ✅      | ❌      | ✅      |
| `recipe.manage`     | ✅    | ✅      | ❌      | ❌      |
| `cost.read`         | ✅    | ✅      | ❌      | **❌**  |
| `expense.read`      | ✅    | ✅      | ❌      | ❌      |
| `expense.manage`    | ✅    | ❌      | ❌      | ❌      |

> **Điểm quan trọng: `recipe.read` ≠ `cost.read`.** Bếp cần xem định mức để
> nấu, nhưng `KITCHEN_STAFF` theo định nghĩa trong seeder là "No payment or
> pricing access". Resource của công thức phải **ẩn toàn bộ cột tiền** khi
> người xem không có `cost.read` — đúng nguyên tắc `canSeeMoney` mà màn Thực
> đơn vừa áp dụng.

### 12.7 Thuế & phí — ⚠️ vẫn mở, chặn Phase 4

`open-decisions.md` §9 chưa có câu trả lời, nên "lợi nhuận trước thuế" chưa
thể đúng. Không chặn Phase 1–3. **Phải chốt trước khi bắt đầu Phase 4.**

### 12.8 Công nợ khách hàng — 💡 đề xuất: không thêm gì mới

Master prompt yêu cầu theo dõi công nợ; `open-decisions.md` §12 khuyến nghị MVP
không cho một đơn có nhiều payment. Mâu thuẫn này **không cần giải ngay**: công
nợ ở quy mô hiện tại suy được từ dữ liệu đã có — đơn đã `COMPLETED` mà payment
chưa `PAID`, cộng với các dòng `payment_discrepancies` có
`disposition = DEBT`. Báo cáo được mà không cần bảng mới và không cần đụng vào
module Payment. Thanh toán nhiều lần thật sự để lại Phase 4 và quyết sau.

## 13. Risks & Mitigations

| #      | Rủi ro                                                                                                                            | Mức     | Giảm thiểu                                                                                               |
| ------ | --------------------------------------------------------------------------------------------------------------------------------- | ------- | -------------------------------------------------------------------------------------------------------- |
| R1     | **Sai số làm tròn tích luỹ** làm lệch giá trị tồn kho                                                                             | **Cao** | `NUMERIC` cho đơn giá/số lượng, làm tròn một lần ở cuối, unit test bất biến                              |
| R2     | **Chủ cửa hàng không nhập nổi dữ liệu nền** (công thức 27 món + giá nguyên liệu) → module đẹp nhưng rỗng                          | **Cao** | Phase 1 độc lập có giá trị; import Excel sớm; cho phép công thức thiếu và đánh dấu "giá vốn chưa đầy đủ" |
| R3     | **Trừ kho hai lần** do outbox at-least-once                                                                                       | **Cao** | Unique constraint `(order_id)` trên `order_item_costs`; consumer idempotent                              |
| ~~R4~~ | ~~Đụng vào `CreateOrder`/`TransitionOrder`~~ — **đã loại bỏ** bởi §12.3: kho không chặn bán nên không Action nào của Order bị sửa | —       | —                                                                                                        |
| R5     | `AdminDataProvider` phình to, admin chậm dần                                                                                      | TB      | Hook độc lập (§9.1), không thêm vào context                                                              |
| R6     | Hai nguồn sự thật về tồn (suất vs nguyên liệu) mâu thuẫn                                                                          | TB      | §12.2 phải chốt trước Phase 3                                                                            |
| R7     | Tranh chấp đồng thời khi hai nhân viên xuất cùng nguyên liệu                                                                      | TB      | `lockForUpdate` trên `inventory_balances`. Không dùng CHECK không âm (§12.3) — số dư đúng là đủ          |
| R8     | Gánh nặng OpenAPI hai tài liệu cho mỗi endpoint mới                                                                               | TB      | Thêm vào `openapi.yaml` **cùng lúc** với code; CI chặn nếu lệch                                          |
| R9     | Phạm vi 13 module vượt xa nhu cầu một cửa hàng                                                                                    | TB      | §10 — dừng sau mỗi phase và đánh giá lại                                                                 |

---

## 14. Acceptance Criteria — Phase 1

Một task chỉ `DONE` khi (theo master prompt §19, đã đối chiếu với CI thật):

- [ ] `vendor/bin/pint --test` sạch
- [ ] `vendor/bin/phpstan analyse` sạch
- [ ] `vendor/bin/pest --ci` xanh, gồm test mới
- [ ] `tests/Unit/ArchitectureTest.php` có `arch()` cho Domain module mới và xanh
- [ ] `pnpm format:check`, `pnpm lint`, `pnpm typecheck`, `pnpm build` xanh
- [ ] `docs/api/openapi.yaml` có operation mới; `openapi.json` đã regenerate và commit; `pnpm openapi:conformance` xanh
- [ ] Feature test chứng minh CASHIER/KITCHEN bị 403 với mọi endpoint ghi
- [ ] Migration có kế hoạch rollback; **không** dùng `migrate:fresh`/`refresh`
- [ ] Unit test cho **mọi** phép tính tiền và quy đổi đơn vị
- [ ] UI đủ loading / skeleton / empty / error; responsive 360→1920
- [ ] Audit log ghi cho mọi thao tác ghi kho
- [ ] Tài liệu cập nhật; `open-decisions.md` ghi lại quyết định đã chốt kèm ngày

**Không tự đánh dấu PASS cho tiêu chí chưa chạy được — ghi `NOT VERIFIED`.**

---

## 15. Việc tiếp theo

Phase 0 dừng ở đây theo đúng yêu cầu của master prompt §20.

**Đã chốt (2026-11-30):** toàn bộ §12 — mức chi tiết tồn kho, nguồn sự thật,
kho không chặn bán, kiểu số, lô & hạn dùng. Đã ghi vào `open-decisions.md`.

**Còn chờ anh duyệt trước khi code:**

1. Phạm vi MVP ở §10 — lộ trình 5 phase, nhỏ hơn hẳn 13 module / 24 màn trong
   master prompt.
2. Kiến trúc 4 module ở §6.1 (Inventory, Recipe, Costing, Finance).
3. Backlog Phase 1 ở §11 — 19 task.

**Còn mở nhưng chưa chặn Phase 1:**

- §12.6 vai trò và permission mới (đề xuất: không thêm vai trò).
- §12.7 thuế & phí — **phải chốt trước Phase 4**.
- §12.8 công nợ khách hàng (đề xuất: suy từ dữ liệu đã có, không thêm bảng).

Sau khi ba mục trên được duyệt mới bắt đầu Phase 1.
