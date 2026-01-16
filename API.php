<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\RealtimeAlerts;

use Piwik\API\Request;
use Piwik\Piwik;

class API extends \Piwik\Plugin\API
{
    private $model;

    public function __construct()
    {
        $this->model = new Model();
    }

    /**
     * Get all alerts for the current user
     */
    public function getAlerts($idSite = null)
    {
        Piwik::checkUserHasSomeViewAccess();

        $login = Piwik::getCurrentUserLogin();

        if ($idSite) {
            Piwik::checkUserHasViewAccess($idSite);
        }

        return $this->model->getAlerts($login, $idSite);
    }

    /**
     * Get a single alert by ID
     */
    public function getAlert($idAlert)
    {
        Piwik::checkUserHasSomeViewAccess();

        $alert = $this->model->getAlert($idAlert);

        if (!$alert) {
            throw new \Exception(Piwik::translate('RealtimeAlerts_AlertNotFound'));
        }

        // Check user owns this alert or is superuser
        if ($alert['login'] !== Piwik::getCurrentUserLogin() && !Piwik::hasUserSuperUserAccess()) {
            throw new \Exception(Piwik::translate('RealtimeAlerts_AlertNotFound'));
        }

        return $alert;
    }

    /**
     * Create a new alert
     */
    public function addAlert(
        $name,
        $idSites,
        $report,
        $metric,
        $metricCondition,
        $metricMatched,
        $checkInterval = '5',
        $emailMe = true,
        $additionalEmails = [],
        $enabled = true
    ) {
        Piwik::checkUserHasSomeViewAccess();

        // Validate sites
        if (!is_array($idSites)) {
            $idSites = [$idSites];
        }

        foreach ($idSites as $idSite) {
            Piwik::checkUserHasViewAccess($idSite);
        }

        // Validate metric condition
        $validConditions = ['less_than', 'greater_than', 'equals'];
        if (!in_array($metricCondition, $validConditions)) {
            throw new \Exception(Piwik::translate('RealtimeAlerts_InvalidMetricCondition'));
        }

        // Validate check interval
        $validIntervals = ['5', '30', '60'];
        if (!in_array($checkInterval, $validIntervals)) {
            $checkInterval = '5';
        }

        $data = [
            'name' => $name,
            'login' => Piwik::getCurrentUserLogin(),
            'id_sites' => $idSites,
            'report' => $report,
            'metric' => $metric,
            'metric_condition' => $metricCondition,
            'metric_matched' => (float)$metricMatched,
            'check_interval' => (int)$checkInterval,
            'email_me' => $emailMe ? 1 : 0,
            'additional_emails' => $additionalEmails,
            'enabled' => $enabled ? 1 : 0,
        ];

        return $this->model->createAlert($data);
    }

    /**
     * Update an existing alert
     */
    public function editAlert(
        $idAlert,
        $name = null,
        $idSites = null,
        $report = null,
        $metric = null,
        $metricCondition = null,
        $metricMatched = null,
        $checkInterval = null,
        $emailMe = null,
        $additionalEmails = null,
        $enabled = null
    ) {
        Piwik::checkUserHasSomeViewAccess();

        $alert = $this->model->getAlert($idAlert);

        if (!$alert) {
            throw new \Exception(Piwik::translate('RealtimeAlerts_AlertNotFound'));
        }

        // Check user owns this alert
        if ($alert['login'] !== Piwik::getCurrentUserLogin() && !Piwik::hasUserSuperUserAccess()) {
            throw new \Exception(Piwik::translate('RealtimeAlerts_AlertNotFound'));
        }

        // Validate sites if provided
        if ($idSites !== null) {
            if (!is_array($idSites)) {
                $idSites = [$idSites];
            }
            foreach ($idSites as $idSite) {
                Piwik::checkUserHasViewAccess($idSite);
            }
        }

        // Validate metric condition if provided
        if ($metricCondition !== null) {
            $validConditions = ['less_than', 'greater_than', 'equals'];
            if (!in_array($metricCondition, $validConditions)) {
                throw new \Exception(Piwik::translate('RealtimeAlerts_InvalidMetricCondition'));
            }
        }

        // Validate check interval if provided
        if ($checkInterval !== null) {
            $validIntervals = ['5', '30', '60'];
            if (!in_array($checkInterval, $validIntervals)) {
                $checkInterval = '5';
            }
        }

        $data = [];
        if ($name !== null) $data['name'] = $name;
        if ($idSites !== null) $data['id_sites'] = $idSites;
        if ($report !== null) $data['report'] = $report;
        if ($metric !== null) $data['metric'] = $metric;
        if ($metricCondition !== null) $data['metric_condition'] = $metricCondition;
        if ($metricMatched !== null) $data['metric_matched'] = (float)$metricMatched;
        if ($checkInterval !== null) $data['check_interval'] = (int)$checkInterval;
        if ($emailMe !== null) $data['email_me'] = $emailMe ? 1 : 0;
        if ($additionalEmails !== null) $data['additional_emails'] = $additionalEmails;
        if ($enabled !== null) $data['enabled'] = $enabled ? 1 : 0;

        $this->model->updateAlert($idAlert, $data);

        return true;
    }

    /**
     * Delete an alert
     */
    public function deleteAlert($idAlert)
    {
        Piwik::checkUserHasSomeViewAccess();

        $alert = $this->model->getAlert($idAlert);

        if (!$alert) {
            throw new \Exception(Piwik::translate('RealtimeAlerts_AlertNotFound'));
        }

        // Check user owns this alert
        if ($alert['login'] !== Piwik::getCurrentUserLogin() && !Piwik::hasUserSuperUserAccess()) {
            throw new \Exception(Piwik::translate('RealtimeAlerts_AlertNotFound'));
        }

        $this->model->deleteAlert($idAlert);

        return true;
    }

    /**
     * Get triggered alerts history
     */
    public function getTriggeredAlerts($idSite = null, $limit = 100)
    {
        Piwik::checkUserHasSomeViewAccess();

        if ($idSite) {
            Piwik::checkUserHasViewAccess($idSite);
        }

        $login = Piwik::getCurrentUserLogin();

        // Superusers can see all triggered alerts
        if (Piwik::hasUserSuperUserAccess()) {
            $login = null;
        }

        return $this->model->getTriggeredAlerts($login, $idSite, (int)$limit);
    }

    /**
     * Get available reports for alerts
     */
    public function getAvailableReports($idSite)
    {
        Piwik::checkUserHasViewAccess($idSite);

        $reports = Request::processRequest('API.getReportMetadata', [
            'idSite' => $idSite,
            'period' => 'day',
            'date' => 'today',
            'filter_limit' => -1,
        ]);

        $availableReports = [];

        if (!is_array($reports)) {
            return $availableReports;
        }

        foreach ($reports as $report) {
            if (!empty($report['metrics'])) {
                // Exclude multi-site reports as they're not relevant for alerts
                $uniqueId = $report['uniqueId'] ?? '';
                if (strpos($uniqueId, 'MultiSites_') === 0) {
                    continue;
                }

                $availableReports[] = [
                    'uniqueId' => $uniqueId,
                    'category' => $report['category'] ?? '',
                    'name' => $report['name'] ?? '',
                    'module' => $report['module'] ?? '',
                    'action' => $report['action'] ?? '',
                    'metrics' => $report['metrics'],
                ];
            }
        }

        return $availableReports;
    }
}
