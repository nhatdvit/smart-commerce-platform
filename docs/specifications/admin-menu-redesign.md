# Admin Menu Screen Redesign — Audit & Design

> Trạng thái: **đã được phê duyệt ngày 2026-11-26 và đã triển khai** trên nhánh
> `feat/SCP-121-admin-menu-redesign`, cắt từ `main` sau khi PR #60 được merge
> (`7c4356d`). Phạm vi: màn hình `/menu` (Thực đơn & món ăn) của `apps/admin-web`.
>
> Tài liệu chị em: `admin-dashboard-redesign.md` (màn Tổng quan). §2.2 design
> token, §2.7 trạng thái UX, §2.8 accessibility và §2.10 phân quyền của tài liệu
> đó áp dụng y nguyên cho màn này và **không được chép lại** ở đây — chỉ những
> chỗ màn này đi khác hoặc nói cụ thể hơn mới được ghi.

---

## 0. Tóm tắt điều hành

Màn `/menu` **đã tồn tại và chạy đúng chức năng** — tìm kiếm, lọc danh mục,
thêm/sửa/xoá món đều gọi API thật. Vấn đề nằm ở trình bày và phân quyền:

1. **Ba trong bốn control dẫn tới lỗi 403 với hai vai trò.** `CASHIER` và
   `KITCHEN_STAFF` không có `catalog.manage`, nhưng màn vẫn mời họ bấm
   "Thêm món mới", "Chỉnh sửa", "Xoá".
2. **26/27 món hiển thị "Còn 0/0 suất" màu đỏ** trong khi sự thật là _chưa ai
   ghi số suất hôm nay_ — màn hình nói sai về trạng thái kinh doanh.
3. **Bốn mức chữ fail WCAG AA**, và nút xoá chỉ 23×17px.

Đề xuất: redesign tại chỗ, 100% dữ liệu thật từ endpoint đã có, không thêm thư
viện, không đổi API contract, không đổi nghiệp vụ. Số nào không lấy được trung
thực thì không hiển thị, và được ghi vào §5.

---

## 1. AUDIT

### 1.1 Màn hình hiện tại

`MenuScreen.tsx`, 144 dòng, render phẳng: `PageHeading` → `search-row` (ô tìm +
select danh mục) → dòng đếm → lưới 3 cột `product-card`. Mỗi thẻ: ảnh/icon 60px,
tên, danh mục, giá, "Còn x/y suất", hai link chữ "Chỉnh sửa →" và "Xoá".

### 1.2 Dữ liệu thật của cửa hàng demo (đo trên stack Docker, 2026-11-26)

> Phép đo này có trước khi dự án chuyển sang MariaDB (2026-12-03), nên phần
> nhắc tới PostgreSQL bên dưới là ghi nhận lịch sử, không phải hiện trạng.

| Hạng mục          | Thực tế                                                                                                                 |
| ----------------- | ----------------------------------------------------------------------------------------------------------------------- |
| Menu              | `Thực đơn hằng ngày`, `ACTIVE`, 27 item, `schedules: []`, `exceptions: []`                                              |
| Danh mục          | 7: Xôi, Bánh mì, Món chính, Đồ uống, Chả đặc sản, Combo, Ăn vặt                                                         |
| Giá               | 18.000đ – 320.000đ                                                                                                      |
| Số suất           | **26/27 món có `daily_capacity` và `available_quantity` = `NULL`** (truy vấn trực tiếp PostgreSQL); chỉ Xôi gà xé 40/40 |
| `is_available`    | `true` cho cả 27 món — nhất quán với ngữ nghĩa `NULL`: món không đếm suất thì luôn bán được                             |
| `product.icon`    | chỉ hai giá trị `"gift"` và `null` → **cả 27 thẻ hiện cùng một icon hộp quà**                                           |
| `image_url`       | 11 món trỏ `/assets/food-N.jpg` → 404 trên host admin (ảnh chỉ có ở customer-web)                                       |
| `description`     | `null` cho cả 27 món                                                                                                    |
| `modifier_groups` | rỗng cho cả 27 món                                                                                                      |

### 1.3 Phân quyền — đo thật bằng `fetch` trong trang, từng vai một

| Vai trò         | `GET /admin/menus` | `GET /admin/products` | giá trong payload |
| --------------- | ------------------ | --------------------- | ----------------- |
| `STORE_OWNER`   | 200                | 200                   | có                |
| `CASHIER`       | 200                | **403**               | có                |
| `KITCHEN_STAFF` | 200                | **403**               | **có**            |

Khớp với `RolePermissionSeeder.php`: `CASHIER` và `KITCHEN_STAFF` chỉ có
`menu.read`, không có `catalog.manage` / `menu.manage`. Server **không** che giá
cho bếp — che giá là việc của client, đúng như dashboard §2.10 đã nêu.

