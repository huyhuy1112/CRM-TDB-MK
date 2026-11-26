{*+**********************************************************************************
* ServiceContracts — "Người giới thiệu" (Tuibao / SALES app).
* Quản lý hồ sơ người giới thiệu: ngày / tên / nguồn / SĐT / mã hoa hồng /
* bật-tắt mã / hoạt động từ ngày … đến ngày … .
************************************************************************************}
{strip}
<div class="mk-ref" id="mk-ref-app">
	<header class="mk-ref__head">
		<div class="mk-ref__head-main">
			<h1 class="mk-ref__title">Người giới thiệu</h1>
			<p class="mk-ref__sub">Ngày · Tên · Nguồn · Số điện thoại · Mã hoa hồng — mã này nhập vào ô “Người giới thiệu” của Khách hàng nhượng quyền tiềm năng để ăn hoa hồng.</p>
		</div>
		<div class="mk-ref__head-actions">
			<button type="button" class="mk-ref-btn mk-ref-btn--primary" id="mkRefCreate">
				<span class="fa fa-plus" aria-hidden="true"></span> Thêm người giới thiệu
			</button>
		</div>
	</header>

	<div class="mk-ref__toolbar">
		<label class="mk-ref-search">
			<span class="fa fa-search mk-ref-search__icon" aria-hidden="true"></span>
			<input type="search" id="mkRefSearch" class="mk-ref-search__input" placeholder="Tìm theo tên, mã, SĐT, nguồn…" autocomplete="off" />
		</label>
		<label class="mk-ref-filter">
			<input type="checkbox" id="mkRefOnlyActive" />
			<span>Chỉ hiện mã đang bật</span>
		</label>
		<span class="mk-ref__count" id="mkRefCount"></span>
	</div>

	<div class="mk-ref__alert" id="mkRefAlert" role="status" aria-live="polite" hidden></div>

	<div class="mk-ref__table-wrap">
		<table class="mk-ref__table">
			<thead>
				<tr>
					<th class="mk-ref-th-date">Ngày</th>
					<th class="mk-ref-th-name">Tên</th>
					<th class="mk-ref-th-source">Nguồn</th>
					<th class="mk-ref-th-phone">Số điện thoại</th>
					<th class="mk-ref-th-code">Mã hoa hồng</th>
					<th class="mk-ref-th-tier">Hạng</th>
					<th class="mk-ref-th-reward">Hoa hồng</th>
					<th class="mk-ref-th-valid">Hoạt động</th>
					<th class="mk-ref-th-active">Trạng thái</th>
					<th class="mk-ref-th-actions">Thao tác</th>
				</tr>
			</thead>
			<tbody id="mkRefTbody"></tbody>
		</table>
	</div>

	<div class="mk-ref__empty" id="mkRefEmpty" hidden>
		<p class="mk-ref__empty-title">Chưa có người giới thiệu nào</p>
		<p class="mk-ref__empty-sub">Bấm “Thêm người giới thiệu” để tạo hồ sơ đầu tiên.</p>
	</div>
</div>

