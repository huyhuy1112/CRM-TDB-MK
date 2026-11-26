<?php
/*+***********************************************************************************
 * TEST ĐẦY ĐỦ — Quản lý vòng đời khách hàng (GĐ1).
 *
 * Usage:
 *   php -f scripts/_test_lifecycle_customer.php
 *   php -f scripts/_test_lifecycle_customer.php -- --cleanup
 *
 * Kiểm tra:
 *   1. Schema (bảng catalog/map + cột profile)
 *   2. Catalog giai đoạn (seed, CRUD, soft-delete)
 *   3. Mapping tag → giai đoạn (CRUD)
 *   4. Ngưỡng settings (đọc/ghi/ghi đè theo mô hình)
 *   5. Tính giai đoạn: manual > rule > auto
 *   6. Phân quyền: sale chỉ thấy khách của mình, leader thấy tất cả
 *   7. Bộ lọc: stage / business_model / owner / idle_days / care_state / keyword
 *   8. Lịch sử mua nguyên liệu (đơn shipped) → giai đoạn auto
 *   9. NoticeCenter: sinh cảnh báo f3_vong_doi_khach
 *  10. View/TPL/JS tồn tại + Action API tồn tại
 *************************************************************************************/

chdir(dirname(__DIR__));
error_reporting(E_ALL);
ini_set('display_errors', '1');

require_once 'vendor/autoload.php';
require_once 'config.php';
require_once 'include/utils/MkCliBootstrap.php';
Mk_CliBootstrap_Helper::prepare($dbconfig, array('buffer' => false));
require_once 'include/utils/utils.php';
require_once 'include/utils/CommonUtils.php';
vimport('includes.runtime.EntryPoint');

require_once 'modules/Vtiger/models/LifecycleStageService.php';
require_once 'modules/Vtiger/models/LifecycleCustomerService.php';

$cleanup = in_array('--cleanup', $argv, true);
$db = PearDatabase::getInstance();

$pass = 0;
$fail = 0;
function ok($label, $cond, $detail = '') {
	global $pass, $fail;
	if ($cond) {
		$pass++;
		echo "[PASS] $label" . ($detail !== '' ? " — $detail" : '') . "\n";
	} else {
		$fail++;
		echo "[FAIL] $label" . ($detail !== '' ? " — $detail" : '') . "\n";
	}
}

/** Hằng test */
const T_SEED_TAG = 'lifecycle-test-tag';
const T_STAGE_CODE = 'lc_test_stage';
const T_STAGE_LABEL = 'Giai đoạn test';
const T_MODEL_LABEL = 'Cà phê máy lạnh';

/* ------------------------------------------------------------------ */
/* Seed dữ liệu                                                        */
/* ------------------------------------------------------------------ */

/**
 * Tạo 1 contact mẫu (không phá dữ liệu thật).
 *
 * @param string $createdAt ngày tạo khách (Y-m-d H:i:s), rỗng = hôm nay
 */
function seedContact(PearDatabase $db, $ownerId, $tag = '', $orders = 0, $lastDay = '', $createdAt = '') {
	$cid = (int) $db->getUniqueID('vtiger_crmentity');
	$now = date('Y-m-d H:i:s');
	$created = ($createdAt !== '') ? $createdAt : $now;
	$no = 'LCTEST' . $cid;
	$db->pquery(
		"INSERT INTO vtiger_crmentity
		 (crmid, smcreatorid, smownerid, modifiedby, setype, description, createdtime, modifiedtime, presence, deleted, smgroupid, source, label)
		 VALUES (?,?,?,?,'Contacts','',?,?,1,0,0,'CRM',?)",
		array($cid, $ownerId, $ownerId, $ownerId, $created, $now, $no)
	);
	$db->pquery(
		"INSERT INTO vtiger_contactdetails (contactid, firstname, lastname, contact_no)
		 VALUES (?,?,?,?)",
		array($cid, 'Test', 'Lifecycle', $no)
	);
	try {
		$db->pquery('INSERT INTO vtiger_contactscf (contactid) VALUES (?)', array($cid));
	} catch (Exception $e) {
		// ignore
	}
	$db->pquery(
		'INSERT INTO bace_contact_profile (contactid, business_model, next_action) VALUES (?,?,?)',
		array($cid, T_MODEL_LABEL, 'Gọi lại khách')
	);
	if ($tag !== '') {
		seedTag($db, $tag);
		$tagId = 0;
		$rs = $db->pquery('SELECT id FROM vtiger_freetags WHERE tag = ? LIMIT 1', array($tag));
		if ($rs && $db->num_rows($rs) > 0) {
			$tagId = (int) $db->query_result($rs, 0, 'id');
		}
		if ($tagId > 0) {
			/* tag_id, tagger_id, object_id, tagged_on, module */
			$db->pquery(
				'INSERT INTO vtiger_freetagged_objects (tag_id, tagger_id, object_id, tagged_on, module)
				 VALUES (?,?,?,?,?)
				 ON DUPLICATE KEY UPDATE tag_id = VALUES(tag_id)',
				array($tagId, 1, $cid, $now, 'Contacts')
			);
		}
	}
	if ($orders > 0) {
		seedIngredientOrders($db, $cid, $orders, $lastDay);
	}
	return $cid;
}

