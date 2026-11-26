{*+**********************************************************************************
 * Trung tâm Cảnh báo / Thông báo / Lịch hẹn / Việc cần xử lý / Đã xử lý.
 *
 * Cấu trúc: 5 tab (tầng 1) → 7 nhóm con (tầng 2) → 26 loại (tầng 3).
 * Tab "Đã xử lý" là tab theo TRẠNG THÁI (status = 'done') — không lọc theo nhóm.
 * Mức độ: Nhắc nhở / Cảnh báo / Khẩn cấp.
 ************************************************************************************}
{strip}
<div class="mk-nc" id="mk-notice-center"
	data-current-tab="{$NK_ACTIVE_TAB|escape}"
	data-current-owner="{$NK_ACTIVE_OWNER}"
	data-is-admin="{$NK_IS_ADMIN}"
	data-see-all="{$NK_SEE_ALL}"
	data-scope-bucket="{$NK_SCOPE.bucket|escape}"
	data-scope-label="{$NK_SCOPE_LABEL|escape}">

	{* ============ HERO ============ *}
	<header class="mk-nc-hero">
		<div class="mk-nc-hero__main">
			<p class="mk-nc-hero__eyebrow">
				Trung tâm kiểm soát
				{if $NK_SCOPE_LABEL}
					<span class="mk-nc-scope-pill" title="Phạm vi theo role{if $NK_ROLE_NAME}: {$NK_ROLE_NAME|escape}{/if}">{$NK_SCOPE_LABEL|escape}</span>
				{/if}
			</p>
			<h1 class="mk-nc-hero__title">Cảnh báo · Thông báo · Lịch hẹn</h1>
			<p class="mk-nc-hero__desc">
				{if $NK_SCOPE.bucket eq 'ketoan'}
					Phạm vi Kế toán: thu tiền, hóa đơn, công nợ — chỉ việc thuộc bộ phận bạn.
				{elseif $NK_SCOPE.bucket eq 'kho'}
					Phạm vi Kho: hàng hạn, tồn thấp, bán chậm — theo dõi vận hành kho.
				{elseif $NK_SCOPE.bucket eq 'sale'}
					Phạm vi Sales: lịch hẹn, CSKH, việc giao, thu tiền khách của bạn.
				{else}
					Nơi xem và theo dõi toàn bộ cảnh báo. Thao tác nhanh (Đã xử lý) cũng có trên chuông thông báo.
				{/if}
			</p>
		</div>
		<div class="mk-nc-hero__actions">
			{if $NK_SEE_ALL}
				<button type="button" class="mk-nc-btn mk-nc-btn--ghost" id="mk-nc-owner-btn" title="Xem theo từng nhân viên">
					<span class="fa fa-users" aria-hidden="true"></span><span>Nhân viên</span>
				</button>
			{/if}
			{if $NK_IS_ADMIN}
				<button type="button" class="mk-nc-btn mk-nc-btn--ghost" id="mk-nc-settings-btn" title="Chỉnh ngưỡng cảnh báo">
					<span class="fa fa-sliders" aria-hidden="true"></span><span>Ngưỡng</span>
				</button>
			{/if}
			<button type="button" class="mk-nc-btn mk-nc-btn--primary" id="mk-nc-refresh-btn" title="Quét lại nguồn dữ liệu">
				<span class="fa fa-refresh" aria-hidden="true"></span><span>Quét lại</span>
			</button>
		</div>
	</header>

	{* ============ TAB TẦNG 1 ============ *}
	<nav class="mk-nc-tabs" id="mk-nc-tabs" role="tablist" aria-label="Nhóm thông báo">
		{foreach from=$NK_TAXONOMY.tabs key=TAB_KEY item=TAB_META}
			<button type="button" class="mk-nc-tab" role="tab" data-tab="{$TAB_KEY|escape}"
				aria-selected="false" data-color="{$TAB_META.color|escape}">
				<span class="mk-nc-tab__icon fa {$TAB_META.icon|escape}" aria-hidden="true"></span>
				<span class="mk-nc-tab__label">{$TAB_META.label|escape}</span>
				<span class="mk-nc-tab__badge" data-badge-for="{$TAB_KEY|escape}">0</span>
			</button>
		{/foreach}
	</nav>

	{* ============ BỘ LỌC (TẦNG 2 + TẦNG 3) ============ *}
	<section class="mk-nc-filters" aria-label="Bộ lọc">
		<div class="mk-nc-filters__row">
			<div class="mk-nc-subgroups" id="mk-nc-subgroups">
				<button type="button" class="mk-nc-chip is-active" data-sub="">Tất cả nhóm</button>
				{foreach from=$NK_TAXONOMY.subs key=SUB_KEY item=SUB_META}
					<button type="button" class="mk-nc-chip" data-sub="{$SUB_KEY|escape}">
						{$SUB_META.label|escape}
						<span class="mk-nc-chip__badge" data-sub-badge="{$SUB_KEY|escape}">0</span>
					</button>
				{/foreach}
			</div>
		</div>
		<div class="mk-nc-filters__row mk-nc-filters__row--controls">
			<div class="mk-nc-field">
				<label for="mk-nc-type">Loại</label>
				<select id="mk-nc-type" class="mk-nc-select">
					<option value="">Tất cả loại</option>
					{foreach from=$NK_TAXONOMY.types key=TYPE_KEY item=TYPE_META}
						<option value="{$TYPE_KEY|escape}" data-sub="{$TYPE_META.sub|escape}">{$TYPE_META.label|escape}</option>
					{/foreach}
				</select>
			</div>
			<div class="mk-nc-field">
				<label for="mk-nc-severity">Mức độ</label>
				<select id="mk-nc-severity" class="mk-nc-select">
					<option value="">Tất cả mức</option>
					{foreach from=$NK_SEVERITIES item=SEV}
						<option value="{$SEV.value}">{$SEV.label|escape}</option>
					{/foreach}
				</select>
			</div>
			<div class="mk-nc-field">
				<label for="mk-nc-status">Trạng thái</label>
				<select id="mk-nc-status" class="mk-nc-select">
					<option value="open_all">Đang mở</option>
					<option value="open">Chưa xử lý</option>
					<option value="done">Đã xử lý</option>
					<option value="all">Tất cả</option>
				</select>
			</div>
			{if $NK_SEE_ALL}
				<div class="mk-nc-field">
					<label for="mk-nc-owner">Nhân viên</label>
					<select id="mk-nc-owner" class="mk-nc-select">
						<option value="0">Tất cả nhân viên</option>
						{foreach from=$NK_USERS item=U}
							<option value="{$U.id}">{$U.name|escape}</option>
						{/foreach}
					</select>
				</div>
			{/if}
			<div class="mk-nc-field mk-nc-field--grow">
				<label for="mk-nc-keyword">Tìm kiếm</label>
				<input type="search" id="mk-nc-keyword" class="mk-nc-input" placeholder="Tìm theo tiêu đề hoặc nội dung…" autocomplete="off" />
			</div>
		</div>
	</section>

	{* ============ DANÁ SÁCH ============ *}
	<section class="mk-nc-list-wrap" aria-label="Danh sách">
		<div class="mk-nc-list-head">
			<span class="mk-nc-list-head__count" id="mk-nc-count">—</span>
			<div class="mk-nc-bulk" id="mk-nc-bulk" hidden>
				<label class="mk-nc-bulk__check">
					<input type="checkbox" id="mk-nc-check-all" />
					<span>Chọn tất cả</span>
				</label>
				<button type="button" class="mk-nc-btn mk-nc-btn--sm mk-nc-btn--primary" data-bulk="done">Đã xử lý</button>
			</div>
		</div>
		<div class="mk-nc-list" id="mk-nc-list"></div>
		<div class="mk-nc-empty" id="mk-nc-empty" hidden>
			<span class="fa fa-inbox" aria-hidden="true"></span>
			<p>Không có mục nào khớp bộ lọc.</p>
		</div>
	</section>

	{* ============ PANEL QUẢN LÝ THEO NHÂN VIÊN (admin) ============ *}
	<section class="mk-nc-panel" id="mk-nc-owner-panel" hidden aria-label="Theo nhân viên">
		<div class="mk-nc-panel__head">
			<h2 class="mk-nc-panel__title">Tiến độ theo từng nhân viên</h2>
			<button type="button" class="mk-nc-panel__close" data-close-panel="owner" title="Đóng" aria-label="Đóng">&times;</button>
		</div>
		<div class="mk-nc-panel__body">
			<table class="mk-nc-table" id="mk-nc-owner-table">
				<thead>
					<tr>
						<th>Nhân viên</th>
						{foreach from=$NK_TAXONOMY.tabs key=TAB_KEY item=TAB_META}
							<th class="mk-nc-table__num">{$TAB_META.label|escape}</th>
						{/foreach}
						<th class="mk-nc-table__num">Tổng</th>
						<th class="mk-nc-table__num">Khẩn cấp</th>
					</tr>
				</thead>
				<tbody></tbody>
			</table>
			<div class="mk-nc-panel__actions">
				<button type="button" class="mk-nc-btn mk-nc-btn--ghost" data-close-panel="owner">Đóng</button>
			</div>
		</div>
	</section>

	{* ============ PANEL NGƯỠNG (admin) ============ *}
	<section class="mk-nc-panel" id="mk-nc-settings-panel" hidden aria-label="Ngưỡng cảnh báo">
		<div class="mk-nc-panel__head">
			<h2 class="mk-nc-panel__title">Ngưỡng cảnh báo</h2>
			<button type="button" class="mk-nc-panel__close" data-close-panel="settings" title="Đóng" aria-label="Đóng">&times;</button>
		</div>
		<div class="mk-nc-panel__body">
			<p class="mk-nc-panel__hint">Admin chỉnh ngưỡng để hệ thống tự xếp mức độ và chọn loại cảnh báo phát sinh.</p>
			<form id="mk-nc-settings-form" class="mk-nc-settings-form" autocomplete="off">
				<div class="mk-nc-settings-grid" id="mk-nc-settings-grid"></div>
				<div class="mk-nc-panel__actions">
					<button type="submit" class="mk-nc-btn mk-nc-btn--primary">Lưu ngưỡng</button>
					<button type="button" class="mk-nc-btn mk-nc-btn--ghost" data-close-panel="settings">Đóng</button>
					<span class="mk-nc-panel__status" id="mk-nc-settings-status" aria-live="polite"></span>
				</div>
			</form>
		</div>
	</section>

	{* ============ MODAL ĐÃ XỬ LÝ (bắt buộc ghi chú) ============ *}
	<div class="mk-nc-done-modal" id="mk-nc-done-modal" hidden>
		<div class="mk-nc-done-modal__backdrop" data-done-cancel="1"></div>
		<div class="mk-nc-done-modal__card" role="dialog" aria-modal="true" aria-labelledby="mk-nc-done-title">
			<div class="mk-nc-done-modal__head">
				<h2 class="mk-nc-done-modal__title" id="mk-nc-done-title">Đã xử lý</h2>
				<button type="button" class="mk-nc-panel__close" data-done-cancel="1" title="Đóng" aria-label="Đóng">&times;</button>
			</div>
			<p class="mk-nc-done-modal__hint">Nhập ghi chú xử lý. Hệ thống sẽ ghi thời gian và so với hạn hẹn (Đúng giờ / Trễ).</p>
			<label class="mk-nc-done-modal__label" for="mk-nc-done-note">Ghi chú <span aria-hidden="true">*</span></label>
			<textarea id="mk-nc-done-note" class="mk-nc-done-modal__note" rows="4" maxlength="2000" placeholder="Ví dụ: Đã gọi khách, hẹn chuyển khoản chiều nay…"></textarea>
			<p class="mk-nc-done-modal__error" id="mk-nc-done-error" hidden>Vui lòng nhập ghi chú.</p>
			<div class="mk-nc-done-modal__actions">
				<button type="button" class="mk-nc-btn mk-nc-btn--ghost" data-done-cancel="1">Huỷ</button>
				<button type="button" class="mk-nc-btn mk-nc-btn--primary" id="mk-nc-done-submit">Xác nhận đã xử lý</button>
			</div>
		</div>
	</div>

	<div class="mk-nc-toast" id="mk-nc-toast" hidden aria-live="polite"></div>
</div>
{/strip}
