{strip}
<div class="mk-tre-page mk-nl-page" lang="vi">
	<header class="mk-tre-hero">
		<div class="mk-tre-hero__copy">
			<p class="mk-tre-eyebrow">Tag Rule Engine · Hỗ trợ</p>
			<h1 class="mk-tre-title">Quản lý</h1>
		</div>
	</header>
	<div class="mk-tre-toolbar-bar">
		<div class="mk-tre-tabs" role="tablist">
			<a class="mk-tre-tab" href="index.php?module=HelpDesk&amp;view=Rules&amp;app=SUPPORT&amp;tab=rules">Rule</a>
			<a class="mk-tre-tab" href="index.php?module=HelpDesk&amp;view=Rules&amp;app=SUPPORT&amp;tab=tags">Tag</a>
			<a class="mk-tre-tab" href="index.php?module=HelpDesk&amp;view=Rules&amp;app=SUPPORT&amp;tab=scenarios">Kịch bản</a>
			<a class="mk-tre-tab" href="index.php?module=HelpDesk&amp;view=Rules&amp;app=SUPPORT&amp;tab=affiliate">Mã giới thiệu</a>
			<a class="mk-tre-tab" href="index.php?module=HelpDesk&amp;view=Rules&amp;app=SUPPORT&amp;tab=questions">Câu hỏi</a>
			<a class="mk-tre-tab is-active" href="index.php?module=HelpDesk&amp;view=MaterialAlerts&amp;app=SUPPORT" aria-current="page">Cảnh báo nguyên liệu</a>
		</div>
	</div>

	<form class="mk-nl-settings" id="mk-nl-settings">
		<div class="mk-nl-settings__bar">
			<div>
				<h2>Cài đặt cảnh báo nguyên liệu</h2>
				<p>Bật từng mã và điền ngưỡng (nếu có). Tắt hoặc để trống ngưỡng thì không tạo việc. Việc đang mở xem ở menu <a href="index.php?module=HelpDesk&amp;view=Rules&amp;app=SUPPORT&amp;tab=alerts">Cảnh báo</a>.</p>
			</div>
			<div class="mk-nl-settings__actions">
				<p class="mk-nl-msg" data-nl-msg hidden></p>
				<button type="submit" class="mk-nl-save">Lưu cài đặt</button>
			</div>
		</div>

		{assign var=NL_GROUP value=''}
		{foreach from=$NL_CARDS item=CARD}
			{if $CARD.group neq $NL_GROUP}
				{if $NL_GROUP neq ''}</div></section>{/if}
				{assign var=NL_GROUP value=$CARD.group}
				<section class="mk-nl-group">
					<h3>{$CARD.group|escape}</h3>
					<div class="mk-nl-card-grid">
			{/if}
			{assign var=ON_KEY value='nl_on_'|cat:$CARD.code}
			{assign var=IS_ON value=0}
			{if isset($NL_SETTINGS[$ON_KEY]) && $NL_SETTINGS[$ON_KEY] eq '1'}{assign var=IS_ON value=1}{/if}
			<article class="mk-nl-card{if $IS_ON} is-on{/if}" data-nl-card="{$CARD.code|escape}">
				<header class="mk-nl-card__head">
					<span class="mk-nl-card__code">{$CARD.code|escape}</span>
					<label class="mk-nl-card__switch">
						<input type="checkbox" name="{$ON_KEY|escape}" value="1"{if $IS_ON} checked{/if} data-nl-on="1" />
						<span>Bật cảnh báo</span>
					</label>
				</header>
				<strong class="mk-nl-card__title">{$CARD.label|escape}</strong>
				<small class="mk-nl-card__from">Nguồn: {$CARD.from|escape}</small>
				<p class="mk-nl-card__hint">{$CARD.hint|escape}</p>
				{if $CARD.fields|@count gt 0}
					<div class="mk-nl-card__fields">
						{foreach from=$CARD.fields item=FIELD}
							{if !empty($FIELD.shared)}
								<p class="mk-nl-card__shared">Dùng chung ngưỡng <strong>{$FIELD.label|escape}</strong> với NL10 — chỉnh ở thẻ NL10.</p>
							{else}
								<label class="mk-nl-card__field">
									<span>{$FIELD.label|escape}</span>
									<span class="mk-nl-card__input-row">
										<input type="text" name="{$FIELD.key|escape}" value="{if isset($NL_SETTINGS[$FIELD.key])}{$NL_SETTINGS[$FIELD.key]|escape}{/if}" placeholder="{$FIELD.placeholder|escape}" inputmode="decimal" />
										{if $FIELD.suffix}<em>{$FIELD.suffix|escape}</em>{/if}
									</span>
								</label>
							{/if}
						{/foreach}
					</div>
				{/if}
			</article>
		{/foreach}
		{if $NL_GROUP neq ''}</div></section>{/if}
	</form>