/**
 * Đảm bảo tag tồn tại trong freetags + mk_tag_catalog.
 */
function seedTag(PearDatabase $db, $tag) {
	$rs = $db->pquery('SELECT id FROM vtiger_freetags WHERE tag = ? LIMIT 1', array($tag));
	if ($rs && $db->num_rows($rs) > 0) {
		return (int) $db->query_result($rs, 0, 'id');
	}
	$tagId = (int) $db->getUniqueID('vtiger_freetags');
	/* id, tag, raw_tag, visibility, owner */
	$db->pquery(
		'INSERT INTO vtiger_freetags (id, tag, raw_tag, visibility, owner) VALUES (?,?,?,?,?)',
		array($tagId, $tag, $tag, 'public', 1)
	);
	try {
		$db->pquery(
			'INSERT INTO mk_tag_catalog (id, name, category, description, scope_lead, scope_opp, scope_contact, scope_sc)
			 VALUES (?,?,?,?,0,0,1,0)
			 ON DUPLICATE KEY UPDATE scope_contact = 1',
			array($tag, $tag, 'Test', 'Tag test vòng đời')
		);
	} catch (Exception $e) {
		// ignore
	}
	return $tagId;
}

/**
 * Tạo N đơn nguyên liệu đã xuất kho (goodsissue shipped) cho 1 contact.
 */
function seedIngredientOrders(PearDatabase $db, $contactId, $count, $lastDay = '') {
	/* Tìm 1 sản phẩm classify = ingredient */
	$prodId = 0;
	$rs = $db->pquery(
		"SELECT productsservicesid, productsservicesname, product_group, service_category, item_type
		 FROM vtiger_productsservices LIMIT 300"
	);
	while ($rs && $row = $db->fetchByAssoc($rs)) {
		require_once 'modules/Reports/helpers/ProductBucketHelper.php';
		$bucket = Reports_ProductBucket_Helper::classify(
			(string) $row['productsservicesname'],
			'',
			'',
			(string) $row['product_group'],
			(string) $row['service_category'],
			(string) $row['item_type']
		);
		if ($bucket === 'ingredient') {
			$prodId = (int) $row['productsservicesid'];
			break;
		}
	}
	if ($prodId <= 0) {
		return 0;
	}
	$created = 0;
	for ($i = 0; $i < $count; $i++) {
		$soId = (int) $db->getUniqueID('vtiger_crmentity');
		$issueId = (int) $db->getUniqueID('vtiger_goodsissue');
		$now = date('Y-m-d H:i:s');
		$day = $lastDay !== '' ? $lastDay : date('Y-m-d', strtotime('-' . (10 * $i) . ' days'));
		$no = 'LCTEST-SO-' . $soId;
		$db->pquery(
			"INSERT INTO vtiger_crmentity
			 (crmid, smcreatorid, smownerid, modifiedby, setype, description, createdtime, modifiedtime, presence, deleted, smgroupid, source, label)
			 VALUES (?,1,1,1,'SalesOrder','',?,?,1,0,0,'CRM',?)",
			array($soId, $now, $now, $no)
		);
		$db->pquery(
			"INSERT INTO vtiger_salesorder
			 (salesorderid, subject, salesorder_no, currency_id, conversion_rate, total, subtotal,
			  received, discount_amount, discount_percent, s_h_amount, adjustment, sostatus, contactid, accountid, customerno)
			 VALUES (?,?,?,1,1,100000,100000,0,0,0,0,0,'Approved',?,0,?)",
			array($soId, 'LC test order', $no, $contactId, $no)
		);
		try {
			$db->pquery('INSERT INTO vtiger_salesordercf (salesorderid) VALUES (?)', array($soId));
		} catch (Exception $e) {
			// ignore
		}
		$db->pquery(
			"INSERT INTO vtiger_inventoryproductrel
			 (id, productid, sequence_no, quantity, listprice, discount_percent, discount_amount, comment)
			 VALUES (?,?,1,1,100000,0,0,?)",
			array($soId, $prodId, 'lc test')
		);
		$db->pquery(
			"INSERT INTO vtiger_goodsissue
			 (issueid, code, subject, destination, issued_date, status, warehouse_id, salesorder_id,
			  createdby, updatedby, createdtime, updatedtime, deleted, note)
			 VALUES (?,?,?,'',?,?, 'WH-001', ?, 1,1,?,?,0,?)",
			array(
				$issueId,
				'OUT-LC-' . $soId,
				'LC test issue',
				$day,
				'shipped',
				$soId,
				$day . ' 10:00:00',
				$day . ' 10:00:00',
				'lc test',
			)
		);
		$created++;
	}
	return $created;
}

