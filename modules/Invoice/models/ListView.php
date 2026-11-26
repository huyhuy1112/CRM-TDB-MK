<?php
/*+***********************************************************************************
 * Invoice ListView — SALES customer column from Invoice / linked SalesOrder.
 *************************************************************************************/

class Invoice_ListView_Model extends Inventory_ListView_Model {

	public function getListViewEntries($pagingModel) {
		$listViewRecordModels = parent::getListViewEntries($pagingModel);
		if (empty($listViewRecordModels)) {
			return $listViewRecordModels;
		}
		if (strtoupper((string) (isset($_REQUEST['app']) ? $_REQUEST['app'] : '')) === 'SALES') {
			require_once 'modules/Vtiger/helpers/MkSalesCustomerName.php';
			$warehouseNames = $this->loadWarehouseNamesByInvoiceIds(array_keys($listViewRecordModels));
			foreach ($listViewRecordModels as $recordId => $recordModel) {
				$listViewRecordModels[$recordId] = Vtiger_MkSalesCustomerName_Helper::applyInvoiceListCustomerColumn($recordModel);
				$whName = isset($warehouseNames[(int) $recordId]) ? $warehouseNames[(int) $recordId] : '';
				$listViewRecordModels[$recordId]->set('mk_warehouse_name', $whName !== '' ? $whName : '—');
			}
		}
		return $listViewRecordModels;
	}

	/**
	 * Invoice → linked SalesOrder → latest GoodsIssue warehouse name.
	 *
	 * @param array $invoiceIds
	 * @return array invoiceId => warehouse name
	 */
	protected function loadWarehouseNamesByInvoiceIds(array $invoiceIds) {
		$ids = array();
		foreach ($invoiceIds as $id) {
			$id = (int) $id;
			if ($id > 0) {
				$ids[] = $id;
			}
		}
		$ids = array_values(array_unique($ids));
		if (empty($ids)) {
			return array();
		}
		$db = PearDatabase::getInstance();
		$rs = $db->pquery(
			'SELECT i.invoiceid, gi.warehouse_id, gi.storage_location
			 FROM vtiger_invoice i
			 INNER JOIN vtiger_goodsissue gi ON gi.salesorder_id = i.salesorderid AND gi.deleted = 0
			 WHERE i.invoiceid IN (' . generateQuestionMarks($ids) . ')
			 ORDER BY gi.issueid DESC',
			$ids
		);
		$map = array();
		require_once 'modules/Warehouse/helpers/WarehouseRegistry.php';
		if ($rs) {
			while ($row = $db->fetchByAssoc($rs)) {
				$invoiceId = (int) (isset($row['invoiceid']) ? $row['invoiceid'] : 0);
				if ($invoiceId <= 0 || isset($map[$invoiceId])) {
					continue;
				}
				$whId = trim((string) (isset($row['warehouse_id']) ? $row['warehouse_id'] : ''));
				$name = $whId !== '' ? Warehouse_Registry::getName($whId) : '';
				if ($name === '') {
					$name = trim(decode_html((string) (isset($row['storage_location']) ? $row['storage_location'] : '')));
				}
				if ($name !== '') {
					$map[$invoiceId] = $name;
				}
			}
		}
		return $map;
	}
}