### 1.4 Lỗi và nợ kỹ thuật

| #   | Mức  | Vấn đề                                                                                                                                                                                                                                                                | Bằng chứng                            |
| --- | ---- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------- |
| 1   | Cao  | Không phân quyền hiển thị: 3/4 control dẫn tới 403 với cashier/bếp                                                                                                                                                                                                    | §1.3, ảnh chụp tài khoản Demo Cashier |
| 2   | Cao  | Contrast fail WCAG AA: danh mục **2.56:1**, giá **3.37:1**, số suất **3.47:1**, dòng đếm **3.02:1**                                                                                                                                                                   | `getComputedStyle` ở 1440px           |
| 3   | Cao  | Target cảm ứng: "Chỉnh sửa" 68×17px, **"Xoá" 23×17px** — nút phá huỷ nhỏ hơn 44×44 rất nhiều và nằm sát nút sửa                                                                                                                                                       | đo ở 360px                            |
| 4   | Cao  | **`available_quantity ?? 0` trong `menu-api.ts` biến `NULL` thành `0`.** `NULL` = _món không đếm suất_ (nước đóng chai), `0` = _hết hàng_ — hai điều trái ngược. Hậu quả: 26 món đang bán bình thường hiện "Còn 0/0 suất" màu đỏ, Tổng quan báo "26 món đã hết hàng". | truy vấn `menu_items`                 |
| 5   | TB   | Không có phân cấp thị giác: tên món `h3` **12px/400**, bằng mọi thứ khác; danh mục và số suất 10px                                                                                                                                                                    | computed style                        |
| 6   | TB   | Màu hardcode trong CSS: `#98a3b1` `#dc6c31` `#7c8b9e` `#d35454` `#fff3df` `#c07c2a`                                                                                                                                                                                   | `admin-shell.css`                     |
| 7   | TB   | Nút "Lịch thực đơn" là dead control → `notifyAction('lịch thực đơn')`                                                                                                                                                                                                 | `MenuScreen.tsx`                      |
| 8   | TB   | Không có skeleton; loading dùng chung ô empty                                                                                                                                                                                                                         | `MenuScreen.tsx`                      |
| 9   | TB   | Error state không có nút Thử lại — và provider không export `refreshMenu` nên chưa làm được                                                                                                                                                                           | `AdminDataProvider.tsx`               |
| 10  | TB   | Ngưỡng "sắp hết" ở màn này là `stock < 10` hardcode, khác `isLowStock` (20% capacity) mà màn Số suất dùng → **hai màn nói khác nhau về cùng một món**                                                                                                                 | `MenuScreen.tsx` vs `menu-api.ts`     |
| 11  | Thấp | 27 món đổ phẳng, không gom nhóm theo danh mục, không sắp xếp                                                                                                                                                                                                          | —                                     |
| 12  | Thấp | Tên món dài không `line-clamp`, không `title`                                                                                                                                                                                                                         | —                                     |
| 13  | Thấp | Giá không `tabular-nums`                                                                                                                                                                                                                                              | —                                     |
| 14  | Thấp | Nút "Lịch thực đơn" hứa một tính năng **không hề tồn tại**: bảng `menu_schedules`/`menu_exceptions` chưa được tạo, `MenuResource` trả cứng `[]`. Không có lịch nào để mất, nhưng cũng không có lịch nào để xem.                                                       | `MenuResource.php:33`, migration Menu |

**Điểm tốt giữ lại**: không tràn ngang ở 360px (`scrollWidth === clientWidth === 360`);
bộ lọc danh mục đã tự fallback về `all` khi danh mục cuối cùng biến mất.

---

## 2. THIẾT KẾ

### 2.1 Nguyên tắc

> **"Hôm nay bán gì, giá bao nhiêu, món nào khách KHÔNG đặt được."**

Số suất chi tiết vẫn thuộc màn _Số suất & tồn kho_. Màn này chỉ nói **bán được /
không bán được** rồi dẫn sang đó — không dựng lại một dải metric trùng lặp.

### 2.2 Bố cục