/**
 * Dọn dữ liệu test.
 */
function cleanup(PearDatabase $db) {
	$rs = $db->pquery("SELECT contactid FROM vtiger_contactdetails WHERE contact_no LIKE 'LCTEST%'");
	$cids = array();
	while ($rs && $row = $db->fetchByAssoc($rs)) {
		$cids[] = (int) $row['contactid'];
	}
	$rs = $db->pquery("SELECT salesorderid FROM vtiger_salesorder WHERE salesorder_no LIKE 'LCTEST-SO-%'");
	$soIds = array();
	while ($rs && $row = $db->fetchByAssoc($rs)) {
		$soIds[] = (int) $row['salesorderid'];
	}
	foreach ($soIds as $soId) {
		$db->pquery('DELETE FROM vtiger_goodsissue WHERE salesorder_id = ?', array($soId));
		$db->pquery('DELETE FROM vtiger_inventoryproductrel WHERE id = ?', array($soId));
		try {
			$db->pquery('DELETE FROM vtiger_salesordercf WHERE salesorderid = ?', array($soId));
		} catch (Exception $e) {
			// ignore
		}
		$db->pquery('DELETE FROM vtiger_salesorder WHERE salesorderid = ?', array($soId));
		$db->pquery('DELETE FROM vtiger_crmentity WHERE crmid = ?', array($soId));
	}
	foreach ($cids as $cid) {
		$db->pquery('DELETE FROM vtiger_freetagged_objects WHERE module = ? AND object_id = ?', array('Contacts', $cid));
		try {
			$db->pquery('DELETE FROM mk_care_activity WHERE module = ? AND record_id = ?', array('Contacts', $cid));
		} catch (Exception $e) {
			// ignore
		}
		try {
			$db->pquery('DELETE FROM bace_contact_class_reg_log WHERE contactid = ?', array($cid));
		} catch (Exception $e) {
			// ignore
		}
		try {
			$db->pquery('DELETE FROM bace_contact_last_touch_call WHERE contactid = ?', array($cid));
		} catch (Exception $e) {
			// ignore
		}
		$db->pquery('DELETE FROM vtiger_contactscf WHERE contactid = ?', array($cid));
		$db->pquery('DELETE FROM bace_contact_profile WHERE contactid = ?', array($cid));
		$db->pquery('DELETE FROM vtiger_contactdetails WHERE contactid = ?', array($cid));
		$db->pquery('DELETE FROM vtiger_crmentity WHERE crmid = ?', array($cid));
	}
	$db->pquery('DELETE FROM mk_lifecycle_stage_map WHERE tag_id = ?', array(T_SEED_TAG));
	$db->pquery('DELETE FROM mk_lifecycle_stage_catalog WHERE code = ?', array(T_STAGE_CODE));
	/* Chỉ xoá notice sinh từ contact test (source_key = 'lc:<contactid>:<stage>'). */
	foreach ($cids as $cid) {
		$db->pquery('DELETE FROM vtiger_mk_notice WHERE source_key LIKE ?', array('lc:' . $cid . ':%'));
	}
	$rs = $db->pquery('SELECT id FROM vtiger_freetags WHERE tag = ?', array(T_SEED_TAG));
	if ($rs && $db->num_rows($rs) > 0) {
		$tagId = (int) $db->query_result($rs, 0, 'id');
		$db->pquery('DELETE FROM vtiger_freetagged_objects WHERE tag_id = ?', array($tagId));
		$db->pquery('DELETE FROM vtiger_freetags WHERE id = ?', array($tagId));
	}
	try {
		$db->pquery('DELETE FROM mk_tag_catalog WHERE id = ?', array(T_SEED_TAG));
	} catch (Exception $e) {
		// ignore
	}
	echo "Cleanup xong.\n";
}

