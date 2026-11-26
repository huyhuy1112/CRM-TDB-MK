{* KiotViet-style inline order detail (expanded under list row) *}
{strip}
{assign var=FINAL_DETAILS value=$RELATED_PRODUCTS.1.final_details}
{assign var=INLINE_SOSTATUS value=$RECORD->get('sostatus')}
<div class="mk-so-inline-detail is-edit-mode" data-always-edit="1" data-record-id="{$RECORD->getId()}" data-module="SalesOrder" data-misa-status="{$MK_MISA_STATUS|default:''|escape}" data-sostatus="{$INLINE_SOSTATUS|escape}" data-detail-url="{$INLINE_DETAIL_URL|escape}" data-print-url="{$INLINE_PRINT_URL|escape}" data-print-download-url="{$INLINE_PRINT_DOWNLOAD_URL|escape}" data-excel-url="index.php?module=SalesOrder&amp;action=ExportExcelForSale&amp;record={$RECORD->getId()}" data-amount-words="{$INLINE_AMOUNT_WORDS|default:''|escape}" data-created-date="{$INLINE_CREATED_DATE|default:''|escape}" data-grand-raw="{$INLINE_GRAND_RAW|default:0|escape}" data-paid-raw="{$INLINE_PAID_RAW|default:0|escape}" data-paid-field="{$INLINE_PAID_FIELD|default:'received'|escape}" data-subtotal-raw="{$FINAL_DETAILS.hdnSubTotal|default:'0'|escape}">
	<div class="mk-so-inline-detail__tabs" role="tablist">
		<button type="button" class="mk-so-inline-detail__tab is-active" role="tab" aria-selected="true">Thông tin</button>
	</div>

	<div class="mk-so-inline-detail__hero">
		<div class="mk-so-inline-detail__hero-main">
			<div class="mk-so-inline-detail__customer">
				<span class="mk-so-inline-detail__customer-name">{if isset($INLINE_CUSTOMER_NAME) && $INLINE_CUSTOMER_NAME neq '' && $INLINE_CUSTOMER_NAME neq '—' && $INLINE_CUSTOMER_NAME neq '--'}{$INLINE_CUSTOMER_NAME}{else}{/if}</span>
				{if isset($INLINE_CUSTOMER_PHONE) && $INLINE_CUSTOMER_PHONE neq ''}
					<span class="mk-so-inline-detail__customer-phone">{$INLINE_CUSTOMER_PHONE|escape}</span>
				{/if}
				{if isset($INLINE_CUSTOMER_EMAIL) && $INLINE_CUSTOMER_EMAIL neq ''}
					<span class="mk-so-inline-detail__customer-email">{$INLINE_CUSTOMER_EMAIL|escape}</span>
				{/if}
			</div>
			<div class="mk-so-inline-detail__order-no">{$RECORD->getDisplayValue('salesorder_no')}</div>
			<div class="mk-so-misa-chip{if $MK_MISA_STATE|default:'' neq ''} is-{$MK_MISA_STATE|escape}{/if}" id="mkSoMisaChip" data-misa-refno="{$MK_MISA_REFNO|default:''|escape}" title="{if $MK_MISA_UPDATED|default:'' neq ''}Cập nhật {$MK_MISA_UPDATED|escape}{/if}" {if $MK_MISA_STATUS|default:'' eq ''}hidden{/if}>
				<span class="mk-so-misa-chip__label">MISA</span>
				<strong class="mk-so-misa-chip__status">{$MK_MISA_STATUS|default:''|escape}</strong>
				<span class="mk-so-misa-chip__ref"{if $MK_MISA_REFNO|default:'' eq ''} hidden{/if}>{$MK_MISA_REFNO|default:''|escape}</span>
				<span class="mk-so-misa-chip__note"{if $MK_MISA_NOTE|default:'' eq ''} hidden{/if}>{$MK_MISA_NOTE|default:''|escape}</span>
			</div>
		</div>
		{if $INLINE_BRANCH_LABEL neq ''}
			<div class="mk-so-inline-detail__branch">{$INLINE_BRANCH_LABEL|escape}</div>
		{else}
			<div class="mk-so-inline-detail__branch mk-so-inline-detail__branch--muted">Chi nhánh trung tâm</div>
		{/if}
	</div>

	{* Info fields + ô hình 2 (tổng tiền / khách đã trả / hẹn thu) cùng một hàng *}
	{assign var=SO_DISC_PCT value=$FINAL_DETAILS.discount_percentage_final|default:0}
	{assign var=SO_DISC_MONEY value=$FINAL_DETAILS.discountTotal_final|default:'0'}
	{assign var=HDR_DISC_RAW value=$SO_DISC_MONEY|replace:'.':''|replace:',':'.'}
	{assign var=DISC_SUM value=0}
	{assign var=NET_SUM value=0}
	{foreach from=$RELATED_PRODUCTS key=IDX item=LINE}
		{if $IDX > 0 && ($LINE["hdnProductId$IDX"]|default:'' neq '' || $LINE["productName$IDX"]|default:'' neq '' || $LINE["lineSku$IDX"]|default:'' neq '' || $LINE["hdnProductcode$IDX"]|default:'' neq '')}
			{assign var=DISC_TOTAL_PRE value=$LINE["discountTotal$IDX"]|default:0}
			{assign var=DISC_ROW_RAW value=$DISC_TOTAL_PRE|replace:'.':''|replace:',':'.'}
			{assign var=DISC_SUM value=$DISC_SUM+$DISC_ROW_RAW}
			{assign var=LINE_NET_PRE value=$LINE["totalAfterDiscount$IDX"]|default:$LINE["productTotal$IDX"]|default:'0'}
			{assign var=LINE_NET_RAW value=$LINE_NET_PRE|replace:'.':''|replace:',':'.'}
			{assign var=NET_SUM value=$NET_SUM+$LINE_NET_RAW}
		{/if}
	{/foreach}
	{assign var=ORDER_DISC value=$HDR_DISC_RAW}
	{if $SO_DISC_PCT > 0}{assign var=ORDER_DISC value=$NET_SUM*$SO_DISC_PCT/100}{/if}
	{assign var=PAYABLE value=$NET_SUM-$ORDER_DISC}
	{if isset($INLINE_GRAND_RAW) && $INLINE_GRAND_RAW > 0 && $INLINE_GRAND_RAW <= $NET_SUM}{assign var=PAYABLE value=$INLINE_GRAND_RAW}{/if}
	{assign var=PAID_RAW value=$INLINE_PAID_RAW|default:0}
	{assign var=REMAIN_INIT value=$PAYABLE-$PAID_RAW}
	{if $REMAIN_INIT < 0}{assign var=REMAIN_INIT value=0}{/if}

	<div class="mk-so-inline-detail__info-row">
		{if isset($INLINE_INFO_FIELDS) && $INLINE_INFO_FIELDS|@count gt 0}
			<div class="mk-so-inline-detail__fields">
				{foreach from=$INLINE_INFO_FIELDS item=INFO_FIELD}
					<div class="mk-so-inline-detail__field" data-field-name="{$INFO_FIELD.name|escape}" data-field-type="{$INFO_FIELD.data_type|escape}" data-editable="{if $INFO_FIELD.editable}1{else}0{/if}">
						<label class="mk-so-inline-detail__field-label">{$INFO_FIELD.label|escape}</label>
						<div class="mk-so-inline-detail__field-view">{if !empty($INFO_FIELD.is_html)}{$INFO_FIELD.value nofilter}{else}{$INFO_FIELD.value}{/if}</div>
						{if $INFO_FIELD.editable}
							<div class="mk-so-inline-detail__field-edit">
								{if $INFO_FIELD.data_type eq 'picklist'}
									<select class="mk-so-inline-detail__input mk-so-inline-detail__select-native" name="{$INFO_FIELD.name|escape}">
										{foreach from=$INFO_FIELD.picklist_values key=PK item=PL}
											<option value="{$PK|escape}" {if $INFO_FIELD.raw_value eq $PK}selected="selected"{/if}>{$PL|escape}</option>
										{/foreach}
									</select>
								{elseif $INFO_FIELD.data_type eq 'owner'}
									<select class="mk-so-inline-detail__input inputElement" name="{$INFO_FIELD.name|escape}">
										{foreach from=$INLINE_ASSIGNED_USERS key=UID item=UNAME}
											<option value="{$UID|escape}" {if $INFO_FIELD.raw_value eq $UID}selected="selected"{/if}>{$UNAME|escape}</option>
										{/foreach}
									</select>
								{elseif $INFO_FIELD.data_type eq 'date' || $INFO_FIELD.data_type eq 'datetime'}
									<input type="text" class="mk-so-inline-detail__input inputElement dateField" name="{$INFO_FIELD.name|escape}" value="{$INFO_FIELD.raw_value|escape}" data-date-format="{$USER_MODEL->get('date_format')|escape}" />
								{else}
									<input type="text" class="mk-so-inline-detail__input inputElement" name="{$INFO_FIELD.name|escape}" value="{$INFO_FIELD.raw_value|escape}" />
								{/if}
							</div>
						{/if}
					</div>
				{/foreach}
			</div>
		{else}
			<div class="mk-so-inline-detail__fields"></div>
		{/if}

		<div class="mk-so-inline-detail__totals" data-grand-raw="{$PAYABLE|escape}" data-paid-raw="{$PAID_RAW|escape}">
			<div class="mk-so-inline-detail__total-row">
				<span class="mk-so-inline-detail__total-label">Tổng tiền hàng</span>
				<strong class="mk-so-inline-detail__total-value mk-so-inline-detail__subtotal-value">{$NET_SUM|number_format:0:',':'.'}</strong>
			</div>
			<div class="mk-so-inline-detail__total-row">
				<span class="mk-so-inline-detail__total-label">Chiết khấu</span>
				<strong class="mk-so-inline-detail__total-value">{if $ORDER_DISC > 0}-{/if}{$ORDER_DISC|number_format:0:',':'.'}</strong>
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
				<input type="date" class="mk-so-inline-detail__due-input inputElement" name="mk_due_date" value="{$INLINE_DUE_DATE|default:''|escape}" autocomplete="off" />
				{if $INLINE_DUE_STATUS|default:'none' eq 'due'}
					<span class="mk-so-due-badge mk-so-due-badge--due">Đến hạn thu</span>
				{elseif $INLINE_DUE_STATUS|default:'none' eq 'overdue'}
					<span class="mk-so-due-badge mk-so-due-badge--overdue">Quá hạn{if $INLINE_DUE_OVERDUE_DAYS|default:0 > 0} {$INLINE_DUE_OVERDUE_DAYS|escape} ngày{/if}</span>
				{elseif $INLINE_DUE_STATUS|default:'none' eq 'settled'}
					<span class="mk-so-due-badge mk-so-due-badge--settled">Đã thu xong</span>
				{/if}
			</div>
			<div class="mk-so-inline-detail__total-row mk-so-inline-detail__total-row--grand" data-grand-raw="{$PAYABLE|escape}">
				<span class="mk-so-inline-detail__total-label">Tổng cộng</span>
				<strong class="mk-so-inline-detail__total-value mk-so-inline-detail__grand-value">{$REMAIN_INIT|number_format:0:',':'.'}</strong>
			</div>
		</div>
	</div>

	<div class="mk-so-inline-detail__lines-wrap">
		<table class="mk-so-inline-detail__lines">
			<thead>
				<tr>
					<th>SKU</th>
					<th>Tên hàng</th>
					<th class="is-num">Số lượng</th>
					<th class="is-num">Đơn giá</th>
					<th class="is-num">Chiết khấu</th>
					<th class="is-num">Thành tiền</th>
					<th class="is-note">Ghi chú</th>
				</tr>
			</thead>
			<tbody>
				{assign var=HAS_LINE_ITEMS value=false}
                {assign var=DISC_SUM value=0}
                {assign var=NET_SUM value=0}
				{foreach from=$RELATED_PRODUCTS key=IDX item=LINE}
					{if $IDX > 0 && ($LINE["hdnProductId$IDX"]|default:'' neq '' || $LINE["productName$IDX"]|default:'' neq '' || $LINE["lineSku$IDX"]|default:'' neq '' || $LINE["hdnProductcode$IDX"]|default:'' neq '')}
						{assign var=HAS_LINE_ITEMS value=true}
						{assign var=LINE_COMMENT value=$LINE["comment$IDX"]|default:''}
						{if $LINE_COMMENT}
							{assign var=LINE_COMMENT value=decode_html($LINE_COMMENT)}
						{/if}
						{assign var=DISC_PCT value=$LINE["discount_percent$IDX"]|default:0}
                        {assign var=DISC_TOTAL value=$LINE["discountTotal$IDX"]|default:0}
                        {assign var=DISC_ROW_RAW value=$DISC_TOTAL|replace:'.':''|replace:',':'.'}
                        {assign var=DISC_SUM value=$DISC_SUM+$DISC_ROW_RAW}
                        {assign var=LINE_NET value=$LINE["totalAfterDiscount$IDX"]|default:$LINE["productTotal$IDX"]|default:'0'}
                        {assign var=LINE_NET_RAW value=$LINE_NET|replace:'.':''|replace:',':'.'}
                        {assign var=NET_SUM value=$NET_SUM+$LINE_NET_RAW}
						<tr data-qty="{$LINE["qty$IDX"]|default:'1'|escape}" data-price="{$LINE["listPrice$IDX"]|default:$LINE["unitPrice$IDX"]|default:'0'|escape}" data-total="{$LINE["productTotal$IDX"]|default:'0'|escape}" data-unit="{$LINE["usageunit$IDX"]|default:''|escape}" data-sequence="{$IDX|escape}">
							<td class="is-code"><span class="mk-line-sku">{$LINE["lineSku$IDX"]|default:$LINE["hdnProductcode$IDX"]|default:'--'}</span></td>
							<td class="is-name">{$LINE["productName$IDX"]|default:'--'}</td>
							<td class="is-num">{$LINE["qty$IDX"]|default:'0'}</td>
							<td class="is-num">{$LINE["listPrice$IDX"]|default:'0'}</td>
							<td class="is-num is-disc">{if $DISC_TOTAL neq '' && $DISC_TOTAL neq 0}{$DISC_TOTAL}{else}0{/if}</td>
                            <td class="is-num is-total">{$LINE_NET}</td>			
                            <td class="is-note">
								<input type="text" class="mk-so-inline-detail__line-note inputElement" name="line_comment_{$IDX|escape}" data-sequence="{$IDX|escape}" value="{$LINE_COMMENT|escape}" placeholder="Ghi chú dòng" maxlength="500" autocomplete="off" />
							</td>
						</tr>
					{/if}
				{/foreach}
				{if !$HAS_LINE_ITEMS}
					<tr>
						<td colspan="7" class="mk-so-inline-detail__empty-lines">Chưa có hàng hóa trong đơn.</td>
					</tr>
				{/if}
			</tbody>
		</table>
	</div>

	<div class="mk-so-inline-detail__bottom mk-so-inline-detail__bottom--notes-only">
		<div class="mk-so-inline-detail__notes">
			<label class="mk-so-inline-detail__notes-label" for="mk-so-inline-note-{$RECORD->getId()}">Ghi chú</label>
			<textarea id="mk-so-inline-note-{$RECORD->getId()}" class="mk-so-inline-detail__notes-input inputElement" name="mk_list_note" rows="4">{if $RECORD->get('mk_list_note')}{decode_html($RECORD->get('mk_list_note'))|escape}{/if}</textarea>
		</div>
	</div>
	<div class="mk-so-inline-detail__actions">
		<div class="mk-so-inline-detail__actions-left">
			<button type="button" class="mk-so-inline-detail__action mk-so-inline-detail__action--ghost mk-so-inline-detail__cancel-edit">
				<i class="fa fa-times" aria-hidden="true"></i>
				<span>Hủy sửa</span>
			</button>
		</div>
		<div class="mk-so-inline-detail__actions-right">
			{assign var=SO_ALREADY_CONFIRMED value=(
				$INLINE_SOSTATUS eq 'waiting_print' || $INLINE_SOSTATUS eq 'picking' || $INLINE_SOSTATUS eq 'packed'
				|| $INLINE_SOSTATUS eq 'shipped'
				|| $INLINE_SOSTATUS eq 'Delivered' || $INLINE_SOSTATUS eq 'Đã giao' || $INLINE_SOSTATUS eq 'Hoàn thành'
				|| $INLINE_SOSTATUS eq 'Đã hoàn thành' || $INLINE_SOSTATUS eq 'Đang sử dụng'
				|| $INLINE_SOSTATUS eq 'Chờ soạn' || $INLINE_SOSTATUS eq 'Đang soạn' || $INLINE_SOSTATUS eq 'Đã soạn'
			)}
			{assign var=SO_CAN_CANCEL value=(
				$INLINE_SOSTATUS neq 'shipped' && $INLINE_SOSTATUS neq 'Delivered' && $INLINE_SOSTATUS neq 'Đã giao'
				&& $INLINE_SOSTATUS neq 'Hoàn thành' && $INLINE_SOSTATUS neq 'Đã hoàn thành' && $INLINE_SOSTATUS neq 'Đang sử dụng'
				&& $INLINE_SOSTATUS neq 'Cancelled' && $INLINE_SOSTATUS neq 'Đã hủy'
				&& $INLINE_SOSTATUS neq 'Đã huỷ'
			)}
			{if !$SO_ALREADY_CONFIRMED}
			<button type="button" class="mk-so-inline-detail__action mk-so-inline-detail__action--primary mk-so-inline-detail__confirm-order-btn" title="Xác nhận đơn hàng và tạo phiếu xuất kho">
				<i class="fa fa-check" aria-hidden="true"></i>
				<span>Xác nhận đơn hàng</span>
			</button>
			{/if}
			{if !$SO_ALREADY_CONFIRMED}
			<button type="button" class="mk-so-inline-detail__action mk-so-inline-detail__action--outline mk-so-inline-detail__recall-payment-btn" data-record-id="{$RECORD->getId()}" title="Đưa đơn về báo giá, trạng thái Phiếu tạm">
				<i class="fa fa-undo" aria-hidden="true"></i>
				<span>Thu hồi thanh toán</span>
			</button>
			{/if}
			<button type="button" class="mk-so-inline-detail__action mk-so-inline-detail__action--outline mk-so-inline-detail__process-btn" title="Xem đơn chi tiết">
				<i class="fa fa-pencil" aria-hidden="true"></i>
				<span>Xem đơn chi tiết</span>
			</button>
			<button type="button" class="mk-so-inline-detail__action mk-so-inline-detail__action--outline mk-so-inline-detail__copy-quote-btn" data-record-id="{$RECORD->getId()}" title="Nhân bản đơn hoặc tạo báo giá">
				<i class="fa fa-copy" aria-hidden="true"></i>
				<span>Nhân bản / Báo giá</span>
			</button>
			<button type="button" class="mk-so-inline-detail__action mk-so-inline-detail__action--outline mk-so-inline-detail__payhist-btn" data-record-id="{$RECORD->getId()}" title="Các lần khách đã trả trên đơn này">
				<i class="fa fa-history" aria-hidden="true"></i>
				<span>Lịch sử chi trả của khách</span>
			</button>
			<button type="button" class="mk-so-inline-detail__action mk-so-inline-detail__action--outline mk-so-inline-detail__save-btn">
				<i class="fa fa-save" aria-hidden="true"></i>
				<span>Lưu</span>
			</button>
			<button type="button" class="mk-so-inline-detail__action mk-so-inline-detail__action--outline mk-so-inline-detail__print-btn" data-print-url="{$INLINE_PRINT_URL|escape}" data-print-download-url="{$INLINE_PRINT_DOWNLOAD_URL|escape}" data-print-ready="0">
				<i class="fa fa-print" aria-hidden="true"></i>
				<span class="mk-so-inline-detail__print-label">In</span>
			</button>
			<button type="button" class="mk-so-inline-detail__action mk-so-inline-detail__action--outline mk-so-inline-detail__export-btn" data-export-ready="0">
				<i class="fa fa-file-excel-o" aria-hidden="true"></i>
				<span class="mk-so-inline-detail__export-label">Export Excel</span>
			</button>
		</div>
	</div>
