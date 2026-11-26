{*+**********************************************************************************
* The contents of this file are subject to the vtiger CRM Public License Version 1.1
* ("License"); You may not use this file except in compliance with the License.
* Dashboard-only sidebar (Figma-aligned). Icons: DashboardSidebarSvgIcon.tpl (designer SVG).
************************************************************************************}

{strip}
{include file="partials/MkThemeStylesLast.tpl"|vtemplate_path:'Vtiger'}
{assign var=USER_PRIVILEGES_MODEL value=Users_Privileges_Model::getCurrentUserPrivilegesModel()}
{assign var=DASHBOARD_MODULE_MODEL value=Vtiger_Module_Model::getInstance('Dashboard')}
{assign var=APP_GROUPED_MENU value=Settings_MenuEditor_Module_Model::getAllVisibleModules()}
{assign var=MK_SIDEBAR_APPS value=','|explode:'MARKETING,SALES,INVENTORY,SUPPORT,MANAGEMENT,TOOLS'}
{* Ẩn app theo feature-flag trong config_branding.php (TD_BRAND_FEATURES.hide_apps) *}
{if $MK_BRAND_HIDDEN_APPS}
	{assign var=_mkSidebarAppsFiltered value=','}
	{foreach item=_mkHideApp from=$MK_BRAND_HIDDEN_APPS|explode:','}
		{assign var=_mkSidebarAppsFiltered value=$_mkSidebarAppsFiltered|append:$_mkHideApp|append:','}
	{/foreach}
	{assign var=_mkSidebarAppsNew value=','}
	{foreach item=_mkApp from=$MK_SIDEBAR_APPS}
		{assign var=_mkAppToken value=','|append:$_mkApp|append:','}
		{if !($_mkSidebarAppsFiltered|strstr:$_mkAppToken)}
			{assign var=_mkSidebarAppsNew value=$_mkSidebarAppsNew|append:$_mkApp|append:','}
		{/if}
	{/foreach}
	{assign var=MK_SIDEBAR_APPS value=$_mkSidebarAppsNew|explode:','}
{/if}
{assign var=_dashViewActive value=($VIEW eq 'DashBoard' || $VIEW eq 'ModernDashboard')}
{assign var=_settingsActive value=(isset($PARENT_MODULE) && $PARENT_MODULE eq 'Settings')}
{assign var=_userImgs value=$USER_MODEL->getImageDetails()}
{assign var=_userPhoto value=''}
{if isset($_userImgs[0]) && isset($_userImgs[0].url) && $_userImgs[0].url neq ''}
	{assign var=_userPhoto value=$_userImgs[0].url}
{/if}
{assign var=_roleName value=$USER_MODEL->getUserRoleName()}
{assign var=_userInitial value=''}
{if $USER_MODEL->get('first_name') neq ''}
	{assign var=_userInitial value=$USER_MODEL->get('first_name')|substr:0:1}
{elseif $USER_MODEL->get('last_name') neq ''}
	{assign var=_userInitial value=$USER_MODEL->get('last_name')|substr:0:1}
{else}
	{assign var=_userInitial value=$USER_MODEL->get('user_name')|substr:0:1}
{/if}

<button type="button" class="mk-dash-sidebar-mobile-toggle" aria-controls="mk-dash-sidebar" aria-expanded="false" title="{vtranslate('LBL_MENU',$MODULE)}">
	{include file="dashboards/DashboardSidebarSvgIcon.tpl"|@vtemplate_path:'Vtiger' ICON='MENU'}
</button>
<button type="button" class="mk-dash-sidebar-rail-btn mk-dash-sidebar-expand-fab" aria-controls="mk-dash-sidebar" aria-expanded="false" title="Hiện menu" aria-label="Hiện menu">
	<span class="mk-dash-sidebar-rail-btn__glow" aria-hidden="true"></span>
	<svg class="mk-dash-sidebar-rail-btn__icon" width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true">
		<path d="M4 5.5h6.5A1.5 1.5 0 0 1 12 7v10a1.5 1.5 0 0 1-1.5 1.5H4" stroke="currentColor" stroke-width="1.75" stroke-linecap="round"/>
		<path d="M12 4v16M15.5 8.5 19 12l-3.5 3.5" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"/>
	</svg>
