<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\RealtimeAlerts;

use Piwik\Common;
use Piwik\Date;
use Piwik\Db;

class Model
{
    private $tableAlert;
    private $tableAlertSite;
    private $tableTriggered;

    public function __construct()
    {
        $this->tableAlert = Common::prefixTable('realtime_alert');
        $this->tableAlertSite = Common::prefixTable('realtime_alert_site');
        $this->tableTriggered = Common::prefixTable('realtime_alert_triggered');
    }

    /**
     * Get all alerts for a user
     */
    public function getAlerts($login, $idSite = null)
    {
        $sql = "SELECT a.*, GROUP_CONCAT(s.idsite) as id_sites
                FROM `{$this->tableAlert}` a
                LEFT JOIN `{$this->tableAlertSite}` s ON a.idalert = s.idalert
                WHERE a.login = ?";
        $params = [$login];

        if ($idSite) {
            $sql .= " AND s.idsite = ?";
            $params[] = (int)$idSite;
        }

        $sql .= " GROUP BY a.idalert ORDER BY a.created_date DESC";

        $alerts = Db::fetchAll($sql, $params);

        foreach ($alerts as &$alert) {
            $alert['id_sites'] = $alert['id_sites'] ? explode(',', $alert['id_sites']) : [];
            $alert['additional_emails'] = $alert['additional_emails'] ? json_decode($alert['additional_emails'], true) : [];
        }

        return $alerts;
    }

    /**
     * Get all enabled alerts (for processing)
     */
    public function getAllEnabledAlerts()
    {
        $sql = "SELECT a.*, GROUP_CONCAT(s.idsite) as id_sites
                FROM `{$this->tableAlert}` a
                LEFT JOIN `{$this->tableAlertSite}` s ON a.idalert = s.idalert
                WHERE a.enabled = 1
                GROUP BY a.idalert";

        $alerts = Db::fetchAll($sql);

        foreach ($alerts as &$alert) {
            $alert['id_sites'] = $alert['id_sites'] ? explode(',', $alert['id_sites']) : [];
            $alert['additional_emails'] = $alert['additional_emails'] ? json_decode($alert['additional_emails'], true) : [];
        }

        return $alerts;
    }

    /**
     * Get a single alert by ID
     */
    public function getAlert($idAlert)
    {
        $sql = "SELECT a.*, GROUP_CONCAT(s.idsite) as id_sites
                FROM `{$this->tableAlert}` a
                LEFT JOIN `{$this->tableAlertSite}` s ON a.idalert = s.idalert
                WHERE a.idalert = ?
                GROUP BY a.idalert";

        $alert = Db::fetchRow($sql, [(int)$idAlert]);

        if ($alert) {
            $alert['id_sites'] = $alert['id_sites'] ? explode(',', $alert['id_sites']) : [];
            $alert['additional_emails'] = $alert['additional_emails'] ? json_decode($alert['additional_emails'], true) : [];
        }

        return $alert;
    }

    /**
     * Create a new alert
     */
    public function createAlert($data)
    {
        $idSites = $data['id_sites'];
        unset($data['id_sites']);

        if (isset($data['additional_emails']) && is_array($data['additional_emails'])) {
            $data['additional_emails'] = json_encode($data['additional_emails']);
        }

        $data['created_date'] = Date::now()->getDatetime();

        Db::query(
            "INSERT INTO `{$this->tableAlert}`
            (name, login, report, metric, metric_condition, metric_matched, check_interval, email_me, additional_emails, enabled, created_date)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [
                $data['name'],
                $data['login'],
                $data['report'],
                $data['metric'],
                $data['metric_condition'],
                $data['metric_matched'],
                $data['check_interval'] ?? 5,
                $data['email_me'] ?? 1,
                $data['additional_emails'] ?? null,
                $data['enabled'] ?? 1,
                $data['created_date']
            ]
        );

        $idAlert = Db::getReader()->lastInsertId();

        // Add site associations
        $this->setSitesForAlert($idAlert, $idSites);

        return $idAlert;
    }

