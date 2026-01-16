<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\RealtimeAlerts;

use Piwik\Common;
use Piwik\DataTable\Renderer\Json;
use Piwik\Piwik;
use Piwik\Plugins\SitesManager\API as SitesManagerAPI;
use Piwik\View;

class Controller extends \Piwik\Plugin\ControllerAdmin
{
    /**
     * Main alerts management page
     */
    public function index()
    {
        Piwik::checkUserHasSomeViewAccess();

        $view = new View('@RealtimeAlerts/index');
        $this->setGeneralVariablesView($view);

        // Get user's sites
        $sites = SitesManagerAPI::getInstance()->getSitesWithAtLeastViewAccess();
        $view->sites = $sites;

        // Get user's alerts
        $api = new API();
        $view->alerts = $api->getAlerts();

        // Get triggered alerts
        $view->triggeredAlerts = $api->getTriggeredAlerts(null, 50);

        // Get available metrics conditions (simplified)
        $view->metricConditions = $this->getMetricConditions();

        // Get check interval options
        $view->checkIntervals = $this->getCheckIntervals();

        return $view->render();
    }

    /**
     * AJAX endpoint to get available reports for a site
     * Uses controller action so session auth works properly
     */
    public function getReports()
    {
        Piwik::checkUserHasSomeViewAccess();
        Json::sendHeaderJSON();

        $idSite = Common::getRequestVar('idSite', 0, 'int');

        if ($idSite <= 0) {
            return json_encode(['error' => 'Invalid site ID']);
        }

        try {
            Piwik::checkUserHasViewAccess($idSite);
            $api = new API();
            $reports = $api->getAvailableReports($idSite);
            return json_encode($reports);
        } catch (\Exception $e) {
            return json_encode(['error' => $e->getMessage()]);
        }
    }

    /**
     * AJAX endpoint to get a single alert
     */
    public function getAlert()
    {
        Piwik::checkUserHasSomeViewAccess();
        Json::sendHeaderJSON();

        $idAlert = Common::getRequestVar('idAlert', 0, 'int');

        if ($idAlert <= 0) {
            return json_encode(['error' => 'Invalid alert ID']);
        }

        try {
            $api = new API();
            $alert = $api->getAlert($idAlert);
            return json_encode($alert);
        } catch (\Exception $e) {
            return json_encode(['error' => $e->getMessage()]);
        }
    }

    /**
     * AJAX endpoint to save (add/edit) an alert
     */
    public function saveAlert()
    {
        Piwik::checkUserHasSomeViewAccess();
        Json::sendHeaderJSON();

        $idAlert = Common::getRequestVar('idAlert', 0, 'int');
        $name = Common::getRequestVar('name', '', 'string');
        $idSites = Common::getRequestVar('idSites', [], 'array');
        $report = Common::getRequestVar('report', '', 'string');
        $metric = Common::getRequestVar('metric', '', 'string');
        $metricCondition = Common::getRequestVar('metricCondition', '', 'string');
        $metricMatched = Common::getRequestVar('metricMatched', 0, 'float');
        $checkInterval = Common::getRequestVar('checkInterval', '5', 'string');
        $emailMe = Common::getRequestVar('emailMe', 0, 'int');
        $additionalEmails = Common::getRequestVar('additionalEmails', [], 'array');

        try {
            $api = new API();

            if ($idAlert > 0) {
                $api->editAlert(
                    $idAlert,
                    $name,
                    $idSites,
                    $report,
                    $metric,
                    $metricCondition,
                    $metricMatched,
                    $checkInterval,
                    $emailMe ? true : false,
                    $additionalEmails
                );
                return json_encode(['success' => true, 'idAlert' => $idAlert]);
            } else {
                $newId = $api->addAlert(
                    $name,
                    $idSites,
                    $report,
                    $metric,
                    $metricCondition,
                    $metricMatched,
                    $checkInterval,
                    $emailMe ? true : false,
                    $additionalEmails
                );
                return json_encode(['success' => true, 'idAlert' => $newId]);
            }
        } catch (\Exception $e) {
            return json_encode(['error' => $e->getMessage()]);
        }
    }

    /**
     * AJAX endpoint to delete an alert
     */
    public function deleteAlert()
    {
        Piwik::checkUserHasSomeViewAccess();
        Json::sendHeaderJSON();

        $idAlert = Common::getRequestVar('idAlert', 0, 'int');

        if ($idAlert <= 0) {
            return json_encode(['error' => 'Invalid alert ID']);
        }

        try {
            $api = new API();
            $api->deleteAlert($idAlert);
            return json_encode(['success' => true]);
        } catch (\Exception $e) {
            return json_encode(['error' => $e->getMessage()]);
        }
    }

    /**
     * Get available metric conditions (simplified for threshold comparison)
     */
    private function getMetricConditions()
    {
        return [
            'less_than' => Piwik::translate('RealtimeAlerts_ConditionLessThan'),
            'greater_than' => Piwik::translate('RealtimeAlerts_ConditionGreaterThan'),
            'equals' => Piwik::translate('RealtimeAlerts_ConditionEquals'),
        ];
    }

    /**
     * Get check interval options
     */
    private function getCheckIntervals()
    {
        return [
            '5' => Piwik::translate('RealtimeAlerts_Interval5Min'),
            '30' => Piwik::translate('RealtimeAlerts_Interval30Min'),
            '60' => Piwik::translate('RealtimeAlerts_Interval1Hour'),
        ];
    }
}
