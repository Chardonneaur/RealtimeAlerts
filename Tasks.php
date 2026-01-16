<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\RealtimeAlerts;

use Piwik\Log;

class Tasks extends \Piwik\Plugin\Tasks
{
    public function schedule()
    {
        // Run every 15 minutes to check alerts
        $this->custom($this, 'processAlerts', null, 'processAlerts', $priority = self::NORMAL_PRIORITY);
    }

    /**
     * Process all enabled alerts
     */
    public function processAlerts()
    {
        $processor = new Processor();
        $triggeredAlerts = $processor->processAlerts();

        if (!empty($triggeredAlerts)) {
            $notifier = new Notifier();
            $notifier->sendNotifications($triggeredAlerts);

            Log::info('RealtimeAlerts: Triggered ' . count($triggeredAlerts) . ' alerts');
        }

        return count($triggeredAlerts);
    }
}
