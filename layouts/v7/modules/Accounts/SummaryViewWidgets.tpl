{*+**********************************************************************************
* Accounts (Danh sách chủ quán) SummaryViewWidgets.
* Hiển thị theo 3 lane giống "Chi tiết Khách hàng" (Contacts):
*   Tổng quan | Tài chính & Công nợ | Ghi cuộc gọi
*************************************************************************************}

{strip}
	{foreach item=DETAIL_VIEW_WIDGET from=$DETAILVIEW_LINKS['DETAILVIEWWIDGET']}
		{if ($DETAIL_VIEW_WIDGET->getLabel() eq 'Documents') }
			{assign var=DOCUMENT_WIDGET_MODEL value=$DETAIL_VIEW_WIDGET}
		{elseif ($DETAIL_VIEW_WIDGET->getLabel() eq 'LBL_UPDATES')}
			{assign var=UPDATES_WIDGET_MODEL value=$DETAIL_VIEW_WIDGET}
		{/if}
	{/foreach}

{if !empty($MK_ACCOUNTS_MODERN_UI) || (isset($SELECTED_MENU_CATEGORY) && ($SELECTED_MENU_CATEGORY eq 'SALES' || $SELECTED_MENU_CATEGORY eq 'MARKETING' || $SELECTED_MENU_CATEGORY eq 'SUPPORT')) || (isset($smarty.get.app) && ($smarty.get.app eq 'SALES' || $smarty.get.app eq 'MARKETING' || $smarty.get.app eq 'SUPPORT'))}
	<div class="mk-acc-summary-wrap mk-acc-summary-wrap--v2" data-mk-acc-detail="1">
		<nav class="mk-acc-lane-tabs" role="tablist" aria-label="Phân khu chủ quán">
			<button type="button" class="mk-acc-lane-tabs__btn is-active" data-mk-acc-lane="overview" role="tab" aria-selected="true">Tổng quan</button>
			<button type="button" class="mk-acc-lane-tabs__btn" data-mk-acc-lane="finance" role="tab" aria-selected="false">Tài chính &amp; Công nợ</button>
		</nav>

		<div class="mk-acc-lanes" data-mk-acc-lane-root="1" data-active-lane="overview">

			{* ============ LANE 1 — Tổng quan ============ *}
			<div class="mk-acc-lane mk-acc-lane--overview" data-mk-lane="overview">
				<section class="mk-acc-detail-card mk-acc-detail-card--info" id="mk-acc-section-info" aria-labelledby="mk-acc-info-title">
					<div class="mk-acc-detail-card__head">
						<h2 id="mk-acc-info-title" class="mk-acc-detail-card__title">
							<span class="mk-acc-detail-card__title-ic" aria-hidden="true">{include file="partials/AccountsDetailSvgIcon.tpl"|@vtemplate_path:$MODULE ICON='INFO'}</span>
							Thông tin chủ quán
						</h2>
					</div>
					<div class="mk-acc-info-grid" data-mk-acc-info="1">
						{assign var=MK_INFO_FIELDS value=$MK_ACCOUNT_INFO_FIELDS|default:[]}
						{assign var=MK_INFO_HAS_VALUE value=false}
						{foreach from=$MK_INFO_FIELDS item=INFO_FIELD}
							{assign var=MK_INFO_VAL value=$INFO_FIELD.value|trim}
							{if $MK_INFO_VAL neq '' && $MK_INFO_VAL|lower neq 'null' && $MK_INFO_VAL neq '-' && $MK_INFO_VAL neq '--'}
								{assign var=MK_INFO_HAS_VALUE value=true}
								{assign var=MK_INFO_WIDE value=false}
								{if $INFO_FIELD.label eq 'Tên chủ quán' || $INFO_FIELD.label eq 'Địa chỉ' || $INFO_FIELD.label eq 'Địa chỉ cửa hàng' || $INFO_FIELD.label eq 'Tag' || $INFO_FIELD.label eq 'Ghi chú kinh doanh' || $INFO_FIELD.label eq 'Ghi chú' || $INFO_FIELD.label eq 'Hành động tiếp theo'}
									{assign var=MK_INFO_WIDE value=true}
								{/if}
								<div class="mk-acc-info-grid__item{if $MK_INFO_WIDE} is-wide{/if}">
									<span class="mk-acc-info-grid__label">{$INFO_FIELD.label|escape}</span>
									<span class="mk-acc-info-grid__value">{$MK_INFO_VAL|escape}</span>
								</div>
							{/if}
						{/foreach}
						{if !$MK_INFO_HAS_VALUE}
							<p class="mk-acc-purchase__empty">Chưa có thông tin hiển thị.</p>
						{/if}
					</div>
				</section>

				<div class="mk-acc-lane__grid">
					<section class="mk-acc-detail-card mk-acc-detail-card--key mk-acc-detail-grid__key" aria-labelledby="mk-acc-detail-keyfields-title">
						<div class="mk-acc-detail-card__head">
							<h2 id="mk-acc-detail-keyfields-title" class="mk-acc-detail-card__title">
								{vtranslate('LBL_KEY_FIELDS', $MODULE_NAME)}
							</h2>
						</div>
						<div class="summaryView mk-acc-detail-summaryView">
							<div class="summaryViewFields mk-acc-detail-kv-wrap">
								{$MODULE_SUMMARY}
							</div>
						</div>
					</section>

					<section class="mk-acc-detail-card mk-acc-detail-card--activities mk-acc-detail-grid__activities" aria-labelledby="mk-acc-detail-activities-title">
						<div class="mk-acc-detail-card__head mk-acc-detail-card__head--activities">
							<h2 id="mk-acc-detail-activities-title" class="mk-acc-detail-card__title">
								<span class="mk-acc-detail-card__title-ic" aria-hidden="true">{include file="partials/AccountsDetailSvgIcon.tpl"|@vtemplate_path:$MODULE ICON='CALENDAR'}</span>
								{vtranslate('LBL_ACTIVITIES', 'Vtiger')}
							</h2>
						</div>
						<div id="relatedActivities" class="mk-acc-detail-related-activities">
							{$RELATED_ACTIVITIES}
						</div>
					</section>
				</div>

				{if $DOCUMENT_WIDGET_MODEL}
				<section class="mk-acc-detail-card mk-acc-detail-card--documents mk-acc-detail-grid__documents" aria-labelledby="mk-acc-detail-documents-title">
					<div class="summaryWidgetContainer mk-acc-detail-widget-host">
						<div class="widgetContainer_documents" data-url="{$DOCUMENT_WIDGET_MODEL->getUrl()}" data-name="{$DOCUMENT_WIDGET_MODEL->getLabel()}">
							<div class="widget_header clearfix mk-acc-detail-card__head mk-acc-detail-documents__head">
								<input type="hidden" name="relatedModule" value="{$DOCUMENT_WIDGET_MODEL->get('linkName')}" />
								<span class="toggleButton pull-left"><i class="fa fa-angle-down"></i>&nbsp;&nbsp;</span>
								<h2 id="mk-acc-detail-documents-title" class="mk-acc-detail-card__title display-inline-block pull-left">
									<span class="mk-acc-detail-card__title-ic" aria-hidden="true">{include file="partials/AccountsDetailSvgIcon.tpl"|@vtemplate_path:$MODULE ICON='FOLDER'}</span>
									{vtranslate($DOCUMENT_WIDGET_MODEL->getLabel(),$MODULE_NAME)}
								</h2>

								{if $DOCUMENT_WIDGET_MODEL->get('action')}
									{assign var=PARENT_ID value=$RECORD->getId()}
									<div class="pull-right">
										<div class="dropdown">
											<button type="button" class="btn btn-default dropdown-toggle mk-acc-detail-btn mk-acc-detail-btn--ghost" data-toggle="dropdown">
												<span class="fa fa-plus" title="{vtranslate('LBL_NEW_DOCUMENT', $MODULE_NAME)}"></span>&nbsp;{vtranslate('LBL_NEW_DOCUMENT', 'Documents')}&nbsp; <span class="caret"></span>
											</button>
											<ul class="dropdown-menu">
												<li class="dropdown-header"><i class="fa fa-upload"></i> {vtranslate('LBL_FILE_UPLOAD', $MODULE_NAME)}</li>
												<li id="VtigerAction">
													<a href="javascript:Documents_Index_Js.uploadTo('Vtiger',{$PARENT_ID},'{$MODULE_NAME}')">
														<img style="margin-top: -3px;margin-right: 4%;" title="Vtiger" alt="Vtiger" src="layouts/v7/skins//images/Vtiger.png">
														{vtranslate('LBL_TO_SERVICE', 'Documents', {vtranslate('LBL_VTIGER', 'Documents')})}
													</a>
												</li>
												<li class="dropdown-header"><i class="fa fa-link"></i> {vtranslate('LBL_LINK_EXTERNAL_DOCUMENT', 'Documents')}</li>
												<li id="shareDocument"><a href="javascript:Documents_Index_Js.createDocument('E',{$PARENT_ID},'{$MODULE_NAME}')">&nbsp;<i class="fa fa-external-link"></i>&nbsp;&nbsp; {vtranslate('LBL_FROM_SERVICE', 'Documents', {vtranslate('LBL_FILE_URL', 'Documents')})}</a></li>
												<li role="separator" class="divider"></li>
												<li id="createDocument"><a href="javascript:Documents_Index_Js.createDocument('W',{$PARENT_ID},'{$MODULE_NAME}')"><i class="fa fa-file-text"></i> {vtranslate('LBL_CREATE_NEW', $MODULE_NAME, {vtranslate('SINGLE_Documents', 'Documents')})}</a></li>
											</ul>
										</div>
									</div>
								{/if}
							</div>
							<div class="widget_contents mk-acc-detail-documents__body">
							</div>
						</div>
					</div>
				</section>
				{/if}
			</div>

			{* ============ LANE 2 — Tài chính & Công nợ ============ *}
			<div class="mk-acc-lane mk-acc-lane--finance is-off" data-mk-lane="finance">
				<section class="mk-acc-detail-card mk-acc-detail-card--finance" id="mk-acc-section-finance" aria-labelledby="mk-acc-finance-title">
					<div class="mk-acc-detail-card__head">
						<h2 id="mk-acc-finance-title" class="mk-acc-detail-card__title">Tài chính &amp; Công nợ</h2>
					</div>

					<div class="mk-acc-finance-toolbar" data-mk-finance-toolbar="1">
						<button type="button" class="btn mk-acc-finance-toolbar__btn mk-acc-finance-toolbar__btn--primary" data-mk-finance-action="discount" id="mk-acc-finance-btn-discount">
							Chiết khấu thanh toán
						</button>
						<button type="button" class="btn mk-acc-finance-toolbar__btn mk-acc-finance-toolbar__btn--ghost" data-mk-finance-action="adjust" id="mk-acc-finance-btn-adjust">
							Điều chỉnh nợ
						</button>
					</div>

					<div class="mk-acc-finance-summary" data-mk-finance-summary="1">
						<p class="mk-acc-purchase__empty">Đang tải thông tin công nợ…</p>
					</div>

					<div class="mk-acc-finance-orders" data-mk-finance-orders="1"></div>

					<div class="mk-acc-finance-adjustments" data-mk-finance-adjustments="1"></div>
				</section>
			</div>
		</div>
	</div>
{else}
	<div class="left-block col-lg-4">
		<div class="summaryView">
			<div class="summaryViewHeader">
				<h4 class="display-inline-block">{vtranslate('LBL_KEY_FIELDS', $MODULE_NAME)}</h4>
			</div>
			<div class="summaryViewFields">
				{$MODULE_SUMMARY}
			</div>
		</div>
		{if $DOCUMENT_WIDGET_MODEL}
			<div class="summaryWidgetContainer">
				<div class="widgetContainer_documents" data-url="{$DOCUMENT_WIDGET_MODEL->getUrl()}" data-name="{$DOCUMENT_WIDGET_MODEL->getLabel()}">
					<div class="widget_header clearfix">
						<input type="hidden" name="relatedModule" value="{$DOCUMENT_WIDGET_MODEL->get('linkName')}" />
						<span class="toggleButton pull-left"><i class="fa fa-angle-down"></i>&nbsp;&nbsp;</span>
						<h4 class="display-inline-block pull-left">{vtranslate($DOCUMENT_WIDGET_MODEL->getLabel(),$MODULE_NAME)}</h4>

						{if $DOCUMENT_WIDGET_MODEL->get('action')}
							{assign var=PARENT_ID value=$RECORD->getId()}
							<div class="pull-right">
								<div class="dropdown">
									<button type="button" class="btn btn-default dropdown-toggle" data-toggle="dropdown">
										<span class="fa fa-plus" title="{vtranslate('LBL_NEW_DOCUMENT', $MODULE_NAME)}"></span>&nbsp;{vtranslate('LBL_NEW_DOCUMENT', 'Documents')}&nbsp; <span class="caret"></span>
									</button>
									<ul class="dropdown-menu">
										<li class="dropdown-header"><i class="fa fa-upload"></i> {vtranslate('LBL_FILE_UPLOAD', $MODULE_NAME)}</li>
										<li id="VtigerAction">
											<a href="javascript:Documents_Index_Js.uploadTo('Vtiger',{$PARENT_ID},'{$MODULE_NAME}')">
												<img style="margin-top: -3px;margin-right: 4%;" title="Vtiger" alt="Vtiger" src="layouts/v7/skins//images/Vtiger.png">
												{vtranslate('LBL_TO_SERVICE', 'Documents', {vtranslate('LBL_VTIGER', 'Documents')})}
											</a>
										</li>
										<li class="dropdown-header"><i class="fa fa-link"></i> {vtranslate('LBL_LINK_EXTERNAL_DOCUMENT', 'Documents')}</li>
										<li id="shareDocument"><a href="javascript:Documents_Index_Js.createDocument('E',{$PARENT_ID},'{$MODULE_NAME}')">&nbsp;<i class="fa fa-external-link"></i>&nbsp;&nbsp; {vtranslate('LBL_FROM_SERVICE', 'Documents', {vtranslate('LBL_FILE_URL', 'Documents')})}</a></li>
										<li role="separator" class="divider"></li>
										<li id="createDocument"><a href="javascript:Documents_Index_Js.createDocument('W',{$PARENT_ID},'{$MODULE_NAME}')"><i class="fa fa-file-text"></i> {vtranslate('LBL_CREATE_NEW', $MODULE_NAME, {vtranslate('SINGLE_Documents', 'Documents')})}</a></li>
									</ul>
								</div>
							</div>
						{/if}
					</div>
					<div class="widget_contents">
					</div>
				</div>
			</div>
		{/if}
	</div>

	<div class="middle-block col-lg-8">
		<div id="relatedActivities">
			{$RELATED_ACTIVITIES}
		</div>
	</div>
{/if}
{/strip}
