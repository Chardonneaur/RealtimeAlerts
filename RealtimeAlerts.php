<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\RealtimeAlerts;

use Piwik\Common;
use Piwik\Db;
use Piwik\Plugin;

class RealtimeAlerts extends Plugin
{
    public function registerEvents()
    {
        return [
            'Translate.getClientSideTranslationKeys' => 'getClientSideTranslationKeys',
        ];
    }

    public function install()
    {
        $tableAlert = Common::prefixTable('realtime_alert');
        $tableTriggered = Common::prefixTable('realtime_alert_triggered');
        $tableAlertSite = Common::prefixTable('realtime_alert_site');

        // Main alerts table
        Db::exec("CREATE TABLE IF NOT EXISTS `$tableAlert` (
            `idalert` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
            `name` VARCHAR(100) NOT NULL,
            `login` VARCHAR(100) NOT NULL,
            `report` VARCHAR(150) NOT NULL,
            `metric` VARCHAR(150) NOT NULL,
            `metric_condition` VARCHAR(50) NOT NULL,
            `metric_matched` FLOAT NOT NULL,
            `check_interval` INT(11) NOT NULL DEFAULT 5,
            `email_me` TINYINT(1) NOT NULL DEFAULT 1,
            `additional_emails` TEXT,
            `enabled` TINYINT(1) NOT NULL DEFAULT 1,
            `last_checked` DATETIME DEFAULT NULL,
            `created_date` DATETIME NOT NULL,
            PRIMARY KEY (`idalert`),
            INDEX `idx_login` (`login`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        // Alert to site mapping
        Db::exec("CREATE TABLE IF NOT EXISTS `$tableAlertSite` (
            `idalert` INT(11) UNSIGNED NOT NULL,
            `idsite` INT(11) UNSIGNED NOT NULL,
            PRIMARY KEY (`idalert`, `idsite`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        // Triggered alerts history
        Db::exec("CREATE TABLE IF NOT EXISTS `$tableTriggered` (
            `idtriggered` BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            `idalert` INT(11) UNSIGNED NOT NULL,
            `idsite` INT(11) UNSIGNED NOT NULL,
            `ts_triggered` DATETIME NOT NULL,
            `value_measured` DECIMAL(20,3) DEFAULT NULL,
            `name` VARCHAR(100) NOT NULL,
            `metric` VARCHAR(150) NOT NULL,
            `metric_condition` VARCHAR(50) NOT NULL,
            `metric_matched` FLOAT NOT NULL,
            PRIMARY KEY (`idtriggered`),
            INDEX `idx_idalert` (`idalert`),
            INDEX `idx_ts` (`ts_triggered`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");
    }

    public function uninstall()
    {
        Db::exec("DROP TABLE IF EXISTS `" . Common::prefixTable('realtime_alert') . "`");
        Db::exec("DROP TABLE IF EXISTS `" . Common::prefixTable('realtime_alert_site') . "`");
        Db::exec("DROP TABLE IF EXISTS `" . Common::prefixTable('realtime_alert_triggered') . "`");
    }

    public function getClientSideTranslationKeys(&$translationKeys)
    {
        $translationKeys[] = 'RealtimeAlerts_DeleteConfirm';
        $translationKeys[] = 'RealtimeAlerts_AlertTriggered';
        $translationKeys[] = 'RealtimeAlerts_NoAlertsTriggered';
    }
}