if ($cleanup) {
	cleanup($db);
	exit(0);
}

/* ------------------------------------------------------------------ */
/* 1. Schema                                                           */
/* ------------------------------------------------------------------ */
echo "=== 1. Schema ===\n";
Vtiger_LifecycleStageService::ensureSchema();

$rs = $db->pquery("SHOW TABLES LIKE 'mk_lifecycle_stage_catalog'");
ok('bảng mk_lifecycle_stage_catalog tồn tại', $rs && $db->num_rows($rs) > 0);
$rs = $db->pquery("SHOW TABLES LIKE 'mk_lifecycle_stage_map'");
ok('bảng mk_lifecycle_stage_map tồn tại', $rs && $db->num_rows($rs) > 0);

$cols = array();
$rs = $db->pquery('SHOW COLUMNS FROM bace_contact_profile');
while ($row = $db->fetchByAssoc($rs)) {
	$name = isset($row['Field']) ? $row['Field'] : (isset($row['field']) ? $row['field'] : '');
	if ($name !== '') {
		$cols[] = $name;
	}
}
ok('cột bace_contact_profile.lifecycle_stage tồn tại', in_array('lifecycle_stage', $cols, true));
ok('cột bace_contact_profile.lifecycle_stage_manual tồn tại', in_array('lifecycle_stage_manual', $cols, true));

/* ------------------------------------------------------------------ */
/* 2. Catalog giai đoạn                                                */
/* ------------------------------------------------------------------ */
echo "\n=== 2. Catalog giai đoạn ===\n";
$stages = Vtiger_LifecycleStageService::stages();
ok('có giai đoạn mặc định', count($stages) > 0, 'count=' . count($stages));
$codes = array();
foreach ($stages as $s) {
	$codes[] = $s['code'];
}
ok('có giai đoạn lead', in_array('lead', $codes, true));
ok('có giai đoạn at_risk', in_array('at_risk', $codes, true));

$res = Vtiger_LifecycleStageService::saveStage(array(
	'code' => T_STAGE_CODE,
	'label' => T_STAGE_LABEL,
	'source' => 'rule',
	'sort_order' => 99,
));
ok('saveStage tạo giai đoạn mới', !empty($res['success']));
$stage = Vtiger_LifecycleStageService::stage(T_STAGE_CODE);
ok('đọc lại giai đoạn vừa tạo', $stage && $stage['label'] === T_STAGE_LABEL, $stage ? $stage['label'] : 'null');

$res = Vtiger_LifecycleStageService::saveStage(array(
	'code' => T_STAGE_CODE,
	'label' => 'Giai đoạn test đổi tên',
));
ok('saveStage cập nhật giai đoạn', !empty($res['success']));
ok('nhãn đã đổi', Vtiger_LifecycleStageService::stageLabel(T_STAGE_CODE) === 'Giai đoạn test đổi tên');

$res = Vtiger_LifecycleStageService::saveStage(array('label' => ''));
ok('saveStage thiếu tên → lỗi', isset($res['success']) && $res['success'] === false);

$autoCode = Vtiger_LifecycleStageService::codeFromLabel('Giai đoạn có dấu & ký hiệu #1');
ok('codeFromLabel chuẩn hoá', is_string($autoCode) && $autoCode !== '' && !preg_match('/[^a-z0-9_]/', $autoCode), $autoCode);

/* ------------------------------------------------------------------ */
/* 3. Mapping tag → giai đoạn                                          */
/* ------------------------------------------------------------------ */
echo "\n=== 3. Mapping tag → giai đoạn ===\n";
$res = Vtiger_LifecycleStageService::saveMap(T_SEED_TAG, T_STAGE_CODE);
ok('saveMap lưu mapping', !empty($res['success']));
$map = Vtiger_LifecycleStageService::tagStageMap('Contacts');
ok('đọc lại mapping', isset($map[T_SEED_TAG]) && $map[T_SEED_TAG] === T_STAGE_CODE);

$res = Vtiger_LifecycleStageService::saveMap(T_SEED_TAG, 'giai_doan_khong_ton_tai');
ok('saveMap stage không tồn tại → lỗi', isset($res['success']) && $res['success'] === false);

$res = Vtiger_LifecycleStageService::saveMap('', T_STAGE_CODE);
ok('saveMap thiếu tag → lỗi', isset($res['success']) && $res['success'] === false);

/* ------------------------------------------------------------------ */
/* 4. Ngưỡng settings                                                  */
/* ------------------------------------------------------------------ */
echo "\n=== 4. Ngưỡng settings ===\n";
$catalog = Vtiger_LifecycleStageService::thresholdCatalog();
ok('catalog ngưỡng có giai đoạn', count($catalog) > 0, 'count=' . count($catalog));

