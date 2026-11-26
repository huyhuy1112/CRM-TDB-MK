{* POS-style list toolbar — search + Đặt hàng + Gộp đơn + Nhân bản + Xóa *}
{strip}
<div class="mk-so-pos-toolbar" role="region" aria-label="Đơn hàng">
	<div class="mk-so-pos-toolbar__brand">
		<h1 class="mk-so-pos-toolbar__title">Đặt hàng</h1>
		<nav class="mk-so-scope-tabs" role="tablist" aria-label="Lọc đơn hàng">
			{if !isset($MK_SO_SCOPE) || $MK_SO_SCOPE eq ''}
				{assign var=MK_SO_SCOPE value='all'}
			{/if}
			<button type="button" class="mk-so-scope-tab{if $MK_SO_SCOPE eq 'all'} is-active{/if}" role="tab" aria-selected="{if $MK_SO_SCOPE eq 'all'}true{else}false{/if}" data-mk-so-scope="all" id="mk-so-scope-all">
				<span class="mk-so-scope-tab__label">Tất cả</span>
			</button>
			<button type="button" class="mk-so-scope-tab{if $MK_SO_SCOPE eq 'franchise'} is-active{/if}" role="tab" aria-selected="{if $MK_SO_SCOPE eq 'franchise'}true{else}false{/if}" data-mk-so-scope="franchise" id="mk-so-scope-franchise">
				<span class="mk-so-scope-tab__label">Nhượng quyền</span>
			</button>
			<button type="button" class="mk-so-scope-tab{if $MK_SO_SCOPE eq 'retail'} is-active{/if}" role="tab" aria-selected="{if $MK_SO_SCOPE eq 'retail'}true{else}false{/if}" data-mk-so-scope="retail" id="mk-so-scope-retail">
				<span class="mk-so-scope-tab__label">Bán lẻ</span>
			</button>
		</nav>
	</div>
	<div class="mk-so-pos-toolbar__search-wrap">
		<div class="mk-so-pos-search" role="search">
			<span class="mk-so-pos-search__ic" aria-hidden="true"><i class="fa fa-search"></i></span>
			<input id="mk-so-pos-search" class="mk-so-pos-search__input" type="search" placeholder="Tìm theo mã, tên KH, cơ hội…" autocomplete="off" />
			<div class="mk-so-pos-search__actions">
				<button type="button" class="mk-so-pos-search__filter" id="mk-so-pos-filter-btn" title="Bộ lọc nâng cao" aria-label="Bộ lọc">
					<i class="fa fa-sliders"></i>
				</button>
				<button type="button" class="mk-so-pos-search__clear" id="mk-so-pos-search-clear" aria-label="Xóa" hidden>
					<i class="fa fa-times"></i>
				</button>
			</div>
		</div>
	</div>
	<div class="mk-so-pos-toolbar__actions">
		{assign var=ADD_ACTION value=false}
		{assign var=DELETE_ACTION value=false}
		{if $MODULE_BASIC_ACTIONS|@count gt 0}
			{foreach item=BASIC_ACTION from=$MODULE_BASIC_ACTIONS}
				{if $BASIC_ACTION->getLabel() == 'LBL_ADD_RECORD'}
					{assign var=ADD_ACTION value=$BASIC_ACTION}
				{/if}
			{/foreach}
		{/if}
		{if isset($LISTVIEW_MASSACTIONS) && $LISTVIEW_MASSACTIONS|@count gt 0}
			{foreach item=MASS_ACTION from=$LISTVIEW_MASSACTIONS}
				{if $MASS_ACTION->getLabel() == 'LBL_DELETE'}
					{assign var=DELETE_ACTION value=$MASS_ACTION}
				{/if}
			{/foreach}
		{/if}
		{if false && $ADD_ACTION}
			<button type="button" id="{$MODULE}_listView_basicAction_{Vtiger_Util_Helper::replaceSpaceWithUnderScores($ADD_ACTION->getLabel())}" class="mk-so-pos-btn mk-so-pos-btn--primary"
					{if stripos($ADD_ACTION->getUrl(), 'javascript:')===0}
				onclick='{$ADD_ACTION->getUrl()|substr:strlen("javascript:")};'
					{else}
				onclick='window.location.href = "{$ADD_ACTION->getUrl()}&app={$SELECTED_MENU_CATEGORY}"'
					{/if}>
				<i class="fa fa-plus" aria-hidden="true"></i>
				<span>Đặt hàng</span>
			</button>
		{/if}
		<button type="button" class="mk-so-pos-btn mk-so-pos-btn--primary mk-so-pos-mass-confirm-btn mk-so-pos-mass-action" id="mk-so-mass-confirm-btn" disabled="disabled" aria-hidden="true" title="Xác nhận đơn hàng đã chọn và tạo phiếu xuất kho">
			<i class="fa fa-check" aria-hidden="true"></i>
			<span>Xác nhận đơn hàng</span>
		</button>
		{include file="partials/MkImportDropdown.tpl"|@vtemplate_path:'Vtiger'
			MK_IMPORT_BTN_ID='mk-so-import-btn'
			MK_IMPORT_FILE_ID='mk-so-import-file'
			MK_IMPORT_MODULE='SalesOrder'
			MK_IMPORT_BTN_CLASS='mk-so-pos-btn mk-so-pos-btn--outline'
			MK_IMPORT_LABEL='Import'
			MK_IMPORT_TITLE='Import Excel lịch sử đơn hàng. Cùng mã đặt hàng là một đơn nhiều sản phẩm.'
			MK_IMPORT_ICON_HTML='<i class="fa fa-upload" aria-hidden="true"></i>'
		}
		<button type="button" class="mk-so-pos-btn mk-so-pos-btn--outline mk-so-pos-mass-action mk-list-export-btn" id="mk-so-mass-export-btn" data-module="SalesOrder" disabled="disabled" aria-hidden="true" title="Xuất file các đơn đã chọn hoặc tất cả" style="display:none">
			<i class="fa fa-download" aria-hidden="true"></i>
			<span>Xuất file</span>
		</button>
		<button type="button" class="mk-so-pos-btn mk-so-pos-btn--outline" id="mk-so-merge-orders-btn" title="Gộp đơn">
			<i class="fa fa-clone" aria-hidden="true"></i>
			<span>Gộp đơn</span>
		</button>
		<button type="button" class="mk-so-pos-btn mk-so-pos-btn--outline mk-so-pos-mass-dup-btn mk-so-pos-mass-action" id="mk-so-mass-duplicate-btn" disabled="disabled" aria-hidden="true" title="Nhân bản các đơn đã chọn">
			<i class="fa fa-copy" aria-hidden="true"></i>
			<span>Nhân bản</span>
		</button>
		{if $DELETE_ACTION}
			<button type="button" class="mk-so-pos-btn mk-so-pos-btn--outline mk-so-pos-mass-delete-btn mk-so-pos-mass-action" id="mk-so-mass-delete-btn" disabled="disabled" aria-hidden="true"
					onclick="if (window.mkSoMassDeleteSalesOrders) { window.mkSoMassDeleteSalesOrders(); } return false;"
					title="Xóa các đơn đã chọn">
				<i class="fa fa-trash" aria-hidden="true"></i>
				<span>Xóa</span>
			</button>
		{else}
			<button type="button" class="mk-so-pos-btn mk-so-pos-btn--outline mk-so-pos-mass-delete-btn mk-so-pos-mass-action" id="mk-so-mass-delete-btn" disabled="disabled" aria-hidden="true"
					onclick="if (window.mkSoMassDeleteSalesOrders) { window.mkSoMassDeleteSalesOrders(); } return false;"
					title="Xóa các đơn đã chọn">
				<i class="fa fa-trash" aria-hidden="true"></i>
				<span>Xóa</span>
			</button>
		{/if}
		<button type="button" class="mk-so-pos-icon-btn mk-so-pos-trigger-columns" title="Cột hiển thị (tối đa 8)" aria-label="Cột hiển thị">
			<i class="fa fa-th-large"></i>
		</button>
	</div>
</div>
{if $FIELDS_INFO neq null}
	<script type="text/javascript">
		var uimeta = (function () {
			var fieldInfo = {$FIELDS_INFO};
			return {
				field: {
					get: function (name, property) {
						if (name && property === undefined) {
							return fieldInfo[name];
						}
						if (name && property) {
							return fieldInfo[name][property]
						}
					},
					isMandatory: function (name) {
						if (fieldInfo[name]) {
							return fieldInfo[name].mandatory;
						}
						return false;
					},
					getType: function (name) {
						if (fieldInfo[name]) {
							return fieldInfo[name].type
						}
						return false;
					}
				},
			};
		})();
	</script>
{/if}
{/strip}