</div>
{/strip}






{* KiotViet-style inline quote detail (expanded under list row) *}
{strip}
{assign var=FINAL_DETAILS value=$RELATED_PRODUCTS.1.final_details}
<div class="mk-so-inline-detail is-edit-mode" data-always-edit="1" data-record-id="{$RECORD->getId()}" data-module="Quotes" data-quote-stage="{$INLINE_QUOTE_STAGE|default:''|escape}" data-can-confirm-order="{if !empty($INLINE_CAN_CONFIRM_ORDER)}1{else}0{/if}" data-detail-url="{$INLINE_DETAIL_URL|escape}" data-edit-url="{$INLINE_EDIT_URL|escape}" data-print-url="{$INLINE_PRINT_URL|escape}" data-print-download-url="{$INLINE_PRINT_DOWNLOAD_URL|escape}" data-excel-url="index.php?module=Quotes&amp;action=ExportExcelForSale&amp;record={$RECORD->getId()}" data-amount-words="{$FINAL_DETAILS.amount_in_words|default:''|escape}" data-created-date="{$RECORD->getDisplayValue('createdtime')|escape}" data-subtotal-raw="{$FINAL_DETAILS.hdnSubTotal|default:'0'|escape}">
	<div class="mk-so-inline-detail__tabs" role="tablist">
		<button type="button" class="mk-so-inline-detail__tab is-active" role="tab" aria-selected="true">Thông tin</button>
	</div>

	<div class="mk-so-inline-detail__hero">
		<div class="mk-so-inline-detail__hero-main">
			<div class="mk-so-inline-detail__customer">
				<span class="mk-so-inline-detail__customer-name">{$INLINE_CUSTOMER_NAME|escape}</span>
			</div>
			<div class="mk-so-inline-detail__order-no">{$RECORD->getDisplayValue('quote_no')}</div>
		</div>
	</div>

	{if isset($INLINE_INFO_FIELDS) && $INLINE_INFO_FIELDS|@count gt 0}
		<div class="mk-so-inline-detail__fields">
			{foreach from=$INLINE_INFO_FIELDS item=INFO_FIELD}
				<div class="mk-so-inline-detail__field" data-field-name="{$INFO_FIELD.name|escape}" data-field-type="{$INFO_FIELD.data_type|default:'string'|escape}" data-editable="{if !empty($INFO_FIELD.editable)}1{else}0{/if}">
					<label class="mk-so-inline-detail__field-label">{$INFO_FIELD.label|escape}</label>
					<div class="mk-so-inline-detail__field-view">{$INFO_FIELD.value}</div>
					{if !empty($INFO_FIELD.editable)}
						<div class="mk-so-inline-detail__field-edit">
							{if $INFO_FIELD.data_type eq 'picklist'}
								<select class="mk-so-inline-detail__input mk-so-inline-detail__select-native" name="{$INFO_FIELD.name|escape}">
									{foreach from=$INFO_FIELD.picklist_values key=PK item=PL}
										<option value="{$PK|escape}" {if $INFO_FIELD.raw_value eq $PK}selected="selected"{/if}>{$PL|escape}</option>
									{/foreach}
								</select>
							{elseif $INFO_FIELD.data_type eq 'owner'}
								<select class="mk-so-inline-detail__input inputElement" name="{$INFO_FIELD.name|escape}">
									{foreach from=$INLINE_ASSIGNED_USERS key=UID item=UNAME}
										<option value="{$UID|escape}" {if $INFO_FIELD.raw_value eq $UID}selected="selected"{/if}>{$UNAME|escape}</option>
									{/foreach}
								</select>
							{elseif $INFO_FIELD.data_type eq 'date' || $INFO_FIELD.data_type eq 'datetime'}
								<input type="text" class="mk-so-inline-detail__input inputElement dateField" name="{$INFO_FIELD.name|escape}" value="{$INFO_FIELD.raw_value|escape}" data-date-format="{$USER_MODEL->get('date_format')|escape}" />
							{else}
								<input type="text" class="mk-so-inline-detail__input inputElement" name="{$INFO_FIELD.name|escape}" value="{$INFO_FIELD.raw_value|escape}" />
							{/if}
						</div>
					{/if}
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
					<th class="is-num">Số lượng</th>
					<th class="is-num">Đơn giá</th>
					<th class="is-num">Chiết khấu</th>
					<th class="is-num">Thành tiền</th>
					<th class="is-note">Ghi chú</th>
				</tr>
			</thead>
			<tbody>
				{assign var=HAS_LINE_ITEMS value=false}
				{foreach from=$RELATED_PRODUCTS key=IDX item=LINE}
					{if $IDX > 0 && ($LINE["hdnProductId$IDX"]|default:'' neq '' || $LINE["productName$IDX"]|default:'' neq '' || $LINE["lineSku$IDX"]|default:'' neq '' || $LINE["hdnProductcode$IDX"]|default:'' neq '')}
						{assign var=HAS_LINE_ITEMS value=true}
						{assign var=LINE_COMMENT value=$LINE["comment$IDX"]|default:''}
						{assign var=DISC_PCT value=$LINE["discount_percent$IDX"]|default:0}
						{assign var=DISC_TOTAL value=$LINE["discountTotal$IDX"]|default:0}
						<tr data-qty="{$LINE["qty$IDX"]|default:'1'|escape}" data-price="{$LINE["listPrice$IDX"]|default:$LINE["unitPrice$IDX"]|default:'0'|escape}" data-total="{$LINE["netPrice$IDX"]|default:$LINE["productTotal$IDX"]|default:'0'|escape}" data-unit="{$LINE["usageunit$IDX"]|default:''|escape}" data-sequence="{$IDX|escape}">
							<td class="is-code">
								<span class="mk-line-sku">{$LINE["lineSku$IDX"]|default:$LINE["hdnProductcode$IDX"]|default:'--'}</span>
							</td>
							<td class="is-name">{$LINE["productName$IDX"]|default:'--'}</td>
							<td class="is-num">{$LINE["qty$IDX"]|default:'0'}</td>
							<td class="is-num">{$LINE["listPrice$IDX"]|default:'0'}</td>
							<td class="is-num is-disc">
								{if $DISC_PCT neq '' && $DISC_PCT neq 0}
									{$DISC_PCT}%
								{elseif $DISC_TOTAL neq '' && $DISC_TOTAL neq 0}
									{$DISC_TOTAL}
								{else}
									0%
								{/if}
							</td>
							<td class="is-num is-total">{$LINE["netPrice$IDX"]|default:$LINE["productTotal$IDX"]|default:'0'}</td>
							<td class="is-note">
								<input type="text" class="mk-so-inline-detail__line-note inputElement" name="line_comment_{$IDX|escape}" data-sequence="{$IDX|escape}" value="{$LINE_COMMENT|escape}" placeholder="Ghi chú dòng" maxlength="500" autocomplete="off" />
							</td>
						</tr>
					{/if}
				{/foreach}
				{if !$HAS_LINE_ITEMS}
					<tr>
						<td colspan="7" class="mk-so-inline-detail__empty-lines">Chưa có hàng hóa trong báo giá.</td>
					</tr>
				{/if}
			</tbody>
		</table>
	</div>

	<div class="mk-so-inline-detail__bottom">
		<div class="mk-so-inline-detail__notes">
			<label class="mk-so-inline-detail__notes-label" for="mk-qt-inline-note-{$RECORD->getId()}">Ghi chú</label>
			<textarea id="mk-qt-inline-note-{$RECORD->getId()}" class="mk-so-inline-detail__notes-input inputElement" name="description" rows="4">{$INLINE_NOTES|escape}</textarea>
		</div>
		<div class="mk-so-inline-detail__totals">
			<div class="mk-so-inline-detail__total-row">
				<span class="mk-so-inline-detail__total-label">Tổng tiền hàng</span>
				<strong class="mk-so-inline-detail__total-value mk-so-inline-detail__subtotal-value">{$FINAL_DETAILS.hdnSubTotal|default:'0'}</strong>
			</div>
			<div class="mk-so-inline-detail__total-row mk-so-inline-detail__total-row--grand">
				<span class="mk-so-inline-detail__total-label">Tổng cộng</span>
				<strong class="mk-so-inline-detail__total-value mk-so-inline-detail__grand-value">{$FINAL_DETAILS.grandTotal|default:'0'}</strong>
			</div>
		</div>
	</div>

	<div class="mk-so-inline-detail__actions">
		<div class="mk-so-inline-detail__actions-left">
			<button type="button" class="mk-so-inline-detail__action mk-so-inline-detail__action--ghost mk-so-inline-detail__cancel-edit">
				<i class="fa fa-times" aria-hidden="true"></i>
				<span>Hủy sửa</span>
			</button>
		</div>
		<div class="mk-so-inline-detail__actions-right">
			<button type="button" class="mk-so-inline-detail__action mk-so-inline-detail__action--primary mk-so-inline-detail__process-btn">
				<i class="fa fa-check" aria-hidden="true"></i>
				<span>Xử lý báo giá</span>
			</button>
			<a class="mk-so-inline-detail__action mk-so-inline-detail__action--outline mk-so-inline-detail__dup-btn" href="#" data-record-id="{$RECORD->getId()}" title="Nhân bản báo giá">
				<i class="fa fa-copy" aria-hidden="true"></i>
				<span>Nhân bản</span>
			</a>
			{assign var=QT_IS_CANCELLED value=(
				$INLINE_QUOTE_STAGE eq 'Rejected' || $INLINE_QUOTE_STAGE eq 'Huỷ' || $INLINE_QUOTE_STAGE eq 'Hủy'
				|| $INLINE_QUOTE_STAGE eq 'Cancelled' || $INLINE_QUOTE_STAGE eq 'Đã hủy' || $INLINE_QUOTE_STAGE eq 'Đã huỷ'
			)}
			{if !$QT_IS_CANCELLED}
			<button type="button" class="mk-so-inline-detail__action mk-so-inline-detail__action--outline mk-so-inline-detail__cancel-quote-btn" data-record-id="{$RECORD->getId()}" title="Huỷ báo giá này">
				<i class="fa fa-ban" aria-hidden="true"></i>
				<span>Huỷ đơn</span>
			</button>
			{/if}
			<button type="button" class="mk-so-inline-detail__action mk-so-inline-detail__action--primary mk-so-inline-detail__confirm-order-btn{if empty($INLINE_CAN_CONFIRM_ORDER)} is-hidden{/if}" data-confirm-url="{$INLINE_CONFIRM_URL|escape}" title="Xác nhận và chuyển thành đơn hàng">
				<i class="fa fa-shopping-cart" aria-hidden="true"></i>
				<span>Xác nhận đơn hàng</span>
			</button>
			<button type="button" class="mk-so-inline-detail__action mk-so-inline-detail__action--outline mk-so-inline-detail__save-btn">
				<i class="fa fa-save" aria-hidden="true"></i>
				<span>Lưu</span>
			</button>
			<button type="button" class="mk-so-inline-detail__action mk-so-inline-detail__action--outline mk-so-inline-detail__print-btn" data-print-url="{$INLINE_PRINT_URL|escape}" data-print-download-url="{$INLINE_PRINT_DOWNLOAD_URL|escape}" data-print-ready="0">
				<i class="fa fa-print" aria-hidden="true"></i>
				<span class="mk-so-inline-detail__print-label">In</span>
			</button>
			<button type="button" class="mk-so-inline-detail__action mk-so-inline-detail__action--outline mk-so-inline-detail__export-btn" data-export-ready="0">
				<i class="fa fa-file-excel-o" aria-hidden="true"></i>
				<span class="mk-so-inline-detail__export-label">Export Excel</span>
			</button>
		</div>
	</div>
</div>
{/strip}

