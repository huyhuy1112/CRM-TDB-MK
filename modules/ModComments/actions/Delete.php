<?php
/*+***********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.0
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 *************************************************************************************/

class ModComments_Delete_Action extends Vtiger_Delete_Action {

	function checkPermission(Vtiger_Request $request) {
		$moduleName = $request->getModule();
		$recordId = $request->get('record');
		if (!$recordId) {
			throw new AppException(vtranslate('LBL_PERMISSION_DENIED', $moduleName));
		}
		if (ModComments_Module_Model::canCurrentUserAdminDeleteComment()) {
			ModComments_Module_Model::assertAdminCanDeleteComment($recordId);
			return;
		}
		if (!Users_Privileges_Model::isPermitted($moduleName, 'Delete', $recordId)) {
			throw new AppException(vtranslate('LBL_PERMISSION_DENIED', $moduleName));
		}
	}
}
