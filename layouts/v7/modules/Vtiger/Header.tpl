{*+**********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.1
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is: vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 ************************************************************************************}
{strip}
<!DOCTYPE html>
<html>
	<head>
		<script type="text/javascript">
			(function () {
				/* Dark mode đang phát triển — luôn ép light, xóa preference dark cũ. */
				try {
					if (localStorage.getItem('mk-crm-theme') === 'dark') {
						localStorage.setItem('mk-crm-theme', 'light');
					}
				} catch (e) {}
				try {
					document.documentElement.removeAttribute('data-theme');
					document.documentElement.classList.remove('dark-mode');
				} catch (e2) {}
			})();
		</script>
		<script type="text/javascript" src="{vresource_url('layouts/v7/modules/Vtiger/resources/MkHiddenAppUrl.js')}?mk_v=20261027_hideapp1"></script>
		<title>B-ACE</title>
        <link rel="icon" type="image/png" sizes="32x32" href="layouts/v7/skins/images/tdb-logo.png">
        <link rel="icon" type="image/png" sizes="16x16" href="layouts/v7/skins/images/tdb-logo.png">
        <link rel="apple-touch-icon" sizes="180x180" href="layouts/v7/skins/images/tdb-logo.png">
		<meta name="viewport" content="width=device-width, initial-scale=1.0" />
		<meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />

		<link type='text/css' rel='stylesheet' href='{vresource_url("libraries/bootstrap-legacy/css/bootstrap-responsive.min.css")}'> {* .row-fluid... *}
		<link type='text/css' rel='stylesheet' href='{vresource_url("layouts/v7/lib/todc/css/bootstrap.min.css")}'>
		<link type='text/css' rel='stylesheet' href='{vresource_url("layouts/v7/lib/todc/css/docs.min.css")}'>
		<link type='text/css' rel='stylesheet' href='{vresource_url("layouts/v7/lib/todc/css/todc-bootstrap.min.css")}'>
		<link type='text/css' rel='stylesheet' href='{vresource_url("layouts/v7/lib/font-awesome/css/font-awesome.min.css")}'>
        <link type='text/css' rel='stylesheet' href='{vresource_url("layouts/v7/lib/jquery/select2/select2.css")}'>
        <link type='text/css' rel='stylesheet' href='{vresource_url("layouts/v7/lib/select2-bootstrap/select2-bootstrap.css")}'>
        <link type='text/css' rel='stylesheet' href='{vresource_url("libraries/bootstrap/js/eternicode-bootstrap-datepicker/css/datepicker3.css")}'>
        <link type='text/css' rel='stylesheet' href='{vresource_url("layouts/v7/lib/jquery/jquery-ui-1.12.0.custom/jquery-ui.css")}'>
        <link type='text/css' rel='stylesheet' href='{vresource_url("layouts/v7/lib/vt-icons/style.css")}'>
        <link type='text/css' rel='stylesheet' href='{vresource_url("layouts/v7/lib/animate/animate.min.css")}'>
        <link type='text/css' rel='stylesheet' href='{vresource_url("layouts/v7/lib/jquery/malihu-custom-scrollbar/jquery.mCustomScrollbar.css")}'>
        <link type='text/css' rel='stylesheet' href='{vresource_url("layouts/v7/lib/jquery/jquery.qtip.custom/jquery.qtip.css")}'>
        <link type='text/css' rel='stylesheet' href='{vresource_url("layouts/v7/lib/jquery/daterangepicker/daterangepicker.css")}'>
        
        <input type="hidden" id="inventoryModules" value={ZEND_JSON::encode($INVENTORY_MODULES)}>
        {* Dashboard: menu Main Page (MANAGEMENT) nhưng CSS = theme gốc (PAGE_THEME_PATH set từ PHP) *}
        {if isset($PAGE_THEME_PATH) && $PAGE_THEME_PATH != ''}
        {assign var=V7_THEME_PATH value=$PAGE_THEME_PATH}
        {elseif isset($PAGE_THEME_APP) && $PAGE_THEME_APP != ''}
        {assign var=V7_THEME_PATH value=Vtiger_Theme::getv7AppStylePath($PAGE_THEME_APP)}
        {elseif isset($SELECTED_MENU_CATEGORY)}
        {assign var=V7_THEME_PATH value=Vtiger_Theme::getv7AppStylePath($SELECTED_MENU_CATEGORY)}
        {/if}
        {if $V7_THEME_PATH && $V7_THEME_PATH != ''}
        {if strpos($V7_THEME_PATH,".less")!== false}
            <link type="text/css" rel="stylesheet/less" href="{vresource_url($V7_THEME_PATH)}" media="screen" />
        {else}
            <link type="text/css" rel="stylesheet" href="{vresource_url($V7_THEME_PATH)}" media="screen" />
        {/if}
        {/if}
        
		{foreach key=index item=cssModel from=$STYLES}
			<link type="text/css" rel="{$cssModel->getRel()}" href="{vresource_url($cssModel->getHref())}" media="{$cssModel->getMedia()}" />
		{/foreach}
		<link type="text/css" rel="stylesheet" href="{vresource_url('layouts/v7/modules/Vtiger/resources/ModernNotifications.css')}?mk_v=20261116_bellflex3" media="screen" />
		<link type="text/css" rel="stylesheet" href="{vresource_url('layouts/v7/modules/Vtiger/resources/ModernQuickCreate.css')}" media="screen" />
		<link type="text/css" rel="stylesheet" href="{vresource_url('layouts/v7/modules/Vtiger/resources/ModernProfileDropdown.css')}" media="screen" />
		<link type="text/css" rel="stylesheet" href="{vresource_url('layouts/v7/modules/Vtiger/resources/DashBoard.css')}&mk_v=20260921_sidebar_collapse1" media="screen" />
		<link type="text/css" rel="stylesheet" href="{vresource_url('layouts/v7/modules/Vtiger/resources/MkDetailNoComments.css')}?mk_v=20260804_nocomment1" media="screen" />
		<link type="text/css" rel="stylesheet" href="{vresource_url('layouts/v7/modules/Vtiger/resources/MkCrmResponsive.css')}?mk_v=20261003_responsive_all1" media="screen" />
		<link type="text/css" rel="stylesheet" href="{vresource_url('layouts/v7/modules/Vtiger/resources/MkQuickPreview.css')}&mk_v=20260625_quick_preview_v5" media="screen" />
		<link type="text/css" rel="stylesheet" href="{vresource_url('layouts/v7/modules/Vtiger/resources/MkThemeTokens.css')}?mk_v=dark_global_v34" media="screen" />
		<link type="text/css" rel="stylesheet" href="{vresource_url('layouts/v7/modules/Vtiger/resources/MkThemeDark.css')}?mk_v=dark_global_v35" media="screen" />
		<link type="text/css" rel="stylesheet" href="{vresource_url('layouts/v7/modules/Vtiger/resources/MkThemeDarkModules.css')}?mk_v=dark_global_v34" media="screen" />
		<link type="text/css" rel="stylesheet" href="{vresource_url('layouts/v7/modules/Vtiger/resources/MkThemeDarkGlobal.css')}?mk_v=dark_global_v34" media="screen" />
		<link type="text/css" rel="stylesheet" href="{vresource_url('layouts/v7/modules/Vtiger/resources/MkCrmDialog.css')}?mk_v=20261027_addr1" media="screen" />
		{if $MODULE_NAME eq 'Products'}
			<link type="text/css" rel="stylesheet" href="{vresource_url('layouts/v7/modules/Products/resources/Products.css')}" media="screen" />
		{/if}
		{* cv = cache-bust: dùng filemtime hoặc thời điểm hiện tại để menu/custom CSS luôn mới sau chuyển trang hoặc refresh *}
		<link type="text/css" rel="stylesheet" href="{vresource_url('layouts/v7/resources/custom.css')}&amp;cv={$CUSTOM_CSS_VERSION|default:$smarty.now}" media="screen" />
		<link type="text/css" rel="stylesheet" href="{vresource_url('layouts/v7/resources/tdb-brand.css')}?nk_v=20260909_nofooter1" media="screen" />
		{include file="partials/MkThemeStylesLast.tpl"|vtemplate_path:'Vtiger'}
		<link type="text/css" rel="stylesheet" href="{vresource_url('layouts/v7/modules/Vtiger/resources/MkReferencePopup.css')}?mk_v=20260805_popup_hx1" media="screen" />
		<style type="text/css" id="mk-ref-popup-critical">
			/* FOUC guard: popup styles apply the instant #popupModal exists */
			body.mk-ref-popup-open .modal-backdrop.in {
				background: rgba(15, 23, 42, 0.38) !important;
				opacity: 1 !important;
				backdrop-filter: blur(10px);
				-webkit-backdrop-filter: blur(10px);
			}
			#popupModal .modal-header {
				background: #1a1c1e !important;
				color: #fff !important;
				border: none !important;
			}
			#popupModal .modal-header h4 { color: #fff !important; }
			#popupModal #popupPageContainer tr.searchRow { display: none !important; }
		</style>

		{* For making pages - print friendly *}
		<style type="text/css">
            @media print {
            .noprint { display:none; }
		}
		</style>
		{* App menu CSS: đã chuyển vào layouts/v7/resources/custom.css (#app-menu.app-menu + .app-list.row fallback) *}
		<script type="text/javascript">var __pageCreationTime = (new Date()).getTime();</script>
		<script src="{vresource_url('layouts/v7/lib/jquery/jquery.min.js')}"></script>
		<script src="{vresource_url('layouts/v7/lib/jquery/jquery-migrate-1.4.1.js')}"></script>
		<script type="text/javascript" src="{vresource_url('layouts/v7/modules/Vtiger/resources/MkHtmlText.js')}?mk_v=20260926_htmltext1"></script>
		<script type="text/javascript" src="{vresource_url('layouts/v7/modules/Vtiger/resources/MkTheme.js')}?mk_v=20261021_darkstub1"></script>
		<script type="text/javascript" src="{vresource_url('layouts/v7/modules/Vtiger/resources/MkPhoneFormat.js')}?mk_v=20260810_phone_fmt3"></script>
		<script type="text/javascript" src="{vresource_url('layouts/v7/modules/Vtiger/resources/MkCurrency.js')}?mk_v=20260806_vn_group1"></script>
		<script type="text/javascript" src="{vresource_url('layouts/v7/modules/Vtiger/resources/MkCrmDialog.js')}?mk_v=20261026_dialog1"></script>
		<script type="text/javascript" src="{vresource_url('layouts/v7/modules/Vtiger/resources/MkListPageSize.js')}?mk_v=20261026_pagesize1"></script>
		<script type="text/javascript">
			var _META = { 'module': "{$MODULE}", view: "{$VIEW}", 'parent': "{$PARENT_MODULE}", 'notifier':"{$NOTIFIER_URL}", 'app':"{if isset($SELECTED_MENU_CATEGORY)}{$SELECTED_MENU_CATEGORY|trim}{/if}" };
            {if $EXTENSION_MODULE}
                var _EXTENSIONMETA = { 'module': "{$EXTENSION_MODULE}", view: "{$EXTENSION_VIEW}"};
            {/if}
            var _USERMETA;
            {if $CURRENT_USER_MODEL}
               _USERMETA =  { 'id' : "{$CURRENT_USER_MODEL->get('id')}", 'menustatus' : "{$CURRENT_USER_MODEL->get('leftpanelhide')}", 
                              'currency' : "{decode_html($USER_CURRENCY_SYMBOL)}", 'currencySymbolPlacement' : "{$CURRENT_USER_MODEL->get('currency_symbol_placement')}",
                          'currencyGroupingPattern' : "123,456,789", 'truncateTrailingZeros' : "{$CURRENT_USER_MODEL->get('truncate_trailing_zeros')}",'userlabel':"{($CURRENT_USER_MODEL->get('userlabel'))|escape:html}",};
            {/if}
		</script>
	</head>
	 {assign var=CURRENT_USER_MODEL value=Users_Record_Model::getCurrentUserModel()}
	<body data-skinpath="{Vtiger_Theme::getBaseThemePath()}" data-module="{$MODULE}" data-view="{if isset($VIEW)}{$VIEW}{/if}" data-language="{$LANGUAGE}" data-app="{if isset($SELECTED_MENU_CATEGORY)}{$SELECTED_MENU_CATEGORY}{/if}" data-user-decimalseparator="," data-user-dateformat="{$CURRENT_USER_MODEL->get('date_format')}"
          data-user-groupingseparator="." data-user-numberofdecimals="{$CURRENT_USER_MODEL->get('no_of_currency_decimals')}" data-user-hourformat="{$CURRENT_USER_MODEL->get('hour_format')}"
          data-user-calendar-reminder-interval="{$CURRENT_USER_MODEL->getCurrentUserActivityReminderInSeconds()}">
            <input type="hidden" id="start_day" value="{$CURRENT_USER_MODEL->get('dayoftheweek')}" /> 
		<div id="page">
            <div id="pjaxContainer" class="hide noprint"></div>
            <div id="messageBar" class="hide"></div>
