{*+***********************************************************************************
 * Settings → Tích hợp hệ thống → Tài liệu API
 * Dữ liệu render server-side (Settings_Vtiger_ApiDocsCatalog), JS lo filter/copy.
 *
 * KHÔNG dùng {strip}: khối <pre> ví dụ curl cần giữ newline.
 *************************************************************************************}
<div class="detailViewContainer nk-apidocs" id="NkApiDocs"
	data-base-url="{$API_DOCS_BASE_URL|escape:'html'}"
	data-menu-link="{$API_DOCS_MENU_LINK|escape:'html'}">

	<div class="nk-apidocs__hero">
		<div class="nk-apidocs__hero-main">
			<p class="nk-apidocs__eyebrow">{vtranslate('LBL_NK_SYSTEM_INTEGRATIONS', $QUALIFIED_MODULE)}</p>
			<h1 class="nk-apidocs__title">{vtranslate('LBL_NK_API_DOCS', $QUALIFIED_MODULE)}</h1>
			<p class="nk-apidocs__desc">{vtranslate('LBL_NK_API_DOCS_DESC', $QUALIFIED_MODULE)}</p>
			<p class="nk-apidocs__base">
				<label>{vtranslate('LBL_NK_API_DOCS_BASE', $QUALIFIED_MODULE)}</label>
				<code class="nk-apidocs__base-url" data-role="base-url">{$API_DOCS_BASE_URL|escape:'html'}</code>
				<button type="button" class="nk-apidocs__copy" data-copy-target="[data-role='base-url']" title="Sao chép">{vtranslate('LBL_NK_API_DOCS_COPY', $QUALIFIED_MODULE)}</button>
			</p>
		</div>
		<div class="nk-apidocs__stats">
			<div class="nk-apidocs__stat">
				<span class="nk-apidocs__stat-label">{vtranslate('LBL_NK_API_DOCS_STAT_APIS', $QUALIFIED_MODULE)}</span>
				<strong class="nk-apidocs__stat-value">{$API_DOCS_STATS.apis|escape}</strong>
			</div>
			<div class="nk-apidocs__stat">
				<span class="nk-apidocs__stat-label">{vtranslate('LBL_NK_API_DOCS_STAT_ENDPOINTS', $QUALIFIED_MODULE)}</span>
				<strong class="nk-apidocs__stat-value">{$API_DOCS_STATS.endpoints|escape}</strong>
			</div>
			<div class="nk-apidocs__stat">
				<span class="nk-apidocs__stat-label">{vtranslate('LBL_NK_API_DOCS_STAT_WRITES', $QUALIFIED_MODULE)}</span>
				<strong class="nk-apidocs__stat-value">{$API_DOCS_STATS.writes|escape}</strong>
			</div>
			<div class="nk-apidocs__stat">
				<span class="nk-apidocs__stat-label">{vtranslate('LBL_NK_API_DOCS_STAT_PUBLIC', $QUALIFIED_MODULE)}</span>
				<strong class="nk-apidocs__stat-value">{$API_DOCS_STATS.public|escape}</strong>
			</div>
		</div>
	</div>

	<section class="nk-apidocs__card nk-apidocs__card--guide">
		<h2 class="nk-apidocs__card-title">{vtranslate('LBL_NK_API_DOCS_GUIDE', $QUALIFIED_MODULE)}</h2>
		<div class="nk-apidocs__guide-grid">
			<div class="nk-apidocs__guide-item">
				<h3>1. Xác thực</h3>
				<p>Các API chính dùng <strong>session cookie của CRM</strong> (đăng nhập bằng tài khoản được cấp quyền) kèm header <code>X-Requested-With: XMLHttpRequest</code>. Mode ghi dữ liệu bắt buộc có token CSRF <code>__vtrftk</code> trong body.</p>
			</div>
			<div class="nk-apidocs__guide-item">
				<h3>2. Định dạng gọi</h3>
				<p>Gọi <code>POST</code> tới <code>{$API_DOCS_BASE_URL|escape:'html'}/index.php?module=&lt;Module&gt;&amp;action=&lt;Action&gt;&amp;mode=&lt;mode&gt;</code>. Body gửi dạng <code>application/x-www-form-urlencoded</code> hoặc <code>application/json</code>.</p>
			</div>
			<div class="nk-apidocs__guide-item">
				<h3>3. Phản hồi</h3>
				<p>Mọi API trả về JSON dạng <code>{ success: true, ... }</code>. Khi lỗi, HTTP vẫn 200 nhưng có <code>success: false</code> hoặc mảng <code>error</code> kèm thông báo tiếng Việt.</p>
			</div>
			<div class="nk-apidocs__guide-item">
				<h3>4. Phân quyền</h3>
				<p>Endpoint được kiểm tra quyền theo module của người gọi (VD: Contacts → index / DetailView). Thiếu quyền sẽ trả về lỗi <code>LBL_PERMISSION_DENIED</code>.</p>
			</div>
		</div>
	</section>

	<div class="nk-apidocs__toolbar">
		<div class="nk-apidocs__search">
			<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
			<input type="search" id="nk-apidocs-search" placeholder="{vtranslate('LBL_NK_API_DOCS_SEARCH', $QUALIFIED_MODULE)}" autocomplete="off" />
		</div>
		<div class="nk-apidocs__filters" data-role="filters">
			<button type="button" class="nk-apidocs__filter is-active" data-filter="all">{vtranslate('LBL_NK_API_DOCS_FILTER_ALL', $QUALIFIED_MODULE)}</button>
			<button type="button" class="nk-apidocs__filter" data-filter="read">{vtranslate('LBL_NK_API_DOCS_FILTER_READ', $QUALIFIED_MODULE)}</button>
			<button type="button" class="nk-apidocs__filter" data-filter="write">{vtranslate('LBL_NK_API_DOCS_FILTER_WRITE', $QUALIFIED_MODULE)}</button>
			<button type="button" class="nk-apidocs__filter" data-filter="public">{vtranslate('LBL_NK_API_DOCS_FILTER_PUBLIC', $QUALIFIED_MODULE)}</button>
		</div>
	</div>

	<div class="nk-apidocs__layout">
		<aside class="nk-apidocs__sidebar" data-role="sidebar">
			<div class="nk-apidocs__side-group">
				<p class="nk-apidocs__side-title">{vtranslate('LBL_NK_API_DOCS_NAV', $QUALIFIED_MODULE)}</p>
				<ul class="nk-apidocs__side-list" data-role="nav">
					{foreach from=$API_DOCS item=API name=apiLoop}
						<li class="nk-apidocs__side-item" data-api="{$API.code|escape:'html'}">
							<a href="#api-{$API.code|escape:'html'}">
								<span class="nk-apidocs__side-name">{$API.title|escape:'html'}</span>
								<span class="nk-apidocs__side-count">{$API.modeCount|escape}</span>
							</a>
						</li>
					{/foreach}
				</ul>
			</div>
		</aside>

		<main class="nk-apidocs__content">
			{foreach from=$API_DOCS item=API name=apiLoop2}
			<section class="nk-apidocs__api" id="api-{$API.code|escape:'html'}" data-api="{$API.code|escape:'html'}"
				data-auth="{$API.auth|escape:'html'}" data-group="{$API.group|escape:'html'}">
				<header class="nk-apidocs__api-head">
					<div class="nk-apidocs__api-head-main">
						<h2 class="nk-apidocs__api-title">{$API.title|escape:'html'}</h2>
						<p class="nk-apidocs__api-desc">{$API.desc|escape:'html'}</p>
					</div>
					<div class="nk-apidocs__api-meta">
						<span class="nk-apidocs__tag nk-apidocs__tag--post">{$API.method|escape:'html'}</span>
						{if $API.auth eq 'public'}
							<span class="nk-apidocs__tag nk-apidocs__tag--public">{vtranslate('LBL_NK_API_DOCS_PUBLIC', $QUALIFIED_MODULE)}</span>
						{else}
							<span class="nk-apidocs__tag nk-apidocs__tag--session">{vtranslate('LBL_NK_API_DOCS_SESSION', $QUALIFIED_MODULE)}</span>
						{/if}
						<span class="nk-apidocs__tag nk-apidocs__tag--count">{$API.modeCount|escape} endpoint</span>
					</div>
				</header>

				<div class="nk-apidocs__endpoint-bar">
					<code class="nk-apidocs__url">{$API.method|escape:'html'} {$API.fullUrl|escape:'html'}</code>
					<button type="button" class="nk-apidocs__copy" data-copy-target="#api-{$API.code|escape:'html'} .nk-apidocs__url">{vtranslate('LBL_NK_API_DOCS_COPY', $QUALIFIED_MODULE)}</button>
				</div>

				<dl class="nk-apidocs__facts">
					<dt>{vtranslate('LBL_NK_API_DOCS_FACT_AUTH', $QUALIFIED_MODULE)}</dt>
					<dd>{$API.perm|escape:'html'}</dd>
					<dt>{vtranslate('LBL_NK_API_DOCS_FACT_CSRF', $QUALIFIED_MODULE)}</dt>
					<dd>{if $API.csrf}{vtranslate('LBL_NK_API_DOCS_CSRF_YES', $QUALIFIED_MODULE)}{else}{vtranslate('LBL_NK_API_DOCS_CSRF_NO', $QUALIFIED_MODULE)}{/if}</dd>
				</dl>

				{if $API.notes}
					<div class="nk-apidocs__note">
						<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4M12 8h.01"/></svg>
						<p>{$API.notes|escape:'html'}</p>
					</div>
				{/if}

				<div class="nk-apidocs__modes">
					{foreach from=$API.modes item=MODE name=modeLoop}
				<details class="nk-apidocs__mode {if $MODE.write}is-write{/if}" data-mode="{$MODE.mode|escape:'html'}" data-write="{if $MODE.write}1{else}0{/if}">
					<summary class="nk-apidocs__mode-head">
						<span class="nk-apidocs__mode-code">{$MODE.mode|escape:'html'}</span>
						<span class="nk-apidocs__mode-title">{$MODE.title|escape:'html'}</span>
						{if $MODE.write}
							<span class="nk-apidocs__badge nk-apidocs__badge--write">Ghi dữ liệu</span>
						{else}
							<span class="nk-apidocs__badge nk-apidocs__badge--read">Chỉ đọc</span>
						{/if}
					</summary>
						<div class="nk-apidocs__mode-body">
							{if $MODE.desc}
								<p class="nk-apidocs__mode-desc">{$MODE.desc|escape:'html'}</p>
							{/if}

							{if $MODE.params|@count gt 0}
								<h4 class="nk-apidocs__sub">Tham số</h4>
								<table class="nk-apidocs__table">
									<thead>
										<tr>
											<th>Tên</th>
											<th>Kiểu</th>
											<th>Bắt buộc</th>
											<th>Mô tả</th>
										</tr>
									</thead>
									<tbody>
										{foreach from=$MODE.params item=P name=paramLoop}
										<tr>
											<td><code>{$P.name|escape:'html'}</code></td>
											<td>{$P.type|escape:'html'}</td>
											<td>{if $P.required}<span class="nk-apidocs__req">{vtranslate('LBL_NK_API_DOCS_REQUIRED', $QUALIFIED_MODULE)}</span>{else}<span class="nk-apidocs__opt">{vtranslate('LBL_NK_API_DOCS_OPTIONAL', $QUALIFIED_MODULE)}</span>{/if}</td>
											<td>{$P.desc|escape:'html'}</td>
										</tr>
										{/foreach}
									</tbody>
								</table>
							{else}
								<h4 class="nk-apidocs__sub">Tham số</h4>
								<p class="nk-apidocs__muted">Endpoint này không nhận tham số.</p>
							{/if}

							{if $MODE.returns}
								<h4 class="nk-apidocs__sub">Phản hồi</h4>
								<p class="nk-apidocs__returns">{$MODE.returns|escape:'html'}</p>
							{/if}

							<h4 class="nk-apidocs__sub">Ví dụ</h4>
							<pre class="nk-apidocs__code"><code>{$API.method|escape:'html'} {$API.fullUrl|escape:'html'}
{if $MODE.params|@count gt 0}{foreach from=$MODE.params item=P name=exLoop}{if $P.required}-d "{$P.name|escape:'html'}=<giá trị>" \
{/if}{/foreach}{/if}
{if isset($MODE.example)}{foreach from=$MODE.example item=V key=K name=valLoop}-d "{$K|escape:'html'}={$V|escape:'html'}" \
{/foreach}{/if}
{if $API.csrf}-d "__vtrftk=<token CSRF>" \
{/if}
-H "X-Requested-With: XMLHttpRequest"
-H "Content-Type: application/x-www-form-urlencoded"</code></pre>
						</div>
					</details>
					{/foreach}
				</div>
			</section>
			{/foreach}
		</main>
	</div>
</div>