<div class="mk-ref-modal" id="mkRefModal" hidden>
	<div class="mk-ref-modal__backdrop" data-mk-ref-close></div>
	<div class="mk-ref-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="mkRefModalTitle">
		<header class="mk-ref-modal__head">
			<h2 class="mk-ref-modal__title" id="mkRefModalTitle">Thêm người giới thiệu</h2>
			<button type="button" class="mk-ref-modal__close" data-mk-ref-close aria-label="Đóng">&times;</button>
		</header>
		<form class="mk-ref-modal__body" id="mkRefForm" autocomplete="off">
			<input type="hidden" id="mkRefId" value="" />
			<div class="mk-ref-grid">
				<label class="mk-ref-field">
					<span class="mk-ref-field__label">Ngày <em>(ngày tạo hồ sơ)</em></span>
					<input type="date" class="mk-ref-input" id="mkRefCreatedDate" name="created_date" />
				</label>
				<label class="mk-ref-field">
					<span class="mk-ref-field__label">Tên <b>*</b></span>
					<input type="text" class="mk-ref-input" id="mkRefName" name="full_name" maxlength="128" placeholder="Nguyễn Văn A" />
				</label>
				<label class="mk-ref-field">
					<span class="mk-ref-field__label">Nguồn</span>
					<select class="mk-ref-input mk-ref-select" id="mkRefSource" name="source">
						<option value="">—</option>
					</select>
				</label>
				<label class="mk-ref-field">
					<span class="mk-ref-field__label">Số điện thoại</span>
					<input type="text" class="mk-ref-input" id="mkRefPhone" name="phone" maxlength="20" placeholder="0901234567" />
				</label>
				<label class="mk-ref-field">
					<span class="mk-ref-field__label">Mã hoa hồng</span>
					<input type="text" class="mk-ref-input" id="mkRefCode" name="referral_code" maxlength="32" placeholder="AFF-000001" style="text-transform:uppercase" />
					<span class="mk-ref-field__hint">Bỏ trống để hệ thống tự sinh mã.</span>
				</label>
				<label class="mk-ref-field">
					<span class="mk-ref-field__label">Hạng</span>
					<select class="mk-ref-input mk-ref-select" id="mkRefTier" name="tier_prefix"></select>
					<span class="mk-ref-field__hint" id="mkRefTierHint"></span>
				</label>
				<label class="mk-ref-field">
					<span class="mk-ref-field__label">Hoạt động từ ngày</span>
					<input type="date" class="mk-ref-input" id="mkRefValidFrom" name="valid_from" />
				</label>
				<label class="mk-ref-field">
					<span class="mk-ref-field__label">Đến ngày</span>
					<input type="date" class="mk-ref-input" id="mkRefValidTo" name="valid_to" />
					<span class="mk-ref-field__hint">Để trống = không giới hạn.</span>
				</label>
				<label class="mk-ref-field mk-ref-field--full">
					<span class="mk-ref-field__label">Ghi chú</span>
					<textarea class="mk-ref-input mk-ref-textarea" id="mkRefNote" name="note" rows="2" maxlength="500"></textarea>
				</label>
			</div>
			<label class="mk-ref-switch">
				<input type="checkbox" id="mkRefActive" checked />
				<span class="mk-ref-switch__text">
					<strong>Mã đang bật</strong>
					<small>Tắt mã sẽ chặn nhập mã mới, các hợp đồng đã nhập vẫn giữ nguyên.</small>
				</span>
				<span class="mk-ref-switch__track"></span>
			</label>
			<div class="mk-ref-modal__error" id="mkRefFormError" role="alert" hidden></div>
			<footer class="mk-ref-modal__foot">
				<button type="button" class="mk-ref-btn mk-ref-btn--ghost" data-mk-ref-close>Huỷ</button>
				<button type="submit" class="mk-ref-btn mk-ref-btn--primary" id="mkRefSave">Lưu</button>
			</footer>
		</form>
	</div>
</div>

<div class="mk-ref-modal" id="mkRefCodeModal" hidden>
	<div class="mk-ref-modal__backdrop" data-mk-ref-close></div>
	<div class="mk-ref-modal__dialog mk-ref-modal__dialog--sm" role="dialog" aria-modal="true" aria-labelledby="mkRefCodeModalTitle">
		<header class="mk-ref-modal__head">
			<h2 class="mk-ref-modal__title" id="mkRefCodeModalTitle">Đổi mã giới thiệu</h2>
			<button type="button" class="mk-ref-modal__close" data-mk-ref-close aria-label="Đóng">&times;</button>
		</header>
		<form class="mk-ref-modal__body" id="mkRefCodeForm" autocomplete="off">
			<input type="hidden" id="mkRefCodeId" value="" />
			<label class="mk-ref-field">
				<span class="mk-ref-field__label">Mã mới</span>
				<input type="text" class="mk-ref-input" id="mkRefNewCode" maxlength="32" placeholder="AFF-000123" style="text-transform:uppercase" />
			</label>
			<p class="mk-ref-modal__note">Các hợp đồng đang dùng mã cũ sẽ tự động được cập nhật sang mã mới.</p>
			<div class="mk-ref-modal__error" id="mkRefCodeError" role="alert" hidden></div>
			<footer class="mk-ref-modal__foot">
				<button type="button" class="mk-ref-btn mk-ref-btn--ghost" data-mk-ref-close>Huỷ</button>
				<button type="submit" class="mk-ref-btn mk-ref-btn--primary">Đổi mã</button>
			</footer>
		</form>
	</div>
</div>

<script type="text/javascript">
window.MK_REFERRERS_DATA = {$MK_REFERRERS_JSON nofilter};
window.MK_REFERRER_SOURCES = {$MK_REFERRER_SOURCES_JSON nofilter};
window.MK_REFERRER_TIERS = {$MK_REFERRER_TIERS_JSON nofilter};
</script>
{/strip}
