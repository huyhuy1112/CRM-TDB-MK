{* Accounts / Danh sách chủ quán — không kết nối Google Sheet *}
{strip}
<div class="mk-leads-header">
	<header class="mk-leads-action-header" role="region" aria-label="{vtranslate('LBL_MK_ALL_ACCOUNTS', $MODULE)}">
		<div class="mk-leads-action-header__text">
			<h1 class="mk-leads-action-header__title">{vtranslate('LBL_MK_ALL_ACCOUNTS', $MODULE)}</h1>
			<p class="mk-leads-action-header__subtitle">{vtranslate('LBL_MK_ACCOUNTS_SUBTITLE', $MODULE)}</p>
		</div>
		<div class="mk-leads-action-header__actions">
			{include file="partials/MkImportDropdown.tpl"|@vtemplate_path:'Vtiger'
				MK_IMPORT_BTN_ID='mk-acc-import-btn'
				MK_IMPORT_FILE_ID='mk-acc-import-file'
				MK_IMPORT_MODULE='Accounts'
				MK_IMPORT_BTN_CLASS='mk-leads-btn mk-leads-btn--outline'
				MK_IMPORT_ACCEPT='.xlsx,.xls,.csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv'
				MK_IMPORT_TITLE='Import Excel — chọn file là xong'
				MK_IMPORT_ICON_HTML='<span class="mk-leads-btn__ic" id="mk-acc-import-ic" aria-hidden="true"></span>'
			}
			<button type="button" class="mk-leads-btn mk-leads-btn--primary" onclick="window.location.href='index.php?module=Accounts&amp;view=Edit&amp;app=SALES'">
				<span class="mk-leads-btn__ic" id="mk-acc-create-ic" aria-hidden="true"></span>
				<span class="mk-leads-btn__txt">{vtranslate('LBL_ADD_RECORD', $MODULE)}</span>
			</button>
		</div>
	</header>
</div>
{/strip}
