{* Invoice inline panel — trạng thái đơn hàng (SALES) *}
{strip}
{assign var=FINAL_DETAILS value=$RELATED_PRODUCTS.1.final_details}
{assign var=INV_NO value=$RECORD->getDisplayValue('invoice_no')}
{if $INV_NO eq '' || $INV_NO eq '--'}
	{assign var=INV_NO value=$RECORD->getDisplayValue('subject')}
{/if}
{assign var=INLINE_NOTE_TEXT value=$RECORD->get('description')}
{if $INLINE_NOTE_TEXT eq '' && isset($INLINE_SO_NOTE) && $INLINE_SO_NOTE neq ''}
	{assign var=INLINE_NOTE_TEXT value=$INLINE_SO_NOTE}
{/if}
<div class="mk-so-inline-detail mk-inv-inline-detail is-edit-mode" data-always-edit="1" data-record-id="{$RECORD->getId()}" data-module="Invoice" data-so-id="{$INLINE_SO_ID|default:0|escape}" data-detail-url="{$INLINE_DETAIL_URL|escape}" data-edit-url="{$INLINE_EDIT_URL|escape}" data-print-url="{$INLINE_PRINT_URL|escape}" data-print-download-url="{$INLINE_PRINT_URL|escape}" data-created-date="{$INLINE_CREATED_DATE|default:''|escape}" data-grand-raw="{$INLINE_GRAND_RAW|default:0|escape}" data-paid-raw="{$INLINE_PAID_RAW|default:0|escape}" data-paid-field="{$INLINE_PAID_FIELD|default:'received'|escape}" data-invoice-status="{$INLINE_INVOICE_STATUS|default:''|escape}" data-appoint-count="{$INLINE_APPOINT_COUNT|default:0|escape}" data-appoint-max="{$INLINE_APPOINT_MAX|default:3|escape}" data-can-reschedule="{$INLINE_CAN_RESCHEDULE|default:0|escape}" data-payment-settled="{$INLINE_PAYMENT_SETTLED|default:0|escape}">
	<div class="mk-so-inline-detail__tabs" role="tablist">
		<button type="button" class="mk-so-inline-detail__tab is-active" role="tab" aria-selected="true">Thông tin hóa đơn</button>
	</div>

	<div class="mk-so-inline-detail__hero mk-inv-inline-detail__hero">
		<div class="mk-so-inline-detail__hero-main">
			<div class="mk-so-inline-detail__customer">
				<span class="mk-so-inline-detail__customer-name">{if isset($INLINE_CUSTOMER_NAME) && $INLINE_CUSTOMER_NAME neq '' && $INLINE_CUSTOMER_NAME neq '—'}{$INLINE_CUSTOMER_NAME|escape}{else}—{/if}</span>
				{if isset($INLINE_CUSTOMER_PHONE) && $INLINE_CUSTOMER_PHONE neq ''}
					<span class="mk-so-inline-detail__customer-phone">{$INLINE_CUSTOMER_PHONE|escape}</span>
				{/if}
				{if isset($INLINE_CUSTOMER_EMAIL) && $INLINE_CUSTOMER_EMAIL neq ''}
					<span class="mk-so-inline-detail__customer-email">{$INLINE_CUSTOMER_EMAIL|escape}</span>
				{/if}
			</div>
			<div class="mk-so-inline-detail__order-no">{$INV_NO|escape}</div>
		</div>
		{if $INLINE_INVOICE_STATUS_LABEL neq ''}
			<div class="mk-inv-inline-detail__status-pill">{$INLINE_INVOICE_STATUS_LABEL|escape}</div>
		{/if}
	</div>

	{if isset($INLINE_SO_ID) && $INLINE_SO_ID gt 0}
		<div class="mk-inv-inline-detail__source">
			<span class="mk-inv-inline-detail__source-label">Từ đơn hàng</span>
			<strong class="mk-inv-inline-detail__source-no">{if $INLINE_SO_NO neq ''}{$INLINE_SO_NO|escape}{else}#{$INLINE_SO_ID}{/if}</strong>
			{if $INLINE_SO_STATUS neq ''}
				<span class="mk-inv-inline-detail__source-status">{$INLINE_SO_STATUS|escape}</span>
			{/if}
		</div>
	{/if}

	{if isset($INLINE_INFO_FIELDS) && $INLINE_INFO_FIELDS|@count gt 0}
		<div class="mk-so-inline-detail__fields">
			{foreach from=$INLINE_INFO_FIELDS item=INFO_FIELD}
				<div class="mk-so-inline-detail__field{if $INFO_FIELD.name eq 'bill_street'} mk-so-inline-detail__field--full{/if}" data-field-name="{$INFO_FIELD.name|escape}" data-editable="0">
					<label class="mk-so-inline-detail__field-label">{$INFO_FIELD.label|escape}</label>
					<div class="mk-so-inline-detail__field-view">{if !empty($INFO_FIELD.is_html)}{$INFO_FIELD.value nofilter}{else}{$INFO_FIELD.value|escape}{/if}</div>
				</div>
			{/foreach}
		</div>
	{/if}

	<div class="mk-so-inline-detail__lines-wrap">
		<table class="mk-so-inline-detail__lines">
			<thead>
				<tr>
					<th>SKU</th>
					<th>Tên hàng</th>
					<th class="is-num">SL</th>
					<th class="is-num">Đơn giá</th>
					<th class="is-num">Chiết khấu</th>
					<th class="is-num">Thành tiền</th>
				</tr>
			</thead>
			<tbody>
				{assign var=HAS_LINE_ITEMS value=false}
				{foreach from=$RELATED_PRODUCTS key=IDX item=LINE}
					{if $IDX > 0 && ($LINE["hdnProductId$IDX"]|default:'' neq '' || $LINE["productName$IDX"]|default:'' neq '' || $LINE["lineSku$IDX"]|default:'' neq '' || $LINE["hdnProductcode$IDX"]|default:'' neq '')}
						{assign var=HAS_LINE_ITEMS value=true}
						<tr>
							<td class="is-code">{$LINE["lineSku$IDX"]|default:$LINE["hdnProductcode$IDX"]|default:'—'}</td>
							<td class="is-name">{$LINE["productName$IDX"]|default:'—'}</td>
							<td class="is-num">{$LINE["qty$IDX"]|default:'0'}</td>
							<td class="is-num">{$LINE["listPrice$IDX"]|default:$LINE["unitPrice$IDX"]|default:'0'}</td>
							<td class="is-num">{$LINE["discountTotal$IDX"]|default:$LINE["discount_amount$IDX"]|default:'0'}</td>
							<td class="is-num is-total">{$LINE["productTotal$IDX"]|default:$LINE["netPrice$IDX"]|default:'0'}</td>
						</tr>
					{/if}
				{/foreach}
				{if !$HAS_LINE_ITEMS}
					<tr>
						<td colspan="6" class="mk-so-inline-detail__empty-lines">Chưa có dòng hàng trên hóa đơn.</td>
					</tr>
				{/if}
			</tbody>
		</table>
	</div>

	<div class="mk-so-inline-detail__notes mk-inv-inline-detail__notes">
		{if isset($INLINE_CUSTOMER_ADDRESS) && $INLINE_CUSTOMER_ADDRESS neq ''}
			<div class="mk-so-inline-detail__notes-block">
				<label class="mk-so-inline-detail__notes-label">Địa chỉ giao</label>
				<div class="mk-so-inline-detail__notes-text">{$INLINE_CUSTOMER_ADDRESS|escape}</div>
			</div>
		{/if}
		<div class="mk-inv-inline-detail__notes-pair">
			<div class="mk-so-inline-detail__notes-block mk-inv-inline-detail__notes-edit">
				<label class="mk-so-inline-detail__notes-label" for="mk-inv-inline-note-{$RECORD->getId()}">Ghi chú</label>
				<textarea id="mk-inv-inline-note-{$RECORD->getId()}" class="mk-so-inline-detail__notes-input inputElement" name="description" rows="3" placeholder="Ghi chú in trên phiếu đặt hàng…">{$INLINE_NOTE_TEXT|escape}</textarea>
				<p class="mk-inv-inline-detail__notes-hint">Chỉ in trên PHIẾU ĐẶT HÀNG. Không gửi sang kho.</p>
			</div>
			<div class="mk-so-inline-detail__notes-block mk-inv-inline-detail__notes-edit">
				<label class="mk-so-inline-detail__notes-label" for="mk-inv-inline-wh-note-{$RECORD->getId()}">Lưu ý</label>
				<textarea id="mk-inv-inline-wh-note-{$RECORD->getId()}" class="mk-so-inline-detail__notes-input inputElement" name="mk_wh_note" rows="3" placeholder="Nhắn cho kho, không in phiếu…">{if isset($INLINE_WH_NOTE)}{$INLINE_WH_NOTE|escape}{/if}</textarea>
				<p class="mk-inv-inline-detail__notes-hint">Sales nhắn kho trên phiếu xuất. Không in.</p>
			</div>
		</div>
	</div>

	{assign var=INV_REMAIN value=$INLINE_DUE_REMAINING|default:$INLINE_GRAND_RAW|default:0}
	<div class="mk-so-inline-detail__bottom mk-inv-inline-detail__bottom--pay">
		<div class="mk-inv-inline-detail__hint">
			<p>Theo dõi trạng thái kho và MISA. Chi tiết đơn xem tại panel này (không mở trang Detail cũ).</p>
		</div>
		<div class="mk-inv-inline-detail__pay-row">
			<div class="mk-so-inline-detail__totals" data-grand-raw="{$INLINE_GRAND_RAW|default:0|escape}" data-paid-raw="{$INLINE_PAID_RAW|default:0|escape}">
				<div class="mk-so-inline-detail__total-row">
					<span class="mk-so-inline-detail__total-label">Tổng tiền hàng</span>
					<strong class="mk-so-inline-detail__total-value">{$FINAL_DETAILS.hdnSubTotal|default:'0'}</strong>
				</div>
				<div class="mk-so-inline-detail__total-row">
					<span class="mk-so-inline-detail__total-label">Chiết khấu</span>
					<strong class="mk-so-inline-detail__total-value">{if isset($FINAL_DETAILS.discountTotal_final) && $FINAL_DETAILS.discountTotal_final neq ''}{$FINAL_DETAILS.discountTotal_final}{else}0{/if}</strong>
				</div>
				<div class="mk-so-inline-detail__total-row mk-so-inline-detail__total-row--paid-sum">
					<span class="mk-so-inline-detail__total-label">Tổng khách đã trả</span>
					<strong class="mk-so-inline-detail__total-value mk-so-inline-detail__paid-total">{$INLINE_PAID_DISPLAY|default:'0'}</strong>
				</div>
				<div class="mk-so-inline-detail__total-row mk-so-inline-detail__total-row--paid" data-field-name="{$INLINE_PAID_FIELD|default:'received'|escape}">
					<span class="mk-so-inline-detail__total-label">Khách đã trả</span>
					<span class="mk-so-inline-detail__paid-view">{$INLINE_PAID_DISPLAY|default:'0'}</span>
					<input type="text" class="mk-so-inline-detail__paid-input inputElement" name="{$INLINE_PAID_FIELD|default:'received'|escape}" value="" placeholder="Số tiền lần này" inputmode="decimal" autocomplete="off" />
					<select class="mk-so-inline-detail__paid-method inputElement" name="mk_payment_method" data-mk-payment-method="1" aria-label="Hình thức thanh toán">
						<option value="">Hình thức</option>
						<option value="cash">Tiền mặt</option>
						<option value="transfer">Chuyển khoản</option>
					</select>
				</div>
				<div class="mk-so-inline-detail__total-row mk-so-inline-detail__total-row--due" data-field-name="mk_due_date">
					<span class="mk-so-inline-detail__total-label">Hẹn thu tiền</span>
					<span class="mk-so-inline-detail__due-view" data-due-date="{$INLINE_DUE_DATE|default:''|escape}">{$INLINE_DUE_DATE_DISPLAY|default:'—'|escape}</span>
					{if $INLINE_DUE_STATUS|default:'none' eq 'due'}
						<span class="mk-so-due-badge mk-so-due-badge--due">Đến hạn thu</span>
					{elseif $INLINE_DUE_STATUS|default:'none' eq 'overdue'}
						<span class="mk-so-due-badge mk-so-due-badge--overdue">Quá hạn{if $INLINE_DUE_OVERDUE_DAYS|default:0 > 0} {$INLINE_DUE_OVERDUE_DAYS|escape} ngày{/if}</span>
					{elseif $INLINE_DUE_STATUS|default:'none' eq 'settled'}
						<span class="mk-so-due-badge mk-so-due-badge--settled">Đã thu xong</span>
					{elseif $INLINE_DUE_STATUS|default:'none' eq 'upcoming'}
						<span class="mk-so-due-badge mk-so-due-badge--upcoming">Sắp đến hạn</span>
					{/if}
				</div>
				<div class="mk-so-inline-detail__total-row mk-so-inline-detail__total-row--grand" data-grand-raw="{$INLINE_GRAND_RAW|default:0|escape}">
					<span class="mk-so-inline-detail__total-label">Tổng cộng</span>
					<strong class="mk-so-inline-detail__total-value mk-so-inline-detail__grand-value">{$INLINE_REMAINING_DISPLAY|default:$FINAL_DETAILS.grandTotal|default:'0'}</strong>
				</div>
			</div>
			<div class="mk-inv-payhist-box" data-appoint-count="{$INLINE_APPOINT_COUNT|default:0|escape}" data-appoint-max="{$INLINE_APPOINT_MAX|default:3|escape}">
				<div class="mk-inv-payhist-box__head">
					<strong>Lịch sử chi trả</strong>
					<span class="mk-inv-payhist-box__count">Hẹn {$INLINE_APPOINT_COUNT|default:0}/{$INLINE_APPOINT_MAX|default:3}</span>
				</div>
				<p class="mk-inv-payhist-box__hint">Hoàn thành = khách đã trả hết. Hẹn lại tối đa 3 lần.</p>
				<div class="mk-inv-payhist-box__balance">
					<div class="mk-inv-payhist-box__balance-row">
						<span>Đã trả</span>
						<strong class="mk-inv-payhist-box__paid-amt">{$INLINE_PAID_DISPLAY|default:'0'}</strong>
					</div>
					<div class="mk-inv-payhist-box__balance-row">
						<span>Còn thiếu</span>
						<strong class="mk-inv-payhist-box__remain-amt">{$INLINE_REMAINING_DISPLAY|default:'0'}</strong>
					</div>
				</div>
				<div class="mk-inv-payhist-box__due-edit">
					<label for="mk-inv-reschedule-{$RECORD->getId()}">Hẹn thu tiền</label>
					<input type="date" id="mk-inv-reschedule-{$RECORD->getId()}" class="mk-inv-payhist-box__due-input inputElement" value="{$INLINE_DUE_DATE|default:''|escape}" autocomplete="off" />
				</div>
				<div class="mk-inv-payhist-box__history" data-mk-inv-payhist-table="1">
					<table class="mk-inv-payhist-table">
						<thead>
							<tr>
								<th>Lần</th>
								<th>Thời điểm</th>
								<th>Hình thức</th>
								<th>Đã trả</th>
								<th>Còn thiếu</th>
							</tr>
						</thead>
						<tbody>
							<tr><td colspan="5" class="mk-inv-payhist-table__empty">Đang tải lịch sử chi trả…</td></tr>
						</tbody>
					</table>
				</div>
				<div class="mk-inv-payhist-box__actions">
					<button type="button" class="mk-inv-payhist-box__btn mk-inv-payhist-box__btn--done mk-inv-pay-settle-btn"{if $INLINE_PAYMENT_SETTLED|default:0 eq 1} disabled="disabled"{/if}>
						<i class="fa fa-check" aria-hidden="true"></i>
						<span>Hoàn thành</span>
					</button>
					<button type="button" class="mk-inv-payhist-box__btn mk-inv-payhist-box__btn--later mk-inv-pay-reschedule-btn"{if $INLINE_CAN_RESCHEDULE|default:0 neq 1 || $INLINE_PAYMENT_SETTLED|default:0 eq 1} disabled="disabled"{/if}>
						<i class="fa fa-calendar" aria-hidden="true"></i>
						<span>Hẹn lại</span>
					</button>
				</div>
				<div class="mk-inv-payhist-box__msg" aria-live="polite"></div>
			</div>
		</div>
	</div>

	<div class="mk-so-inline-detail__actions">
		<div class="mk-so-inline-detail__actions-left">
			<button type="button" class="mk-so-inline-detail__action mk-so-inline-detail__action--ghost mk-so-inline-detail__view-full-btn" title="Mở popup chi tiết kiểu KiotViet">
				<i class="fa fa-expand" aria-hidden="true"></i>
				<span>Xem đầy đủ</span>
			</button>
		</div>
		<div class="mk-so-inline-detail__actions-right">
			<button type="button" class="mk-so-inline-detail__action mk-so-inline-detail__action--outline mk-so-inline-detail__save-btn" title="Lưu ghi chú">
				<i class="fa fa-save" aria-hidden="true"></i>
				<span>Lưu</span>
			</button>
			<button type="button" class="mk-so-inline-detail__action mk-so-inline-detail__action--outline mk-so-inline-detail__print-btn" data-print-url="{$INLINE_PRINT_URL|escape}" data-print-download-url="{$INLINE_PRINT_URL|escape}" data-print-ready="0" title="In đơn gửi khách">
				<i class="fa fa-print" aria-hidden="true"></i>
				<span class="mk-so-inline-detail__print-label">In</span>
			</button>
			<button type="button" class="mk-so-inline-detail__action mk-so-inline-detail__action--primary mk-so-inline-detail__dup-btn" data-record-id="{$RECORD->getId()|escape}" data-so-id="{$INLINE_SO_ID|default:0|escape}" title="Tạo Báo giá (Phiếu tạm)">
				<i class="fa fa-copy" aria-hidden="true"></i>
				<span>Nhân bản</span>
			</button>
		</div>
	</div>
</div>
{/strip}
