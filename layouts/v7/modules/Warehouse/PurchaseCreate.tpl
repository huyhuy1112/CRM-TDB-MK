{* Tạo phiếu mua hàng — form compact kiểu MISA *}
{strip}
<div class="mk-gi-page">
	<section class="mk-wh-mgmt mk-purchase-page mk-purchase-page--create mk-purchase-page--misa mk-purchase-page--compact" id="mkPurchaseCreateRoot" data-can-write="{$MK_WH_CAN_WRITE|default:0}">
		<header class="mk-mh-toolbar">
			<div class="mk-mh-toolbar__left">
				<a class="mk-mh-toolbar__back" href="index.php?module=Warehouse&amp;view=PurchaseHistory&amp;app=INVENTORY" title="Danh sách mua hàng">←</a>
				<div>
					<p class="mk-mh-toolbar__crumb">Mua hàng · Tạo mới</p>
					<h1 class="mk-mh-toolbar__title">Phiếu mua hàng</h1>
				</div>
			</div>
			<div class="mk-mh-toolbar__right">
				<div class="mk-mh-toolbar__total">
					<span>Tổng thanh toán</span>
					<strong id="mkPurchaseGrandTotal">0</strong>
				</div>
				<a class="mk-purchase-btn mk-purchase-btn--ghost" href="index.php?module=Warehouse&amp;view=PurchaseHistory&amp;app=INVENTORY">Danh sách</a>
				<button type="button" class="mk-purchase-btn mk-purchase-btn--primary" id="mkPurchaseCompleteBtn">
					<svg width="15" height="15" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M20 7 10 17l-5-5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
					Cất
				</button>
			</div>
		</header>

		<div class="mk-mh-panel">
			<div class="mk-mh-panel__head">
				<h2>Thông tin chung</h2>
				<p>Chọn NCC để tự điền mã / MST / địa chỉ. Không cộng tồn ở bước này.</p>
			</div>
			<div class="mk-mh-dense">
				<label class="mk-purchase-field mk-purchase-field--suggest mk-mh-span-2">
					<span>Tên nhà cung cấp <em>*</em></span>
					<input type="text" id="mkPurchaseVendorQ" placeholder="Tìm tên / mã / MST…" autocomplete="off" />
					<div class="mk-purchase-suggest" id="mkPurchaseVendorSuggest" hidden></div>
				</label>
				<input type="hidden" id="mkPurchaseSupplier" value="" />
				<input type="hidden" id="mkPurchaseVendorId" value="" />
				<label class="mk-purchase-field mk-purchase-field--suggest">
					<span>Mã NCC <em>*</em></span>
					<input type="text" id="mkPurchaseVendorCode" placeholder="Mã NCC…" autocomplete="off" />
					<div class="mk-purchase-suggest" id="mkPurchaseVendorSuggestCode" hidden></div>
				</label>
				<label class="mk-purchase-field">
					<span>Mã số thuế</span>
					<input type="text" id="mkPurchaseVendorTax" placeholder="MST" />
				</label>

				<label class="mk-purchase-field mk-mh-span-2">
					<span>Địa chỉ</span>
					<input type="text" id="mkPurchaseVendorAddress" placeholder="Địa chỉ NCC" />
				</label>
				<label class="mk-purchase-field">
					<span>Người liên hệ</span>
					<input type="text" id="mkPurchaseContact" placeholder="Người liên hệ" />
				</label>
				<label class="mk-purchase-field">
					<span>NV mua hàng</span>
					<input type="text" id="mkPurchaseBuyer" placeholder="Nhân viên mua" />
				</label>

				<label class="mk-purchase-field">
					<span>Kho nhận <em>*</em></span>
					<select id="mkPurchaseWh" required></select>
				</label>
				<label class="mk-purchase-field">
					<span>Ngày đơn hàng</span>
					<input type="date" id="mkPurchaseOrderDate" />
				</label>
				<label class="mk-purchase-field">
					<span>Ngày giao hàng</span>
					<input type="date" id="mkPurchaseDeliveryDate" />
				</label>
				<label class="mk-purchase-field">
					<span>Tình trạng <em>*</em></span>
					<select id="mkPurchaseStatus">
						<option value="dang_thuc_hien" selected>Đang thực hiện</option>
						<option value="chua_thuc_hien">Chưa thực hiện</option>
						<option value="hoan_thanh">Hoàn thành</option>
						<option value="huy_bo">Hủy bỏ</option>
					</select>
				</label>

				<label class="mk-purchase-field">
					<span>Số đơn hàng</span>
					<input type="text" id="mkPurchasePoRef" placeholder="Trống = mã MH tự tạo" />
				</label>
				<label class="mk-purchase-field">
					<span>Điều khoản TT</span>
					<input type="text" id="mkPurchasePayTerms" placeholder="VD: Công nợ 30 ngày" />
				</label>
				<label class="mk-purchase-field">
					<span>Số ngày nợ</span>
					<input type="number" id="mkPurchaseCreditDays" min="0" step="1" value="0" />
				</label>
				<label class="mk-purchase-field">
					<span>Giảm giá (VNĐ)</span>
					<input type="number" id="mkPurchaseDiscount" min="0" step="1000" value="0" />
				</label>

				<label class="mk-purchase-field mk-mh-span-4">
					<span>Diễn giải</span>
					<input type="text" id="mkPurchaseDescription" placeholder="Nội dung đơn mua hàng" />
				</label>
			</div>
		</div>

		<div class="mk-purchase-card mk-purchase-main mk-mh-lines-card">
			<div class="mk-purchase-lines-head">
				<div>
					<h2 class="mk-purchase-card__title">Hàng tiền</h2>
					<p class="mk-purchase-card__hint" id="mkPurchaseLineCount">0 mặt hàng</p>
				</div>
				<div class="mk-purchase-add-row">
					<div class="mk-purchase-search">
						<svg viewBox="0 0 24 24" width="16" height="16" fill="none" aria-hidden="true"><circle cx="11" cy="11" r="7" stroke="currentColor" stroke-width="1.7"/><path d="m20 20-3.5-3.5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>
						<input type="search" id="mkPurchaseProductQ" placeholder="Tìm hàng theo mã hoặc tên…" autocomplete="off" />
					</div>
					<button type="button" class="mk-purchase-btn mk-purchase-btn--primary" id="mkPurchaseAddProductBtn">+ Thêm dòng</button>
				</div>
			</div>
			<div class="mk-purchase-suggest mk-purchase-suggest--wide" id="mkPurchaseProductSuggest" hidden></div>

			<div class="mk-purchase-table-wrap">
				<table class="mk-purchase-table" id="mkPurchaseLinesTable">
					<thead>
						<tr>
							<th>#</th>
							<th>Mã hàng</th>
							<th>Tên hàng</th>
							<th>ĐVT</th>
							<th class="is-num">Số lượng</th>
							<th class="is-num">Đơn giá</th>
							<th class="is-num">Thành tiền</th>
							<th class="is-num">% VAT</th>
							<th class="is-num">Tiền VAT</th>
							<th class="is-action"></th>
						</tr>
					</thead>
					<tbody id="mkPurchaseLinesBody">
						<tr class="mk-purchase-empty-row">
							<td colspan="10">
								<div class="mk-purchase-empty">
									<div class="mk-purchase-empty__icon" aria-hidden="true">
										<svg width="28" height="28" viewBox="0 0 24 24" fill="none"><path d="M12 5v14M5 12h14" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
									</div>
									<p class="mk-purchase-empty__title">Chưa có dòng hàng</p>
									<p class="mk-purchase-empty__sub">Gõ mã hoặc tên sản phẩm rồi chọn để thêm.</p>
								</div>
							</td>
						</tr>
					</tbody>
				</table>
			</div>

			<footer class="mk-purchase-footer">
				<div class="mk-purchase-totals">
					<div class="mk-purchase-total"><span>Tổng tiền hàng</span><strong id="mkPurchaseSubtotal">0</strong></div>
					<div class="mk-purchase-total"><span>Giảm giá</span><strong id="mkPurchaseDiscountLbl">0</strong></div>
					<div class="mk-purchase-total"><span>Thuế GTGT</span><strong id="mkPurchaseVatTotal">0</strong></div>
					<div class="mk-purchase-total mk-purchase-total--due"><span>Tổng thanh toán</span><strong id="mkPurchaseDue">0</strong></div>
				</div>
				<div class="mk-purchase-actions">
					<a class="mk-purchase-btn mk-purchase-btn--ghost" href="index.php?module=Warehouse&amp;view=PurchaseHistory&amp;app=INVENTORY">Hủy</a>
					<button type="button" class="mk-purchase-btn mk-purchase-btn--ghost" id="mkPurchaseDraftBtn" hidden>Lưu tạm</button>
					<button type="button" class="mk-purchase-btn mk-purchase-btn--primary" id="mkPurchaseCompleteBtnFoot">
						<svg width="15" height="15" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M20 7 10 17l-5-5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
						Cất
					</button>
				</div>
			</footer>
		</div>

		<input type="hidden" id="mkPurchasePaid" value="0" />
		<input type="hidden" id="mkPurchasePayNote" value="" />
		<div class="mk-purchase-toast" id="mkPurchaseMsg" role="status" hidden></div>
	</section>
</div>
{/strip}
