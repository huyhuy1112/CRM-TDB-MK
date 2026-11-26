{* Injected SĐT / Email / Địa chỉ after customer — only if picker left them in LISTVIEW_HEADERS. *}
{assign var=MK_SHOW_PHONE value=0}
{assign var=MK_SHOW_EMAIL value=0}
{assign var=MK_SHOW_ADDRESS value=0}
{foreach item=_MK_H from=$LISTVIEW_HEADERS}
	{assign var=_MK_HN value=$_MK_H->get('name')}
	{if $_MK_HN eq 'mk_customer_phone' || $_MK_HN eq 'phone' || $_MK_HN eq 'bill_phone'}
		{assign var=MK_SHOW_PHONE value=1}
	{/if}
	{if $_MK_HN eq 'mk_customer_email' || $_MK_HN eq 'email' || $_MK_HN eq 'bill_email'}
		{assign var=MK_SHOW_EMAIL value=1}
	{/if}
	{if $_MK_HN eq 'bill_street'}
		{assign var=MK_SHOW_ADDRESS value=1}
	{/if}
{/foreach}
{if !isset($MK_LIST_PHONE)}{assign var=MK_LIST_PHONE value='—'}{/if}
{if !isset($MK_LIST_EMAIL)}{assign var=MK_LIST_EMAIL value='—'}{/if}
{if !isset($MK_LIST_ADDRESS)}{assign var=MK_LIST_ADDRESS value='—'}{/if}
{if $MK_CONTACT_EXTRAS_MODE eq 'th'}
	{if $MK_SHOW_PHONE eq 1}
		<th class="mk-so-col-phone mk-qt-col-phone" nowrap="nowrap">
			<span class="mk-so-pos-th-label">SĐT</span>
		</th>
	{/if}
	{if $MK_SHOW_EMAIL eq 1}
		<th class="mk-so-col-email mk-qt-col-email" nowrap="nowrap">
			<span class="mk-so-pos-th-label">Email</span>
		</th>
	{/if}
	{if $MK_SHOW_ADDRESS eq 1}
		<th class="mk-so-col-address mk-qt-col-address" nowrap="nowrap">
			<span class="mk-so-pos-th-label">Địa chỉ</span>
		</th>
	{/if}
{else}
	{if $MK_SHOW_PHONE eq 1}
		<td class="listViewEntryValue mk-so-col-phone mk-qt-col-phone" data-name="mk_list_phone" data-field-type="phone" title="{$MK_LIST_PHONE|escape}">
			<span class="fieldValue"><span class="value">{$MK_LIST_PHONE|escape}</span></span>
		</td>
	{/if}
	{if $MK_SHOW_EMAIL eq 1}
		<td class="listViewEntryValue mk-so-col-email mk-qt-col-email" data-name="mk_list_email" data-field-type="email" title="{$MK_LIST_EMAIL|escape}">
			<span class="fieldValue"><span class="value">{$MK_LIST_EMAIL|escape}</span></span>
		</td>
	{/if}
	{if $MK_SHOW_ADDRESS eq 1}
		<td class="listViewEntryValue mk-so-col-address mk-qt-col-address mk-list-addr-cell" data-name="mk_list_address" data-field-type="text" data-full-address="{$MK_LIST_ADDRESS|escape}">
			<span class="fieldValue">
				<span class="value mk-list-addr">
					{if $MK_LIST_ADDRESS eq '' || $MK_LIST_ADDRESS eq '—' || $MK_LIST_ADDRESS eq '-'}
						<span class="mk-list-addr__clip">—</span>
					{else}
						<span class="mk-list-addr__clip">{$MK_LIST_ADDRESS|escape}</span>
						<button type="button" class="mk-list-addr__more" data-address="{$MK_LIST_ADDRESS|escape}" aria-label="Xem đủ địa chỉ">…</button>
					{/if}
				</span>
			</span>
		</td>
	{/if}
{/if}