$saved = Vtiger_NoticeCenterService::numSetting('th_lc_' . T_STAGE_CODE, -1);
$res = Vtiger_LifecycleStageService::saveThresholds(array('th_lc_' . T_STAGE_CODE => '77'));
ok('lưu ngưỡng qua lifecycle settings', !empty($res['success']));
ok('numSetting đọc đúng giá trị đã lưu', abs(Vtiger_NoticeCenterService::numSetting('th_lc_' . T_STAGE_CODE, -1) - 77) < 0.001, 'got=' . Vtiger_NoticeCenterService::numSetting('th_lc_' . T_STAGE_CODE, -1));
ok('thresholdDays đọc đúng', Vtiger_LifecycleStageService::thresholdDays(T_STAGE_CODE, '') === 77, 'got=' . Vtiger_LifecycleStageService::thresholdDays(T_STAGE_CODE, ''));

$modelCode = Vtiger_LifecycleStageService::modelCode(T_MODEL_LABEL);
ok('modelCode từ nhãn', $modelCode !== '', $modelCode);
$modelKey = 'th_lc_mo_' . $modelCode;
Vtiger_LifecycleStageService::saveThresholds(array($modelKey => '55'));
ok('ghi đè ngưỡng theo mô hình', Vtiger_LifecycleStageService::thresholdDays(T_STAGE_CODE, T_MODEL_LABEL) === 55, 'got=' . Vtiger_LifecycleStageService::thresholdDays(T_STAGE_CODE, T_MODEL_LABEL));
Vtiger_LifecycleStageService::saveThresholds(array($modelKey => '0'));
ok('bỏ ghi đè → dùng ngưỡng giai đoạn', Vtiger_LifecycleStageService::thresholdDays(T_STAGE_CODE, T_MODEL_LABEL) === 77);

$res = Vtiger_LifecycleStageService::saveThresholds(array('th_lc_' . T_STAGE_CODE => 'abc'));
ok('ngưỡng không phải số → lỗi', isset($res['success']) && $res['success'] === false);

/* ------------------------------------------------------------------ */
/* 5. Tính giai đoạn: manual > rule > auto                              */
/* ------------------------------------------------------------------ */
echo "\n=== 5. Tính giai đoạn ===\n";
ok('auto: chưa mua → lead', Vtiger_LifecycleStageService::autoStage(0, null) === 'lead');
ok('auto: 1 đơn → first_buy', Vtiger_LifecycleStageService::autoStage(1, 2) === 'first_buy');
ok('auto: 2 đơn → repeat', Vtiger_LifecycleStageService::autoStage(2, 5) === 'repeat');
ok('auto: 3 đơn → stable', Vtiger_LifecycleStageService::autoStage(3, 5) === 'stable');
ok('auto: lâu không mua → at_risk', Vtiger_LifecycleStageService::autoStage(3, 999) === 'at_risk');

$res = Vtiger_LifecycleStageService::resolveStage(array(
	'orders' => 0, 'days_since' => null, 'tags' => array(), 'business_model' => '',
));
ok('resolve: auto khi không có tag', $res['source'] === 'auto' && $res['code'] === 'lead', $res['source'] . '/' . $res['code']);

$res = Vtiger_LifecycleStageService::resolveStage(array(
	'orders' => 0, 'days_since' => null, 'tags' => array(T_SEED_TAG), 'business_model' => '',
));
ok('resolve: rule thắng auto', $res['source'] === 'rule' && $res['code'] === T_STAGE_CODE, $res['source'] . '/' . $res['code']);

$res = Vtiger_LifecycleStageService::resolveStage(array(
	'orders' => 0, 'days_since' => null, 'tags' => array(T_SEED_TAG),
	'business_model' => '', 'stage_manual' => 'lead',
));
ok('resolve: manual thắng rule', $res['source'] === 'manual' && $res['code'] === 'lead', $res['source'] . '/' . $res['code']);

$res = Vtiger_LifecycleStageService::resolveStage(array(
	'orders' => 0, 'days_since' => null, 'tags' => array(), 'business_model' => '',
	'stage_manual' => 'giai_doan_bogus',
));
ok('resolve: manual không hợp lệ → bỏ qua', $res['source'] === 'auto', $res['source']);

