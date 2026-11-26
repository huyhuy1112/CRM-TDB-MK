{* Settings → Tích hợp hệ thống *}
{strip}
<div class="detailViewContainer nk-integ" id="NkSystemIntegrations">
	<p class="nk-integ__intro">{vtranslate('LBL_NK_SYSTEM_INTEGRATIONS_DESC', $QUALIFIED_MODULE)}</p>

	<div class="nk-integ__top-actions">
		<a class="nk-integ__apidocs-link" href="index.php?module=Vtiger&amp;parent=Settings&amp;view=ApiDocs">
			<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 19.5A2.5 2.5 0 016.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 014 19.5v-15A2.5 2.5 0 016.5 2z"/></svg>
			<span>{vtranslate('LBL_NK_API_DOCS', $QUALIFIED_MODULE)}</span>
		</a>
	</div>

	<div class="nk-integ__list">
		{foreach from=$CONNECTIONS item=CONN name=connLoop}
			<article class="nk-integ-card nk-integ-card--{$CONN.code|escape:'html'}" data-code="{$CONN.code|escape:'html'}" data-status="{$CONN.status|escape:'html'}" style="--nk-integ-delay: {$smarty.foreach.connLoop.iteration * 60}ms">
				<header class="nk-integ-card__head">
					<div class="nk-integ-card__brand">
						<span class="nk-integ-card__icon" aria-hidden="true">
							{assign var=ICON value=$CONN.icon|default:$CONN.code}
							<img src="layouts/v7/modules/Settings/Vtiger/resources/logos/{$ICON|escape:'url'}.svg" width="24" height="24" alt="" loading="lazy" />
						</span>
						<div class="nk-integ-card__titles">
							<h2 class="nk-integ-card__name">{$CONN.label|escape:'html'}</h2>
							<p class="nk-integ-card__desc">{$CONN.description|escape:'html'}</p>
						</div>
					</div>
					<span class="nk-integ-badge nk-integ-badge--{$CONN.status|escape:'html'}" data-role="status">
						<span class="nk-integ-badge__dot" aria-hidden="true"></span>
						<span class="nk-integ-badge__text">{$CONN.status_label|escape:'html'}</span>
					</span>
				</header>

				{if $CONN.hint}
					<div class="nk-integ-callout">
						<svg class="nk-integ-callout__ic" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4M12 8h.01"/></svg>
						<p>{$CONN.hint|escape:'html'}</p>
					</div>
				{/if}

				<form class="nk-integ-form" data-code="{$CONN.code|escape:'html'}" autocomplete="off">
					<div class="nk-integ-toolbar">
						<label class="nk-integ-toggle">
							<input type="checkbox" name="enabled" value="1" class="nk-integ-toggle__input" {if $CONN.enabled}checked{/if} />
							<span class="nk-integ-toggle__track" aria-hidden="true"><span class="nk-integ-toggle__thumb"></span></span>
							<span class="nk-integ-toggle__label">{vtranslate('LBL_NK_INTEG_ENABLED', $QUALIFIED_MODULE)}</span>
						</label>
					</div>

					{if $CONN.code eq 'google_sheet'}
						<div class="nk-integ-fields nk-integ-fields--2col">
							<label class="nk-integ-field nk-integ-field--wide">
								<span>Tổng quan nguồn</span>
								<input type="text" readonly data-role="gs-summary" value="{if isset($CONN.extra.sources_summary)}{$CONN.extra.sources_summary|escape:'html'}{else}—{/if}" />
								<em class="nk-integ-field__hint">Danh sách bên dưới dùng để kiểm tra từng sheet trước khi chạy thực tế. Thêm nguồn mới / map cột: Leads → Google Sheet hoặc JSON nâng cao.</em>
							</label>
							<label class="nk-integ-field">
								<span>{vtranslate('LBL_NK_INTEG_SHEET_RANGE', $QUALIFIED_MODULE)} (nguồn đầu)</span>
								<input type="text" name="sheet_range" value="{$CONN.extra.sheet_range|escape:'html'}" placeholder="Sheet1" autocomplete="off" />
							</label>
							<label class="nk-integ-field nk-integ-field--wide">
								<span>{vtranslate('LBL_NK_INTEG_SHEET_URL', $QUALIFIED_MODULE)} (nguồn đầu / legacy)</span>
								<input type="text" name="spreadsheet_id" value="{$CONN.extra.spreadsheet_id|escape:'html'}" placeholder="https://docs.google.com/spreadsheets/d/.../edit" autocomplete="off" />
							</label>
						</div>

						{if $CONN.credentials_configured}
							<div class="nk-integ-chip" data-role="sa-chip">
								<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M20 6L9 17l-5-5"/></svg>
								<span>{vtranslate('LBL_NK_INTEG_CONFIGURED', $QUALIFIED_MODULE)}{if $CONN.extra.service_account_email}: {$CONN.extra.service_account_email|escape:'html'}{/if}</span>
							</div>
						{else}
							<div class="nk-integ-callout nk-integ-callout--warn">
								<svg class="nk-integ-callout__ic" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4M12 8h.01"/></svg>
								<p>Chưa có Service Account JSON — mọi test sẽ báo lỗi cấu hình. Dán JSON ở mục Nâng cao rồi Lưu trước khi test sheet.</p>
							</div>
						{/if}

						<div class="nk-integ-gs-sources" data-role="gs-sources">
							<div class="nk-integ-gs-sources__head">
								<strong>Nguồn Google Sheet</strong>
								<button type="button" class="mk-settings-btn mk-settings-btn--outline nk-integ-gs-test-all" data-code="google_sheet">
									<span class="nk-integ-btn__label">Test tất cả</span>
								</button>
							</div>
							{if isset($CONN.extra.sources_ui) && $CONN.extra.sources_ui|@count gt 0}
								<ul class="nk-integ-gs-list" data-role="gs-list">
									{foreach from=$CONN.extra.sources_ui item=SRC}
										<li class="nk-integ-gs-item nk-integ-gs-item--{$SRC.status|escape:'html'}" data-source-id="{$SRC.id|escape:'html'}">
											<div class="nk-integ-gs-item__main">
												<div class="nk-integ-gs-item__title">
													<span class="nk-integ-gs-item__name">{$SRC.name|escape:'html'}</span>
													{if $SRC.enabled}
														<span class="nk-integ-gs-pill nk-integ-gs-pill--on">Bật</span>
													{else}
														<span class="nk-integ-gs-pill nk-integ-gs-pill--off">Tắt</span>
													{/if}
													<span class="nk-integ-gs-pill">{$SRC.target_label|escape:'html'}</span>
												</div>
												<div class="nk-integ-gs-item__meta">
													<code>{$SRC.spreadsheet_short|escape:'html'}</code>
													<span>· tab {$SRC.sheet_range|escape:'html'}</span>
													{if $SRC.last_poll_at}<span>· poll {$SRC.last_poll_at|escape:'html'}</span>{/if}
												</div>
												<p class="nk-integ-gs-item__err{if !$SRC.last_error} is-empty{/if}" data-role="gs-source-error">{if $SRC.last_error}{$SRC.last_error|escape:'html'}{else}—{/if}</p>
											</div>
											<button type="button" class="mk-settings-btn mk-settings-btn--outline nk-integ-gs-test" data-code="google_sheet" data-source-id="{$SRC.id|escape:'html'}">
												<span class="nk-integ-btn__label">Test</span>
											</button>
										</li>
									{/foreach}
								</ul>
							{else}
								<p class="nk-integ-gs-empty" data-role="gs-empty">Chưa có nguồn trong danh sách. Thêm ở Leads → Google Sheet hoặc dán JSON nguồn ở Nâng cao rồi Lưu.</p>
							{/if}
						</div>

						<details class="nk-integ-advanced">
							<summary>{vtranslate('LBL_NK_INTEG_ADVANCED', $QUALIFIED_MODULE)}</summary>
							<div class="nk-integ-advanced__body">
								<label class="nk-integ-field">
									<span>{vtranslate('LBL_NK_INTEG_SA_JSON', $QUALIFIED_MODULE)}</span>
									<textarea name="service_account_json" rows="6" placeholder="{vtranslate('LBL_NK_INTEG_SA_PLACEHOLDER', $QUALIFIED_MODULE)}"></textarea>
								</label>
								<label class="nk-integ-field">
									<span>{vtranslate('LBL_NK_INTEG_COLUMN_MAP', $QUALIFIED_MODULE)} (nguồn đầu)</span>
									<textarea name="column_map" rows="6" spellcheck="false">{$CONN.extra.column_map_json|escape:'html'}</textarea>
								</label>
								<label class="nk-integ-field">
									<span>Danh sách nguồn (JSON — nhiều sheet)</span>
									<textarea name="sources_json" rows="10" spellcheck="false">{if isset($CONN.extra.sources_json)}{$CONN.extra.sources_json|escape:'html'}{/if}</textarea>
									<em class="nk-integ-field__hint">Mỗi phần tử: id, name, spreadsheet_id, sheet_range, column_map, source_tag, target_module (leads|accounts), enabled. Lưu sẽ đồng bộ toàn bộ danh sách có id.</em>
								</label>
							</div>
						</details>
					{elseif $CONN.code eq 'zalo_oa'}
						<div class="nk-integ-fields nk-integ-fields--2col nk-integ-fields--zalo">
							<label class="nk-integ-field">
								<span>{vtranslate('LBL_NK_INTEG_ZALO_APP_ID', $QUALIFIED_MODULE)}</span>
								<input type="text" name="app_id" value="{$CONN.extra.app_id|escape:'html'}" placeholder="1952002764330598589" autocomplete="off" inputmode="numeric" />
							</label>
							<label class="nk-integ-field">
								<span>{vtranslate('LBL_NK_INTEG_ZALO_OA_ID', $QUALIFIED_MODULE)}</span>
								<input type="text" name="oa_id" value="{$CONN.extra.oa_id|escape:'html'}" placeholder="{vtranslate('LBL_NK_INTEG_ZALO_OA_ID_HINT', $QUALIFIED_MODULE)}" autocomplete="off" />
							</label>
							<label class="nk-integ-field nk-integ-field--wide">
								<span>{vtranslate('LBL_NK_INTEG_ZALO_SECRET', $QUALIFIED_MODULE)}</span>
								<input type="password" name="secret_key" value="" placeholder="{vtranslate('LBL_NK_INTEG_SECRET_PLACEHOLDER', $QUALIFIED_MODULE)}" autocomplete="new-password" />
								{if $CONN.extra.secret_configured}
									<em class="nk-integ-field__hint" data-role="zalo-secret-chip">{vtranslate('LBL_NK_INTEG_CONFIGURED', $QUALIFIED_MODULE)}</em>
								{/if}
							</label>
							<label class="nk-integ-field nk-integ-field--wide">
								<span>{vtranslate('LBL_NK_INTEG_ZALO_REFRESH', $QUALIFIED_MODULE)}</span>
								<input type="password" name="refresh_token" value="" placeholder="{vtranslate('LBL_NK_INTEG_ZALO_REFRESH_PLACEHOLDER', $QUALIFIED_MODULE)}" autocomplete="new-password" />
								{if $CONN.extra.refresh_token_configured}
									<em class="nk-integ-field__hint" data-role="zalo-refresh-chip">{vtranslate('LBL_NK_INTEG_CONFIGURED', $QUALIFIED_MODULE)}</em>
								{/if}
							</label>
						</div>

						<div class="nk-integ-zalo-meta">
							{if $CONN.extra.oa_name}
								<div class="nk-integ-chip" data-role="zalo-oa-chip">
									<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M20 6L9 17l-5-5"/></svg>
									<span data-role="zalo-oa-name">{$CONN.extra.oa_name|escape:'html'}</span>
								</div>
							{else}
								<div class="nk-integ-chip nk-integ-chip--muted" data-role="zalo-oa-chip" hidden>
									<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M20 6L9 17l-5-5"/></svg>
									<span data-role="zalo-oa-name"></span>
								</div>
							{/if}
							{if $CONN.extra.expires_at}
								<p class="nk-integ-zalo-expiry" data-role="zalo-expiry">{vtranslate('LBL_NK_INTEG_ZALO_EXPIRES', $QUALIFIED_MODULE)}: {$CONN.extra.expires_at|escape:'html'}</p>
							{else}
								<p class="nk-integ-zalo-expiry" data-role="zalo-expiry" hidden></p>
							{/if}
							<label class="nk-integ-field nk-integ-field--wide">
								<span>Link follow OA / QR (quầy Offline)</span>
								<input type="text" name="follow_url" value="{if isset($CONN.extra.follow_url)}{$CONN.extra.follow_url|escape:'html'}{/if}" placeholder="https://zalo.me/.... hoặc link chia sẻ OA" autocomplete="off" />
								<em class="nk-integ-field__hint">Dùng cho QR tại Bước 3 check-in Offline. Để trống thì CRM dùng https://zalo.me/&lt;OA_ID&gt;.</em>
							</label>
							<div class="nk-integ-field nk-integ-field--wide nk-integ-class-slots">
								<span>Link QR điểm danh lớp (5 slot)</span>
								<em class="nk-integ-field__hint">Đặt <strong>Tên lớp</strong> + dán <strong>link QR</strong> (dạng <code>?id=&lt;mã&gt;</code>). CRM tự đọc mã ref để biết khách quét lớp nào. Dùng chung cho Cơ hội và Khách hàng.</em>
								<div class="nk-integ-class-slots__list" data-role="zalo-class-slots">
									{assign var="NK_SLOTS" value=$CONN.extra.class_qr_links}
									{foreach from=$NK_SLOTS key=slot_key item=slot name=slotLoop}
										<div class="nk-integ-class-slot" data-slot-key="{$slot_key|escape:'html'}">
											<span class="nk-integ-class-slot__idx">{$smarty.foreach.slotLoop.iteration}</span>
											<input type="text" class="nk-integ-class-slot__name" data-slot-field="name" value="{$slot.name|escape:'html'}" placeholder="Tên lớp (vd: Lớp 990k)" autocomplete="off" />
											<input type="text" class="nk-integ-class-slot__url" data-slot-field="url" value="{$slot.url|escape:'html'}" placeholder="https://chatbot.zalo.me/ref/...?id=ma-lop" autocomplete="off" />
											<input type="text" class="nk-integ-class-slot__ref" data-slot-field="ref_code" value="{$slot.ref_code|escape:'html'}" placeholder="mã ref" autocomplete="off" title="Mã ref định danh lớp — để trống nếu CRM tự đọc từ link" />
											<div class="nk-integ-class-slot__tagwrap">
												<input type="hidden" data-slot-field="tags" value="{if isset($slot.tags)}{$slot.tags|escape:'html'}{/if}" />
												<div class="nk-integ-class-slot__tags" data-role="slot-tag-chips" data-empty-hint="Chưa chọn tag nào">
													{if isset($SLOT_TAG_LISTS[$slot_key])}
														{foreach from=$SLOT_TAG_LISTS[$slot_key] item=sp name=spLoop}
															<button type="button" class="nk-integ-tagpicker__chip is-on" data-slot-tag-chip="{$sp|escape:'html'}"><span>{$sp|escape:'html'}</span><em aria-hidden="true">×</em></button>
														{/foreach}
													{else}
														<small class="nk-integ-field__hint">Chưa chọn tag nào</small>
													{/if}
												</div>
												<button type="button" class="nk-integ-class-slot__tagbtn" data-role="slot-tag-open" title="Chọn tag CRM để gắn tự động khi khách quét mã này">Chọn tag…</button>
											</div>
										</div>
									{/foreach}
								</div>
								{assign var="NK_SLOT_TAGS" value=$QR_SCAN_TAGS}
								<div class="nk-integ-field nk-integ-field--wide nk-integ-tagpicker nk-integ-tagpicker--slot" data-role="slot-tag-panel" hidden>
									<span>Chọn tag cho lớp <strong data-role="slot-tag-panel-name">—</strong></span>
									<div class="nk-integ-tagpicker__toolbar">
										<input type="search" class="nk-integ-tagpicker__search" data-role="slot-tag-search" placeholder="Tìm tag theo tên…" autocomplete="off" />
										<button type="button" class="mk-settings-btn mk-settings-btn--outline" data-role="slot-tag-done">Xong</button>
									</div>
									<div class="nk-integ-tagpicker__list" data-role="slot-tag-list" role="listbox" aria-multiselectable="true">
										{foreach from=$NK_SLOT_TAGS item=st name=stLoop}
											<button type="button" class="nk-integ-tagpicker__pill" role="option" aria-selected="false" data-slot-tag-pill="{$st.name|escape:'html'}" data-slot-tag-cat="{$st.category|escape:'html'}">
												<span>{$st.name|escape:'html'}</span>
												{if $st.category}<em>{$st.category|escape:'html'}</em>{/if}
											</button>
										{/foreach}
										<p class="nk-integ-tagpicker__empty" data-role="slot-tag-empty" hidden>Không tìm thấy tag.</p>
									</div>
									<em class="nk-integ-field__hint">Chỉ hiện tag đã có sẵn trong CRM. Bấm để chọn/bỏ chọn. Để trống = dùng tag chung của "mọi lần quét".</em>
								</div>
							</div>
							<details class="nk-integ-advanced nk-integ-advanced--qrscan" {if isset($CONN.extra.qr_scan) && $CONN.extra.qr_scan.enabled eq '0'}open{/if}>
								<summary>Tag tự động khi khách quét mã OA</summary>
								<div class="nk-integ-advanced__body">
									<label class="nk-integ-toggle nk-integ-field--wide">
										<input type="checkbox" name="qr_scan_enabled" value="1" {if !isset($CONN.extra.qr_scan) || $CONN.extra.qr_scan.enabled neq '0'}checked{/if} />
										<span class="nk-integ-toggle__track" aria-hidden="true"><span class="nk-integ-toggle__thumb"></span></span>
										<span class="nk-integ-toggle__label">Bật gắn tag CRM khi khách quét mã Zalo OA</span>
									</label>
									<div class="nk-integ-field nk-integ-field--wide nk-integ-tagpicker">
										<span>Tag áp dụng cho mọi lần quét</span>
										{assign var="NK_QR_TAGS" value=$QR_SCAN_TAGS}
										{assign var="NK_QR_PICKED" value=$QR_SCAN_PICKED}
										<input type="hidden" name="qr_scan_tags" value="{if $NK_QR_PICKED}{foreach from=$NK_QR_PICKED item=qp name=qpLoop}{if $smarty.foreach.qpLoop.iteration > 1}, {/if}{$qp|escape:'html'}{/foreach}{/if}" data-role="qr-scan-tags-input" />
										<small class="nk-integ-tagpicker__label">Đã chọn</small>
										<div class="nk-integ-tagpicker__selected" data-role="qr-scan-tags-selected" data-empty-hint="Chưa chọn tag nào">
											{foreach from=$NK_QR_PICKED item=qp name=qpSelLoop}
												<button type="button" class="nk-integ-tagpicker__chip is-on" data-qr-tag-chip="{$qp|escape:'html'}">
													<span>{$qp|escape:'html'}</span><em aria-hidden="true">×</em>
												</button>
											{/foreach}
										</div>
										<div class="nk-integ-tagpicker__toolbar">
											<input type="search" class="nk-integ-tagpicker__search" data-role="qr-scan-tags-search" placeholder="Tìm tag theo tên…" autocomplete="off" />
											<button type="button" class="mk-settings-btn mk-settings-btn--outline nk-integ-tagpicker__all" data-role="qr-scan-tags-select-all">Chọn tất cả</button>
											<button type="button" class="mk-settings-btn mk-settings-btn--outline nk-integ-tagpicker__none" data-role="qr-scan-tags-clear">Bỏ chọn</button>
										</div>
										<div class="nk-integ-tagpicker__list" data-role="qr-scan-tags-list" role="listbox" aria-multiselectable="true">
											{foreach from=$NK_QR_TAGS item=qt name=qtLoop}
												<button type="button" class="nk-integ-tagpicker__pill" role="option" aria-selected="{if in_array($qt.name, $NK_QR_PICKED)}true{else}false{/if}" data-qr-tag-pill="{$qt.name|escape:'html'}" data-qr-tag-cat="{$qt.category|escape:'html'}">
													<span>{$qt.name|escape:'html'}</span>
													{if $qt.category}<em>{$qt.category|escape:'html'}</em>{/if}
												</button>
											{/foreach}
											<p class="nk-integ-tagpicker__empty" data-role="qr-scan-tags-empty" hidden>Không tìm thấy tag.</p>
										</div>
										<em class="nk-integ-field__hint">Chỉ hiện tag đã có sẵn trong CRM (bộ tag HelpDesk Rules). Tag được gắn thêm vào hồ sơ — không xoá tag sẵn có. Bấm để chọn, hoặc kéo pill vào ô "Đã chọn" bên trên.</em>
									</div>
									<label class="nk-integ-field nk-integ-field--wide">
										<span>Module áp dụng</span>
										<input type="text" name="qr_scan_targets" value="{if isset($CONN.extra.qr_scan)}{$CONN.extra.qr_scan.targets|escape:'html'}{/if}" placeholder="Leads,Contacts,Potentials" autocomplete="off" />
										<em class="nk-integ-field__hint">Danh sách module CRM được gắn tag khi khách quét mã (Leads / Contacts / Potentials).</em>
									</label>
									<em class="nk-integ-field__hint">Tag đã chọn sẽ được tự thêm vào danh sách trắng đồng bộ nhãn CRM → Zalo OA để hiện luôn trên nhãn follower của OA (nhãn phải được tạo sẵn trong Zalo OA admin).</em>
								</div>
							</details>
							<label class="nk-integ-field nk-integ-field--wide nk-integ-zalo-callback">
								<span>{vtranslate('LBL_NK_INTEG_ZALO_CALLBACK', $QUALIFIED_MODULE)}</span>
								<div class="nk-integ-copy-row">
									<input type="text" id="nkZaloCallbackUrl" readonly value="{$CONN.extra.callback_url|escape:'html'}" onclick="this.select();" title="{vtranslate('LBL_NK_INTEG_ZALO_CALLBACK_HINT', $QUALIFIED_MODULE)}" />
									<button type="button" class="mk-settings-btn mk-settings-btn--outline nk-integ-copy-callback" data-copy-target="nkZaloCallbackUrl">Sao chép</button>
								</div>
								<em class="nk-integ-field__hint">{vtranslate('LBL_NK_INTEG_ZALO_CALLBACK_HINT', $QUALIFIED_MODULE)}</em>
							</label>
							<label class="nk-integ-field nk-integ-field--wide nk-integ-zalo-callback">
								<span>{vtranslate('LBL_NK_INTEG_ZALO_WEBHOOK', $QUALIFIED_MODULE)}</span>
								<input type="text" readonly value="{$CONN.extra.webhook_url|escape:'html'}" onclick="this.select();" title="{vtranslate('LBL_NK_INTEG_ZALO_WEBHOOK_HINT', $QUALIFIED_MODULE)}" />
								<em class="nk-integ-field__hint">{vtranslate('LBL_NK_INTEG_ZALO_WEBHOOK_HINT', $QUALIFIED_MODULE)}</em>
							</label>
						</div>

						<details class="nk-integ-advanced nk-integ-advanced--tagsync" {if isset($CONN.extra.tag_sync) && $CONN.extra.tag_sync.enabled eq '0'}open{/if}>
							<summary>Đồng bộ nhãn CRM → Zalo OA</summary>
							<div class="nk-integ-advanced__body">
								<label class="nk-integ-toggle nk-integ-field--wide">
									<input type="checkbox" name="tag_sync_enabled" value="1" {if isset($CONN.extra.tag_sync) && $CONN.extra.tag_sync.enabled neq '0'}checked{/if} />
									<span class="nk-integ-toggle__track" aria-hidden="true"><span class="nk-integ-toggle__thumb"></span></span>
									<span class="nk-integ-toggle__label">Bật đồng bộ nhãn CRM → Zalo OA</span>
								</label>
								<label class="nk-integ-field nk-integ-field--wide">
									<span>Module áp dụng</span>
									<input type="text" name="tag_sync_modules" value="{if isset($CONN.extra.tag_sync)}{$CONN.extra.tag_sync.modules|escape:'html'}{/if}" placeholder="Leads,Contacts,Potentials" autocomplete="off" />
									<em class="nk-integ-field__hint">Danh sách module CRM được đồng bộ nhãn sang OA (Leads / Contacts / Potentials).</em>
								</label>
								<label class="nk-integ-field nk-integ-field--wide">
									<span>Danh sách trắng tag CRM</span>
									<textarea name="tag_sync_whitelist" rows="3" spellcheck="false">{if isset($CONN.extra.tag_sync)}{$CONN.extra.tag_sync.whitelist|escape:'html'}{/if}</textarea>
									<em class="nk-integ-field__hint">Chỉ tag trong danh sách này mới được đẩy sang OA. Để trống = đồng bộ mọi tag khớp tên. Mặc định chỉ bật nhóm 990k.</em>
								</label>
								<label class="nk-integ-field nk-integ-field--wide">
									<span>Nhóm loại trừ (tag đối nghịch)</span>
									<textarea name="tag_sync_exclusive_groups" rows="3" spellcheck="false">{if isset($CONN.extra.tag_sync)}{$CONN.extra.tag_sync.exclusive_groups|escape:'html'}{/if}</textarea>
									<em class="nk-integ-field__hint">Định dạng <code>tên_nhóm:tag1,tag2;nhóm2:tag3</code>. Khi gắn 1 tag trong nhóm, các tag cùng nhóm đã gắn trước đó sẽ bị gỡ khỏi OA.</em>
								</label>
								<label class="nk-integ-field nk-integ-field--wide">
									<span>Alias tag CRM → tên nhãn OA</span>
									<textarea name="tag_sync_alias" rows="4" spellcheck="false">{if isset($CONN.extra.tag_sync)}{$CONN.extra.tag_sync.alias|escape:'html'}{/if}</textarea>
									<em class="nk-integ-field__hint">Định dạng <code>tag_crm=alias1,alias2;tag2=alias3</code>. CRM tự khớp theo tên chuẩn hoá; alias dùng cho tên nhãn OA đặc biệt (vd OA ghi "990k" trong khi CRM dùng "da_990k").</em>
								</label>
								<label class="nk-integ-field nk-integ-field--wide">
									<span>Cache danh sách nhãn OA (giây)</span>
									<input type="text" name="tag_sync_cache_ttl" value="{if isset($CONN.extra.tag_sync)}{$CONN.extra.tag_sync.cache_ttl|escape:'html'}{/if}" placeholder="3600" autocomplete="off" />
									<em class="nk-integ-field__hint">Thời gian cache danh sách nhãn OA đọc từ Zalo. Bấm "Tải nhãn OA" để xem nhãn khách đã tạo.</em>
								</label>
								<div class="nk-integ-field nk-integ-field--wide nk-integ-taglist">
									<span>Nhãn hiện có trên OA</span>
									<div class="nk-integ-taglist__actions">
										<button type="button" class="mk-settings-btn mk-settings-btn--outline nk-integ-zalo-taglist" data-code="zalo_oa">
											<span class="nk-integ-btn__label">Tải nhãn OA</span>
										</button>
									</div>
									<ul class="nk-integ-taglist__items" data-role="zalo-taglist"><li class="nk-integ-taglist__empty">Chưa tải.</li></ul>
								</div>
							</div>
						</details>
					{elseif $CONN.code eq 'edubit'}
						<div class="nk-integ-fields nk-integ-fields--2col">
							<label class="nk-integ-field nk-integ-field--wide">
								<span>{vtranslate('LBL_NK_INTEG_BASE_URL', $QUALIFIED_MODULE)}</span>
								<input type="text" name="base_url" value="{$CONN.base_url|escape:'html'}" placeholder="https://crm.tdbsolution.com" autocomplete="off" />
							</label>
							<label class="nk-integ-field nk-integ-field--wide">
								<span>API Token (Edubit)</span>
								<input type="password" name="api_key" value="" placeholder="{vtranslate('LBL_NK_INTEG_SECRET_PLACEHOLDER', $QUALIFIED_MODULE)}" autocomplete="new-password" />
								{if $CONN.credentials_configured}
									<em class="nk-integ-field__hint">{vtranslate('LBL_NK_INTEG_CONFIGURED', $QUALIFIED_MODULE)}</em>
								{/if}
							</label>
							<label class="nk-integ-field nk-integ-field--wide">
								<span>Catalog khóa học (JSON — không có mặc định)</span>
								<textarea name="courses_json" rows="8" placeholder="JSON: danh sach khoa [id, label]">{if isset($CONN.extra.courses_json)}{$CONN.extra.courses_json|escape:'html'}{/if}</textarea>
								<em class="nk-integ-field__hint">Sales phải chọn course_id khi cấp TK. Không để trống id.</em>
							</label>
						</div>
					{elseif $CONN.code eq 'misa'}
						<div class="nk-integ-fields nk-integ-fields--2col">
							<label class="nk-integ-field nk-integ-field--wide">
								<span>{vtranslate('LBL_NK_INTEG_BASE_URL', $QUALIFIED_MODULE)}</span>
								<input type="text" name="base_url" value="{$CONN.base_url|escape:'html'}" placeholder="https://api.example.com" autocomplete="off" />
							</label>
							<label class="nk-integ-field">
								<span>{vtranslate('LBL_NK_INTEG_USERNAME', $QUALIFIED_MODULE)}</span>
								<input type="text" name="username" value="{$CONN.username|escape:'html'}" autocomplete="off" />
							</label>
							<label class="nk-integ-field">
								<span>{vtranslate('LBL_NK_INTEG_API_KEY', $QUALIFIED_MODULE)}</span>
								<input type="password" name="api_key" value="" placeholder="{vtranslate('LBL_NK_INTEG_SECRET_PLACEHOLDER', $QUALIFIED_MODULE)}" autocomplete="new-password" />
								{if $CONN.credentials_configured}
									<em class="nk-integ-field__hint">{vtranslate('LBL_NK_INTEG_CONFIGURED', $QUALIFIED_MODULE)}</em>
								{/if}
							</label>
							<label class="nk-integ-field">
								<span>{vtranslate('LBL_NK_INTEG_PASSWORD', $QUALIFIED_MODULE)}</span>
								<input type="password" name="password" value="" placeholder="{vtranslate('LBL_NK_INTEG_SECRET_PLACEHOLDER', $QUALIFIED_MODULE)}" autocomplete="new-password" />
							</label>
						</div>

						<details class="nk-integ-advanced nk-integ-advanced--whmap" open>
							<summary>Ánh xạ kho CRM → kho MISA</summary>
							<div class="nk-integ-advanced__body">
								<p class="nk-integ-field__hint">
									Mã kho CRM (WH-001, WH-002…) khác mã kho trên MISA (KHOCHINH, KHODAOTAO…).
									Khai báo ánh xạ ở đây để phiếu xuất từ kho phụ không bị MISA ghi nhận thành kho chính.
									Kho chưa map (vd WH-003 Bình Dương) sẽ hiện cảnh báo đỏ — bấm "Tự ánh xạ theo tên" sau khi đồng bộ danh mục, hoặc nhập mã kho MISA rồi Lưu.
								</p>
								<div class="nk-integ-whmap" data-role="misa-whmap">
									<div class="nk-integ-whmap__toolbar">
										<button type="button" class="mk-settings-btn mk-settings-btn--outline nk-integ-misa-whmap-load" data-code="misa">
											<span class="nk-integ-btn__label">Tải danh sách kho</span>
										</button>
										<button type="button" class="mk-settings-btn mk-settings-btn--outline nk-integ-misa-stock-sync" data-code="misa">
											<span class="nk-integ-btn__label">Đồng bộ kho từ MISA</span>
										</button>
										<button type="button" class="mk-settings-btn mk-settings-btn--outline nk-integ-misa-whmap-auto" data-code="misa">
											<span class="nk-integ-btn__label">Tự ánh xạ theo tên</span>
										</button>
									</div>
									<p class="nk-integ-whmap__empty" data-role="misa-whmap-empty">Đang tải danh sách kho…</p>
									<table class="nk-integ-whmap__table" data-role="misa-whmap-table" hidden>
										<thead>
											<tr>
												<th>Kho CRM</th>
												<th>Tên kho CRM</th>
												<th>Mã kho MISA</th>
												<th>Tên kho MISA</th>
												<th>Trạng thái</th>
												<th></th>
											</tr>
										</thead>
										<tbody data-role="misa-whmap-body"></tbody>
									</table>
									<p class="nk-integ-whmap__hint" data-role="misa-whmap-hint" hidden></p>
								</div>
							</div>
						</details>
					{else}
						<div class="nk-integ-fields nk-integ-fields--2col">
							<label class="nk-integ-field nk-integ-field--wide">
								<span>{vtranslate('LBL_NK_INTEG_BASE_URL', $QUALIFIED_MODULE)}</span>
								<input type="text" name="base_url" value="{$CONN.base_url|escape:'html'}" placeholder="https://api.example.com" autocomplete="off" />
							</label>
							<label class="nk-integ-field">
								<span>{vtranslate('LBL_NK_INTEG_USERNAME', $QUALIFIED_MODULE)}</span>
								<input type="text" name="username" value="{$CONN.username|escape:'html'}" autocomplete="off" />
							</label>
							<label class="nk-integ-field">
								<span>{vtranslate('LBL_NK_INTEG_API_KEY', $QUALIFIED_MODULE)}</span>
								<input type="password" name="api_key" value="" placeholder="{vtranslate('LBL_NK_INTEG_SECRET_PLACEHOLDER', $QUALIFIED_MODULE)}" autocomplete="new-password" />
								{if $CONN.credentials_configured}
									<em class="nk-integ-field__hint">{vtranslate('LBL_NK_INTEG_CONFIGURED', $QUALIFIED_MODULE)}</em>
								{/if}
							</label>
							<label class="nk-integ-field">
								<span>{vtranslate('LBL_NK_INTEG_PASSWORD', $QUALIFIED_MODULE)}</span>
								<input type="password" name="password" value="" placeholder="{vtranslate('LBL_NK_INTEG_SECRET_PLACEHOLDER', $QUALIFIED_MODULE)}" autocomplete="new-password" />
							</label>
						</div>
					{/if}

					<div class="nk-integ-status-row">
						<div class="nk-integ-stat">
							<span class="nk-integ-stat__label">{vtranslate('LBL_NK_INTEG_LAST_SYNC', $QUALIFIED_MODULE)}</span>
							<span class="nk-integ-stat__value" data-role="last-sync">{if $CONN.last_sync}{$CONN.last_sync|escape:'html'}{else}—{/if}</span>
						</div>
						<div class="nk-integ-stat nk-integ-stat--error{if $CONN.last_error} is-active{/if}">
							<span class="nk-integ-stat__label">{vtranslate('LBL_NK_INTEG_LAST_ERROR', $QUALIFIED_MODULE)}</span>
							<span class="nk-integ-stat__value" data-role="last-error">{if $CONN.last_error}{$CONN.last_error|escape:'html'}{else}—{/if}</span>
						</div>
					</div>

					<div class="nk-integ-msg" data-role="message" hidden></div>

					<footer class="nk-integ-actions">
						{if $CONN.code eq 'zalo_oa'}
							<button type="button" class="mk-settings-btn mk-settings-btn--zalo nk-integ-zalo-oauth" data-code="zalo_oa">
								<span class="nk-integ-btn__label">{vtranslate('LBL_NK_INTEG_ZALO_CONNECT', $QUALIFIED_MODULE)}</span>
							</button>
						{/if}
						{if $CONN.code eq 'google_sheet'}
							<button type="button" class="mk-settings-btn mk-settings-btn--outline nk-integ-test" data-code="google_sheet" title="Test nguồn đầu / primary">
								<span class="nk-integ-btn__label">Test nguồn đầu</span>
							</button>
						{else}
							<button type="button" class="mk-settings-btn mk-settings-btn--outline nk-integ-test" data-code="{$CONN.code|escape:'html'}">
								<span class="nk-integ-btn__label">{vtranslate('LBL_NK_INTEG_TEST', $QUALIFIED_MODULE)}</span>
							</button>
						{/if}
						{if $CONN.code eq 'misa'}
							<button type="button" class="mk-settings-btn mk-settings-btn--outline nk-integ-misa-sync" data-code="misa" title="Tải danh mục khách hàng / vật tư / đơn vị tính từ MISA (dùng GUID thật)">
								<span class="nk-integ-btn__label">Đồng bộ danh mục MISA</span>
							</button>
						{/if}
						<button type="submit" class="mk-settings-btn mk-settings-btn--primary nk-integ-save">
							<span class="nk-integ-btn__label">{vtranslate('LBL_SAVE', $QUALIFIED_MODULE)}</span>
						</button>
					</footer>
				</form>
			</article>
		{/foreach}
	</div>
</div>
{/strip}
