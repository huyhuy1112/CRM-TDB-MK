{*+**********************************************************************************
* ServiceContracts — "Người giới thiệu": dashboard split shell + topbar.
* Phần nội dung nằm ở Referrers.tpl (render sau pre-process).
************************************************************************************}
{if (isset($SELECTED_MENU_CATEGORY) && $SELECTED_MENU_CATEGORY eq 'SALES') || (isset($smarty.get.app) && $smarty.get.app eq 'SALES') || !isset($smarty.get.app) || $smarty.get.app eq ''}
{strip}
{include file="modules/Vtiger/Header.tpl"}
<script type="text/javascript">document.documentElement.classList.add('mk-sc-ui-ready', 'mk-sc-ref-ui-ready');</script>
<link rel="stylesheet" type="text/css" href="{vresource_url('layouts/v7/modules/Vtiger/resources/DashBoard.css')}?mk_v=20261113_ref4" />
<link rel="stylesheet" type="text/css" href="{vresource_url('layouts/v7/modules/ServiceContracts/resources/ServiceContractsReferrers.css')}?mk_v=20261113_ref4" />
<script type="text/javascript" src="{vresource_url('layouts/v7/modules/Vtiger/resources/DashboardSidebarNav.js')}"></script>
{* Load JS qua thẻ script trực tiếp — getHeaderScripts không nhận path kèm ?mk_v= (file_exists fail). *}
<script type="text/javascript" src="{vresource_url('layouts/v7/modules/ServiceContracts/resources/ServiceContractsReferrers.js')}?mk_v=20261113_ref4"></script>
<div id="mk-dash-split-root" class="mk-dash-split-root" data-mk-dash-split-root="1" data-mk-sc-referrers="1">
	{include file="dashboards/DashboardSidebar.tpl"|vtemplate_path:'Vtiger'}
	<div class="mk-app-shell">
		<header class="mk-topbar" role="banner">
			{include file="partials/DashboardAppTopbar.tpl"|@vtemplate_path:'Vtiger'}
		</header>
		<div id="overlayPageContent" class="fade modal content-area overlayPageContent overlay-container-60" tabindex="-1" role="dialog" aria-hidden="true">
			<div class="data"></div>
			<div class="modal-dialog"></div>
		</div>
		<main class="mk-dash-main mk-content mk-sc-ref-main" id="mk-dash-main" role="main">
			<div class="main-container main-container-{$MODULE} mk-sc-ref-page">
				<div id="modnavigator" class="module-nav mk-sc-ref-hide-legacy" style="display:none !important" aria-hidden="true"></div>
				<div id="sidebar-essentials" class="sidebar-essentials hide mk-sc-ref-hide-legacy" style="display:none !important" aria-hidden="true"></div>
				<div class="listViewPageDiv content-area full-width mk-sc-ref-content" id="listViewContent">
{/strip}
{else}
{include file="IndexViewPreProcess.tpl"|@vtemplate_path:'Vtiger'}
{/if}