/* ------------------------------------------------------------------ */
/* 6. Seed dữ liệu thật                                                */
/* ------------------------------------------------------------------ */
echo "\n=== 6. Seed dữ liệu test ===\n";
$ownerA = 1;
$ownerB = 25;
$cidPlain = seedContact($db, $ownerA, '', 0, '', date('Y-m-d H:i:s', strtotime('-90 days')));
$cidTagged = seedContact($db, $ownerA, T_SEED_TAG, 0, '', date('Y-m-d H:i:s', strtotime('-90 days')));
$cidBuyer = seedContact($db, $ownerA, '', 3, date('Y-m-d', strtotime('-10 days')));
$cidOther = seedContact($db, $ownerB, '', 0, '', date('Y-m-d H:i:s', strtotime('-90 days')));
ok('tạo 4 khách test', $cidPlain && $cidTagged && $cidBuyer && $cidOther, "$cidPlain/$cidTagged/$cidBuyer/$cidOther");

/* ------------------------------------------------------------------ */
/* 7. Lịch sử mua nguyên liệu                                          */
/* ------------------------------------------------------------------ */
echo "\n=== 7. Lịch sử mua nguyên liệu ===\n";
$stats = Vtiger_LifecycleCustomerService::purchaseStats(array($cidBuyer, $cidPlain));
ok('khách mua 3 đơn → orders=3', isset($stats[$cidBuyer]) && $stats[$cidBuyer]['orders'] === 3, isset($stats[$cidBuyer]) ? 'orders=' . $stats[$cidBuyer]['orders'] : 'missing');
ok('days_since tính đúng (~10)', isset($stats[$cidBuyer]) && $stats[$cidBuyer]['days_since'] === 10, isset($stats[$cidBuyer]) ? 'days=' . $stats[$cidBuyer]['days_since'] : 'missing');
ok('khách không mua → không có stats', !isset($stats[$cidPlain]));

/* ------------------------------------------------------------------ */
/* 8. Phân quyền + bộ lọc                                             */
/* ------------------------------------------------------------------ */
echo "\n=== 8. Phân quyền & bộ lọc ===\n";

/* canSeeAll: admin → true */
global $current_user;
$adminUser = Users_Record_Model::getInstanceById(1, 'Users');
ok('admin thấy tất cả', Vtiger_LifecycleCustomerService::canSeeAll($adminUser));

/* Sale (user 25, role Sale) → false */
$saleUser = Users_Record_Model::getInstanceById($ownerB, 'Users');
$roleName = Vtiger_LifecycleCustomerService::roleName($saleUser);
$saleSeeAll = Vtiger_LifecycleCustomerService::canSeeAll($saleUser);
ok('sale không thấy tất cả (role=' . $roleName . ')', $saleSeeAll === false);

/* Sale Manager (user 27) → thấy tất cả */
$mgrUser = Users_Record_Model::getInstanceById(27, 'Users');
ok('sale manager thấy tất cả (role=' . Vtiger_LifecycleCustomerService::roleName($mgrUser) . ')', Vtiger_LifecycleCustomerService::canSeeAll($mgrUser));

$data = Vtiger_LifecycleCustomerService::listCustomers(array('owner_id' => $ownerA, 'limit' => 500));
$found = array();
foreach ($data['rows'] as $r) {
	$found[$r['contactid']] = $r['ownerid'];
}
ok('lọc theo owner A', isset($found[$cidPlain]) && !isset($found[$cidOther]), 'rows=' . $data['total']);

$data = Vtiger_LifecycleCustomerService::listCustomers(array('owner_id' => $ownerB, 'limit' => 500));
$found = array();
foreach ($data['rows'] as $r) {
	$found[$r['contactid']] = true;
}
ok('lọc theo owner B', isset($found[$cidOther]) && !isset($found[$cidPlain]));

/* Lọc theo stage */
$data = Vtiger_LifecycleCustomerService::listCustomers(array('owner_id' => $ownerA, 'stage' => 'lead', 'limit' => 500));
$stages = array();
foreach ($data['rows'] as $r) {
	$stages[$r['contactid']] = $r['stage'];
}
ok('lọc theo stage=lead', isset($stages[$cidPlain]) && $stages[$cidPlain] === 'lead', 'total=' . $data['total']);

$data = Vtiger_LifecycleCustomerService::listCustomers(array('owner_id' => $ownerA, 'stage' => T_STAGE_CODE, 'limit' => 500));
$stages = array();
foreach ($data['rows'] as $r) {
	$stages[$r['contactid']] = $r['stage'];
}
ok('lọc theo stage rule-mapped', isset($stages[$cidTagged]) && $stages[$cidTagged] === T_STAGE_CODE, 'total=' . $data['total']);

