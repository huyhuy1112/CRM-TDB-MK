{* All Contacts — Lovable layout (Leads / Potentials) *}
{strip}
<div class="mk-leads-header">
	<header class="mk-leads-action-header" role="region" aria-label="{vtranslate('Contacts', 'Contacts')}">
		<div class="mk-leads-action-header__text">
			<h1 class="mk-leads-action-header__title">{vtranslate('LBL_MK_ALL_CONTACTS', 'Contacts')}</h1>
			<p class="mk-leads-action-header__subtitle">{vtranslate('LBL_MK_CONTACTS_SUBTITLE', 'Contacts')}</p>
		</div>
		<div class="mk-leads-action-header__actions">
			<button type="button" class="mk-leads-btn mk-leads-btn--outline" id="mk-contacts-desk-qr-btn" title="Xem SĐT đã điểm danh lớp offline hôm nay">
				<span class="mk-leads-btn__ic" id="mk-contacts-desk-qr-ic" aria-hidden="true"></span>
				<span class="mk-leads-btn__txt">Check-in SĐT</span>
				<span class="mk-leads-btn__badge" id="mk-contacts-class-pending-badge" style="display:none" aria-label="Lớp cần huỷ kích hoạt"></span>
			</button>
			<button type="button" class="mk-leads-btn mk-leads-btn--outline" id="mk-contacts-edubit-sync-btn" title="{vtranslate('LBL_MK_EDUBIT_SYNC_HINT', 'Contacts')}">
				<span class="mk-leads-btn__ic" id="mk-contacts-edubit-sync-ic" aria-hidden="true"></span>
				<span class="mk-leads-btn__txt">{vtranslate('LBL_MK_EDUBIT_SYNC', 'Contacts')}</span>
			</button>
			{include file="partials/MkImportDropdown.tpl"|@vtemplate_path:'Vtiger'
				MK_IMPORT_BTN_ID='mk-contacts-import-btn'
				MK_IMPORT_FILE_ID='mk-contacts-import-file'
				MK_IMPORT_MODULE='Contacts'
				MK_IMPORT_BTN_CLASS='mk-leads-btn mk-leads-btn--outline'
				MK_IMPORT_TITLE='Import Excel Khách lẻ / Miutea — chọn file là xong'
				MK_IMPORT_ICON_HTML='<span class="mk-leads-btn__ic" id="mk-contacts-import-ic" aria-hidden="true"></span>'
			}
			<button type="button" class="mk-leads-btn mk-leads-btn--primary" onclick="window.location.href='index.php?module=Contacts&amp;view=Edit&amp;app=SALES'">
				<span class="mk-leads-btn__ic" id="mk-contacts-create-ic" aria-hidden="true"></span>
				<span class="mk-leads-btn__txt">{vtranslate('LBL_ADD_RECORD', 'Contacts')}</span>
			</button>
		</div>
	</header>
</div>
{/strip}
