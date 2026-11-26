{*+**********************************************************************************
 * Quản lý vòng đời khách hàng.
 *
 * 1 nơi chung: khách là ai · đang ở giai đoạn vòng đời nào · đang làm mô hình gì
 * · chăm sóc ra sao · hẹn khi nào · cần nhắc gì.
 ************************************************************************************}
{strip}
<div class="mk-lc" id="mk-lifecycle"
	data-see-all="{$LC_SEE_ALL}"
	data-is-admin="{$LC_IS_ADMIN}"
	data-current-user="{$LC_CURRENT_USERID}">

	<header class="mk-lc-hero">
		<div class="mk-lc-hero__main">
			<p class="mk-lc-hero__eyebrow"><span class="mk-lc-hero__dot" aria-hidden="true"></span>Quản lý vòng đời khách</p>
			<h1 class="mk-lc-hero__title">Khách hàng · Vòng đời · Chăm sóc</h1>
			<p class="mk-lc-hero__desc">
				{if $LC_SEE_ALL}
					Bạn đang xem toàn bộ khách hàng. Dùng bộ lọc để nắm nhóm cần chăm sóc, chọn giai đoạn để theo dõi tiến độ vòng đời.
				{else}
					Bạn đang xem khách hàng của mình. Chọn giai đoạn để biết ai cần CSKH, hẹn lịch và nhắc nhở.
				{/if}
			</p>
		</div>
		<div class="mk-lc-hero__actions">
			{if $LC_IS_ADMIN}
				<button type="button" class="mk-lc-btn mk-lc-btn--ghost" id="mk-lc-stage-btn" title="Quản lý bộ giai đoạn và mapping tag">
					<span class="fa fa-sliders" aria-hidden="true"></span><span>Giai đoạn</span>
				</button>
				<button type="button" class="mk-lc-btn mk-lc-btn--ghost" id="mk-lc-threshold-btn" title="Chỉnh ngưỡng cảnh báo">
					<span class="fa fa-clock-o" aria-hidden="true"></span><span>Ngưỡng</span>
				</button>
			{/if}
			<button type="button" class="mk-lc-btn mk-lc-btn--primary" id="mk-lc-refresh-btn" title="Tải lại danh sách">
				<span class="fa fa-refresh" aria-hidden="true"></span><span>Tải lại</span>
			</button>
		</div>
	</header>

	<section class="mk-lc-stats" id="mk-lc-stats" aria-label="Tổng quan">
		<button type="button" class="mk-lc-stat" data-stat-alert="" data-stat-key="total">
			<span class="mk-lc-stat__icon mk-lc-stat__icon--all" aria-hidden="true"><span class="fa fa-users"></span></span>
			<span class="mk-lc-stat__body">
				<span class="mk-lc-stat__label">Tổng khách</span>
				<span class="mk-lc-stat__value" data-stat-value="total">0</span>
			</span>
		</button>
		<button type="button" class="mk-lc-stat" data-stat-alert="chua_mua_gi" data-stat-key="chua_mua_gi">
			<span class="mk-lc-stat__icon mk-lc-stat__icon--warn" aria-hidden="true"><span class="fa fa-shopping-cart"></span></span>
			<span class="mk-lc-stat__body">
				<span class="mk-lc-stat__label">Chưa mua nguyên liệu</span>
				<span class="mk-lc-stat__value" data-stat-value="chua_mua_gi">0</span>
			</span>
		</button>
		<button type="button" class="mk-lc-stat" data-stat-alert="lau_khong_mua" data-stat-key="lau_khong_mua">
			<span class="mk-lc-stat__icon mk-lc-stat__icon--danger" aria-hidden="true"><span class="fa fa-hourglass-half"></span></span>
			<span class="mk-lc-stat__body">
				<span class="mk-lc-stat__label">Lâu không mua</span>
				<span class="mk-lc-stat__value" data-stat-value="lau_khong_mua">0</span>
			</span>
		</button>
		<button type="button" class="mk-lc-stat" data-stat-alert="cham_soc_lau" data-stat-key="cham_soc_lau">
			<span class="mk-lc-stat__icon mk-lc-stat__icon--care" aria-hidden="true"><span class="fa fa-heart"></span></span>
			<span class="mk-lc-stat__body">
				<span class="mk-lc-stat__label">Chăm sóc lâu</span>
				<span class="mk-lc-stat__value" data-stat-value="cham_soc_lau">0</span>
			</span>
		</button>
	</section>

	<nav class="mk-lc-stages" id="mk-lc-stages" aria-label="Giai đoạn vòng đời">
		<button type="button" class="mk-lc-stage-chip is-active" data-stage="">Tất cả</button>
		{foreach from=$LC_STAGES item=STAGE}
			<button type="button" class="mk-lc-stage-chip" data-stage="{$STAGE.code|escape}">
				{$STAGE.label|escape}
				<span class="mk-lc-stage-chip__badge" data-stage-badge="{$STAGE.code|escape}">0</span>
			</button>
		{/foreach}
	</nav>

	<section class="mk-lc-filters" aria-label="Bộ lọc">
		<div class="mk-lc-field">
			<label for="mk-lc-model">Mô hình kinh doanh</label>
			<select id="mk-lc-model" class="mk-lc-select">
				<option value="">Tất cả mô hình</option>
				{foreach from=$LC_BUSINESS_MODELS key=MODEL_CODE item=MODEL_LABEL}
					<option value="{$MODEL_LABEL|escape}">{$MODEL_LABEL|escape}</option>
				{/foreach}
			</select>
		</div>
		<div class="mk-lc-field">
			<label for="mk-lc-owner">Nhân viên phụ trách</label>
			<select id="mk-lc-owner" class="mk-lc-select">
				<option value="0">{if $LC_SEE_ALL}Tất cả nhân viên{else}Khách của tôi{/if}</option>
				{foreach from=$LC_MODELS item=U}
					<option value="{$U.id}">{$U.name|escape}</option>
				{/foreach}
			</select>
		</div>
		<div class="mk-lc-field">
			<label for="mk-lc-idle">Không mua nguyên liệu ≥ (ngày)</label>
			<select id="mk-lc-idle" class="mk-lc-select">
				<option value="0">Tất cả</option>
				<option value="15">15 ngày</option>
				<option value="30">30 ngày</option>
				<option value="45">45 ngày</option>
				<option value="60">60 ngày</option>
				<option value="90">90 ngày</option>
			</select>
		</div>
		<div class="mk-lc-field">
			<label for="mk-lc-care">Chăm sóc</label>
			<select id="mk-lc-care" class="mk-lc-select">
				<option value="">Tất cả</option>
				<option value="idle">Lâu không chăm sóc</option>
				<option value="has_next">Có việc cần làm</option>
				<option value="no_next">Chưa có việc cần làm</option>
			</select>
		</div>
		<div class="mk-lc-field mk-lc-field--grow">
			<label for="mk-lc-keyword">Tìm kiếm</label>
			<div class="mk-lc-search">
				<span class="fa fa-search mk-lc-search__icon" aria-hidden="true"></span>
				<input type="search" id="mk-lc-keyword" class="mk-lc-input mk-lc-search__input" placeholder="Tìm theo tên, mã KH, số điện thoại…" autocomplete="off" />
			</div>
		</div>
		<div class="mk-lc-field mk-lc-field--auto" id="mk-lc-alert-field" hidden>
			<label>Cảnh báo đang lọc</label>
			<button type="button" class="mk-lc-filter-pill" id="mk-lc-alert-clear" title="Bỏ lọc cảnh báo">
				<span data-alert-label>—</span>
				<span class="fa fa-times" aria-hidden="true"></span>
			</button>
		</div>
	</section>

	<section class="mk-lc-list-wrap" aria-label="Danh sách khách">
		<div class="mk-lc-list-head">
			<span class="mk-lc-list-head__count" id="mk-lc-count">—</span>
			<div class="mk-lc-pager" id="mk-lc-pager">
				<button type="button" class="mk-lc-btn mk-lc-btn--sm mk-lc-btn--ghost" id="mk-lc-prev">Trước</button>
				<span class="mk-lc-pager__info" id="mk-lc-pager-info">—</span>
				<button type="button" class="mk-lc-btn mk-lc-btn--sm mk-lc-btn--ghost" id="mk-lc-next">Sau</button>
			</div>
		</div>
		<div class="mk-lc-table-wrap">
			<table class="mk-lc-table">
				<thead>
					<tr>
						<th>Khách hàng</th>
						<th>Vòng đời</th>
						<th class="is-num">Nguyên liệu</th>
						<th>Lần mua gần nhất</th>
						<th>Chăm sóc &amp; việc cần làm</th>
						<th>Cảnh báo</th>
					</tr>
				</thead>
				<tbody id="mk-lc-tbody"></tbody>
			</table>
		</div>
		<div class="mk-lc-empty" id="mk-lc-empty" hidden>
			<span class="fa fa-inbox" aria-hidden="true"></span>
			<p>Không có khách nào khớp bộ lọc.</p>
		</div>
	</section>

	<!-- ============ POPUP: BỘ GIAI ĐOẠN & MAPPING TAG ============ -->
	<div class="mk-lc-modal-backdrop" id="mk-lc-modal-backdrop" hidden>
		<section class="mk-lc-modal mk-lc-modal--stage" id="mk-lc-stage-modal" role="dialog" aria-modal="true" aria-labelledby="mk-lc-stage-modal-title" hidden>
			<header class="mk-lc-modal__head">
				<span class="mk-lc-modal__icon" aria-hidden="true"><span class="fa fa-sliders"></span></span>
				<div class="mk-lc-modal__heading">
					<h2 class="mk-lc-modal__title" id="mk-lc-stage-modal-title">Bộ giai đoạn vòng đời &amp; mapping tag</h2>
					<p class="mk-lc-modal__sub">Chọn giai đoạn cho từng tag. Khách không có tag khớp sẽ được hệ thống tự tính từ lịch sử mua nguyên liệu.</p>
				</div>
				<button type="button" class="mk-lc-modal__close" data-close-panel="stage" title="Đóng" aria-label="Đóng">&times;</button>
			</header>
			<div class="mk-lc-modal__body">
				<div id="mk-lc-stage-map-mount" class="mk-lc-stage-map-mount"></div>
			</div>
			<footer class="mk-lc-modal__foot">
				<span class="mk-lc-modal__note">Tag lấy từ catalog tag của màn <strong>Quản Lý rule</strong>, không cài sẵn.</span>
				<button type="button" class="mk-lc-btn mk-lc-btn--ghost" data-close-panel="stage">Đóng</button>
			</footer>
		</section>

		<!-- ============ POPUP: NGƯỠNG CẢNH BÁO ============ -->
		<section class="mk-lc-modal mk-lc-modal--threshold" id="mk-lc-threshold-modal" role="dialog" aria-modal="true" aria-labelledby="mk-lc-threshold-modal-title" hidden>
			<header class="mk-lc-modal__head">
				<span class="mk-lc-modal__icon mk-lc-modal__icon--amber" aria-hidden="true"><span class="fa fa-clock-o"></span></span>
				<div class="mk-lc-modal__heading">
					<h2 class="mk-lc-modal__title" id="mk-lc-threshold-modal-title">Ngưỡng cảnh báo vòng đời</h2>
					<p class="mk-lc-modal__sub">Số ngày không mua nguyên liệu để bị cảnh báo. Ghi đè theo mô hình kinh doanh sẽ thắng ngưỡng mặc định của giai đoạn.</p>
				</div>
				<button type="button" class="mk-lc-modal__close" data-close-panel="threshold" title="Đóng" aria-label="Đóng">&times;</button>
			</header>
			<div class="mk-lc-modal__body">
				<div class="mk-lc-tabs" id="mk-lc-threshold-tabs" role="tablist">
					<button type="button" class="mk-lc-tab is-active" data-threshold-tab="stage" role="tab">Theo giai đoạn</button>
					<button type="button" class="mk-lc-tab" data-threshold-tab="model" role="tab">Theo mô hình kinh doanh</button>
					<button type="button" class="mk-lc-tab" data-threshold-tab="flag" role="tab">Tuỳ chọn</button>
				</div>
				<form id="mk-lc-threshold-form" class="mk-lc-form" autocomplete="off">
					<div class="mk-lc-threshold-grid" id="mk-lc-threshold-grid"></div>
					<div class="mk-lc-modal__actions">
						<span class="mk-lc-panel__status" id="mk-lc-threshold-status" aria-live="polite"></span>
						<button type="button" class="mk-lc-btn mk-lc-btn--ghost" data-close-panel="threshold">Huỷ</button>
						<button type="submit" class="mk-lc-btn mk-lc-btn--primary">Lưu ngưỡng</button>
					</div>
				</form>
			</div>
		</section>
	</div>

	<div class="mk-lc-toast" id="mk-lc-toast" hidden aria-live="polite"></div>
</div>
{/strip}
