{* Import dropdown: Nhập dữ liệu + Tải file mẫu *}
{strip}
{assign var=MK_IMPORT_BTN_ID value=$MK_IMPORT_BTN_ID|default:'mk-import-btn'}
{assign var=MK_IMPORT_FILE_ID value=$MK_IMPORT_FILE_ID|default:'mk-import-file'}
{assign var=MK_IMPORT_MODULE value=$MK_IMPORT_MODULE|default:$MODULE}
{assign var=MK_IMPORT_BTN_CLASS value=$MK_IMPORT_BTN_CLASS|default:'mk-leads-btn mk-leads-btn--outline'}
{assign var=MK_IMPORT_ACCEPT value=$MK_IMPORT_ACCEPT|default:'.xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'}
{assign var=MK_IMPORT_LABEL value=$MK_IMPORT_LABEL|default:{vtranslate('LBL_IMPORT', 'Vtiger')}}
{assign var=MK_IMPORT_TITLE value=$MK_IMPORT_TITLE|default:'Import Excel'}
{assign var=MK_SAMPLE_URL value=$MK_SAMPLE_URL|default:"index.php?module=`$MK_IMPORT_MODULE`&amp;action=DownloadImportSample"}
{assign var=MK_SAMPLE_FILE value=$MK_SAMPLE_FILE|default:"`$MK_IMPORT_MODULE`_Import_Sample.csv"}
<div class="mk-import-dropdown dropdown" id="{$MK_IMPORT_BTN_ID}-wrap">
	<button type="button" class="{$MK_IMPORT_BTN_CLASS} dropdown-toggle" id="{$MK_IMPORT_BTN_ID}-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false" title="{$MK_IMPORT_TITLE|escape:'html'}">
		{if isset($MK_IMPORT_ICON_HTML) && $MK_IMPORT_ICON_HTML}
			{$MK_IMPORT_ICON_HTML nofilter}
		{else}
			<span class="mk-leads-btn__ic" aria-hidden="true"><i class="fa fa-upload"></i></span>
		{/if}
		<span class="mk-leads-btn__txt">{$MK_IMPORT_LABEL}</span>
		<span class="caret" aria-hidden="true"></span>
	</button>
	<ul class="dropdown-menu dropdown-menu-right mk-import-dropdown__menu" aria-labelledby="{$MK_IMPORT_BTN_ID}-toggle">
		<li>
			<a href="javascript:void(0)" id="{$MK_IMPORT_BTN_ID}" data-mk-quick-import="1" data-module="{$MK_IMPORT_MODULE}" role="menuitem">
				<i class="fa fa-file-excel-o" aria-hidden="true"></i> Nhập dữ liệu
			</a>
		</li>
		<li>
			<a href="{$MK_SAMPLE_URL}" id="{$MK_IMPORT_BTN_ID}-sample" role="menuitem" data-mk-sample-url="{$MK_SAMPLE_URL}" data-mk-sample-name="{$MK_SAMPLE_FILE}">
				<i class="fa fa-download" aria-hidden="true"></i> Tải file mẫu
			</a>
		</li>
	</ul>
	<input type="file" id="{$MK_IMPORT_FILE_ID}" accept="{$MK_IMPORT_ACCEPT}" class="hide" tabindex="-1" aria-hidden="true" />
</div>
<script type="text/javascript" src="{vresource_url('layouts/v7/modules/Vtiger/resources/MkImportSample.js')}&mk_v=20261104_sample1"></script>
<style>
.mk-import-dropdown{display:inline-flex;position:relative}
.mk-import-dropdown .dropdown-toggle .caret{margin-left:6px}
.mk-import-dropdown__menu{min-width:180px;padding:6px 0;border-radius:10px;box-shadow:0 12px 28px rgba(15,23,42,.14)}
.mk-import-dropdown__menu>li>a{display:flex;align-items:center;gap:8px;padding:8px 14px;font-size:13px;color:#0f172a}
.mk-import-dropdown__menu>li>a:hover{background:#f1f5f9}
.mk-import-dropdown__menu .fa{width:14px;text-align:center;color:#64748b}
</style>
{/strip}
