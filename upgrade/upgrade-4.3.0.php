<?php
/**
 * @author    MEG Venture <info@megventure.com>
 * @copyright 2007-2026 MEG Venture & Consulting Ltd.
 * @license   https://opensource.org/licenses/MIT MIT License
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * 4.3.0: page check and thank-you voucher. Adds four columns to the report table: the result of
 * the last page check, its detail, when it ran, and the code of a voucher sent to the reporter.
 *
 * @param Module $module
 *
 * @return bool
 */
function upgrade_module_4_3_0($module)
{
    $db = Db::getInstance();
    $table = _DB_PREFIX_ . 'reportbrokenlink_report';
    $columns = array(
        'check_result' => "VARCHAR(16) NOT NULL DEFAULT ''",
        'check_detail' => 'TEXT NULL',
        'checked_at' => 'DATETIME NULL DEFAULT NULL',
        'voucher_code' => "VARCHAR(32) NOT NULL DEFAULT ''",
    );
    foreach ($columns as $column => $definition) {
        $exists = $db->executeS('SHOW COLUMNS FROM `' . $table . '` LIKE \'' . pSQL($column) . '\'');
        if (!$exists && !$db->execute('ALTER TABLE `' . $table . '` ADD `' . bqSQL($column) . '` ' . $definition)) {
            return false;
        }
    }
    try {
        if (method_exists('Tools', 'clearSmartyCache')) {
            Tools::clearSmartyCache();
        }
    } catch (Exception $e) {
        PrestaShopLogger::addLog('reportbrokenlink 4.3.0 upgrade: cache clear failed - ' . $e->getMessage(), 2);
    }

    return true;
}