    /**
     * Update an alert
     */
    public function updateAlert($idAlert, $data)
    {
        $idSites = $data['id_sites'] ?? null;
        unset($data['id_sites']);

        if (isset($data['additional_emails']) && is_array($data['additional_emails'])) {
            $data['additional_emails'] = json_encode($data['additional_emails']);
        }

        $sets = [];
        $params = [];
        foreach ($data as $key => $value) {
            $sets[] = "`$key` = ?";
            $params[] = $value;
        }
        $params[] = (int)$idAlert;

        if (!empty($sets)) {
            Db::query(
                "UPDATE `{$this->tableAlert}` SET " . implode(', ', $sets) . " WHERE idalert = ?",
                $params
            );
        }

        if ($idSites !== null) {
            $this->setSitesForAlert($idAlert, $idSites);
        }
    }

    /**
     * Delete an alert
     */
    public function deleteAlert($idAlert)
    {
        Db::query("DELETE FROM `{$this->tableAlertSite}` WHERE idalert = ?", [(int)$idAlert]);
        Db::query("DELETE FROM `{$this->tableTriggered}` WHERE idalert = ?", [(int)$idAlert]);
        Db::query("DELETE FROM `{$this->tableAlert}` WHERE idalert = ?", [(int)$idAlert]);
    }

    /**
     * Set sites for an alert
     */
    private function setSitesForAlert($idAlert, $idSites)
    {
        Db::query("DELETE FROM `{$this->tableAlertSite}` WHERE idalert = ?", [(int)$idAlert]);

        if (!empty($idSites)) {
            foreach ($idSites as $idSite) {
                Db::query(
                    "INSERT INTO `{$this->tableAlertSite}` (idalert, idsite) VALUES (?, ?)",
                    [(int)$idAlert, (int)$idSite]
                );
            }
        }
    }

    /**
     * Record a triggered alert
     */
    public function triggerAlert($alert, $idSite, $valueMeasured)
    {
        Db::query(
            "INSERT INTO `{$this->tableTriggered}`
            (idalert, idsite, ts_triggered, value_measured, name, metric, metric_condition, metric_matched)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
            [
                $alert['idalert'],
                $idSite,
                Date::now()->getDatetime(),
                $valueMeasured,
                $alert['name'],
                $alert['metric'],
                $alert['metric_condition'],
                $alert['metric_matched']
            ]
        );

        return Db::getReader()->lastInsertId();
    }

    /**
     * Get triggered alerts
     */
    public function getTriggeredAlerts($login = null, $idSite = null, $limit = 100)
    {
        $sql = "SELECT t.*, a.login
                FROM `{$this->tableTriggered}` t
                LEFT JOIN `{$this->tableAlert}` a ON t.idalert = a.idalert
                WHERE 1=1";
        $params = [];

        if ($login) {
            $sql .= " AND a.login = ?";
            $params[] = $login;
        }

        if ($idSite) {
            $sql .= " AND t.idsite = ?";
            $params[] = (int)$idSite;
        }

        $sql .= " ORDER BY t.ts_triggered DESC LIMIT " . (int)$limit;

        return Db::fetchAll($sql, $params);
    }

    /**
     * Update last checked timestamp
     */
    public function updateLastChecked($idAlert)
    {
        Db::query(
            "UPDATE `{$this->tableAlert}` SET last_checked = ? WHERE idalert = ?",
            [Date::now()->getDatetime(), (int)$idAlert]
        );
    }

    /**
     * Get alerts due to be checked based on their check_interval
     */
    public function getAlertsDueForCheck()
    {
        $sql = "SELECT a.*, GROUP_CONCAT(s.idsite) as id_sites
                FROM `{$this->tableAlert}` a
                LEFT JOIN `{$this->tableAlertSite}` s ON a.idalert = s.idalert
                WHERE a.enabled = 1
                AND (a.last_checked IS NULL OR a.last_checked <= DATE_SUB(NOW(), INTERVAL a.check_interval MINUTE))
                GROUP BY a.idalert";

        $alerts = Db::fetchAll($sql);

        foreach ($alerts as &$alert) {
            $alert['id_sites'] = $alert['id_sites'] ? explode(',', $alert['id_sites']) : [];
            $alert['additional_emails'] = $alert['additional_emails'] ? json_decode($alert['additional_emails'], true) : [];
        }

        return $alerts;
    }
}
