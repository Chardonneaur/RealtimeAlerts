<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\RealtimeAlerts;

use Piwik\API\Request;
use Piwik\Date;
use Piwik\Log;
use Piwik\Site;

class Processor
{
    private $model;

    public function __construct()
    {
        $this->model = new Model();
    }

    /**
     * Process all alerts that are due based on their check_interval
     */
    public function processAlerts()
    {
        $alerts = $this->model->getAlertsDueForCheck();
        $triggeredAlerts = [];

        foreach ($alerts as $alert) {
            $alertTriggered = $this->processAlert($alert);
            if (!empty($alertTriggered)) {
                $triggeredAlerts = array_merge($triggeredAlerts, $alertTriggered);
            }
        }

        return $triggeredAlerts;
    }

    /**
     * Process a single alert
     */
    public function processAlert($alert)
    {
        $triggeredAlerts = [];

        if (empty($alert['id_sites'])) {
            return $triggeredAlerts;
        }

        foreach ($alert['id_sites'] as $idSite) {
            try {
                $result = $this->checkAlertForSite($alert, $idSite);
                if ($result !== false) {
                    $triggeredAlerts[] = $result;
                }
            } catch (\Exception $e) {
                Log::warning('RealtimeAlerts: Error processing alert ' . $alert['idalert'] . ' for site ' . $idSite . ': ' . $e->getMessage());
            }
        }

        // Update last checked timestamp
        $this->model->updateLastChecked($alert['idalert']);

        return $triggeredAlerts;
    }

    /**
     * Check if an alert should be triggered for a specific site
     */
    private function checkAlertForSite($alert, $idSite)
    {
        $todayValue = $this->getMetricValue($alert, $idSite);

        if ($todayValue === null) {
            return false;
        }

        $shouldTrigger = $this->compareValues($todayValue, $alert['metric_condition'], $alert['metric_matched']);

        if ($shouldTrigger) {
            $idTriggered = $this->model->triggerAlert($alert, $idSite, $todayValue);

            return [
                'idTriggered' => $idTriggered,
                'alert' => $alert,
                'idSite' => $idSite,
                'siteName' => Site::getNameFor($idSite),
                'valueMeasured' => $todayValue,
            ];
        }

        return false;
    }

    /**
     * Get the metric value for today
     */
    private function getMetricValue($alert, $idSite)
    {
        $reportParts = explode('.', $alert['report']);
        if (count($reportParts) !== 2) {
            return null;
        }

        $module = $reportParts[0];
        $action = $reportParts[1];

        try {
            $params = [
                'idSite' => $idSite,
                'period' => 'day',
                'date' => 'today',
                'format' => 'original',
                'flat' => 1,
            ];

            $report = Request::processRequest($module . '.' . $action, $params);

            if (empty($report)) {
                return 0;
            }

            // Get the metric value
            $metric = $alert['metric'];

            // Handle DataTable response
            if ($report instanceof \Piwik\DataTable) {
                // For aggregated reports, get totals
                $totals = $report->getMetadata('totals');
                if ($totals && isset($totals[$metric])) {
                    return $totals[$metric];
                }

                // Otherwise sum all rows
                $sum = 0;
                foreach ($report->getRows() as $row) {
                    $value = $row->getColumn($metric);
                    if ($value !== false) {
                        $sum += $value;
                    }
                }
                return $sum;
            }

            // Handle array response (aggregated metrics like VisitsSummary.get)
            if (is_array($report)) {
                if (isset($report[$metric])) {
                    return $report[$metric];
                }

                // Try first row if it's a multi-row response
                if (isset($report[0]) && isset($report[0][$metric])) {
                    return $report[0][$metric];
                }
            }

            return 0;
        } catch (\Exception $e) {
            Log::warning('RealtimeAlerts: Error getting metric value: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Compare values based on condition
     */
    private function compareValues($value, $condition, $threshold)
    {
        switch ($condition) {
            case 'less_than':
                return $value < $threshold;
            case 'greater_than':
                return $value > $threshold;
            case 'equals':
                return abs($value - $threshold) < 0.001;
            default:
                return false;
        }
    }
}
