{strip}
<div class="mk-mainpage-figma-root">
<div class="mk-mainpage-figma-inner mainpage-wrap mk-mp-v2">
	<section class="mk-mp-hero" aria-label="Chào mừng">
		<div class="mk-mp-hero__brand">
			<span class="mk-mp-brand">TDB</span>
			<h1 class="mk-mp-hello">{$MAINPAGE_GREETING.hello|escape:'html'}, {$MAINPAGE_GREETING.name|escape:'html'}!</h1>
			<p class="mk-mp-hello-sub">{$MAINPAGE_GREETING.subtitle|escape:'html'}</p>
		</div>
		{if $MAINPAGE_CAN_SEE_TEAM_STATUS}
		<form method="get" class="mainpage-global-filter mk-mp-filters" id="mainpage-global-filter-form">
			<input type="hidden" name="module" value="Home" />
			<input type="hidden" name="view" value="MainPage" />
			<input type="hidden" name="app" value="MANAGEMENT" />
			<div class="mainpage-global-filter-inner mk-mainpage-filter-row">
				<div class="mk-mainpage-filter-field">
					<label class="mainpage-global-filter-label" for="mainpage-filter-user">Người phụ trách</label>
					<select id="mainpage-filter-user" name="team_filter_user" class="form-control input-sm mainpage-global-filter-select">
						<option value="">— Tất cả —</option>
						{foreach from=$MAINPAGE_TEAM_FILTER_OPTIONS.users item=u}
							<option value="{$u.id}"{if $MAINPAGE_TEAM_FILTER_USER == $u.id} selected="selected"{/if}>{$u.name|escape:'html'}</option>
						{/foreach}
					</select>
				</div>
				<div class="mk-mainpage-filter-field">
					<label class="mainpage-global-filter-label" for="mainpage-filter-dept">Phòng ban</label>
					<select id="mainpage-filter-dept" name="team_filter_department" class="form-control input-sm mainpage-global-filter-select">
						<option value="">— Tất cả —</option>
						{foreach from=$MAINPAGE_TEAM_FILTER_OPTIONS.departments item=d}
							<option value="{$d|escape:'html'}"{if $MAINPAGE_TEAM_FILTER_DEPARTMENT == $d} selected="selected"{/if}>{$d|escape:'html'}</option>
						{/foreach}
					</select>
				</div>
				<div class="mk-mainpage-filter-field mk-mainpage-filter-field--date">
					<label class="mainpage-global-filter-label" for="mainpage-filter-date">Thời gian</label>
					<input id="mainpage-filter-date" type="date" name="team_filter_date" class="form-control input-sm mainpage-global-filter-date" value="{$MAINPAGE_TEAM_FILTER_DATE|escape:'html'}" />
				</div>
				<button type="submit" class="btn btn-sm mainpage-global-filter-btn"><i class="fa fa-filter"></i><span>{vtranslate('LBL_MK_FILTERS', 'Home')}</span></button>
			</div>
		</form>
		{/if}
	</section>

	<section class="mk-mp-actions" aria-label="Lối tắt nhanh">
		<button type="button" class="mk-mp-action mk-mp-action--blue" id="mainpage-announcement-add">
			<span class="mk-mp-action__eyebrow">Thông báo</span>
			<span class="mk-mp-action__title">Tạo thông báo mới</span>
			<span class="mk-mp-action__hint">Gửi tới user hoặc nhóm</span>
		</button>
		<a href="{$MAINPAGE_LINKS.calendar|escape:'html'}" class="mk-mp-action mk-mp-action--orange">
			<span class="mk-mp-action__eyebrow">Lịch</span>
			<span class="mk-mp-action__title">Mở lịch làm việc</span>
			<span class="mk-mp-action__hint">Xem tuần &amp; sự kiện</span>
		</a>
	</section>

	<section class="mk-mp-insight" aria-label="Tổng quan">
		<div class="mk-mp-insight__ring">
			<div class="mk-mp-ring" style="--mk-ring-a:{$MAINPAGE_KPI.announcements|default:0};--mk-ring-b:{$MAINPAGE_KPI.agenda|default:0};--mk-ring-c:0;--mk-ring-d:0">
				<div class="mk-mp-ring__center">
					<span class="mk-mp-ring__num">{$MAINPAGE_KPI.agenda|default:0}</span>
					<span class="mk-mp-ring__lbl">Lịch tuần</span>
				</div>
			</div>
		</div>
		<div class="mk-mp-insight__stats">
			<div class="mk-mp-stat mk-mp-stat--orange">
				<span class="mk-mp-stat__n">{$MAINPAGE_KPI.announcements|default:0}</span>
				<span class="mk-mp-stat__l">Thông báo</span>
			</div>
			<div class="mk-mp-stat mk-mp-stat--teal">
				<span class="mk-mp-stat__n">{$MAINPAGE_KPI.agenda|default:0}</span>
				<span class="mk-mp-stat__l">Sự kiện</span>
			</div>
		</div>
	</section>

	<div class="mk-mainpage-grid mk-mp-grid">
		<div class="mainpage-card agenda area-agenda mk-agenda-widget mk-mp-events">
			<div class="card-header subtle mk-agenda-widget__head">
				<div class="title">Sự kiện sắp tới</div>
				<div class="tab-group agenda-tabs mk-mp-tabs">
					<span class="tab active" data-agenda-panel="today">{vtranslate('LBL_MK_AGENDA_TODAY', 'Home')}</span>
					<span class="tab" data-agenda-panel="upcoming">{vtranslate('LBL_MK_AGENDA_UPCOMING', 'Home')}</span>
					<span class="tab" data-agenda-panel="ann">{vtranslate('LBL_MK_ANNOUNCEMENTS', 'Home')}</span>
					<a href="{$MAINPAGE_LINKS.calendar}" class="tab mk-agenda-widget__all" target="_blank" rel="noopener noreferrer">Xem tất cả</a>
				</div>
			</div>
			<div class="card-body mk-agenda-widget__body">
				{if $MAINPAGE_WEEK.days|@count gt 0}
				<div class="mk-mp-week" aria-label="{$MAINPAGE_WEEK.title|escape:'html'}">
					<div class="mk-mp-week__title">{$MAINPAGE_WEEK.title|escape:'html'}</div>
					<div class="mk-mp-week__days">
						{foreach from=$MAINPAGE_WEEK.days item=day}
							<div class="mk-mp-week__day{if $day.isToday} is-today{/if}{if $day.count gt 0} has-events{/if}">
								<span class="mk-mp-week__dow">{$day.label|escape:'html'}</span>
								<span class="mk-mp-week__num">{$day.dayNum|escape:'html'}</span>
								{if $day.count gt 0}<span class="mk-mp-week__dot">{$day.count}</span>{/if}
							</div>
						{/foreach}
					</div>
				</div>
				{/if}
				<div id="agenda-panel-today" class="agenda-panel">
					{if $MAINPAGE_AGENDA|@count gt 0}
						<ul class="agenda-list list-unstyled mk-agenda-widget__list">
							{foreach from=$MAINPAGE_AGENDA item=a}
								<li class="agenda-item agenda-item-row mk-agenda-widget__item" {if $a.color}style="border-left-color: {$a.color};"{/if}>
									<div class="mk-agenda-widget__meta">
										{if $a.timeDisplay}<span class="agenda-time">{$a.timeDisplay|escape:'html'}</span>{/if}
										{if $a.type}<span class="label label-default">{$a.type|escape:'html'}</span>{/if}
									</div>
									<a href="{$a.url}" class="text-primary agenda-item-title">{$a.title|escape:'html'}</a>
									{if $a.dateDisplay}<span class="agenda-date text-muted">{$a.dateDisplay|escape:'html'}</span>{/if}
								</li>
							{/foreach}
						</ul>
					{else}
						<div class="agenda-empty text-muted small">Chưa có lịch hôm nay.</div>
					{/if}
					<a href="{$MAINPAGE_LINKS.calendar}" class="btn btn-default btn-xs mk-agenda-widget__open">Mở lịch đầy đủ</a>
				</div>
				<div id="agenda-panel-upcoming" class="agenda-panel hide">
					{if $MAINPAGE_AGENDA_UPCOMING|@count gt 0}
						<ul class="agenda-list list-unstyled mk-agenda-widget__list">
							{foreach from=$MAINPAGE_AGENDA_UPCOMING item=a}
								<li class="agenda-item agenda-item-row mk-agenda-widget__item" {if $a.color}style="border-left-color: {$a.color};"{/if}>
									<div class="mk-agenda-widget__meta">
										{if $a.timeDisplay}<span class="agenda-time">{$a.timeDisplay|escape:'html'}</span>{/if}
										{if $a.type}<span class="label label-default">{$a.type|escape:'html'}</span>{/if}
									</div>
									<a href="{$a.url}" class="text-primary agenda-item-title">{$a.title|escape:'html'}</a>
									{if $a.dateDisplay}<span class="agenda-date text-muted">{$a.dateDisplay|escape:'html'}</span>{/if}
								</li>
							{/foreach}
						</ul>
					{else}
						<div class="agenda-empty text-muted small">Chưa có lịch sắp tới.</div>
					{/if}
					<a href="{$MAINPAGE_LINKS.calendar}" class="btn btn-default btn-xs mk-agenda-widget__open" target="_blank" rel="noopener noreferrer">Mở lịch đầy đủ</a>
				</div>
				<div id="agenda-panel-ann" class="agenda-panel hide">
					{if $MAINPAGE_ANNOUNCEMENTS|@count gt 0}
						<ul class="announcements-list list-unstyled mk-mp-ann-list">
							{foreach from=$MAINPAGE_ANNOUNCEMENTS item=ann}
								<li class="announcement-item ann-item-clickable" data-id="{$ann.id}" data-creatorid="{$ann.creatorid}" data-title="{$ann.title|escape:'html'}" data-creatorname="{$ann.creatorName|escape:'html'}" data-timeago="{$ann.timeAgo|escape:'html'}">
									<span class="ann-item-title">{$ann.title|escape:'html'|default:'(No title)'}</span>
									<span class="ann-item-time">{$ann.timeAgo|escape:'html'}</span>
								</li>
							{/foreach}
						</ul>
					{else}
						<div class="ann-empty text-muted small">Chưa có thông báo.</div>
					{/if}
				</div>
			</div>
		</div>

		<div class="mainpage-card shortcuts area-shortcuts">
			<div class="card-header subtle">
				<div class="title">{vtranslate('LBL_MK_MY_SHORTCUTS', 'Home')}</div>
			</div>
			<div class="card-body shortcuts-grid">
				{if $MAINPAGE_SHORTCUTS|@count gt 0}
					{foreach from=$MAINPAGE_SHORTCUTS item=sc}
						{if $sc.type eq 'info'}
							<span class="shortcut shortcut--info" title="{$sc.label|escape:'html'}">
								<span class="mk-shortcut-icon" aria-hidden="true">
									{if $sc.icon eq 'clock'}<svg width="18" height="18" viewBox="0 0 18 18" fill="none"><circle cx="9" cy="9" r="6.5" stroke="#0B3FB0" stroke-width="1.5"/><path d="M9 5.5V9L11.2 10.4" stroke="#0B3FB0" stroke-width="1.5" stroke-linecap="round"/></svg>{/if}
								</span>
								<span>{$sc.label|escape:'html'}</span>
								{if $sc.badge}<span class="badge blue">{$sc.badge|escape:'html'}</span>{/if}
							</span>
						{else}
							<a href="{$sc.url|escape:'html'}" class="shortcut">
								<span class="mk-shortcut-icon" aria-hidden="true">
									{if $sc.icon eq 'tasks'}<svg width="18" height="18" viewBox="0 0 18 18" fill="none"><rect x="2" y="2" width="14" height="14" rx="3" stroke="#0B3FB0" stroke-width="1.5"/><path d="M6 9.2L8.1 11.3L12.5 6.8" stroke="#0B3FB0" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
									{elseif $sc.icon eq 'calendar'}<svg width="18" height="18" viewBox="0 0 18 18" fill="none"><rect x="2.5" y="3.5" width="13" height="12" rx="2" stroke="#0B3FB0" stroke-width="1.5"/><path d="M2.5 7.5H15.5" stroke="#0B3FB0" stroke-width="1.5"/><path d="M6 2.5V5M12 2.5V5" stroke="#0B3FB0" stroke-width="1.5" stroke-linecap="round"/></svg>
									{/if}
								</span>
								<span>{$sc.label|escape:'html'}</span>
								{if $sc.badge gt 0}<span class="badge blue">{$sc.badge}</span>{/if}
							</a>
						{/if}
					{/foreach}
				{else}
					<p class="text-muted small" style="margin:0;">{vtranslate('LBL_NO_DATA_AVAILABLE', 'Vtiger')}</p>
				{/if}
			</div>
		</div>

		<script type="text/javascript">
		(function(){
			var tabs = document.querySelectorAll('.agenda-tabs [data-agenda-panel]');
			var panels = document.querySelectorAll('.agenda-panel');
			if (!tabs.length || !panels.length) return;
			function showPanel(id) {
				panels.forEach(function(p) {
					p.classList.add('hide');
					if (p.id === 'agenda-panel-' + id) p.classList.remove('hide');
				});
				tabs.forEach(function(t) {
					t.classList.toggle('active', t.getAttribute('data-agenda-panel') === id);
				});
			}
			tabs.forEach(function(t) {
				t.addEventListener('click', function() { showPanel(this.getAttribute('data-agenda-panel')); });
			});
		})();
		</script>
		<div class="mainpage-card time area-time">
			<div class="card-header subtle">
				<div class="title-block">
					<div class="title"><i class="fa fa-users"></i> Team Status</div>
					<div class="subtitle text-muted small">Nhân sự đang online / offline</div>
				</div>
			</div>
			<div class="card-body time-grid">
				{if $MAINPAGE_CAN_SEE_TEAM_STATUS}
					<div class="team-status-legend text-muted small">
						<span class="team-status-legend-item"><i class="fa fa-circle status-online"></i> Online</span>
						<span class="team-status-legend-item"><i class="fa fa-circle status-offline"></i> Offline</span>
					</div>
					<div class="team-status-list-wrap">
						{if $MAINPAGE_TEAM_STATUS|@count gt 0}
							<ul class="team-status-list list-unstyled">
								{foreach from=$MAINPAGE_TEAM_STATUS item=member}
									{if $member.status eq 'leave'}{continue}{/if}
									<li class="team-status-item team-status-{$member.status}">
										<span class="team-status-avatar">{$member.initial|escape:'html'}</span>
										<span class="team-status-name">{$member.name|escape:'html'}</span>
										<span class="team-status-badge status-{$member.status}">{$member.status_label|escape:'html'}</span>
									</li>
								{/foreach}
							</ul>
						{else}
							<div class="text-muted small">Chưa có dữ liệu thành viên.</div>
						{/if}
					</div>
				{else}
					{* User thường: xem thời gian phiên + lịch sử đăng nhập của mình *}
					{if $MAINPAGE_LOGIN_TIMESTAMP gt 0}
						<div class="logged-time-wrap">
							<div class="logged-time-value" id="mainpage-logged-time-display">{$MAINPAGE_LOGGED_TIME_DISPLAY|escape:'html'}</div>
							<div class="logged-time-label">Đã đăng nhập từ lúc bắt đầu phiên</div>
							<input type="hidden" id="mainpage-login-timestamp" value="{$MAINPAGE_LOGIN_TIMESTAMP}" />
						</div>
					{else}
						<div class="time-empty text-muted small">Đăng nhập lại để bắt đầu tính thời gian phiên làm việc.</div>
					{/if}
					<div class="login-history-section">
						<div class="login-history-title">Lịch sử đăng nhập</div>
						{if $MAINPAGE_LOGIN_HISTORY|@count gt 0}
							<ul class="login-history-list list-unstyled">
								{foreach from=$MAINPAGE_LOGIN_HISTORY item=hist}
									<li class="login-history-item">
										<span class="hist-time">{$hist.login_display|escape:'html'} → {$hist.logout_display|escape:'html'}</span>
										{if $hist.duration_display != '-'}<span class="hist-duration">{$hist.duration_display|escape:'html'}</span>{/if}
										<span class="hist-status status-{if $hist.status == 'Signed off'}off{else}on{/if}">{$hist.status|escape:'html'}</span>
									</li>
								{/foreach}
							</ul>
						{else}
							<div class="text-muted small">Chưa có lịch sử.</div>
						{/if}
					</div>
				{/if}
			</div>
		</div>
			</div>
		</div>
	</div>

	<div class="modal fade mk-ann-detail-modal" id="mainpage-announcement-detail-modal" tabindex="-1" role="dialog">
			<div class="modal-dialog ann-detail-dialog mk-ann-detail-dialog" role="document">
				<div class="modal-content mk-ann-detail-content">
					<button type="button" class="close ann-detail-close mk-ann-close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
					<div class="modal-body ann-detail-body mk-ann-detail-body">
						<div class="mk-ann-detail-layout">
							<section class="ann-detail-left mk-ann-detail-main" aria-label="Nội dung thông báo">
								<div class="mk-ann-post-head">
									<div class="mk-ann-detail-author ann-detail-author">
										<span class="ann-avatar ann-avatar-user mk-ann-avatar" id="ann-detail-avatar">H</span>
										<div class="mk-ann-detail-author-meta">
											<span class="ann-detail-name" id="ann-detail-name">-</span>
											<span class="ann-detail-time-badge" id="ann-detail-time">-</span>
										</div>
									</div>
									<div class="mk-ann-post-actions ann-detail-creator-actions hide">
										<button type="button" class="btn btn-link mk-ann-menu-btn" id="ann-detail-menu-btn" title="Tùy chọn" aria-haspopup="true" aria-expanded="false">&#8942;</button>
										<div class="mk-ann-menu hide" id="ann-detail-menu">
											<button type="button" class="mk-ann-menu-item mk-ann-menu-item--danger" id="ann-detail-delete-btn"><i class="fa fa-trash-o"></i> Xóa thông báo</button>
										</div>
									</div>
								</div>
								<div class="ann-detail-content mk-ann-post-body">
									<h2 class="ann-detail-title" id="ann-detail-title"></h2>
									<div class="ann-detail-desc" id="ann-detail-desc"></div>
								</div>
							</section>
							<aside class="ann-detail-right mk-ann-detail-side" aria-label="Tương tác">
								<div class="ann-detail-tabs mk-ann-tabs">
									<button type="button" class="ann-tab active" data-tab="comments">Comments <span class="badge" id="ann-detail-comments-badge">0</span></button>
									<button type="button" class="ann-tab" data-tab="subscribers">Subscribers <span class="badge" id="ann-detail-subscribers-badge">0</span></button>
								</div>
								<div id="ann-detail-panel-comments" class="ann-detail-panel">
									<ul class="ann-comments-list list-unstyled mk-ann-comments" id="ann-detail-comments-list"></ul>
									<div class="ann-add-comment mk-ann-composer">
										<div class="task-comment-toolbar mk-ann-composer-tools">
											<button type="button" class="btn btn-default btn-xs ann-detail-comment-upload-btn" title="Đính kèm file"><span class="fa fa-paperclip"></span></button>
											<input type="file" class="ann-detail-comment-file-input" accept="*" style="display:none">
											<span class="ann-detail-comment-file-name text-muted small"></span>
										</div>
										<textarea class="form-control" id="ann-detail-comment-input" rows="1" placeholder="Write a comment..."></textarea>
										<button type="button" class="btn btn-primary btn-sm" id="ann-detail-comment-add">Post</button>
									</div>
								</div>
								<div id="ann-detail-panel-subscribers" class="ann-detail-panel hide">
									<div class="ann-subscribers-list" id="ann-detail-subscribers-list"></div>
									<div id="ann-detail-subscriber-manage" class="hide">
										<div class="ann-subscriber-tags" id="ann-detail-subscriber-tags"></div>
										<label class="small">Thêm người nhận:</label>
										<select class="form-control select2 ann-detail-add-subscriber" id="ann-detail-add-subscriber" style="width:100%;" multiple="multiple">
											<optgroup label="Groups">
												{foreach from=$MAINPAGE_ACCESSIBLE_GROUPS key=gid item=gname}
													<option value="g_{$gid}" data-type="group" data-initial="G" data-name="{$gname|escape:'html'}">{$gname|escape:'html'}</option>
												{/foreach}
											</optgroup>
											<optgroup label="Users">
												{foreach from=$MAINPAGE_ASSIGNABLE_USERS key=uid item=uname}
													{assign var="initial" value=$uname|substr:0:1|upper}
													<option value="u_{$uid}" data-type="user" data-name="{$uname|escape:'html'}">{$uname|escape:'html'}</option>
												{/foreach}
											</optgroup>
										</select>
									</div>
								</div>
							</aside>
						</div>
					</div>
				</div>
			</div>
		</div>

		<div class="modal fade ann-add-modal mk-ann-add-modal" id="mainpage-announcement-modal" tabindex="-1" role="dialog">
			<div class="modal-dialog ann-add-modal-dialog mk-ann-add-dialog" role="document">
				<div class="modal-content ann-add-modal-content mk-ann-add-content">
					<div class="modal-header ann-add-modal-header mk-ann-add-header">
						<div>
							<p class="mk-ann-add-eyebrow">Share an update</p>
							<h4 class="modal-title">Tạo thông báo</h4>
						</div>
						<button type="button" class="close ann-add-close mk-ann-close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
					</div>
					<div class="modal-body ann-add-modal-body mk-ann-add-body">
						<form id="mainpage-announcement-form" class="ann-add-form mk-ann-add-form">
							<div class="form-group ann-form-group">
								<label for="ann-title" class="ann-label">Tiêu đề</label>
								<input type="text" class="form-control ann-input" id="ann-title" name="title" placeholder="Ví dụ: Nhắc cập nhật địa chỉ cá nhân" autocomplete="off" />
							</div>
							<div class="form-group ann-form-group mk-ann-editor-group">
								<label for="ann-description" class="ann-label">Nội dung</label>
								<textarea class="form-control ann-input ann-textarea" id="ann-description" name="announcement" rows="6" placeholder="Viết nội dung thông báo..."></textarea>
							</div>
							<div class="form-group ann-form-group">
								<label for="ann-subscribers" class="ann-label">Người nhận</label>
								<select class="form-control select2 ann-subscribers-select ann-input" id="ann-subscribers" name="ann_subscribers[]" multiple="multiple" style="width:100%;">
									<optgroup label="Groups">
										{foreach from=$MAINPAGE_ACCESSIBLE_GROUPS key=gid item=gname}
											<option value="g_{$gid}" data-type="group" data-initial="G" data-name="{$gname|escape:'html'}">{$gname|escape:'html'}</option>
										{/foreach}
									</optgroup>
									<optgroup label="Users">
										{foreach from=$MAINPAGE_ASSIGNABLE_USERS key=uid item=uname}
											{assign var="initial" value=$uname|substr:0:1|upper}
											<option value="u_{$uid}" data-type="user" data-name="{$uname|escape:'html'}"{if $uid == $MAINPAGE_CURRENT_USER_ID} data-me="1"{/if}>{if $uid == $MAINPAGE_CURRENT_USER_ID}{$uname|escape:'html'} (Me){else}{$uname|escape:'html'}{/if}</option>
										{/foreach}
									</optgroup>
								</select>
								<small class="ann-hint">Chọn User hoặc Group. Để trống = gửi cho tất cả.</small>
							</div>
							<div class="ann-add-row mk-ann-add-row">
								<div class="form-group ann-form-group ann-form-group-inline">
									<label for="ann-lasts" class="ann-label">Thời gian hiển thị</label>
									<select class="form-control ann-input ann-select" id="ann-lasts" name="lasts">
										<option value="24">24 giờ</option>
										<option value="48">48 giờ</option>
										<option value="168">7 ngày</option>
										<option value="0">Đến khi xóa</option>
									</select>
								</div>
								<div class="ann-check-group mk-ann-checks">
									<label class="ann-checkbox-label"><input type="checkbox" id="ann-allow-comments" name="allow_comments" class="ann-checkbox" checked /> Cho phép bình luận</label>
									<label class="ann-checkbox-label"><input type="checkbox" id="ann-pin" name="pin" class="ann-checkbox" /> Ghim lên đầu</label>
								</div>
							</div>
						</form>
					</div>
					<div class="modal-footer ann-add-modal-footer mk-ann-add-footer">
						<button type="button" class="btn btn-default ann-btn-cancel" data-dismiss="modal">Hủy</button>
						<button type="button" class="btn btn-primary ann-btn-submit" id="mainpage-announcement-submit">Đăng thông báo</button>
					</div>
				</div>
			</div>
		</div>

	<footer class="mk-mainpage-footer" role="contentinfo">
		<span>&copy; 2026 TDB. All rights reserved.</span>
		<span class="mk-mainpage-footer-links">
			<a href="javascript:void(0)">Documentation</a>
			<a href="javascript:void(0)">Privacy Policy</a>
			<a href="javascript:void(0)">Terms of Service</a>
		</span>
	</footer>