```text
Thứ Năm, 26 tháng 11, 2026
Thực đơn & món ăn                                   [+ Thêm món mới]
Thực đơn hằng ngày · đang áp dụng · không đặt lịch theo khung giờ

┌─ dải tóm tắt, mỗi mục là một bộ lọc bật/tắt ─────────────────────┐
│ 27 món · ● 1 đang bán · ▲ 0 sắp hết · ✕ 0 hết hàng               │
│                                  · ○ 26 không giới hạn suất      │
└──────────────────────────────────────────────────────────────────┘
[ Tìm tên món…                  ]   [ Sắp xếp: Danh mục ▾ ]
( Tất cả 27 )( Bánh mì 5 )( Xôi 3 )( Món chính 4 )( Đồ uống 4 )…

BÁNH MÌ · 5 món
┌──────────────────────┐┌──────────────────────┐┌──────────────────────┐
│ ▦  Bánh mì pate trứng││ ▦ Bánh mì pate xá xíu││ ▦  Bánh mì gà nướng  │
│    Bánh mì           ││   Bánh mì            ││    Bánh mì           │
│    20.000đ           ││   28.000đ            ││    25.000đ           │
│  ○ Không giới hạn suất││ ○ Không giới hạn suất││ ○ Không giới hạn suất│
│   ──────────────────  ││  ──────────────────  ││   ──────────────────  │
│   Sửa  Số suất   Xoá ││  Sửa  Số suất   Xoá  ││   Sửa  Số suất   Xoá │
└──────────────────────┘└──────────────────────┘└──────────────────────┘
```

Dải tóm tắt **là bộ lọc**, không phải khối để ngắm: số đếm thật và bấm được. Đây
là lý do màn này cố tình không có hàng metric card như màn Số suất — hai màn
cạnh nhau đếm cùng một thứ thì một trong hai là thừa.

### 2.3 Trạng thái một món — bảng quyết định

| Điều kiện                       | Nhãn                  | Tone             |
| ------------------------------- | --------------------- | ---------------- |
| API gửi `NULL` (không đếm suất) | `Không giới hạn suất` | trung tính (xám) |
| `stock === 0` (đã ghi 0 suất)   | `Hết hàng`            | `--red`          |
| `isLowStock` (còn ≤ 20%)        | `Sắp hết`             | `--amber`        |
| còn lại                         | `Đang bán`            | `--green`        |

Sửa đồng thời lỗi #4 và #10: dùng đúng `isLowStock` dùng chung của `menu-api.ts`,
và tách "không đếm suất" khỏi "đã bán hết". `MenuProduct` được bổ sung cờ
`portionsTracked` (API gửi `null` hay số) — `stock`/`capacity` vẫn là số để các
màn khác không đổi hành vi. Thanh số suất chỉ hiện khi dùng đếm suất. Badge
**luôn có chữ**; màu không bao giờ là tín hiệu duy nhất.

Món không đếm suất **không có nút "Số suất"**: hộp thoại sẽ mở ở số 0 mà món đó
chưa từng có, và bấm lưu sẽ biến một món bán không giới hạn thành món hết hàng.

### 2.4 Thẻ món

- Ảnh 64×64, `object-fit: cover`, `--r-md`, dùng `ProductThumb` (đã có `onError`).
- Tên: 14px/600, `line-clamp: 2`, `title` đầy đủ.
- Danh mục: 12px, `--muted-strong` (4.6:1).
- Giá: 15px/700, `--ink`, `tabular-nums`. **Bếp: ẩn hoàn toàn dòng giá.**
- Hành động (chỉ `canManageMenu`): `Sửa` → modal `product`; `Số suất` → modal
  `stock`; `Xoá` → modal `delete-product`. **Tái sử dụng nguyên ba modal đã có**,
  không thêm API, không đổi nghiệp vụ. Tối thiểu 44px chiều cao ở ≤768px.

`Số suất` là affordance duy nhất thêm mới so với bản cũ: 26/27 món đang chưa ghi
suất, mà từ màn này không có đường nào sửa ngoài việc chuyển sang màn khác.

### 2.5 Phân quyền

|                            | OWNER / MANAGER | CASHIER | KITCHEN                                |
| -------------------------- | --------------- | ------- | -------------------------------------- |
| Thấy giá                   | ✅              | ✅      | ❌ ẩn dòng giá và tuỳ chọn sắp xếp giá |
| Thêm / Sửa / Xoá / Số suất | ✅              | ❌ ẩn   | ❌ ẩn                                  |
| Trạng thái + số suất       | ✅              | ✅      | ✅                                     |

Client chỉ **ẩn cho gọn**; server vẫn là nơi quyết định (403 nếu gọi sai).

### 2.6 Trạng thái UX

| Trạng thái            | Xử lý                                                         |
| --------------------- | ------------------------------------------------------------- |
| Loading lần đầu       | Skeleton đúng hình thẻ, không spinner toàn trang              |
| Đang ghi (`menuBusy`) | Nội dung mờ 60% + thanh progress mảnh, không nhảy layout      |
| Lỗi tải               | Panel + nút **Thử lại** (cần export `reloadMenu` từ provider) |
| Rỗng hoàn toàn        | "Thực đơn chưa có món nào" + nút Thêm món (chỉ khi có quyền)  |
| Rỗng do lọc           | "Không có món nào phù hợp" + nút **Xoá bộ lọc**               |
| Ảnh lỗi               | `ProductThumb` fallback về `FoodIcon`                         |
| Tên dài               | `line-clamp: 2` + `title`                                     |
| Thiếu quyền           | Ẩn khối, không hiện khối rỗng                                 |