/* Lọc theo business model */
$data = Vtiger_LifecycleCustomerService::listCustomers(array('owner_id' => $ownerA, 'business_model' => T_MODEL_LABEL, 'limit' => 500));
ok('lọc theo business model', $data['total'] >= 3, 'total=' . $data['total']);

/* Lọc theo idle_days */
$data = Vtiger_LifecycleCustomerService::listCustomers(array('owner_id' => $ownerA, 'idle_days' => 5, 'limit' => 500));
$ids = array();
foreach ($data['rows'] as $r) {
	$ids[$r['contactid']] = true;
}
ok('lọc idle_days=5 (khách mua 10 ngày trước)', isset($ids[$cidBuyer]), 'total=' . $data['total']);

/* Lọc keyword */
$data = Vtiger_LifecycleCustomerService::listCustomers(array('owner_id' => $ownerA, 'keyword' => 'LCTEST', 'limit' => 500));
ok('lọc keyword theo mã KH', $data['total'] >= 3, 'total=' . $data['total']);

/* Lọc care_state */
$data = Vtiger_LifecycleCustomerService::listCustomers(array('owner_id' => $ownerA, 'care_state' => 'has_next', 'limit' => 500));
ok('lọc care_state=has_next', $data['total'] >= 3, 'total=' . $data['total']);

/* Phân trang */
$data = Vtiger_LifecycleCustomerService::listCustomers(array('owner_id' => $ownerA, 'limit' => 1, 'offset' => 0));
ok('phân trang: limit=1', count($data['rows']) === 1, 'rows=' . count($data['rows']));
ok('total không phụ thuộc limit', $data['total'] >= 3, 'total=' . $data['total']);

/* stage_counts */
ok('stage_counts có dữ liệu', !empty($data['stage_counts']));

/* ------------------------------------------------------------------ */
/* 9. Ghi đè giai đoạn tay                                             */
/* ------------------------------------------------------------------ */
echo "\n=== 9. Ghi đè giai đoạn tay ===\n";
$res = Vtiger_LifecycleCustomerService::saveManualStage($cidPlain, 'stable');
ok('saveManualStage ghi thành công', !empty($res['success']));
$row = $db->pquery('SELECT lifecycle_stage_manual FROM bace_contact_profile WHERE contactid = ?', array($cidPlain));
$val = ($row && $db->num_rows($row) > 0) ? (string) $db->query_result($row, 0, 'lifecycle_stage_manual') : '';
ok('cột profile được ghi', $val === 'stable', $val);

$data = Vtiger_LifecycleCustomerService::listCustomers(array('owner_id' => $ownerA, 'keyword' => 'LCTEST', 'limit' => 500));
$row = null;
foreach ($data['rows'] as $r) {
	if ($r['contactid'] === $cidPlain) {
		$row = $r;
	}
}
ok('giai đoạn hiển thị = manual', $row && $row['stage'] === 'stable' && $row['stage_source'] === 'manual', $row ? $row['stage'] . '/' . $row['stage_source'] : 'missing');

$res = Vtiger_LifecycleCustomerService::saveManualStage($cidPlain, '');
ok('xoá ghi đè thành công', !empty($res['success']));
$res = Vtiger_LifecycleCustomerService::saveManualStage($cidPlain, 'giai_doan_bogus');
ok('ghi đè giai đoạn không tồn tại → lỗi', isset($res['success']) && $res['success'] === false);

/* ------------------------------------------------------------------ */
/* 10. NoticeCenter — cảnh báo vòng đời                                */
/* ------------------------------------------------------------------ */
echo "\n=== 10. NoticeCenter cảnh báo vòng đời ===\n";
require_once 'modules/Vtiger/models/NoticeCenterService.php';
require_once 'modules/Vtiger/models/NoticeCenterScanner.php';

$meta = Vtiger_NoticeCenterService::typeMeta('f3_vong_doi_khach');
ok('loại notice f3_vong_doi_khách tồn tại', !empty($meta));
ok('loại thuộc nhóm CSKH', $meta && $meta['sub'] === Vtiger_NoticeCenterService::SUB_F_CSKH);

/* Đặt ngưỡng thấp để chắc chắn sinh cảnh báo */
Vtiger_LifecycleStageService::saveThresholds(array('th_lc_' . T_STAGE_CODE => '1'));
$stats = Vtiger_NoticeCenterScanner::scan(array());
$count = isset($stats['f3_vong_doi_khach']) ? (int) $stats['f3_vong_doi_khach'] : 0;
ok('scanner sinh cảnh báo vòng đời', $count > 0, 'count=' . $count);

