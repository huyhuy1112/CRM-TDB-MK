<?php
/**
 * Render thử template ApiDocs.tpl bằng Smarty để bắt lỗi cú pháp template.
 * Chạy: php scripts/render_api_docs_tpl.php
 */
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../modules/Settings/Vtiger/models/ApiDocsCatalog.php';

$apis = Settings_Vtiger_ApiDocsCatalog::apis();
$payload = array('baseUrl' => 'https://crm.tdbsolution.com', 'groups' => array(), 'stats' => array(), 'apis' => array());
foreach ($apis as $api) {
	$api['modeCount'] = count($api['modes']);
	$api['writeCount'] = 0;
	$api['fullUrl'] = 'https://crm.tdbsolution.com/' . ltrim($api['url'], '/');
	$payload['apis'][] = $api;
}

$smarty = new Smarty();
$smarty->setTemplateDir(__DIR__ . '/../layouts/v7/modules/Settings/Vtiger');
$smarty->setCompileDir(sys_get_temp_dir() . '/nk_tpl_c');
$smarty->setCacheDir(sys_get_temp_dir() . '/nk_tpl_cache');
$smarty->assign('API_DOCS', $payload['apis']);
$smarty->assign('API_DOCS_JSON', json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
$smarty->assign('API_DOCS_STATS', Settings_Vtiger_ApiDocsCatalog::stats());
$smarty->assign('API_DOCS_BASE_URL', 'https://crm.tdbsolution.com');
$smarty->assign('API_DOCS_MENU_LINK', 'index.php?module=Vtiger&parent=Settings&view=ApiDocs');
$smarty->assign('QUALIFIED_MODULE', 'Settings:Vtiger');
// Stub: trong CRM, vtranslate() là global function PHP được Smarty gọi trực tiếp.
if (!function_exists('vtranslate')) {
	function vtranslate($key, $moduleName = '') {
		global $languageStrings;
		if (isset($languageStrings[$key]) && trim((string) $languageStrings[$key]) !== '') {
			return $languageStrings[$key];
		}
		return $key;
	}
}
$languageStrings = array();
require_once __DIR__ . '/../languages/vi_vn/Settings/Vtiger.php';
$smarty->registerPlugin('modifier', 'lower', function ($value, $template = null) {
	return strtolower((string) $value);
});
try {
	$out = $smarty->fetch('ApiDocs.tpl');
	echo "RENDER OK — length=" . strlen($out) . "\n";
	file_put_contents(sys_get_temp_dir() . '/apidocs_preview.html', $out);
	echo "Preview: " . sys_get_temp_dir() . "/apidocs_preview.html\n";
	// sanity checks
	echo "has stats: " . (strpos($out, 'nk-apidocs__stat-value') !== false ? 'yes' : 'no') . "\n";
	echo "modes rendered: " . substr_count($out, 'nk-apidocs__mode-code') . "\n";
	echo "api sections: " . substr_count($out, 'class="nk-apidocs__api"') . "\n";
} catch (Exception $e) {
	echo "RENDER FAIL: " . $e->getMessage() . "\n";
	exit(1);
}