</button>
<div class="mk-dash-drawer-backdrop" aria-hidden="true"></div>
<script type="text/javascript">
(function () {
	try {
		if (window.matchMedia && window.matchMedia("(min-width: 992px)").matches
			&& window.localStorage.getItem("mk_dash_sidebar_collapsed") === "1") {
			document.documentElement.classList.add("mk-dash-sidebar-collapsed");
		}
	} catch (e) { /* ignore */ }
})();
</script>

<aside id="mk-dash-sidebar" class="mk-sidebar mk-dashboard-sidebar" aria-label="Dashboard sidebar">
	<button type="button" class="mk-dash-sidebar-rail-btn mk-dash-sidebar-collapse-btn" aria-controls="mk-dash-sidebar" aria-expanded="true" title="Thu gọn menu" aria-label="Thu gọn menu">
		<span class="mk-dash-sidebar-rail-btn__glow" aria-hidden="true"></span>
		<svg class="mk-dash-sidebar-rail-btn__icon" width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true">
			<path d="M4 5.5h6.5A1.5 1.5 0 0 1 12 7v10a1.5 1.5 0 0 1-1.5 1.5H4" stroke="currentColor" stroke-width="1.75" stroke-linecap="round"/>
			<path d="M12 4v16M15.5 8.5 12 12l3.5 3.5" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"/>
		</svg>
	</button>
	<div class="mk-dash-sidebar-brand">
		<div class="mk-dash-sidebar-logo">
			<a href="index.php" class="company-logo mk-dash-logo-link" title="TDB" aria-label="TDB home">
				<img class="mk-dash-bace-logo tdb-logo" src="layouts/v7/resources/Images/tdb-logo.png?v=20260629d" width="240" height="96" alt="TDB">
			</a>
			{if $_settingsActive}
				<p class="mk-settings-site-kicker">{vtranslate('LBL_SITE_SETTINGS','Vtiger')}</p>
			{/if}
		</div>
	</div>
	<div class="mk-dash-sidebar-scroll">
		<nav class="mk-dash-sidebar-nav mk-dash-sidebar-nav--accordion" aria-label="Primary navigation" data-mk-dash-accordion="1">
			<div class="mk-dash-sidebar-nav-track">
			{if $MK_SHOW_DASHBOARD && $DASHBOARD_MODULE_MODEL && $USER_PRIVILEGES_MODEL->hasModulePermission($DASHBOARD_MODULE_MODEL->getId())}
				<a class="mk-dash-nav-item{if $_dashViewActive} mk-dash-nav-item--active{/if}" href="index.php" title="{vtranslate('LBL_DASHBOARD',$MODULE)}">
					<span class="mk-dash-nav-ic" aria-hidden="true">{include file="dashboards/DashboardSidebarSvgIcon.tpl"|@vtemplate_path:'Vtiger' ICON='DASHBOARD'}</span>
					<span class="mk-dash-nav-label">{vtranslate('LBL_DASHBOARD',$MODULE)}</span>
				</a>
			{/if}

			{foreach item=APP_NAME from=$MK_SIDEBAR_APPS}
				{if !isset($APP_GROUPED_MENU[$APP_NAME]) || php7_count($APP_GROUPED_MENU[$APP_NAME]) eq 0} {continue}{/if}
				{assign var=_app_expand_initial value=(!$_dashViewActive && !$_settingsActive && $APP_NAME eq $SELECTED_MENU_CATEGORY)}
				{assign var=_app_route_active value=(!$_dashViewActive && !$_settingsActive && $APP_NAME eq $SELECTED_MENU_CATEGORY)}
				<div class="mk-dash-app-group{if $_app_expand_initial} mk-dash-app-group--open{/if}{if $_app_route_active} mk-dash-app-group--active{/if}" data-mk-app="{$APP_NAME|escape:'html'}">
					<button type="button" class="mk-dash-app-toggle" id="mk-dash-app-btn-{$APP_NAME}" aria-expanded="{if $_app_expand_initial}true{else}false{/if}" aria-controls="mk-dash-app-panel-{$APP_NAME}">
						<span class="mk-dash-app-ic" aria-hidden="true">{include file="dashboards/DashboardSidebarSvgIcon.tpl"|@vtemplate_path:'Vtiger' ICON=$APP_NAME}</span>
						<span class="mk-dash-app-label">{vtranslate("LBL_$APP_NAME",'Vtiger')}</span>
						<span class="mk-dash-app-chevron" aria-hidden="true">{include file="dashboards/DashboardSidebarSvgIcon.tpl"|@vtemplate_path:'Vtiger' ICON='CHEVRON'}</span>
					</button>
					<div class="mk-dash-app-panel" id="mk-dash-app-panel-{$APP_NAME}" role="region" aria-labelledby="mk-dash-app-btn-{$APP_NAME}">
						{* MANAGEMENT: Main Page (landing) — không có trong MenuEditor mặc định *}
						{if $APP_NAME eq 'MANAGEMENT'}
							{assign var=_mkMainPageActive value=(!$_settingsActive && $MODULE eq 'Home' && ($VIEW eq 'MainPage' || $VIEW eq 'DashBoard'))}
							<a class="mk-dash-mod-link{if $_mkMainPageActive} mk-dash-mod-link--active{/if}" href="index.php?module=Home&amp;view=MainPage&amp;app=MANAGEMENT">
								<span class="mk-dash-mod-label">{vtranslate('LBL_MAIN_PAGE','Home')}</span>
							</a>
							{* MANAGEMENT: Trung tâm Cảnh báo / Thông báo *}
							{assign var=_mkNoticeActive value=(!$_settingsActive && $MODULE eq 'Home' && $VIEW eq 'NoticeCenter')}
							<a class="mk-dash-mod-link{if $_mkNoticeActive} mk-dash-mod-link--active{/if}" href="index.php?module=Home&amp;view=NoticeCenter&amp;app=MANAGEMENT">
								<span class="mk-dash-mod-label">Trung tâm cảnh báo</span>
							</a>
						{/if}
						{assign var=_mkHasLeads value=false}
						{assign var=_mkHasAccounts value=false}
						{assign var=_mkHasServiceContracts value=false}
						{assign var=_mkHasActivities value=false}
						{assign var=_mkHasCalendar value=false}
						{assign var=_mkHasInvoice value=false}
						{assign var=_mkInvoiceRendered value=false}
						{assign var=_mkTuibaoGroupRendered value=false}
						{assign var=_mkHasContacts value=false}
						{* SALES: Người giới thiệu (view=Referrers của ServiceContracts) *}
						{assign var=_mkRefActive value=(!$_settingsActive && $MENU_SELECTED_MODULENAME eq 'ServiceContracts' && $MODULE eq 'ServiceContracts' && $VIEW eq 'Referrers')}
						{* SALES: Leads fallback at top when missing from MenuEditor *}
						{if $APP_NAME eq 'SALES'}
							{foreach item=_mkScanModel key=_mkScanName from=$APP_GROUPED_MENU[$APP_NAME]}
								{if $_mkScanName eq 'Leads'}{assign var=_mkHasLeads value=true}{/if}
								{if $_mkScanName eq 'Accounts'}{assign var=_mkHasAccounts value=true}{/if}
								{if $_mkScanName eq 'ServiceContracts'}{assign var=_mkHasServiceContracts value=true}{/if}
								{if $_mkScanName eq 'Invoice'}{assign var=_mkHasInvoice value=true}{/if}
							{/foreach}
							{if $_mkHasLeads eq false}
								{assign var=_mkLeadsActive value=(!$_settingsActive && $MENU_SELECTED_MODULENAME eq 'Leads')}
								<a class="mk-dash-mod-link{if $_mkLeadsActive} mk-dash-mod-link--active{/if}" href="index.php?module=Leads&amp;view=List&amp;app=SALES">
									<span class="mk-dash-mod-label">{vtranslate('Leads', 'Leads')}</span>
								</a>
								{assign var=_mkHasLeads value=true}
							{/if}
						{/if}
						{foreach item=moduleModel key=moduleName from=$APP_GROUPED_MENU[$APP_NAME]}
							{if $APP_NAME eq 'MANAGEMENT' && $moduleName eq 'Home'}{continue}{/if}
							{* MANAGEMENT: ẩn Documents + Calendar/Schedule *}
							{if $APP_NAME eq 'MANAGEMENT' && ($moduleName eq 'Documents' || $moduleName eq 'Calendar' || $moduleName eq 'Schedule')}{continue}{/if}
							{* SUPPORT: ẩn HelpDesk, Activities, SupportFAQ, Calendar/Schedule, Faq *}
							{if $APP_NAME eq 'SUPPORT' && ($moduleName eq 'HelpDesk' || $moduleName eq 'Activities' || $moduleName eq 'SupportFAQ' || $moduleName eq 'Calendar' || $moduleName eq 'Schedule' || $moduleName eq 'Faq')}{continue}{/if}
							{* SUPPORT: Accounts (KH NQ) chỉ nằm ở BÁN HÀNG → Tuibao *}
							{if $APP_NAME eq 'SUPPORT' && ($moduleName eq 'Accounts' || $moduleName eq 'ServiceContracts')}{continue}{/if}
							{if $moduleName eq 'Calendar'}{assign var=_mkHasCalendar value=true}{/if}
							{if $moduleName eq 'Leads'}{assign var=_mkHasLeads value=true}{/if}
							{if $moduleName eq 'Accounts'}{assign var=_mkHasAccounts value=true}{/if}
							{if $moduleName eq 'ServiceContracts'}{assign var=_mkHasServiceContracts value=true}{/if}
							{if $moduleName eq 'Activities'}{assign var=_mkHasActivities value=true}{/if}
							{if $moduleName eq 'Invoice'}{assign var=_mkHasInvoice value=true}{/if}
							{if $moduleName eq 'Contacts'}{assign var=_mkHasContacts value=true}{/if}
							{* Leads belongs to SALES only — hide from Marketing sidebar *}
							{if $APP_NAME eq 'MARKETING' && $moduleName eq 'Leads'}{continue}{/if}
							{if $moduleName eq 'ExtensionStore'}{continue}{/if}
							{* SALES: keep ProductsServices under Kho; hide legacy Products/Services entries *}
							{if $APP_NAME eq 'SALES' && ($moduleName eq 'Products' || $moduleName eq 'Services' || $moduleName eq 'ProductsServices')}{continue}{/if}
							{* INVENTORY: ẩn Inbound / Storage / Outbound — dùng Danh sách kho thay thế *}
							{if $APP_NAME eq 'INVENTORY' && ($moduleName eq 'GoodsReceipt' || $moduleName eq 'GoodsIssue' || $moduleName eq 'Warehouse')}{continue}{/if}
							{* SALES: Invoice is rendered right under SalesOrder — skip here *}
							{if $APP_NAME eq 'SALES' && $moduleName eq 'Invoice'}{continue}{/if}
							{* SALES: defer Tuibao until after SalesOrder + Invoice *}
							{if $APP_NAME eq 'SALES' && ($moduleName eq 'Accounts' || $moduleName eq 'ServiceContracts')}
								{continue}
							{/if}
							{if $moduleModel}
								{assign var=_mkModActive value=(!$_settingsActive && $MENU_SELECTED_MODULENAME eq $moduleName)}
								{* Quản lý vòng đời khách: tách khỏi highlight của Contacts list *}
								{if $MODULE eq 'Contacts' && $VIEW eq 'Lifecycle' && $moduleName eq 'Contacts'}
									{assign var=_mkModActive value=false}
								{/if}
								{* INVENTORY: Warehouse mgmt uses module=Warehouse but should not highlight Storage (Warehouse List) *}
								{if $MODULE eq 'Warehouse' && ($VIEW eq 'WhList' || $VIEW eq 'WhDashboard' || $VIEW eq 'WhDetail' || $VIEW eq 'WhTransfer') && $moduleName eq 'Warehouse'}
									{assign var=_mkModActive value=false}
								{/if}
								{if $MODULE eq 'HelpDesk' && ($VIEW eq 'Rules' || $VIEW eq 'RuleDetail' || $VIEW eq 'MaterialAlerts')}
									{if $moduleName eq 'HelpDesk'}{assign var=_mkModActive value=false}{/if}
									{if $moduleName eq 'Rules'}{assign var=_mkModActive value=true}{/if}
								{/if}
								{if $MODULE eq 'SupportFAQ' && $moduleName eq 'SupportFAQ'}
									{assign var=_mkModActive value=true}
								{/if}
								<a class="mk-dash-mod-link{if $_mkModActive} mk-dash-mod-link--active{/if}" href="{$moduleModel->getDefaultUrl()}&app={$APP_NAME}">
									<span class="mk-dash-mod-label">{if $moduleName eq 'Rules'}Quản Lý rule{elseif $moduleName eq 'SupportFAQ'}Cảnh báo{elseif $moduleName eq 'Accounts'}Danh sách chủ quán{elseif $moduleName eq 'Contacts'}Khách hàng{elseif $moduleName eq 'ProductsServices'}Hàng hoá{elseif $moduleName eq 'ServiceContracts'}Khách hàng nhượng quyền tiềm năng{else}{vtranslate($moduleName, $moduleName)}{/if}</span>
								</a>
								{* SALES: Quản lý vòng đời khách — ngay dưới Khách hàng *}
								{if $APP_NAME eq 'SALES' && $moduleName eq 'Contacts'}
									{assign var=_mkLifecycleActive value=(!$_settingsActive && $MODULE eq 'Contacts' && $VIEW eq 'Lifecycle')}
									<a class="mk-dash-mod-link{if $_mkLifecycleActive} mk-dash-mod-link--active{/if}" href="index.php?module=Contacts&amp;view=Lifecycle&amp;app=SALES">
										<span class="mk-dash-mod-label">Quản lý vòng đời khách</span>
									</a>
								{/if}
								{* SALES: Hóa đơn ngay dưới Đơn hàng, rồi tới Tuibao *}
								{if $APP_NAME eq 'SALES' && $moduleName eq 'SalesOrder' && $_mkInvoiceRendered eq false}
									{assign var=_mkInvoiceActive value=(!$_settingsActive && $MENU_SELECTED_MODULENAME eq 'Invoice')}
									<a class="mk-dash-mod-link{if $_mkInvoiceActive} mk-dash-mod-link--active{/if}" href="index.php?module=Invoice&amp;view=List&amp;app=SALES">
										<span class="mk-dash-mod-label">{vtranslate('Invoice', 'Invoice')}</span>
									</a>
									{assign var=_mkInvoiceRendered value=true}
									{if ($_mkHasAccounts || $_mkHasServiceContracts) && $_mkTuibaoGroupRendered eq false}
									{assign var=_mkTuibaoGroupRendered value=true}
									{assign var=_mkScActive value=(!$_settingsActive && $MENU_SELECTED_MODULENAME eq 'ServiceContracts' && !($_mkRefActive))}
										{assign var=_mkAccActive value=(!$_settingsActive && $MENU_SELECTED_MODULENAME eq 'Accounts')}
										{assign var=_mkTuibaoActive value=($_mkScActive || $_mkAccActive)}
										{assign var=_mkTuibaoOpen value=$_mkTuibaoActive}
										<div class="mk-dash-mod-group{if $_mkTuibaoOpen} mk-dash-mod-group--open{/if}{if $_mkTuibaoActive} mk-dash-mod-group--active{/if}" data-mk-mod-group="tuibao">
											<button type="button" class="mk-dash-mod-toggle" id="mk-dash-tuibao-btn-{$APP_NAME}" aria-expanded="{if $_mkTuibaoOpen}true{else}false{/if}" aria-controls="mk-dash-tuibao-panel-{$APP_NAME}">
												<span class="mk-dash-mod-label">Tuibao</span>
												<span class="mk-dash-mod-chevron" aria-hidden="true">{include file="dashboards/DashboardSidebarSvgIcon.tpl"|@vtemplate_path:'Vtiger' ICON='CHEVRON'}</span>
											</button>
											<div class="mk-dash-mod-panel" id="mk-dash-tuibao-panel-{$APP_NAME}" role="region" aria-labelledby="mk-dash-tuibao-btn-{$APP_NAME}">
												{if $_mkHasServiceContracts}
													<a class="mk-dash-mod-link mk-dash-mod-link--nested{if $_mkScActive} mk-dash-mod-link--active{/if}" href="index.php?module=ServiceContracts&amp;view=List&amp;app=SALES">
														<span class="mk-dash-mod-label">Khách hàng nhượng quyền tiềm năng</span>
													</a>
												{/if}
												{if $_mkHasAccounts}
													<a class="mk-dash-mod-link mk-dash-mod-link--nested{if $_mkAccActive} mk-dash-mod-link--active{/if}" href="index.php?module=Accounts&amp;view=List&amp;app=SALES">
														<span class="mk-dash-mod-label">Danh sách chủ quán</span>
													</a>
												{/if}
												{* Người giới thiệu — module quản lý mã hoa hồng (Tuibao) *}
												<a class="mk-dash-mod-link mk-dash-mod-link--nested{if $_mkRefActive} mk-dash-mod-link--active{/if}" href="index.php?module=ServiceContracts&amp;view=Referrers&amp;app=SALES">
													<span class="mk-dash-mod-label">Người giới thiệu</span>
												</a>
											</div>
										</div>
									{/if}
								{/if}
							{/if}
						{/foreach}

						{* SALES: Quản lý vòng đời khách — fallback khi Contacts không có trong MenuEditor *}
						{if $APP_NAME eq 'SALES' && $_mkHasContacts eq false}
							{assign var=_mkLifecycleActive value=(!$_settingsActive && $MODULE eq 'Contacts' && $VIEW eq 'Lifecycle')}
							<a class="mk-dash-mod-link{if $_mkLifecycleActive} mk-dash-mod-link--active{/if}" href="index.php?module=Contacts&amp;view=Lifecycle&amp;app=SALES">
								<span class="mk-dash-mod-label">Quản lý vòng đời khách</span>
							</a>
						{/if}

						{* SALES: Invoice fallback if SalesOrder missing (not yet placed under it) *}
						{if $APP_NAME eq 'SALES' && $_mkInvoiceRendered eq false}
							{assign var=_mkInvoiceActive value=(!$_settingsActive && $MENU_SELECTED_MODULENAME eq 'Invoice')}
							<a class="mk-dash-mod-link{if $_mkInvoiceActive} mk-dash-mod-link--active{/if}" href="index.php?module=Invoice&amp;view=List&amp;app=SALES">
								<span class="mk-dash-mod-label">{vtranslate('Invoice', 'Invoice')}</span>
							</a>
							{assign var=_mkInvoiceRendered value=true}
						{/if}

						{* SALES: Tuibao group fallback if not yet rendered under SalesOrder *}
						{if $APP_NAME eq 'SALES' && $_mkTuibaoGroupRendered eq false && ($_mkHasAccounts || $_mkHasServiceContracts)}
							{assign var=_mkScActive value=(!$_settingsActive && $MENU_SELECTED_MODULENAME eq 'ServiceContracts' && !($_mkRefActive))}
							{assign var=_mkAccActive value=(!$_settingsActive && $MENU_SELECTED_MODULENAME eq 'Accounts')}
							{assign var=_mkTuibaoActive value=($_mkScActive || $_mkAccActive || $_mkRefActive)}
							<div class="mk-dash-mod-group{if $_mkTuibaoActive} mk-dash-mod-group--open mk-dash-mod-group--active{/if}" data-mk-mod-group="tuibao">
								<button type="button" class="mk-dash-mod-toggle" id="mk-dash-tuibao-btn-{$APP_NAME}-fb" aria-expanded="{if $_mkTuibaoActive}true{else}false{/if}" aria-controls="mk-dash-tuibao-panel-{$APP_NAME}-fb">
									<span class="mk-dash-mod-label">Tuibao</span>
									<span class="mk-dash-mod-chevron" aria-hidden="true">{include file="dashboards/DashboardSidebarSvgIcon.tpl"|@vtemplate_path:'Vtiger' ICON='CHEVRON'}</span>
								</button>
								<div class="mk-dash-mod-panel" id="mk-dash-tuibao-panel-{$APP_NAME}-fb" role="region">
									{if $_mkHasServiceContracts}
										<a class="mk-dash-mod-link mk-dash-mod-link--nested{if $_mkScActive} mk-dash-mod-link--active{/if}" href="index.php?module=ServiceContracts&amp;view=List&amp;app=SALES">
											<span class="mk-dash-mod-label">Khách hàng nhượng quyền tiềm năng</span>
										</a>
									{/if}
								{if $_mkHasAccounts}
									<a class="mk-dash-mod-link mk-dash-mod-link--nested{if $_mkAccActive} mk-dash-mod-link--active{/if}" href="index.php?module=Accounts&amp;view=List&amp;app=SALES">
										<span class="mk-dash-mod-label">Danh sách chủ quán</span>
									</a>
								{/if}
								{* Người giới thiệu — module quản lý mã hoa hồng (Tuibao) *}
								<a class="mk-dash-mod-link mk-dash-mod-link--nested{if $_mkRefActive} mk-dash-mod-link--active{/if}" href="index.php?module=ServiceContracts&amp;view=Referrers&amp;app=SALES">
									<span class="mk-dash-mod-label">Người giới thiệu</span>
								</a>
							</div>
						</div>
					{/if}

						{* MANAGEMENT Calendar / SUPPORT Activities — đã ẩn theo yêu cầu, không fallback *}

						{* INVENTORY: Mua hàng (list/tạo/chi tiết) + NCC + Kho + Hàng hoá *}
						{if $APP_NAME eq 'INVENTORY'}
							{assign var=_mkInboundActive value=(!$_settingsActive && $MODULE eq 'Warehouse' && ($VIEW eq 'PurchaseHistory' || $VIEW eq 'PurchaseCreate' || $VIEW eq 'PurchaseDetail'))}
							<a class="mk-dash-mod-link{if $_mkInboundActive} mk-dash-mod-link--active{/if}" href="index.php?module=Warehouse&amp;view=PurchaseHistory&amp;app=INVENTORY">
								<span class="mk-dash-mod-label">Mua hàng</span>
							</a>
							{assign var=_mkVendorsActive value=(!$_settingsActive && (($MODULE eq 'Vendors') || ($MODULE eq 'Warehouse' && $VIEW eq 'VendorList')))}
							<a class="mk-dash-mod-link{if $_mkVendorsActive} mk-dash-mod-link--active{/if}" href="index.php?module=Warehouse&amp;view=VendorList&amp;app=INVENTORY">
								<span class="mk-dash-mod-label">Danh mục nhà cung cấp</span>
							</a>
							{assign var=_mkWhListActive value=(!$_settingsActive && $MODULE eq 'Warehouse' && ($VIEW eq 'WhList' || $VIEW eq 'WhDetail' || $VIEW eq 'WhDashboard' || $VIEW eq 'WhTransfer'))}
							<a class="mk-dash-mod-link{if $_mkWhListActive} mk-dash-mod-link--active{/if}" href="index.php?module=Warehouse&amp;view=WhList&amp;app=INVENTORY">
								<span class="mk-dash-mod-label">{vtranslate('LBL_WH_LIST','Warehouse')}</span>
							</a>
							{assign var=_mkPsActive value=(!$_settingsActive && $MODULE eq 'ProductsServices')}
							<a class="mk-dash-mod-link{if $_mkPsActive} mk-dash-mod-link--active{/if}" href="index.php?module=ProductsServices&amp;view=List&amp;app=INVENTORY">
								<span class="mk-dash-mod-label">Hàng hoá</span>
							</a>
						{/if}
					</div>
				</div>
			{/foreach}

			<a class="mk-dash-nav-item{if $_settingsActive} mk-dash-nav-item--active{/if}" href="index.php?module=Vtiger&amp;parent=Settings&amp;view=Index" title="{vtranslate('LBL_SETTINGS','Vtiger')}">
				<span class="mk-dash-nav-ic" aria-hidden="true">{include file="dashboards/DashboardSidebarSvgIcon.tpl"|@vtemplate_path:'Vtiger' ICON='SETTINGS'}</span>
				<span class="mk-dash-nav-label">{vtranslate('LBL_SETTINGS','Vtiger')}</span>
			</a>
			{if $_settingsActive}
				{include file="partials/SettingsSidebarSubmenu.tpl"|@vtemplate_path:'Settings:Vtiger'}
			{/if}
			</div>
		</nav>
	</div>

	<div class="mk-dash-sidebar-footer">
			<div class="mk-dash-sidebar-user">
				{if $_userPhoto neq ''}
					<img class="mk-dash-user-avatar mk-dash-user-avatar--img" src="{$_userPhoto|@escape:'html'}" width="40" height="40" alt="" />
				{else}
					<span class="mk-dash-user-avatar mk-dash-user-avatar--fallback" aria-hidden="true">{$_userInitial|upper|escape:'html'}</span>
				{/if}
				<div class="mk-dash-user-meta">
					<div class="mk-dash-user-name textOverflowEllipsis">{decode_html($USER_MODEL->get('first_name'))} {decode_html($USER_MODEL->get('last_name'))}</div>
					{if $_roleName neq ''}
						<div class="mk-dash-user-role textOverflowEllipsis">{decode_html($_roleName)}</div>
					{/if}
				</div>
			</div>
			<a class="mk-dash-sidebar-logout" href="index.php?module=Users&amp;action=Logout" title="{vtranslate('LBL_SIGN_OUT','Vtiger')}" aria-label="{vtranslate('LBL_SIGN_OUT','Vtiger')}">
				<span class="fa fa-sign-out" aria-hidden="true"></span>
			</a>
		</div>
</aside>
{/strip}
