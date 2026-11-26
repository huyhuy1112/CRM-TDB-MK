{* Mã khách hàng — cấu hình + script sửa inline (Contacts / Accounts). *}
{if isset($MK_CUSTOMER_CODE_EDIT_JSON) && $MK_CUSTOMER_CODE_EDIT_JSON}
<script type="text/javascript">
window.MK_CUSTOMER_CODE_EDIT = {$MK_CUSTOMER_CODE_EDIT_JSON};
</script>
<style type="text/css">
.mk-customer-code__wrap { display: inline-flex; align-items: center; gap: 6px; }
.mk-customer-code__pencil { cursor: pointer; opacity: .45; font-size: 12px; }
.mk-customer-code__pencil:hover { opacity: 1; }
.mk-customer-code__editor { display: flex; align-items: center; gap: 6px; margin-top: 4px; flex-wrap: wrap; }
.mk-customer-code__input { max-width: 240px; }
body[data-view="Detail"] table.summary-table td.fieldValue .mk-customer-code__editor .hide { display: none !important; }
</style>
<script type="text/javascript" src="{vresource_url('layouts/v7/modules/Vtiger/resources/MkCustomerCodeEditor.js')}?mk_v=20261030_code_edit1"></script>
{/if}
