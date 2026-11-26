{*+***********************************************************************************
 * Settings → Cài đặt khác → Báo cáo Google Sheet
 * Danh mục báo cáo render server-side (SheetReportRegistry), JS xử lý save/test/push.
 *************************************************************************************}
<div class="detailViewContainer nk-sheetrep" id="NkSheetReports">

	<div class="nk-sheetrep__hero">
		<div class="nk-sheetrep__hero-main">
			<p class="nk-sheetrep__eyebrow">{vtranslate('LBL_OTHER_SETTINGS', $QUALIFIED_MODULE)}</p>
			<h1 class="nk-sheetrep__title">{vtranslate('LBL_NK_SHEET_REPORTS', $QUALIFIED_MODULE)}</h1>
			<p class="nk-sheetrep__desc">{vtranslate('LBL_NK_SHEET_REPORTS_DESC', $QUALIFIED_MODULE)}</p>
		</div>
		<div class="nk-sheetrep__sa">
			<span class="nk-sheetrep__sa-label">{vtranslate('LBL_NK_SHEET_REPORTS_SA', $QUALIFIED_MODULE)}</span>
			{if $SHEET_REPORT_SA.configured}
				<code class="nk-sheetrep__sa-email">{$SHEET_REPORT_SA.email|escape:'html'}</code>
				<p class="nk-sheetrep__sa-hint">{vtranslate('LBL_NK_SHEET_REPORTS_SA_HINT', $QUALIFIED_MODULE)}</p>
			{else}
				<span class="nk-sheetrep__sa-missing">{vtranslate('LBL_NK_SHEET_REPORTS_SA_MISSING', $QUALIFIED_MODULE)}</span>
			{/if}
		</div>
	</div>

	{foreach from=$SHEET_REPORTS item=REP name=repLoop}
	<section class="nk-sheetrep__card" data-code="{$REP.code|escape:'html'}">
		<header class="nk-sheetrep__card-head">
			<div class="nk-sheetrep__card-head-main">
				<span class="nk-sheetrep__card-icon"><i class="fa {$REP.icon|escape:'html'}"></i></span>
				<div>
					<h2 class="nk-sheetrep__card-title">{$REP.label|escape:'html'}</h2>
					<p class="nk-sheetrep__card-desc">{$REP.desc|escape:'html'}</p>
				</div>
			</div>
			<div class="nk-sheetrep__card-badges">
				{if $REP.configured}
					<span class="nk-sheetrep__badge nk-sheetrep__badge--ok">{vtranslate('LBL_NK_SHEET_REPORTS_CONFIGURED', $QUALIFIED_MODULE)}</span>
				{else}
					<span class="nk-sheetrep__badge nk-sheetrep__badge--muted">{vtranslate('LBL_NK_SHEET_REPORTS_NOT_CONFIGURED', $QUALIFIED_MODULE)}</span>
				{/if}
				{if $REP.last_push_at}
					<span class="nk-sheetrep__badge nk-sheetrep__badge--info">{vtranslate('LBL_NK_SHEET_REPORTS_LAST_PUSH', $QUALIFIED_MODULE)}: {$REP.last_push_at|escape:'html'}</span>
				{/if}
			</div>
		</header>

		<form class="nk-sheetrep__form" data-code="{$REP.code|escape:'html'}">
			<input type="hidden" name="code" value="{$REP.code|escape:'html'}" />
			<div class="nk-sheetrep__grid">
				<label class="nk-sheetrep__field nk-sheetrep__field--wide">
					<span class="nk-sheetrep__field-label">{vtranslate('LBL_NK_SHEET_REPORTS_SHEET_ID', $QUALIFIED_MODULE)}</span>
					<input type="text" name="spreadsheet_id" class="nk-sheetrep__input"
						value="{$REP.spreadsheet_id|escape:'html'}"
						placeholder="https://docs.google.com/spreadsheets/d/.../edit" autocomplete="off" />
					<em class="nk-sheetrep__field-hint">{vtranslate('LBL_NK_SHEET_REPORTS_SHEET_ID_HINT', $QUALIFIED_MODULE)}</em>
				</label>

				<label class="nk-sheetrep__field">
					<span class="nk-sheetrep__field-label">{vtranslate('LBL_NK_SHEET_REPORTS_TAB_PATTERN', $QUALIFIED_MODULE)}</span>
					<input type="text" name="tab_pattern" class="nk-sheetrep__input"
						value="{$REP.tab_pattern_cfg|escape:'html'}"
						placeholder="{$REP.tab_pattern|escape:'html'}" autocomplete="off" />
					<em class="nk-sheetrep__field-hint">{vtranslate('LBL_NK_SHEET_REPORTS_TAB_PATTERN_HINT', $QUALIFIED_MODULE)}</em>
				</label>

				<label class="nk-sheetrep__field">
					<span class="nk-sheetrep__field-label">{vtranslate('LBL_NK_SHEET_REPORTS_DATE_FROM', $QUALIFIED_MODULE)}</span>
					<input type="date" name="date_from" class="nk-sheetrep__input"
						value="{$REP.date_from|escape:'html'}" autocomplete="off" />
					<em class="nk-sheetrep__field-hint">{vtranslate('LBL_NK_SHEET_REPORTS_DATE_HINT', $QUALIFIED_MODULE)}</em>
				</label>

				<label class="nk-sheetrep__field">
					<span class="nk-sheetrep__field-label">{vtranslate('LBL_NK_SHEET_REPORTS_DATE_TO', $QUALIFIED_MODULE)}</span>
					<input type="date" name="date_to" class="nk-sheetrep__input"
						value="{$REP.date_to|escape:'html'}" autocomplete="off" />
					<em class="nk-sheetrep__field-hint">{vtranslate('LBL_NK_SHEET_REPORTS_DATE_HINT', $QUALIFIED_MODULE)}</em>
				</label>

				<label class="nk-sheetrep__field nk-sheetrep__field--check">
					<span class="nk-sheetrep__field-label">{vtranslate('LBL_NK_SHEET_REPORTS_ENABLED', $QUALIFIED_MODULE)}</span>
					<span class="nk-sheetrep__switch">
						<input type="checkbox" name="enabled" {if $REP.enabled}checked="checked"{/if} />
						<span class="nk-sheetrep__switch-track"></span>
					</span>
				</label>
			</div>

			{if $REP.needs_warehouse && $SHEET_REPORT_WAREHOUSES|@count gt 0}
			<label class="nk-sheetrep__field nk-sheetrep__field--wide">
				<span class="nk-sheetrep__field-label">{vtranslate('LBL_NK_SHEET_REPORTS_TEST_WH', $QUALIFIED_MODULE)}</span>
				<select name="whId" class="nk-sheetrep__input nk-sheetrep__select">
					{foreach from=$SHEET_REPORT_WAREHOUSES item=WH name=whLoop}
						<option value="{$WH.id|escape:'html'}">{$WH.name|escape:'html'}</option>
					{/foreach}
				</select>
				<em class="nk-sheetrep__field-hint">{vtranslate('LBL_NK_SHEET_REPORTS_TEST_WH_HINT', $QUALIFIED_MODULE)}</em>
			</label>
			{/if}

			<div class="nk-sheetrep__actions">
				<button type="submit" class="nk-sheetrep__btn nk-sheetrep__btn--primary">{vtranslate('LBL_NK_SHEET_REPORTS_SAVE', $QUALIFIED_MODULE)}</button>
				<button type="button" class="nk-sheetrep__btn" data-act="test">{vtranslate('LBL_NK_SHEET_REPORTS_TEST', $QUALIFIED_MODULE)}</button>
				<button type="button" class="nk-sheetrep__btn" data-act="push">{vtranslate('LBL_NK_SHEET_REPORTS_PUSH', $QUALIFIED_MODULE)}</button>
			</div>

			<div class="nk-sheetrep__msg" data-role="msg" hidden></div>
		</form>

		{if $REP.last_result}
			<p class="nk-sheetrep__last">{vtranslate('LBL_NK_SHEET_REPORTS_LAST_RESULT', $QUALIFIED_MODULE)}: {$REP.last_result|escape:'html'}</p>
		{/if}
		{if $REP.last_error}
			<p class="nk-sheetrep__last nk-sheetrep__last--err">{vtranslate('LBL_NK_SHEET_REPORTS_LAST_ERROR', $QUALIFIED_MODULE)}: {$REP.last_error|escape:'html'}</p>
		{/if}
	</section>
	{/foreach}

</div>