</div>
</div>


<script type="text/javascript">
(function() {
	/* Chuyển modal ra body để tránh backdrop che modal (stacking context) */
	var addModal = document.getElementById('mainpage-announcement-modal');
	var detailModalEl = document.getElementById('mainpage-announcement-detail-modal');
	if (addModal && addModal.parentNode !== document.body) document.body.appendChild(addModal);
	if (detailModalEl && detailModalEl.parentNode !== document.body) document.body.appendChild(detailModalEl);

	var addBtn = document.getElementById('mainpage-announcement-add');
	var modal = document.getElementById('mainpage-announcement-modal');
	var submitBtn = document.getElementById('mainpage-announcement-submit');
	var titleInput = document.getElementById('ann-title');
	var descInput = document.getElementById('ann-description');
	var $subSelect = jQuery('#ann-subscribers');
	if (!addBtn || !modal || !submitBtn) return;

	function decodeHtmlEntities(str) {
		if (!str) return '';
		var txt = document.createElement('textarea');
		txt.innerHTML = str;
		return txt.value;
	}

	function subscriberOptionTemplate(id, text, element) {
		var type = 'user';
		var name = decodeHtmlEntities(text || '');
		if (element) {
			type = element.getAttribute('data-type') || (id && id.indexOf('g_') === 0 ? 'group' : 'user');
			name = decodeHtmlEntities(element.getAttribute('data-name') || element.textContent || text);
		} else if (id) {
			type = id.indexOf('g_') === 0 ? 'group' : 'user';
		}
		var initial = type === 'group' ? 'G' : (name ? name.charAt(0).toUpperCase() : '?');
		var circleClass = type === 'group' ? 'ann-sub-circle ann-sub-circle-group' : 'ann-sub-circle ann-sub-circle-user';
		return '<span class="ann-sub-option"><span class="' + circleClass + '">' + initial + '</span> ' + name + '</span>';
	}

	if ($subSelect.length && typeof $subSelect.select2 === 'function') {
		$subSelect.select2({
			placeholder: 'Chọn User hoặc Group...',
			allowClear: true,
			templateResult: function(state) {
				if (!state || !state.id) return state.text;
				return subscriberOptionTemplate(state.id, state.text, state.element);
			},
			templateSelection: function(data) {
				if (!data || !data.id) return data.text || '';
				return subscriberOptionTemplate(data.id, data.text, data.element);
			}
		});
	}

	var annDescCkId = 'ann-description';
	var ckEditorToolbar = [
		{ name: 'basic', items: [ 'Bold', 'Italic', 'Underline', '-', 'TextColor', 'BGColor', '-', 'Link', 'Unlink', '-', 'NumberedList', 'BulletedList', '-', 'Table', 'Smiley', '-', 'RemoveFormat' ] }
	];
	var annCkInitPending = false;

	function destroyAnnouncementCkEditor() {
		if (typeof CKEDITOR === 'undefined') {
			return;
		}
		var inst = CKEDITOR.instances[annDescCkId];
		if (inst) {
			try {
				inst.updateElement();
			} catch (e1) { /* ignore */ }
			try {
				inst.destroy(true);
			} catch (e2) {
				try { CKEDITOR.remove(inst); } catch (e3) { /* ignore */ }
			}
		}
		var $ta = jQuery('#' + annDescCkId);
		if ($ta.length) {
			$ta.siblings('.cke').remove();
			$ta.parent().find('.cke').remove();
			$ta.show().css('visibility', 'visible');
		}
		annCkInitPending = false;
	}

	function initAnnouncementCkEditor() {
		if (typeof CKEDITOR === 'undefined' || typeof Vtiger_CkEditor_Js === 'undefined') {
			return;
		}
		if (annCkInitPending) {
			return;
		}
		destroyAnnouncementCkEditor();
		var $ta = jQuery('#' + annDescCkId);
		if (!$ta.length) {
			return;
		}
		annCkInitPending = true;
		var ck = new Vtiger_CkEditor_Js();
		ck.loadCkEditor($ta, {
			height: 180,
			toolbar: ckEditorToolbar
		});
		setTimeout(function () {
			annCkInitPending = false;
		}, 300);
	}

	function getAnnouncementContent() {
		if (typeof CKEDITOR !== 'undefined' && CKEDITOR.instances[annDescCkId]) {
			return CKEDITOR.instances[annDescCkId].getData();
		}
		return descInput ? descInput.value : '';
	}

	jQuery(modal).off('shown.bs.modal.mkAnnCk hidden.bs.modal.mkAnnCk');
	jQuery(modal).on('shown.bs.modal.mkAnnCk', function() {
		setTimeout(function() { initAnnouncementCkEditor(); }, 80);
	}).on('hidden.bs.modal.mkAnnCk', function() {
		destroyAnnouncementCkEditor();
		if (descInput) {
			descInput.value = '';
		}
	});

	addBtn.addEventListener('click', function() {
		if (titleInput) titleInput.value = '';
		if (descInput) descInput.value = '';
		var lastsSelect = document.getElementById('ann-lasts');
		if (lastsSelect) lastsSelect.value = '24';
		if ($subSelect.length && $subSelect.data('select2')) {
			$subSelect.val(null).trigger('change');
		}
		jQuery(modal).modal('show');
	});

	submitBtn.addEventListener('click', function() {
		var title = titleInput ? titleInput.value.trim() : '';
		var announcement = getAnnouncementContent();
		if (typeof announcement !== 'string') announcement = '';
		announcement = announcement.trim();
		var raw = $subSelect.length ? ($subSelect.val() || []) : [];
		var subscriberIds = [];
		var subscriberGroupIds = [];
		raw.forEach(function(v) {
			if (v && v.indexOf('u_') === 0) subscriberIds.push(v.replace('u_', ''));
			else if (v && v.indexOf('g_') === 0) subscriberGroupIds.push(v.replace('g_', ''));
		});
		var params = {
			module: 'Home',
			action: 'SaveAnnouncementAjax',
			title: title || 'Announcement',
			announcement: announcement,
			subscriber_ids: subscriberIds.length ? subscriberIds.join(',') : '',
			subscriber_group_ids: subscriberGroupIds.length ? subscriberGroupIds.join(',') : ''
		};
		submitBtn.disabled = true;
		app.request.post({ data: params }).then(function(err, data) {
			submitBtn.disabled = false;
			if (err) {
				app.helper.showAlert({ title: app.vtranslate('JS_MESSAGE'), text: err.message || 'Error saving.' });
				return;
			}
			jQuery(modal).modal('hide');
			if (app.helper && app.helper.showSuccessNotification) {
				app.helper.showSuccessNotification({ message: 'Announcement saved.' });
			}
			window.location.reload();
		});
	});

	var detailModal = document.getElementById('mainpage-announcement-detail-modal');
	var currentDetailId = null;
	var currentDetailAnnouncement = null;
	var $detailAddSub = jQuery('#ann-detail-add-subscriber');
	var detailAddSubSelect2Inited = false;
	var detailCommentsPollTimer = null;
	var DETAIL_POLL_INTERVAL_MS = 4000;

	if (!jQuery('#ann-comment-lightbox').length) {
		jQuery('body').append('<div id="ann-comment-lightbox" class="ann-comment-lightbox"><div class="ann-comment-lightbox-backdrop"></div><div class="ann-comment-lightbox-content"><button type="button" class="ann-comment-lightbox-close" aria-label="Close">&times;</button><img class="ann-comment-lightbox-img" alt="" /><a href="#" class="ann-comment-lightbox-download" target="_blank" download><span class="fa fa-download"></span> Download</a></div></div>');
		jQuery(document).on('click', '#mainpage-announcement-detail-modal .ann-comment-attachment a', function(e) {
			var link = jQuery(this);
			var img = link.find('img.ann-comment-img');
			if (img.length) {
				e.preventDefault();
				var src = img.attr('src');
				var href = link.attr('href');
				if (!src) return;
				var lb = jQuery('#ann-comment-lightbox');
				lb.find('.ann-comment-lightbox-img').attr('src', src);
				lb.find('.ann-comment-lightbox-download').attr('href', href || src).attr('download', '');
				lb.show();
			}
		});
		jQuery(document).on('click', '#ann-comment-lightbox .ann-comment-lightbox-close, #ann-comment-lightbox .ann-comment-lightbox-backdrop', function() {
			jQuery('#ann-comment-lightbox').hide();
		});
	}

	function renderDetailComments(comments) {
		var list = jQuery('#ann-detail-comments-list');
		list.empty();
		var nameColors = ['#db2777', '#ea580c', '#2563eb', '#0B3FB0', '#7c3aed', '#0891b2'];
		(comments || []).forEach(function(c, idx) {
			var attHtml = '';
			(c.attachments || []).forEach(function(a) {
				var ext = (a.name || '').split('.').pop().toLowerCase();
				var isImg = /^(jpg|jpeg|png|gif|webp|bmp)$/.test(ext);
				var safeName = (a.name || 'file').replace(/</g,'&lt;').replace(/>/g,'&gt;');
				var url = (a.url || '#').replace(/"/g,'&quot;');
				var imgUrl = isImg ? url.replace('action=DownloadAnnouncementCommentFile','action=InlineAnnouncementCommentFile') : url;
				if (isImg) {
					attHtml += '<div class="ann-comment-attachment"><a href="' + url + '" target="_blank"><img src="' + imgUrl + '" alt="" class="ann-comment-img" /></a></div>';
				} else {
					attHtml += '<div class="ann-comment-attachment"><a href="' + url + '" target="_blank" class="ann-comment-file-link">' + safeName + '</a></div>';
				}
			});
			var uname = decodeHtmlEntities(c.userName || '');
			var initial = uname ? uname.charAt(0).toUpperCase() : '?';
			var color = nameColors[idx % nameColors.length];
			var safeText = (c.comment_text || '').replace(/</g,'&lt;').replace(/>/g,'&gt;');
			list.append(
				'<li class="ann-comment-item mk-ann-comment">' +
					'<span class="ann-avatar ann-avatar-user ann-avatar-sm mk-ann-comment-avatar" style="background:' + color + '">' + initial + '</span>' +
					'<div class="mk-ann-comment-body">' +
						'<div class="mk-ann-comment-line">' +
							'<span class="mk-ann-comment-name" style="color:' + color + '">' + (uname || 'User') + '</span>' +
							'<span class="mk-ann-comment-time">' + (c.timeAgo || '') + '</span>' +
						'</div>' +
						'<div class="ann-comment-text mk-ann-comment-text">' + safeText + '</div>' +
						attHtml +
					'</div>' +
				'</li>'
			);
		});
		jQuery('#ann-detail-comments-badge').text((comments || []).length);
	}

	function pollDetailComments() {
		if (!currentDetailId) return;
		app.request.post({ data: { module: 'Home', action: 'GetAnnouncementDetailAjax', id: currentDetailId } }).then(function(err, data) {
			if (err || !currentDetailId) return;
			var res = (data && data.result) ? data.result : (data || {});
			if (res.comments && res.announcement) {
				renderDetailComments(res.comments);
				var subCount = (res.announcement.subscribers && res.announcement.subscribers.length) ? res.announcement.subscribers.length : 0;
				jQuery('#ann-detail-subscribers-badge').text(subCount);
			}
		});
	}

	function startDetailCommentsPoll() {
		stopDetailCommentsPoll();
		detailCommentsPollTimer = setInterval(pollDetailComments, DETAIL_POLL_INTERVAL_MS);
	}

	function stopDetailCommentsPoll() {
		if (detailCommentsPollTimer) {
			clearInterval(detailCommentsPollTimer);
			detailCommentsPollTimer = null;
		}
	}

	function renderSubscriberTags(subscribers) {
		var container = jQuery('#ann-detail-subscriber-tags');
		container.empty();
		if (!subscribers || !subscribers.length) return;
		subscribers.forEach(function(s) {
			var type = s.type || 'user';
			var id = s.id;
			var name = (s.name || '').replace(/</g, '&lt;').replace(/>/g, '&gt;');
			var initial = type === 'group' ? 'G' : (name ? name.charAt(0).toUpperCase() : '?');
			var circleClass = type === 'group' ? 'ann-sub-circle ann-sub-circle-group' : 'ann-sub-circle ann-sub-circle-user';
			var pill = jQuery('<span class="ann-sub-pill">' +
				'<span class="' + circleClass + '">' + initial + '</span> ' +
				'<span class="ann-sub-name">' + name + '</span> ' +
				'<button type="button" class="ann-sub-remove" data-type="' + type + '" data-id="' + id + '" aria-label="Remove">&times;</button></span>');
			container.append(pill);
		});
	}

	function initDetailAddSubscriberSelect2() {
		if (detailAddSubSelect2Inited || !$detailAddSub.length || typeof $detailAddSub.select2 !== 'function') return;
		$detailAddSub.select2({
			placeholder: 'Thêm User hoặc Group...',
			allowClear: true,
			templateResult: function(state) {
				if (!state || !state.id) return state.text;
				return subscriberOptionTemplate(state.id, state.text, state.element);
			},
			templateSelection: function(data) {
				if (!data || !data.id) return data.text || '';
				return subscriberOptionTemplate(data.id, data.text, data.element);
			}
		});
		detailAddSubSelect2Inited = true;
	}

	function openAnnouncementDetail(announcementId) {
		currentDetailId = announcementId;
		currentDetailAnnouncement = null;
		app.request.post({ data: { module: 'Home', action: 'GetAnnouncementDetailAjax', id: announcementId } }).then(function(err, data) {
			var res = (data && data.result) ? data.result : (data || {});
			if (err || !res.announcement) {
				if (app.helper && app.helper.showAlert) app.helper.showAlert({ title: '', text: (err && err.message) ? err.message : 'Cannot load.' });
				return;
			}
			var a = res.announcement;
			currentDetailAnnouncement = a;
			var comments = res.comments || [];
			var initial = (a.creatorName && a.creatorName.length) ? a.creatorName.charAt(0).toUpperCase() : '?';
			jQuery('#ann-detail-avatar').text(initial).attr('class', 'ann-avatar ann-avatar-user mk-ann-avatar');
			jQuery('#ann-detail-name').text(decodeHtmlEntities(a.creatorName || '-'));
			jQuery('#ann-detail-time').text(a.timeAgo || '');
			jQuery('#ann-detail-title').text(decodeHtmlEntities(a.title || '(No title)'));
			jQuery('#ann-detail-desc').html(a.announcement || '');
			renderDetailComments(comments);
			var subCount = (a.subscribers && a.subscribers.length) ? a.subscribers.length : 0;
			jQuery('#ann-detail-subscribers-badge').text(subCount);
			var subList = jQuery('#ann-detail-subscribers-list');
			var manageDiv = jQuery('#ann-detail-subscriber-manage');
			var creatorActions = jQuery('.ann-detail-creator-actions');
			if (a.isCreator) {
				creatorActions.removeClass('hide');
				subList.empty().addClass('hide');
				manageDiv.removeClass('hide');
				renderSubscriberTags(a.subscribers || []);
				initDetailAddSubscriberSelect2();
				if ($detailAddSub.length && $detailAddSub.data('select2')) {
					$detailAddSub.val(null).trigger('change');
				}
			} else {
				creatorActions.addClass('hide');
				manageDiv.addClass('hide');
				subList.removeClass('hide').empty();
				if (a.assignedToUsersStr) subList.append('<div class="small"><strong>Users:</strong> ' + (a.assignedToUsersStr || '-') + '</div>');
				if (a.assignedToGroupsStr) subList.append('<div class="small"><strong>Groups:</strong> ' + (a.assignedToGroupsStr || '-') + '</div>');
				if (!a.assignedToUsersStr && !a.assignedToGroupsStr) subList.append('<div class="small text-muted">All</div>');
			}
			jQuery('#ann-detail-comment-input').val('');
			jQuery(detailModal).modal('show');
			startDetailCommentsPoll();
		});
	}

	jQuery(detailModal).on('hidden.bs.modal', function() {
		stopDetailCommentsPoll();
		currentDetailId = null;
		currentDetailAnnouncement = null;
	});

	jQuery(document).on('click', '.ann-item-clickable', function() {
		var id = jQuery(this).data('id');
		if (id) openAnnouncementDetail(id);
	});

	jQuery(detailModal).on('click', '.ann-tab', function() {
		var tab = jQuery(this).data('tab');
		jQuery(detailModal).find('.ann-tab').removeClass('active');
		jQuery(this).addClass('active');
		jQuery('#ann-detail-panel-comments').toggleClass('hide', tab !== 'comments');
		jQuery('#ann-detail-panel-subscribers').toggleClass('hide', tab !== 'subscribers');
	});

	function updateDetailSubscribers(subscriberIds, subscriberGroupIds, callback) {
		if (!currentDetailId) return;
		var uIds = Array.isArray(subscriberIds) ? subscriberIds : (subscriberIds || '').toString().split(',').filter(Boolean);
		var gIds = Array.isArray(subscriberGroupIds) ? subscriberGroupIds : (subscriberGroupIds || '').toString().split(',').filter(Boolean);
		app.request.post({
			data: {
				module: 'Home',
				action: 'UpdateAnnouncementSubscribersAjax',
				id: currentDetailId,
				subscriber_ids: uIds.join(','),
				subscriber_group_ids: gIds.join(',')
			}
		}).then(function(err, data) {
			if (err) {
				if (app.helper && app.helper.showAlert) app.helper.showAlert({ title: '', text: err.message || 'Error.' });
				return;
			}
			var res = (data && data.result) ? data.result : (data || {});
			if (res.announcement) {
				currentDetailAnnouncement = res.announcement;
				renderSubscriberTags(res.announcement.subscribers || []);
				jQuery('#ann-detail-subscribers-badge').text((res.announcement.subscribers && res.announcement.subscribers.length) ? res.announcement.subscribers.length : 0);
			}
			if (callback) callback(err, data);
		});
	}

	jQuery(detailModal).on('click', '.ann-sub-remove', function() {
		var btn = jQuery(this);
		var type = btn.data('type');
		var id = parseInt(btn.data('id'), 10);
		if (!currentDetailAnnouncement || !currentDetailAnnouncement.subscribers) return;
		var subs = currentDetailAnnouncement.subscribers.filter(function(s) {
			return !(String(s.type) === type && parseInt(s.id, 10) === id);
		});
		var userIds = [];
		var groupIds = [];
		subs.forEach(function(s) {
			if (s.type === 'group') groupIds.push(parseInt(s.id, 10));
			else userIds.push(parseInt(s.id, 10));
		});
		updateDetailSubscribers(userIds, groupIds);
	});

	$detailAddSub.on('change', function() {
		var selected = $detailAddSub.val();
		if (!selected || !selected.length || !currentDetailAnnouncement) return;
		var subs = (currentDetailAnnouncement.subscribers || []).slice();
		var existingKeys = {};
		subs.forEach(function(s) {
			existingKeys[s.type + '_' + s.id] = true;
		});
		selected.forEach(function(v) {
			if (!v) return;
			var type = v.indexOf('g_') === 0 ? 'group' : 'user';
			var id = parseInt(v.replace('u_', '').replace('g_', ''), 10);
			if (existingKeys[type + '_' + id]) return;
			existingKeys[type + '_' + id] = true;
			var opt = $detailAddSub.find('option[value="' + v.replace(/"/g, '\\"') + '"]');
			var name = opt.length ? (opt.attr('data-name') || opt.text()) : ('#' + id);
			subs.push({ type: type, id: id, name: name });
		});
		var userIds = [];
		var groupIds = [];
		subs.forEach(function(s) {
			if (s.type === 'group') groupIds.push(parseInt(s.id, 10));
			else userIds.push(parseInt(s.id, 10));
		});
		$detailAddSub.val(null).trigger('change');
		updateDetailSubscribers(userIds, groupIds);
	});

	jQuery('#ann-detail-menu-btn').on('click', function(e) {
		e.preventDefault();
		e.stopPropagation();
		var $menu = jQuery('#ann-detail-menu');
		var open = !$menu.hasClass('hide');
		$menu.toggleClass('hide', open);
		jQuery(this).attr('aria-expanded', open ? 'false' : 'true');
	});
	jQuery(document).on('click.mkAnnMenu', function() {
		jQuery('#ann-detail-menu').addClass('hide');
		jQuery('#ann-detail-menu-btn').attr('aria-expanded', 'false');
	});
	jQuery('#ann-detail-menu').on('click', function(e) {
		e.stopPropagation();
	});

	jQuery('#ann-detail-delete-btn').on('click', function() {
		if (!currentDetailId) return;
		if (!confirm('Bạn có chắc muốn xóa thông báo này?')) return;
		var btn = this;
		btn.disabled = true;
		app.request.post({ data: { module: 'Home', action: 'DeleteAnnouncementAjax', id: currentDetailId } }).then(function(err, data) {
			btn.disabled = false;
			if (err) {
				if (app.helper && app.helper.showAlert) app.helper.showAlert({ title: '', text: err.message || 'Không thể xóa.' });
				return;
			}
			jQuery(detailModal).modal('hide');
			jQuery('.ann-item-clickable[data-id="' + currentDetailId + '"]').closest('li').fadeOut(300, function() {
				jQuery(this).remove();
			});
			if (app.helper && app.helper.showSuccessNotification) {
				app.helper.showSuccessNotification({ message: 'Đã xóa thông báo.' });
			}
			currentDetailId = null;
			currentDetailAnnouncement = null;
		});
	});

	jQuery(document).on('click', '.ann-detail-comment-upload-btn', function(e) {
		e.preventDefault();
		jQuery('#mainpage-announcement-detail-modal .ann-detail-comment-file-input').trigger('click');
	});
	jQuery(document).on('change', '#mainpage-announcement-detail-modal .ann-detail-comment-file-input', function() {
		var input = jQuery(this);
		var file = input[0].files && input[0].files[0];
		jQuery('.ann-detail-comment-file-name').text(file ? file.name : '').toggleClass('hidden', !file);
	});

	jQuery('#ann-detail-comment-add').on('click', function() {
		if (!currentDetailId) return;
		var text = jQuery('#ann-detail-comment-input').val();
		var fileInput = jQuery('#mainpage-announcement-detail-modal .ann-detail-comment-file-input')[0];
		var file = fileInput && fileInput.files && fileInput.files[0];
		if ((!text || !text.trim()) && !file) return;
		var btn = this;
		btn.disabled = true;
		var done = function(err, data) {
			btn.disabled = false;
			if (err) {
				if (app.helper && app.helper.showAlert) app.helper.showAlert({ title: '', text: err.message || 'Error.' });
				return;
			}
			jQuery('#ann-detail-comment-input').val('');
			jQuery('#mainpage-announcement-detail-modal .ann-detail-comment-file-input').val('');
			jQuery('.ann-detail-comment-file-name').text('').addClass('hidden');
			var res = (data && data.result) ? data.result : (data || {});
			renderDetailComments(res.comments || []);
		};
		if (file) {
			var fd = new FormData();
			fd.append('module', 'Home');
			fd.append('action', 'AddAnnouncementCommentAjax');
			fd.append('id', currentDetailId);
			fd.append('comment_text', (text || ' ').trim());
			fd.append('filename', file, file.name || 'file');
			jQuery.ajax({ url: 'index.php', type: 'POST', data: fd, processData: false, contentType: false, dataType: 'json' })
				.done(function(data) { done(null, data); })
				.fail(function() { done({ message: 'Request failed' }); });
		} else {
			app.request.post({ data: { module: 'Home', action: 'AddAnnouncementCommentAjax', id: currentDetailId, comment_text: text.trim() } }).then(done);
		}
	});
})();

(function() {
	var el = document.getElementById('mainpage-logged-time-display');
	var tsEl = document.getElementById('mainpage-login-timestamp');
	if (!el || !tsEl) return;
	var loginTs = parseInt(tsEl.value, 10);
	if (!loginTs) return;
	function formatLoggedTime(seconds) {
		seconds = Math.floor(seconds);
		if (seconds < 60) return seconds + ' giây';
		if (seconds < 3600) return Math.floor(seconds / 60) + ' phút';
		var h = Math.floor(seconds / 3600);
		var m = Math.floor((seconds % 3600) / 60);
		return m > 0 ? h + 'h ' + m + 'm' : h + 'h';
	}
	function update() {
		var sec = Math.max(0, Math.floor(Date.now() / 1000) - loginTs);
		el.textContent = formatLoggedTime(sec);
	}
	update();
	setInterval(update, 60000);
})();
</script>
{/strip}
