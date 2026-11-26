{*+**********************************************************************************
* ServiceContracts — "Người giới thiệu": close split shell.
************************************************************************************}
{if (isset($SELECTED_MENU_CATEGORY) && $SELECTED_MENU_CATEGORY eq 'SALES') || (isset($smarty.get.app) && $smarty.get.app eq 'SALES') || !isset($smarty.get.app) || $smarty.get.app eq ''}
			</div>
		</div>
	</main>
	</div>
</div>
{else}
{include file="IndexPostProcess.tpl"|@vtemplate_path:'Vtiger'}
{/if}
