{* Lightweight POS inline detail dropdown (Accounts / Leads / Opp / Contacts) *}
{strip}
<div class="mk-so-inline-detail is-edit-mode" data-always-edit="1" data-record-id="{$RECORD->getId()}" data-module="{$MODULE|escape}" data-detail-url="{$INLINE_DETAIL_URL|escape}" data-edit-url="{$INLINE_EDIT_URL|escape}"{if $MODULE eq 'ServiceContracts'} data-affiliate-code="{$INLINE_SC_AFFILIATE_CODE|default:''|escape}" data-affiliate-visible="{if !empty($INLINE_SC_AFF_VISIBLE)}1{else}0{/if}"{/if}>
	<div class="mk-so-inline-detail__tabs" role="tablist">
		{if $MODULE eq 'ProductsServices'}
		<button type="button" class="mk-so-inline-detail__tab is-active" role="tab" aria-selected="true" data-mk-tab="general">Thông tin chung</button>
		<button type="button" class="mk-so-inline-detail__tab" role="tab" aria-selected="false" data-mk-tab="stockcard">Thẻ kho</button>
		<button type="button" class="mk-so-inline-detail__tab" role="tab" aria-selected="false" data-mk-tab="stockbywh">Tồn kho</button>
		{else}
		<button type="button" class="mk-so-inline-detail__tab is-active" role="tab" aria-selected="true">Thông tin</button>
		{/if}
	</div>

	{if $MODULE eq 'ProductsServices'}
	<div class="mk-so-inline-detail__panel" data-mk-panel="general">
	{/if}
	<div class="mk-so-inline-detail__hero">
		<div class="mk-so-inline-detail__hero-main">
			<div class="mk-so-inline-detail__customer">
				<span class="mk-so-inline-detail__customer-name">{$INLINE_TITLE|escape}</span>
			</div>
			{if $INLINE_SUBTITLE neq ''}
				<div class="mk-so-inline-detail__order-no">{$INLINE_SUBTITLE|escape}</div>
			{/if}
			{if $MODULE eq 'ServiceContracts' && $INLINE_NOTES neq ''}
				<div class="mk-so-inline-detail__hero-note">{$INLINE_NOTES|escape}</div>
			{/if}
		</div>
	</div>

	{if !empty($MK_VERIFY_LINES)}
		<div class="mk-so-inline-detail__notes">
			<div class="mk-so-inline-detail__notes-label">Xác minh từ Lead</div>
			<ul class="mk-so-inline-detail__verify-lines" style="list-style:none;margin:8px 0 0;padding:0;display:flex;flex-direction:column;gap:6px;">
				{foreach from=$MK_VERIFY_LINES item=MK_VERIFY_LINE}
					<li style="display:flex;justify-content:space-between;gap:12px;font-size:13px;"><span>{$MK_VERIFY_LINE.label|escape}</span><strong>{$MK_VERIFY_LINE.value|escape}</strong></li>
				{/foreach}
			</ul>
		</div>
	{/if}

	{if isset($INLINE_INFO_FIELDS) && $INLINE_INFO_FIELDS|@count gt 0}
		<div class="mk-so-inline-detail__fields">
			<h3 class="mk-so-inline-detail__sec-title">Thông tin</h3>
			{foreach from=$INLINE_INFO_FIELDS item=INFO_FIELD}
				<div class="mk-so-inline-detail__field" data-field-name="{$INFO_FIELD.name|escape}" data-field-type="{$INFO_FIELD.data_type|default:'string'|escape}" data-editable="{if !empty($INFO_FIELD.editable)}1{else}0{/if}">
					<label class="mk-so-inline-detail__field-label">{$INFO_FIELD.label|escape}</label>
					<div class="mk-so-inline-detail__field-view">{$INFO_FIELD.value|escape|nl2br}</div>
					{if !empty($INFO_FIELD.editable)}
						<div class="mk-so-inline-detail__field-edit">
							{if $INFO_FIELD.data_type eq 'picklist'}
								<select class="mk-so-inline-detail__input mk-so-inline-detail__select-native" name="{$INFO_FIELD.name|escape}"{if !empty($INFO_FIELD.catalog_key)} data-catalog="{$INFO_FIELD.catalog_key|escape}" data-prev="{$INFO_FIELD.raw_value|escape}"{/if}>
									{foreach from=$INFO_FIELD.picklist_values key=PK item=PL}
										<option value="{$PK|escape}" {if $INFO_FIELD.raw_value eq $PK}selected="selected"{/if}>{$PL|escape}</option>
									{/foreach}
									{if !empty($INFO_FIELD.catalog_key)}
										<option value="__add__">+ Thêm giá trị…</option>
										<option value="__del__">- Xoá giá trị đang chọn</option>
									{/if}
								</select>
							{elseif $INFO_FIELD.data_type eq 'owner'}
								<select class="mk-so-inline-detail__input inputElement" name="{$INFO_FIELD.name|escape}">
									{foreach from=$INLINE_ASSIGNED_USERS key=UID item=UNAME}
										<option value="{$UID|escape}" {if $INFO_FIELD.raw_value eq $UID}selected="selected"{/if}>{$UNAME|escape}</option>
									{/foreach}
								</select>
							{elseif $INFO_FIELD.data_type eq 'date' || $INFO_FIELD.data_type eq 'datetime'}
								<input type="text" class="mk-so-inline-detail__input inputElement dateField" name="{$INFO_FIELD.name|escape}" value="{$INFO_FIELD.raw_value|escape}" data-date-format="{$USER_MODEL->get('date_format')|escape}" />
							{elseif $INFO_FIELD.data_type eq 'boolean'}
								{assign var=MK_BOOL_ON value=($INFO_FIELD.raw_value eq 1 || $INFO_FIELD.raw_value eq '1')}
								<label class="mk-so-inline-detail__bool{if $MK_BOOL_ON} is-on{/if}">
									<input type="checkbox" class="mk-so-inline-detail__bool-input" name="{$INFO_FIELD.name|escape}" value="1"{if $MK_BOOL_ON} checked="checked"{/if} />
									<span class="mk-so-inline-detail__bool-track" aria-hidden="true"><span class="mk-so-inline-detail__bool-knob"></span></span>
									<span class="mk-so-inline-detail__bool-text">{if $INFO_FIELD.name eq 'needs_qc'}Cần QC trước khi nhập tồn{else}Bật{/if}</span>
								</label>
							{elseif $INFO_FIELD.data_type eq 'currency'}
								<input type="text" class="mk-so-inline-detail__input inputElement mk-so-inline-detail__input--money" name="{$INFO_FIELD.name|escape}" value="{$INFO_FIELD.raw_value|escape}" inputmode="numeric" />
							{elseif $INFO_FIELD.data_type eq 'text'}
								<textarea class="mk-so-inline-detail__input mk-so-inline-detail__textarea inputElement" name="{$INFO_FIELD.name|escape}" rows="{if $INFO_FIELD.name eq 'business_note'}2{else}2{/if}">{$INFO_FIELD.raw_value|escape}</textarea>
						{else}
							<input type="text" class="mk-so-inline-detail__input inputElement{if $INFO_FIELD.name eq 'referral_code'} mk-so-inline-detail__input--upper{/if}" name="{$INFO_FIELD.name|escape}" value="{$INFO_FIELD.raw_value|escape}"{if $INFO_FIELD.name eq 'mk_address' || $INFO_FIELD.name eq 'address'} placeholder="Nhập địa chỉ"{elseif $INFO_FIELD.name eq 'phone'} placeholder="Nhập SĐT"{elseif !empty($INFO_FIELD.placeholder)} placeholder="{$INFO_FIELD.placeholder|escape}"{/if}{if $INFO_FIELD.name eq 'referral_code'} autocomplete="off" style="text-transform:uppercase" data-mk-ref-autocomplete="1"{/if} />
						{/if}
					</div>
				{elseif $MODULE eq 'ServiceContracts' && $INFO_FIELD.name eq 'referral_code' && !empty($INFO_FIELD.readonly_locked)}
					<div class="mk-so-inline-detail__field-edit is-locked">
						<input type="text" class="mk-so-inline-detail__input inputElement" name="referral_code" value="{$INFO_FIELD.raw_value|escape}" readonly="readonly" tabindex="-1" style="text-transform:uppercase" />
					</div>
				{/if}
				{if $MODULE eq 'ServiceContracts' && $INFO_FIELD.name eq 'referral_code' && isset($INFO_FIELD.referral_lock) && !empty($INFO_FIELD.referral_lock.has_code)}
					<div class="mk-so-inline-detail__field-meta">
						{if !empty($INFO_FIELD.referral_lock.locked)}
							<span class="mk-sc-referrer-cell__lock" title="Đã khóa: quá 7 ngày kể từ lúc gán người giới thiệu. Không thể thay đổi."><span class="fa fa-lock" aria-hidden="true"></span> Đã khóa (quá 7 ngày)</span>
						{elseif $INFO_FIELD.referral_lock.days_left <= 3}
							<span class="mk-sc-referrer-cell__lock" title="Còn {$INFO_FIELD.referral_lock.days_left} ngày để đổi người giới thiệu"><span class="fa fa-clock-o" aria-hidden="true"></span> Còn {$INFO_FIELD.referral_lock.days_left} ngày để đổi</span>
						{/if}
						{if $MODULE eq 'ServiceContracts' && $RECORD}
							<button type="button" class="mk-so-inline-detail__link-btn mk-sc-ref-history-btn" data-record-id="{$RECORD->getId()|escape}">Lịch sử</button>
						{/if}
					</div>
				{/if}
				</div>
			{/foreach}
		</div>
	{/if}

	{if $MODULE eq 'Potentials'}
		{assign var=ATT value=$INLINE_ATTENDANCE|default:[]}
		<div class="mk-so-inline-detail__attendance" data-mk-opp-attendance="1" data-record-id="{$RECORD->getId()|escape}">
			<h3 class="mk-so-inline-detail__sec-title">Tham gia</h3>
			{if !empty($ATT.eligible)}
				<p class="mk-so-inline-detail__attendance-status">
					<strong>{if $ATT.status_label}{$ATT.status_label|escape}{else}—{/if}</strong>
					{if !empty($ATT.class_date)}
						<span class="mk-so-inline-detail__attendance-meta"> · Lớp {$ATT.class_date|escape}</span>
					{/if}
					{if !empty($ATT.checked_in_at_label)}
						<br/><span class="mk-so-inline-detail__attendance-meta">Lúc: {$ATT.checked_in_at_label|escape}</span>
					{/if}
				</p>
				{if !empty($ATT.can_edit)}
					<div class="mk-so-inline-detail__attendance-actions">
						<button type="button" class="mk-so-inline-detail__action mk-so-inline-detail__action--outline mk-opps-checkin__btn mk-opps-checkin__btn--ok" data-mk-opp-checkin="da_tham_gia" data-opp-id="{$RECORD->getId()|escape}">Đã tham gia</button>
						<button type="button" class="mk-so-inline-detail__action mk-so-inline-detail__action--outline mk-opps-checkin__btn mk-opps-checkin__btn--no" data-mk-opp-checkin="khong_tham_gia" data-opp-id="{$RECORD->getId()|escape}">Không tham gia</button>
					</div>
				{elseif !empty($ATT.can_reschedule)}
					<p class="mk-so-inline-detail__attendance-hint">{if $ATT.status eq 'offline_ngung_cskh_tam'}Dừng tạm — chốt lịch mới ở cột Tham gia trên list (được 3 lần no-show mới).{else}Không đến — chốt lịch mới ở cột Tham gia trên list.{/if}</p>
				{elseif !empty($ATT.locked)}
					<p class="mk-so-inline-detail__attendance-hint">Đã ghi nhận · khóa chọn lại</p>
				{else}
					<p class="mk-so-inline-detail__attendance-hint">Chỉ Admin ghi nhận tham gia tại lớp.</p>
				{/if}
			{else}
				<p class="mk-so-inline-detail__attendance-empty">Chưa đến bước điểm danh (cần đã xác nhận lịch Offline).</p>
			{/if}
		</div>
	{/if}

	{assign var=MK_EDITABLE_TAGS value=($MODULE eq 'Leads' || $MODULE eq 'Potentials' || $MODULE eq 'Contacts')}
	{if empty($INLINE_HIDE_TAGS)}
	<div class="mk-so-inline-detail__tags{if $MK_EDITABLE_TAGS} is-editable{/if}"{if $MK_EDITABLE_TAGS} data-editable-tags="1"{/if}>
		<div class="mk-so-inline-detail__tags-head">
			<h3 class="mk-so-inline-detail__sec-title">Thẻ</h3>
			{if $MK_EDITABLE_TAGS}
			<label class="mk-so-inline-detail__field-label">
				<button type="button" class="mk-so-inline-detail__tags-toggle" data-role="tag-edit-toggle" aria-expanded="false">Sửa thẻ</button>
				<span class="mk-so-inline-detail__tags-hint">(chọn theo nhóm)</span>
			</label>
			{/if}
		</div>
		<div class="mk-so-inline-detail__tags-list" data-role="selected-tags">
			{if isset($INLINE_TAGS) && $INLINE_TAGS|@count gt 0}
				{foreach from=$INLINE_TAGS item=TAG}
					<span class="{if !empty($TAG.cls)}{$TAG.cls|escape}{else}mk-tag{/if}" data-tag="{$TAG.key|escape}" title="{$TAG.name|escape}">{$TAG.label|escape}</span>
				{/foreach}
			{else}
				<span class="mk-so-inline-detail__tags-empty">Chưa có tag</span>
			{/if}
		</div>
		{if $MK_EDITABLE_TAGS}
			<div class="mk-so-inline-detail__tags-picker" data-role="tag-picker" hidden></div>
		{/if}
	</div>
	{/if}

	{if $MODULE eq 'Leads' || $MODULE eq 'ServiceContracts' || $MODULE eq 'Potentials' || $MODULE eq 'Contacts'}
		{if $MODULE eq 'Contacts' && $NL_METRICS}
			<div class="mk-so-inline-detail__notes">
				<h3 class="mk-so-inline-detail__sec-title">Chỉ số nguyên liệu</h3>
				<div class="mk-nl-board">
					<div class="mk-nl-board__status">
						<div><em>Vòng đời</em><strong>{$NL_METRICS.ct09_life|escape}</strong></div>
						<div><em>Hạng</em><strong>{$NL_METRICS.ct09_tier|escape}</strong></div>
					</div>
					<div class="mk-nl-board__grid">
						<article class="mk-nl-tile"><small>CT01</small><span>Tổng đã mua</span><strong>{$NL_METRICS.ct01|escape}</strong></article>
						<article class="mk-nl-tile{if $NL_METRICS.ct02 eq 'chưa đủ dữ liệu'} is-empty{/if}"><small>CT02</small><span>Mua 90 ngày</span><strong>{$NL_METRICS.ct02|escape}</strong></article>
						<article class="mk-nl-tile{if $NL_METRICS.ct03 eq 'chưa đủ dữ liệu'} is-empty{/if}"><small>CT03</small><span>Số đơn</span><strong>{$NL_METRICS.ct03|escape}</strong></article>
						<article class="mk-nl-tile{if $NL_METRICS.ct04 eq 'chưa đủ dữ liệu'} is-empty{/if}"><small>CT04</small><span>Đơn trung bình</span><strong>{$NL_METRICS.ct04|escape}</strong></article>
						<article class="mk-nl-tile{if $NL_METRICS.ct05 eq 'chưa đủ dữ liệu'} is-empty{/if}"><small>CT05</small><span>Mua gần nhất</span><strong>{$NL_METRICS.ct05|escape}</strong></article>
						<article class="mk-nl-tile{if $NL_METRICS.ct07 eq 'chưa đủ dữ liệu'} is-empty{/if}"><small>CT07</small><span>Khoảng cách mua</span><strong>{$NL_METRICS.ct07|escape}</strong></article>
						<article class="mk-nl-tile"><small>CT08</small><span>Chờ giao</span><strong>{$NL_METRICS.ct08|escape}</strong></article>
					</div>
				</div>
			</div>
		{/if}
		{if $MODULE eq 'Leads' || $MODULE eq 'Contacts' || $MODULE eq 'Potentials'}
			{assign var=CARE_LOG value=$MK_CARE_LOG|default:[]}
			<div class="mk-so-inline-detail__notes mk-so-inline-detail__care-log" data-role="care-log">
				<h3 class="mk-so-inline-detail__sec-title mk-so-inline-detail__sec-title--care">Lịch sử chăm sóc</h3>
				{if $CARE_LOG|@count gt 0}
					<div class="mk-care-log" role="list">
						{foreach from=$CARE_LOG item=CARE}
							{assign var=CARE_TONE value='default'}
							{if isset($CARE.tone) && $CARE.tone neq ''}{assign var=CARE_TONE value=$CARE.tone}{/if}
							<article class="mk-care-log__item is-{$CARE_TONE|escape:'html'}" role="listitem">
								<header class="mk-care-log__head">
									<strong class="mk-care-log__label">{if $CARE.label neq ''}{$CARE.label|escape}{elseif $CARE.result neq ''}{$CARE.result|escape}{else}Chăm sóc{/if}</strong>
									<time class="mk-care-log__when">{if $CARE.when neq ''}{$CARE.when|escape}{else}{$CARE.at|escape}{/if}</time>
								</header>
								{if $CARE.note neq ''}<p class="mk-care-log__note">{$CARE.note|escape}</p>{/if}
							</article>
						{/foreach}
					</div>
				{else}
					<p class="mk-care-log-empty">Chưa có lần chăm sóc.</p>
				{/if}
			</div>
			{if $MODULE eq 'Potentials'}
				{assign var=ATT_LT value=$INLINE_ATTENDANCE|default:[]}
				{assign var=MISS_N value=$ATT_LT.post_noshow_miss|default:0}
				{assign var=CAN_UNREACH value=false}
				{if !empty($ATT_LT.can_unreachable)}{assign var=CAN_UNREACH value=true}{/if}
				{if $CAN_UNREACH || $MISS_N gt 0 || $ATT_LT.status eq 'offline_ngung_cskh_tam'}
					<div class="mk-so-inline-detail__last-touch" data-role="last-touch" data-record-id="{$RECORD->getId()|escape}" data-lt-module="{$MODULE|escape}" data-lt-miss="{$MISS_N|escape}"{if $CAN_UNREACH} data-lt-can-unreachable="1"{/if}>
						<div class="mk-so-inline-detail__last-touch-actions" style="margin-top:8px;">
							<button type="button"
								class="mk-so-inline-detail__action mk-so-inline-detail__action--outline mk-so-inline-detail__unreachable-btn{if empty($CAN_UNREACH)} is-locked{/if}"
								data-mk-opp-unreachable="1"
								data-record-id="{$RECORD->getId()|escape}"
								data-lt-miss="{$MISS_N|escape}"
								{if empty($CAN_UNREACH)} disabled="disabled" aria-disabled="true"{/if}
								title="Không gọi được 3 lần → Dừng CSKH tạm thời (đặt lịch lại 3 lần)">
								<span>Không gọi được</span>
								<span class="mk-so-inline-detail__unreachable-count" data-role="lt-miss-badge">{if $ATT_LT.status eq 'offline_ngung_cskh_tam'}3/3{else}{$MISS_N|escape}/3{/if}</span>
							</button>
						</div>
					</div>
				{/if}
			{/if}
		{elseif $MODULE eq 'ServiceContracts'}
		{assign var=LT value=$INLINE_LAST_TOUCH|default:[]}
		{assign var=LT_CAN_ADD value=true}
		{if isset($LT.can_add) && empty($LT.can_add)}{assign var=LT_CAN_ADD value=false}{/if}
		{assign var=LT_NEXT value=$LT.next_n|default:1}
		{assign var=LT_COUNT value=$LT.count|default:0}
		{assign var=LT_MAX value=$LT.max_calls|default:3}
		{assign var=LT_HINT value=$LT.hint|default:''}
		{assign var=LT_CALLS value=$LT.calls|default:[]}
		<div class="mk-so-inline-detail__last-touch"
			data-role="last-touch"
			data-record-id="{$RECORD->getId()|escape}"
			data-lt-module="{$MODULE|escape}"
			data-lt-next="{$LT_NEXT|escape}"
			data-lt-hint="{$LT_HINT|escape}"
			data-lt-count="{$LT_COUNT|escape}"
			data-lt-max="{$LT_MAX|escape}"
			{if !empty($LT.reminder_at_label)} data-lt-reminder="{$LT.reminder_at_label|escape}"{/if}
			{if empty($LT_CAN_ADD)} data-lt-locked="1"{/if}>
			<div class="mk-so-inline-detail__last-touch-head">
				<div class="mk-so-inline-detail__last-touch-title-wrap">
					<h3 class="mk-so-inline-detail__sec-title">Cuộc gọi</h3>
					<span class="mk-so-inline-detail__last-touch-badge{if empty($LT_CAN_ADD)} is-done{else} is-open{/if}" data-role="lt-badge">{$LT_COUNT|escape}/{$LT_MAX|escape}</span>
				</div>
				<div class="mk-so-inline-detail__last-touch-actions">
					<button type="button"
						class="mk-so-inline-detail__action mk-so-inline-detail__action--call mk-so-inline-detail__call-btn{if empty($LT_CAN_ADD)} is-locked{/if}"
						data-record-id="{$RECORD->getId()|escape}"
						data-lt-module="{$MODULE|escape}"
						data-lt-next="{$LT_NEXT|escape}"
						data-lt-hint="{$LT_HINT|escape}"
						{if !empty($LT.reminder_at_label)} data-lt-reminder="{$LT.reminder_at_label|escape}"{/if}
						{if empty($LT_CAN_ADD)} disabled="disabled" aria-disabled="true"{/if}
						title="{if empty($LT_CAN_ADD)}{if $LT_HINT neq ''}{$LT_HINT|escape}{else}Đã đủ số lần gọi Last Touch{/if}{else}Ghi cuộc gọi Last Touch #{if $LT_NEXT}{$LT_NEXT|escape}{else}1{/if}{/if}">
						<i class="fa fa-phone" aria-hidden="true"></i>
						<span>{if empty($LT_CAN_ADD)}Đã đủ gọi{else}Ghi cuộc gọi{/if}</span>
					</button>
				</div>
			</div>
			<p class="mk-so-inline-detail__last-touch-hint" data-role="lt-hint">{if $LT_HINT neq '' && ($LT_COUNT gt 0 || empty($LT_CAN_ADD))}{$LT_HINT|escape}{else}Call #1 → 5 giờ → #2 → #3. Không nghe máy: nhắc sau 5 giờ. Nghe máy → Liên hệ Đã gửi tư vấn.{/if}</p>
			<ul class="mk-so-inline-detail__last-touch-list" data-role="lt-list">
				{if $LT_CALLS|@count gt 0}
					{foreach from=$LT_CALLS item=CALL}
						<li class="mk-so-inline-detail__last-touch-item">
							<span class="mk-so-inline-detail__last-touch-n">Call #{$CALL.n|escape}</span>
							<span class="mk-so-inline-detail__last-touch-text">{if !empty($CALL.label)}{$CALL.label|escape}{else}{$CALL.called_at_label|escape} Kết quả: {$CALL.result|escape}{if !empty($CALL.note)} Ghi chú: {$CALL.note|escape}{/if}{/if}</span>
						</li>
					{/foreach}
				{else}
					<li class="mk-so-inline-detail__last-touch-empty">Chưa có Call #1 — bấm “Ghi cuộc gọi”.</li>
				{/if}
			</ul>
		</div>
		{/if}
	{/if}

	<div class="mk-so-inline-detail__bottom{if $MODULE eq 'ServiceContracts' || !empty($INLINE_SHOW_NEXT_ACTION) || !empty($INLINE_SHOW_CLASS_REG)} mk-so-inline-detail__bottom--split{/if}">
		{if !empty($INLINE_SHOW_CLASS_REG)}
			{assign var=CLASS_REG value=$INLINE_CLASS_REG|default:[]}
			<div class="mk-so-inline-detail__notes mk-so-inline-detail__class-reg" data-class-reg="1">
				<label class="mk-so-inline-detail__notes-label">Log đăng ký học</label>
				<p class="mk-so-inline-detail__class-reg-hint">{if isset($CLASS_REG.hint)}{$CLASS_REG.hint|escape}{/if}</p>
				<ul class="mk-so-inline-detail__class-reg-list">
					{if isset($CLASS_REG.logs) && $CLASS_REG.logs|@count gt 0}
						{foreach from=$CLASS_REG.logs item=REG_LOG}
							<li class="mk-so-inline-detail__class-reg-item{if !empty($REG_LOG.is_retake)} is-retake{/if}" data-id="{$REG_LOG.id|escape}">
								<span class="mk-so-inline-detail__class-reg-n{if !empty($REG_LOG.is_retake)} is-retake{/if}">{if !empty($REG_LOG.badge)}{$REG_LOG.badge|escape}{else}Lần {$REG_LOG.n|escape}{/if}</span>
								<span class="mk-so-inline-detail__class-reg-text">{$REG_LOG.label|escape}</span>
							</li>
						{/foreach}
					{else}
						<li class="mk-so-inline-detail__class-reg-empty">Chưa có lần đăng ký nào</li>
					{/if}
				</ul>
				{if !isset($CLASS_REG.can_add) || !empty($CLASS_REG.can_add)}
					<div class="mk-so-inline-detail__class-reg-add">
						<input type="text" class="mk-so-inline-detail__input mk-so-inline-detail__class-reg-date inputElement" placeholder="dd/mm/yyyy" maxlength="10" />
						<button type="button" class="mk-so-inline-detail__action mk-so-inline-detail__action--outline mk-so-inline-detail__class-reg-add-btn">
							<i class="fa fa-plus" aria-hidden="true"></i>
							<span>Thêm đăng ký</span>
						</button>
					</div>
				{/if}
			</div>
		{elseif !empty($INLINE_SHOW_NEXT_ACTION)}
			<div class="mk-so-inline-detail__notes mk-so-inline-detail__next-action{if !empty($INLINE_NEXT_ACTION_LOCKED)} is-locked{/if}">
				<label class="mk-so-inline-detail__notes-label" for="mk-crm-inline-next-{$RECORD->getId()}">
					Hành động tiếp theo{if !empty($INLINE_NEXT_ACTION_LOCKED)} <span class="mk-so-inline-detail__lock-hint">(tự động — không sửa)</span>{/if}
				</label>
				<textarea id="mk-crm-inline-next-{$RECORD->getId()}" class="mk-so-inline-detail__notes-input mk-so-inline-detail__next-action-input inputElement" name="next_action" rows="2"{if !empty($INLINE_NEXT_ACTION_LOCKED)} readonly="readonly" disabled="disabled" aria-readonly="true"{/if}>{$INLINE_NEXT_ACTION|escape}</textarea>
				{if !empty($INLINE_NEXT_ACTION_TIMEFRAME)}
					<div class="mk-so-inline-detail__next-action-meta">
						<span class="mk-so-inline-detail__next-action-time{if !empty($INLINE_NEXT_ACTION_OVERDUE)} is-overdue{/if}" data-alert-days="{$INLINE_NEXT_ACTION_ALERT_DAYS|default:''|escape}">
							{if !empty($INLINE_NEXT_ACTION_OVERDUE)}
								<i class="fa fa-exclamation-circle" aria-hidden="true"></i>
							{else}
								<i class="fa fa-clock-o" aria-hidden="true"></i>
							{/if}
							<span class="mk-so-inline-detail__next-action-time-label">{$INLINE_NEXT_ACTION_TIMEFRAME|escape}</span>
							{if isset($INLINE_NEXT_ACTION_ALERT_DAYS) && $INLINE_NEXT_ACTION_ALERT_DAYS neq '' && empty($INLINE_NEXT_ACTION_OVERDUE)}
								<span class="mk-so-inline-detail__next-action-time-rule">(cảnh báo {$INLINE_NEXT_ACTION_ALERT_DAYS|escape} ngày)</span>
							{/if}
						</span>
					</div>
				{elseif isset($INLINE_NEXT_ACTION_ALERT_DAYS) && $INLINE_NEXT_ACTION_ALERT_DAYS neq ''}
					<div class="mk-so-inline-detail__next-action-meta">
						<span class="mk-so-inline-detail__next-action-time" data-alert-days="{$INLINE_NEXT_ACTION_ALERT_DAYS|escape}">
							<i class="fa fa-clock-o" aria-hidden="true"></i>
							<span class="mk-so-inline-detail__next-action-time-label">Cảnh báo {$INLINE_NEXT_ACTION_ALERT_DAYS|escape} ngày</span>
						</span>
					</div>
				{/if}
			</div>
		{/if}
		{if $MODULE eq 'ServiceContracts' && isset($INLINE_SC_MATERIALS) && $INLINE_SC_MATERIALS.name}
			{assign var=MAT value=$INLINE_SC_MATERIALS}
			<div class="mk-so-inline-detail__notes mk-so-inline-detail__notes--materials" data-field-name="{$MAT.name|escape}" data-field-type="text" data-editable="{if !empty($MAT.editable)}1{else}0{/if}">
				<label class="mk-so-inline-detail__notes-label" for="mk-crm-inline-mat-{$RECORD->getId()}">{$MAT.label|escape}</label>
				<div class="mk-so-inline-detail__field-view"{if !empty($MAT.editable)} style="display:none"{/if}>{$MAT.value|escape|nl2br}</div>
				{if !empty($MAT.editable)}
					<textarea id="mk-crm-inline-mat-{$RECORD->getId()}" class="mk-so-inline-detail__notes-input mk-so-inline-detail__input mk-so-inline-detail__textarea inputElement" name="{$MAT.name|escape}" rows="2">{$MAT.raw_value|escape}</textarea>
				{/if}
			</div>
		{/if}
		<div class="mk-so-inline-detail__notes"{if empty($INLINE_SHOW_NEXT_ACTION) && empty($INLINE_SHOW_CLASS_REG) && $MODULE neq 'ServiceContracts'} style="grid-column: 1 / -1; width: 100%;"{/if}>
			<label class="mk-so-inline-detail__notes-label" for="mk-crm-inline-note-{$RECORD->getId()}">Ghi chú</label>
			<textarea id="mk-crm-inline-note-{$RECORD->getId()}" class="mk-so-inline-detail__notes-input inputElement" name="description" rows="2">{$INLINE_NOTES|escape}</textarea>
		</div>
	</div>

	{if $MODULE eq 'ProductsServices'}
	</div>

	{* --- Tab: Thẻ kho --- *}
	<div class="mk-so-inline-detail__panel mk-ps-stock-panel" data-mk-panel="stockcard" style="display:none;">
		{assign var=SC value=$PS_STOCK_CARD|default:[]}
		<div class="mk-ps-stock-summary">
			<div class="mk-ps-stock-summary__item">
				<span class="mk-ps-stock-summary__label">Tồn hiện tại</span>
				<strong class="mk-ps-stock-summary__value">{$SC.live_stock|default:0|number_format:2:',':'.'}</strong>
			</div>
			<div class="mk-ps-stock-summary__item">
				<span class="mk-ps-stock-summary__label">Tổng nhập</span>
				<strong class="mk-ps-stock-summary__value mk-is-in">+{$SC.total_in|default:0|number_format:2:',':'.'}</strong>
			</div>
			<div class="mk-ps-stock-summary__item">
				<span class="mk-ps-stock-summary__label">Tổng xuất</span>
				<strong class="mk-ps-stock-summary__value mk-is-out">-{$SC.total_out|default:0|number_format:2:',':'.'}</strong>
			</div>
		</div>
		{if isset($SC.rows) && $SC.rows|@count gt 0}
		<div class="mk-ps-stockcard-wrap">
			<table class="mk-ps-stock-table mk-ps-stockcard-table">
				<thead>
					<tr>
						<th>Chứng từ</th>
						<th>Thời gian</th>
						<th>Loại giao dịch</th>
						<th class="is-num">Số lượng</th>
						<th class="is-num">Tồn cuối</th>
						<th>Khách hàng / Đối tác</th>
					</tr>
				</thead>
				<tbody>
					{foreach from=$SC.rows item=SCROW}
					<tr class="{if !empty($SCROW.is_opening)}is-opening{elseif $SCROW.type_key eq 'out'}is-out{else}is-in{/if}">
						<td class="mk-ps-stock-table__doc">
							{if $SCROW.url neq ''}
								<a href="{$SCROW.url|escape}" target="_blank" rel="noopener">{$SCROW.doc|escape}</a>
							{else}
								{$SCROW.doc|escape}
							{/if}
						</td>
						<td>{$SCROW.date_label|escape}</td>
						<td><span class="mk-ps-stock-table__type mk-ps-stock-table__type--{$SCROW.type_key|escape}">{$SCROW.type|escape}</span></td>
						<td class="is-num mk-ps-stock-table__qty">{$SCROW.qty_label|escape}</td>
						<td class="is-num mk-ps-stock-table__balance">{$SCROW.balance_label|escape}</td>
						<td class="mk-ps-stock-table__partner">{$SCROW.partner|escape}</td>
					</tr>
					{/foreach}
				</tbody>
			</table>
		</div>
		{else}
		<p class="mk-ps-stock-empty">Chưa có giao dịch nhập/xuất cho hàng hoá này.</p>
		{/if}
	</div>
	{* --- Tab: Tồn kho --- *}
	<div class="mk-so-inline-detail__panel mk-ps-stock-panel" data-mk-panel="stockbywh" style="display:none;">
		{assign var=SBW value=$PS_STOCK_BY_WH|default:[]}
		{assign var=SBW_TOTAL value=$PS_STOCK_BY_WH_TOTAL|default:[]}
		{if $SBW|@count gt 0}
		<div class="mk-ps-stock-card">
			<div class="mk-ps-stock-card__head">
				<span class="mk-ps-stock-card__title">Tồn theo kho</span>
				<span class="mk-ps-stock-card__total">Tổng tồn <strong>{$SBW_TOTAL.stock_label|default:'0'|escape}</strong></span>
			</div>
			<div class="mk-ps-stockcard-wrap mk-ps-stockcard-wrap--tight">
				<table class="mk-ps-stock-table mk-ps-stockwh-table">
					<thead>
						<tr>
							<th>Kho</th>
							<th class="is-num">Tồn hiện tại</th>
							<th class="is-num">Giá vốn</th>
							<th>Vị trí lưu kho</th>
						</tr>
					</thead>
					<tbody>
						{foreach from=$SBW item=WHROW}
						<tr>
							<td class="mk-ps-stock-table__wh">
								<span class="mk-ps-stock-table__wh-name">{if $WHROW.warehouse_name neq ''}{$WHROW.warehouse_name|escape}{else}{$WHROW.warehouse_id|escape}{/if}</span>
								<span class="mk-ps-stock-table__wh-code">{$WHROW.warehouse_id|escape}</span>
							</td>
							<td class="is-num mk-ps-stock-table__balance">{$WHROW.stock_label|escape}</td>
							<td class="is-num"><span class="mk-ps-stock-table__cost">{$WHROW.cost_label|escape}</span></td>
							<td class="mk-ps-stock-table__location">{if $WHROW.location neq ''}{$WHROW.location|escape}{else}—{/if}</td>
						</tr>
						{/foreach}
					</tbody>
				</table>
			</div>
		</div>
		{else}
		<p class="mk-ps-stock-empty">Hàng hoá này hiện chưa có tồn trong kho nào.</p>
		{/if}
	</div>
	{/if}

	<div class="mk-so-inline-detail__actions">
		<div class="mk-so-inline-detail__actions-left">
			{if $MODULE eq 'Accounts' && !empty($INLINE_PRINT_URL)}
			<button type="button" class="mk-so-inline-detail__action mk-so-inline-detail__action--outline mk-so-inline-detail__print-btn mk-so-inline-detail__preview-btn" data-print-url="{$INLINE_PRINT_URL|escape}" data-print-download-url="{$INLINE_PRINT_DOWNLOAD_URL|default:$INLINE_WORD_DOWNLOAD_URL|escape}"{if !empty($INLINE_WORD_DOWNLOAD_URL)} data-word-download-url="{$INLINE_WORD_DOWNLOAD_URL|escape}"{/if} title="{vtranslate('LBL_PREVIEW_FRANCHISE_CONTRACT_HINT', 'Accounts')}">
				<i class="fa fa-eye" aria-hidden="true"></i>
				<span class="mk-so-inline-detail__print-label">{vtranslate('LBL_PREVIEW_FRANCHISE_CONTRACT', 'Accounts')}</span>
			</button>
			{if !empty($INLINE_WORD_DOWNLOAD_URL)}
			<button type="button" class="mk-so-inline-detail__action mk-so-inline-detail__action--outline mk-so-inline-detail__word-btn" data-word-download-url="{$INLINE_WORD_DOWNLOAD_URL|escape}" title="{vtranslate('LBL_PRINT_FRANCHISE_CONTRACT_HINT', 'Accounts')}">
				<i class="fa fa-file-word-o" aria-hidden="true"></i>
				<span>{vtranslate('LBL_PRINT_FRANCHISE_CONTRACT', 'Accounts')}</span>
			</button>
			{/if}
			{/if}
			<button type="button" class="mk-so-inline-detail__action mk-so-inline-detail__action--outline mk-so-inline-detail__save-btn" title="Lưu">
				<i class="fa fa-save" aria-hidden="true"></i>
				<span>Lưu</span>
			</button>
			<button type="button" class="mk-so-inline-detail__action mk-so-inline-detail__action--primary mk-so-inline-detail__edit-btn" title="Mở form sửa">
				<i class="fa fa-external-link" aria-hidden="true"></i>
				<span>Sửa</span>
			</button>
			{if $MODULE eq 'Contacts'}
			<a class="mk-so-inline-detail__action mk-so-inline-detail__action--primary mk-so-inline-detail__create-quote-btn"
				href="index.php?module=Quotes&amp;view=Edit&amp;app=SALES&amp;contact_id={$RECORD->getId()}"
				title="Tạo báo giá — điền sẵn khách hàng này">
				<i class="fa fa-file-text-o" aria-hidden="true"></i>
				<span>Tạo báo giá</span>
			</a>
			<a class="mk-so-inline-detail__action mk-so-inline-detail__action--outline mk-so-inline-detail__create-so-btn"
				href="index.php?module=SalesOrder&amp;view=Edit&amp;app=SALES&amp;contact_id={$RECORD->getId()}"
				title="Lên phiếu tạm — điền sẵn khách hàng này">
				<i class="fa fa-shopping-cart" aria-hidden="true"></i>
				<span>Lên phiếu tạm</span>
			</a>
			<button type="button"
				class="mk-so-inline-detail__action mk-so-inline-detail__action--outline mk-so-inline-detail__zalo-oa-btn"
				data-record-id="{$RECORD->getId()|escape}"
				title="Nhắn tin Zalo OA (cần Zalo ID sau khi khách quét)">
				<i class="fa fa-commenting-o" aria-hidden="true"></i>
				<span>Zalo OA</span>
			</button>
			{/if}
			{if $MODULE eq 'ServiceContracts'}
			<a class="mk-so-inline-detail__action mk-so-inline-detail__action--primary mk-so-inline-detail__create-quote-btn" href="index.php?module=Quotes&amp;view=Edit&amp;app=SALES&amp;servicecontract_id={$RECORD->getId()}" title="Tạo báo giá cho khách chuyển nhượng">
				<i class="fa fa-file-text-o" aria-hidden="true"></i>
				<span>Báo giá</span>
			</a>
				<label class="mk-so-inline-detail__aff-toggle" title="Tắt: xóa mã khỏi hệ thống. Bật: tạo lại mã giới thiệu.">
				<input type="checkbox" class="mk-so-inline-detail__aff-visible-input"{if !empty($INLINE_SC_AFF_VISIBLE)} checked="checked"{/if} />
				<span class="mk-so-inline-detail__aff-toggle-ui" aria-hidden="true"></span>
				<span class="mk-so-inline-detail__aff-toggle-label">Cho phép giới thiệu</span>
			</label>
			<span class="mk-so-inline-detail__aff-pill"{if empty($INLINE_SC_AFF_VISIBLE) || empty($INLINE_SC_AFFILIATE_CODE)} hidden="hidden"{/if} title="Mã AFF">{$INLINE_SC_AFFILIATE_CODE|escape}</span>
			{/if}
			{if $MODULE eq 'Leads'}
				{assign var=INLINE_CAN_CONVERT value=$INLINE_CAN_CONVERT|default:true}
				<button type="button"
					class="mk-so-inline-detail__action mk-so-inline-detail__action--convert mk-so-inline-detail__convert-btn{if empty($INLINE_CAN_CONVERT)} is-converted{/if}"
					data-record-id="{$RECORD->getId()|escape}"
					data-convert-target="Potentials"
					{if !empty($INLINE_POTENTIAL_URL)} data-potential-url="{$INLINE_POTENTIAL_URL|escape}"{/if}
					{if empty($INLINE_CAN_CONVERT)} disabled="disabled" aria-disabled="true" hidden="hidden" style="display:none"{/if}
					title="{if empty($INLINE_CAN_CONVERT)}Đã chuyển sang Cơ hội{else}Chuyển xuống cơ hội{/if}">
					<i class="fa fa-exchange" aria-hidden="true"></i>
					<span>{if empty($INLINE_CAN_CONVERT)}Đã chuyển{else}Chuyển xuống cơ hội{/if}</span>
				</button>
				{if !empty($INLINE_CAN_CONVERT)}
				<button type="button"
					class="mk-so-inline-detail__action mk-so-inline-detail__action--to-customer mk-so-inline-detail__convert-contact-btn"
					data-record-id="{$RECORD->getId()|escape}"
					data-convert-target="Contacts"
					title="Chuyển xuống khách hàng (không cần xác minh)">
					<i class="fa fa-user" aria-hidden="true"></i>
					<span>Chuyển xuống khách hàng</span>
				</button>
				{/if}
			{/if}
			{if $MODULE eq 'ServiceContracts'}
				{assign var=INLINE_SC_CAN_PROMOTE value=$INLINE_SC_CAN_PROMOTE|default:true}
				<button type="button"
					class="mk-so-inline-detail__action mk-so-inline-detail__action--to-customer mk-so-inline-detail__promote-account-btn{if empty($INLINE_SC_CAN_PROMOTE)} is-converted{/if}"
					data-record-id="{$RECORD->getId()|escape}"
					{if empty($INLINE_SC_CAN_PROMOTE)} disabled="disabled" aria-disabled="true"{/if}
					title="{if empty($INLINE_SC_CAN_PROMOTE)}Đã có trong danh sách chủ quán{else}Chuyển xuống danh sách chủ quán (không cần xác minh){/if}">
					<i class="fa fa-building" aria-hidden="true"></i>
					<span>{if empty($INLINE_SC_CAN_PROMOTE)}Đã xuống chủ quán{else}Chuyển xuống chủ quán{/if}</span>
				</button>
			{/if}
			{if $MODULE eq 'Potentials'}
				<button type="button"
					class="mk-so-inline-detail__action mk-so-inline-detail__action--to-customer mk-so-inline-detail__to-customer-btn"
					data-record-id="{$RECORD->getId()|escape}"
					title="Chuyển xuống khách hàng">
					<i class="fa fa-user" aria-hidden="true"></i>
					<span>Chuyển xuống khách hàng</span>
				</button>
			{/if}
			<button type="button" class="mk-so-inline-detail__action mk-so-inline-detail__action--ghost mk-so-inline-detail__cancel-edit">
				<i class="fa fa-times" aria-hidden="true"></i>
				<span>Hủy sửa</span>
			</button>
			{* Nút "Chi tiết" bị ẩn ở Leads và Potentials — chỉ hiện ở các module khác. *}
			{if $MODULE neq 'Leads' && $MODULE neq 'Potentials'}
			<button type="button" class="mk-so-inline-detail__action mk-so-inline-detail__action--ghost mk-so-inline-detail__view-full-btn" title="Xem đầy đủ">
				<i class="fa fa-expand" aria-hidden="true"></i>
				<span>Chi tiết</span>
			</button>
			{/if}
		</div>
		<div class="mk-so-inline-detail__actions-right">
		</div>
	</div>
</div>
{/strip}