$rs = $db->pquery(
	"SELECT COUNT(*) AS c FROM vtiger_mk_notice WHERE notice_type = 'f3_vong_doi_khach' AND source_module = 'Contacts'"
);
$noticeCount = ($rs && $db->num_rows($rs) > 0) ? (int) $db->query_result($rs, 0, 'c') : 0;
ok('notice được ghi vào DB', $noticeCount > 0, 'count=' . $noticeCount);

$rs = $db->pquery(
	"SELECT COUNT(*) AS c FROM vtiger_mk_notice WHERE notice_type = 'f3_vong_doi_khach' AND source_key = ?",
	array('lc:' . $cidTagged . ':' . T_STAGE_CODE)
);
$hasKey = ($rs && $db->num_rows($rs) > 0) ? (int) $db->query_result($rs, 0, 'c') : 0;
ok('source_key idempotent theo khách + giai đoạn', $hasKey > 0, 'count=' . $hasKey);

/* Khách chưa mua (lead) — đo từ ngày tạo khách */
$idleLead = Vtiger_LifecycleStageService::idleDays(0, null, date('Y-m-d H:i:s', strtotime('-45 days')));
ok('idleDays: chưa mua → đo từ ngày tạo', $idleLead >= 44 && $idleLead <= 45, 'days=' . $idleLead);
ok('idleDays: đã mua → đo từ lần mua gần nhất', Vtiger_LifecycleStageService::idleDays(2, 7, date('Y-m-d H:i:s', strtotime('-90 days'))) === 7);
ok('idleDays: chưa mua mới tạo → 0', Vtiger_LifecycleStageService::idleDays(0, null, date('Y-m-d H:i:s')) === 0);
ok('ngưỡng lead mặc định > 0 (bật cảnh báo chưa mua)', Vtiger_LifecycleStageService::defaultThresholdFor('lead') > 0);

/* Dọn notice của khách test (giữ nguyên notice khách thật) */
foreach (array($cidPlain, $cidTagged, $cidBuyer, $cidOther) as $testCid) {
	$db->pquery('DELETE FROM vtiger_mk_notice WHERE notice_type = ? AND source_key LIKE ?', array('f3_vong_doi_khach', 'lc:' . $testCid . ':%'));
}
Vtiger_LifecycleStageService::saveThresholds(array('th_lc_' . T_STAGE_CODE => '77'));

/* ------------------------------------------------------------------ */
/* 11. File & action tồn tại                                           */
/* ------------------------------------------------------------------ */
echo "\n=== 11. File & action ===\n";
$files = array(
	'modules/Vtiger/models/LifecycleStageService.php',
	'modules/Vtiger/models/LifecycleCustomerService.php',
	'modules/Contacts/actions/LifecycleApi.php',
	'modules/Contacts/views/Lifecycle.php',
	'layouts/v7/modules/Contacts/Lifecycle.tpl',
	'layouts/v7/modules/Contacts/LifecycleViewPreProcess.tpl',
	'layouts/v7/modules/Contacts/LifecycleViewPostProcess.tpl',
	'layouts/v7/modules/Contacts/resources/LifecycleCustomer.js',
	'layouts/v7/modules/Contacts/resources/LifecycleCustomer.css',
	'layouts/v7/modules/Vtiger/resources/MkLifecycleStageMap.js',
);
foreach ($files as $f) {
	ok('file tồn tại: ' . $f, file_exists($f));
}
ok('class Contacts_LifecycleApi_Action tồn tại', class_exists('Contacts_LifecycleApi_Action'));
ok('class Contacts_Lifecycle_View tồn tại', class_exists('Contacts_Lifecycle_View'));

/* Sidebar có link vòng đời khách */
$sidebar = file_get_contents('layouts/v7/modules/Vtiger/dashboards/DashboardSidebar.tpl');
ok('sidebar có link Quản lý vòng đời khách', strpos($sidebar, 'view=Lifecycle') !== false);

/* Tag rule engine có tab vòng đời */
$tre = file_get_contents('layouts/v7/modules/HelpDesk/resources/MkTagRuleEngine.js');
ok('Quản lý rule có tab Vòng đời khách', strpos($tre, "data-tab=\"lifecycle\"") !== false);

/* ------------------------------------------------------------------ */
/* Cleanup & kết quả                                                    */
/* ------------------------------------------------------------------ */
echo "\n=== Cleanup ===\n";
cleanup($db);

echo "\n=== RESULT: $pass passed, $fail failed ===\n";
exit($fail > 0 ? 1 : 0);
