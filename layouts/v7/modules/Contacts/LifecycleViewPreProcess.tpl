{*+**********************************************************************************
 * Quản lý vòng đời khách hàng — shell giống app SALES.
 ************************************************************************************}
{strip}
{include file="modules/Vtiger/Header.tpl"}
<script type="text/javascript">document.documentElement.classList.add('mk-contacts-ui-ready', 'mk-lifecycle-ui-ready');</script>
<link rel="stylesheet" type="text/css" href="{vresource_url('layouts/v7/modules/Vtiger/resources/DashBoard.css')}?mk_v=20261114_notice11" />
<link rel="stylesheet" type="text/css" href="{vresource_url('layouts/v7/modules/Contacts/resources/LifecycleCustomer.css')}?mk_v=20261125_lc_ui3" />
<script type="text/javascript" src="{vresource_url('layouts/v7/modules/Vtiger/resources/DashboardSidebarNav.js')}"></script>
<script type="text/javascript" src="{vresource_url('layouts/v7/modules/Contacts/resources/LifecycleCustomer.js')}?mk_v=20261125_lc_ui3"></script>
<script type="text/javascript" src="{vresource_url('layouts/v7/modules/Vtiger/resources/MkLifecycleStageMap.js')}?mk_v=20261125_lc_ui3"></script>
<div id="mk-dash-split-root" class="mk-dash-split-root" data-mk-dash-split-root="1" data-mk-lifecycle="1">
	{include file="dashboards/DashboardSidebar.tpl"|vtemplate_path:'Vtiger'}
	<div class="mk-app-shell">
		<header class="mk-topbar" role="banner">
			{include file="partials/DashboardAppTopbar.tpl"|@vtemplate_path:'Vtiger'}
		</header>
		<div id="overlayPageContent" class="fade modal content-area overlayPageContent overlay-container-60" tabindex="-1" role="dialog" aria-hidden="true">
			<div class="data"></div>
			<div class="modal-dialog"></div>
		</div>
		<main class="mk-dash-main mk-content mk-lifecycle-main" id="mk-dash-main" role="main">
			<div class="main-container main-container-{$MODULE} mk-lifecycle-page">
				<div class="listViewPageDiv content-area full-width mk-lifecycle-content" id="listViewContent" data-view="Lifecycle">
{strip}
