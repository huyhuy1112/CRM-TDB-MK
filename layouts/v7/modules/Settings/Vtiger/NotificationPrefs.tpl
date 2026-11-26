{*+***********************************************************************************
 * Settings → Quản lý thông báo (per-user toggles + company R1–R4 schedule for admin)
 *************************************************************************************}
{strip}
<div class="nk-notif-prefs" id="nk-notif-prefs">
	<div class="nk-notif-prefs__hero">
		<p class="nk-notif-prefs__eyebrow">Cá nhân</p>
		<h1 class="nk-notif-prefs__title">{vtranslate('LBL_NK_NOTIFICATION_PREFS', $QUALIFIED_MODULE)}</h1>
		<p class="nk-notif-prefs__desc">{vtranslate('LBL_NK_NOTIFICATION_PREFS_DESC', $QUALIFIED_MODULE)}</p>
	</div>

	{if $NK_R1_IS_ADMIN}
		{foreach from=$NK_RX_STAGES item=STAGE}
			{assign var=RX value=$NK_RX_SETTINGS[$STAGE]}
			{assign var=META value=$NK_RX_META[$STAGE]}
			{assign var=RX_DAYS value=','|explode:$RX.work_days}
			<section class="nk-notif-prefs__card nk-notif-prefs__card--r1" id="nk-{$STAGE}-settings-card" data-stage="{$STAGE|escape}">
				<p class="nk-notif-prefs__eyebrow" style="padding:16px 28px 0;margin:0">Công ty · Chỉ admin</p>
				<h2 class="nk-notif-prefs__group-title">{$META.title|escape}</h2>
				<p class="nk-notif-prefs__r1-desc">{$META.desc|escape}</p>
				<form class="nk-r1-form js-nk-rx-settings-form" data-stage="{$STAGE|escape}" autocomplete="off">
					<input type="hidden" name="stage" value="{$STAGE|escape}" />
					<div class="nk-r1-grid">
						<label class="nk-r1-field">
							<span>Giờ bắt đầu</span>
							<input type="time" name="work_start" value="{$RX.work_start|escape}" required />
						</label>
						<label class="nk-r1-field">
							<span>Giờ kết thúc</span>
							<input type="time" name="work_end" value="{$RX.work_end|escape}" required />
						</label>
						<label class="nk-r1-field">
							<span>Khoảng cách nhắc (giờ)</span>
							<input type="number" name="gap_hours" min="1" max="24" value="{$RX.gap_hours|escape}" required />
						</label>
						<label class="nk-r1-field">
							<span>Số lần tối đa trước Ngưng CSKH</span>
							<input type="number" name="max_attempts" min="1" max="20" value="{$RX.max_attempts|escape}" required />
						</label>
					</div>
					<div class="nk-r1-days">
						<span class="nk-r1-days__label">Ngày làm việc</span>
						<div class="nk-r1-days__row">
							{foreach from=$NK_R1_DAY_LABELS key=DCODE item=DLABEL}
								<label class="nk-r1-day">
									<input type="checkbox" class="js-nk-r1-day" value="{$DCODE}" {if in_array((string)$DCODE, $RX_DAYS)}checked{/if} />
									<span>{$DLABEL}</span>
								</label>
							{/foreach}
						</div>
					</div>
					<div class="nk-notif-prefs__actions" style="padding: 8px 28px 20px;">
						<button type="submit" class="btn btn-success nk-notif-prefs__save">{$META.save_label|escape}</button>
						<span class="nk-notif-prefs__hint js-nk-rx-status" aria-live="polite"></span>
					</div>
				</form>
			</section>
		{/foreach}
	{else}
		{foreach from=$NK_RX_STAGES item=STAGE}
			{assign var=RX value=$NK_RX_SETTINGS[$STAGE]}
			{assign var=META value=$NK_RX_META[$STAGE]}
			<section class="nk-notif-prefs__card">
				<h2 class="nk-notif-prefs__group-title">{$META.title|escape}</h2>
				<p class="nk-notif-prefs__r1-desc" style="padding:0 28px 20px">
					Công ty đang dùng khung <strong>{$RX.work_start|escape}–{$RX.work_end|escape}</strong>,
					nhắc mỗi <strong>{$RX.gap_hours|escape} giờ</strong>, tối đa <strong>{$RX.max_attempts|escape} lần</strong>.
					Chỉ admin được chỉnh.
				</p>
			</section>
		{/foreach}
	{/if}

	<form id="nk-notif-prefs-form" class="nk-notif-prefs__form" autocomplete="off">
		<section class="nk-notif-prefs__card">
			<h2 class="nk-notif-prefs__group-title">Âm thanh chuông</h2>
			<label class="nk-notif-prefs__row">
				<span class="nk-notif-prefs__label">Bật âm thanh khi có thông báo mới</span>
				<input type="checkbox" name="sound_enabled" class="nk-notif-prefs__switch" value="1" {if $NK_NOTIF_SOUND.enabled}checked{/if} />
			</label>
		</section>

		{foreach from=$NK_NOTIF_GROUPS key=GROUP_NAME item=ITEMS}
			<section class="nk-notif-prefs__card">
				<h2 class="nk-notif-prefs__group-title">{$GROUP_NAME|escape}</h2>
				{foreach from=$ITEMS item=ITEM}
					<label class="nk-notif-prefs__row">
						<span class="nk-notif-prefs__label">{$ITEM.label|escape}</span>
						<input type="checkbox" class="nk-notif-prefs__switch js-nk-notif-channel" name="channels[{$ITEM.key|escape}]" data-channel="{$ITEM.key|escape}" value="1" {if $ITEM.enabled}checked{/if} />
					</label>
				{/foreach}
			</section>
		{/foreach}

		<div class="nk-notif-prefs__actions">
			<button type="submit" class="btn btn-success nk-notif-prefs__save">{vtranslate('LBL_SAVE', $QUALIFIED_MODULE)}</button>
			<span class="nk-notif-prefs__hint" id="nk-notif-prefs-status" aria-live="polite"></span>
		</div>
	</form>
</div>
{/strip}