</div>
<style>
.mk-nl-page { width: 100%; max-width: none; box-sizing: border-box; }
.mk-nl-settings__bar,
.mk-nl-group {
	background: #fff;
	border: 1px solid #e2e8f0;
	border-radius: 16px;
	box-shadow: 0 1px 3px rgba(15, 23, 42, 0.05);
}
.mk-nl-settings__bar {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 16px;
	padding: 18px 20px;
	margin-bottom: 14px;
}
.mk-nl-settings__bar h2 {
	margin: 0;
	font-size: 20px;
	color: #0f172a;
}
.mk-nl-settings__bar p {
	margin: 6px 0 0;
	max-width: 720px;
	color: #64748b;
	font-size: 14px;
	line-height: 1.45;
}
.mk-nl-settings__bar a { color: #0b3fb0; font-weight: 700; }
.mk-nl-settings__actions {
	display: flex;
	align-items: center;
	gap: 12px;
	flex-shrink: 0;
}
.mk-nl-group {
	padding: 18px 20px 20px;
	margin-bottom: 14px;
}
.mk-nl-group h3 {
	margin: 0 0 14px;
	padding-left: 12px;
	border-left: 3px solid #0f62fe;
	font-size: 15px;
	color: #0b3fb0;
}
.mk-nl-card-grid {
	display: grid;
	grid-template-columns: repeat(2, minmax(0, 1fr));
	gap: 12px;
}
.mk-nl-card {
	display: flex;
	flex-direction: column;
	gap: 6px;
	padding: 14px 16px;
	background: #f8fafc;
	border: 1px solid #e8edf3;
	border-radius: 14px;
	min-width: 0;
	opacity: 0.72;
	transition: opacity 0.15s ease, border-color 0.15s ease;
}
.mk-nl-card.is-on {
	opacity: 1;
	border-color: #86efac;
	background: #f0fdf4;
}
.mk-nl-card__head {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 10px;
}
.mk-nl-card__code {
	font-size: 11px;
	font-weight: 800;
	letter-spacing: 0.04em;
	color: #0f62fe;
	text-transform: uppercase;
}
.mk-nl-card__switch {
	display: inline-flex;
	align-items: center;
	gap: 6px;
	font-size: 12.5px;
	font-weight: 700;
	color: #334155;
	cursor: pointer;
	user-select: none;
}
.mk-nl-card__switch input { width: 16px; height: 16px; accent-color: #0f62fe; }
.mk-nl-card__title {
	font-size: 14px;
	color: #0f172a;
	line-height: 1.35;
}
.mk-nl-card__from {
	font-size: 12px;
	color: #64748b;
}
.mk-nl-card__hint {
	margin: 2px 0 0;
	font-size: 12.5px;
	color: #64748b;
	line-height: 1.45;
}
.mk-nl-card__fields {
	display: flex;
	flex-direction: column;
	gap: 10px;
	margin-top: 8px;
}
.mk-nl-card__field {
	display: flex;
	flex-direction: column;
	gap: 5px;
}
.mk-nl-card__field > span {
	font-size: 12.5px;
	font-weight: 700;
	color: #0f172a;
}
.mk-nl-card__input-row {
	display: flex;
	align-items: center;
	gap: 8px;
}
.mk-nl-card__input-row input {
	flex: 1;
	min-width: 0;
	box-sizing: border-box;
	border: 1px solid #dbe3ec;
	border-radius: 10px;
	padding: 10px 12px;
	background: #fff;
	color: #0f172a;
	font-weight: 500;
}
.mk-nl-card__input-row input:focus {
	outline: none;
	border-color: #0f62fe;
	box-shadow: 0 0 0 3px rgba(15, 98, 254, 0.15);
}
.mk-nl-card__input-row em {
	font-style: normal;
	font-size: 12px;
	font-weight: 600;
	color: #64748b;
	white-space: nowrap;
}
.mk-nl-card__shared {
	margin: 0;
	padding: 8px 10px;
	font-size: 12.5px;
	color: #475569;
	background: #fff;
	border: 1px dashed #cbd5e1;
	border-radius: 10px;
}
.mk-nl-save {
	border: 0;
	border-radius: 12px;
	padding: 10px 16px;
	background: #0f62fe;
	color: #fff;
	font-weight: 700;
	cursor: pointer;
	white-space: nowrap;
	box-shadow: 0 1px 2px rgba(15, 98, 254, 0.25);
}
.mk-nl-save:hover { background: #078a3b; }
.mk-nl-msg {
	margin: 0;
	color: #0b3fb0;
	font-weight: 700;
}
@media (max-width: 800px) {
	.mk-nl-settings__bar { flex-direction: column; align-items: stretch; }
	.mk-nl-settings__actions { justify-content: flex-end; }
	.mk-nl-card-grid { grid-template-columns: 1fr; }
}
</style>
<script>
(function () {
	function post(data) {
		return app.request.post({ data: data });
	}
	var form = document.getElementById("mk-nl-settings");
	if (!form) return;

	form.addEventListener("change", function (e) {
		var t = e.target;
		if (!t || !t.getAttribute || t.getAttribute("data-nl-on") !== "1") return;
		var card = t.closest(".mk-nl-card");
		if (card) card.classList.toggle("is-on", !!t.checked);
	});

	form.addEventListener("submit", function (e) {
		e.preventDefault();
		var payload = {};
		form.querySelectorAll("input[name]").forEach(function (input) {
			var name = input.name;
			if (!name) return;
			if (input.type === "checkbox") {
				payload[name] = input.checked ? "1" : "0";
				return;
			}
			payload[name] = input.value;
		});
		// Explicitly send off flags for every NL card checkbox (unchecked omitted otherwise if we used FormData)
		form.querySelectorAll("input[data-nl-on]").forEach(function (input) {
			payload[input.name] = input.checked ? "1" : "0";
		});
		post({
			module: "HelpDesk",
			action: "MaterialAlertsApi",
			mode: "save_settings",
			payload: JSON.stringify(payload)
		}).then(function (err) {
			var msg = form.querySelector("[data-nl-msg]");
			msg.hidden = false;
			msg.textContent = err ? "Không lưu được cài đặt." : "Đã lưu cài đặt.";
		});
	});
})();
</script>
{/strip}