### 2.7 Responsive

| Bề rộng   | Lưới thẻ                                       |
| --------- | ---------------------------------------------- |
| ≥1600     | 4 cột                                          |
| 1280–1599 | 3 cột                                          |
| 1024–1279 | 2 cột                                          |
| 768–1023  | 2 cột                                          |
| <768      | 1 cột, chip danh mục cuộn ngang, mọi nút ≥44px |

### 2.8 Accessibility

- `<section aria-labelledby>` mỗi nhóm danh mục; `h1` → `h2` (danh mục) → `h3` (tên món).
- Chip bộ lọc là `<button aria-pressed>`; dòng đếm `aria-live="polite"`.
- Thanh số suất `role="img"` + `aria-label` đầy đủ, theo đúng cách màn Số suất làm.
- Focus ring 2px `--navy`, offset 2px.
- Tôn trọng `prefers-reduced-motion`.

---

## 3. Khác biệt có chủ đích so với màn Tổng quan

1. **Không có bộ lọc thời gian.** Thực đơn là trạng thái hiện tại, không phải
   chuỗi thời gian; một khoảng ngày ở đây sẽ gợi ý một câu hỏi mà dữ liệu không
   trả lời được.
2. **Không có biểu đồ.** Mọi con số của màn này là số đếm, và dải tóm tắt kiêm
   bộ lọc đã nói đủ.
3. **Dải tóm tắt thay cho metric card.** Xem §2.2.

---

## 4. Bỏ nút "Lịch thực đơn"

Nút này gọi `notifyAction()` và hiện toast "sẽ được kết nối API" — đúng loại dead
control mà audit màn Tổng quan đã gọi tên (#7 của tài liệu đó). Thay bằng một
dòng trạng thái thực đơn đọc từ `GET /admin/menus`: tên menu và `status`. Dữ
liệu thật, và nói đúng điều người dùng cần biết.

Cố tình **không** nói gì về lịch: `schedules` luôn là `[]` vì bảng chưa tồn tại,
nên một dòng "không đặt lịch theo khung giờ" sẽ là mô tả một tính năng chưa có
chứ không phải mô tả cửa hàng này.

Trình sửa lịch thực sự là một tính năng riêng — xem §5.2.

---

## 5. Đề xuất backend / việc để sau

1. **Số lượng đã bán mỗi món.** Suy được từ `GET /admin/orders` nhưng kéo nguồn
   dữ liệu thứ hai vào màn này và bị chặn ở 1.000 đơn gần nhất; màn Tổng quan đã
   có "Món bán chạy". Đề xuất: `GET /admin/menus` trả thêm `sold_today`.
2. **Lịch thực đơn (#14).** Không chỉ thiếu giao diện: bảng `menu_schedules` và
   `menu_exceptions` **chưa được tạo** (migration Menu ghi rõ là hoãn lại) và
   `MenuResource.php:33` trả cứng `[]`. Làm lịch thực đơn là một tính năng
   backend + frontend trọn vẹn, một PR riêng. Đây cũng là lý do màn này bỏ nút
   "Lịch thực đơn" thay vì để nó gọi `notifyAction`.
3. **Khôi phục món đã ngừng bán.** `GET /admin/products?status[]=ARCHIVED` đọc
   được, nhưng bỏ lưu trữ là nghiệp vụ mới, cần quyết định.
4. **Ảnh demo 404** — dữ liệu seed trỏ sang host customer-web, không phải lỗi
   giao diện; giao diện đã chịu được bằng fallback.
5. **Ngữ nghĩa `NULL` chưa được tôn trọng ở phần còn lại của admin.** PR này sửa
   màn thực đơn (cờ `portionsTracked`), nhưng màn **Tổng quan** và **Số suất &
   tồn kho** vẫn đếm 26 món không-đếm-suất là "hết hàng" vì chúng đọc thẳng
   `stock === 0`. Cần một PR riêng rà lại `isSoldOut`/`isLowStock` trên toàn bộ
   admin — đụng vào cả hai màn đó nên không gộp vào đây.
6. **Món không đếm suất mà mở form "Sửa" rồi lưu sẽ thành hết hàng**, vì form
   luôn ghi số cụ thể. PR này chặn đường ngắn nhất (ẩn nút "Số suất"), nhưng
   form sửa món vẫn cần một lựa chọn "không đếm suất" rõ ràng.
