<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\RealtimeAlerts;

use Piwik\Mail;
use Piwik\Piwik;
use Piwik\Plugins\UsersManager\API as UsersManagerAPI;

class Notifier
{
    /**
     * Send notifications for triggered alerts
     */
    public function sendNotifications($triggeredAlerts)
    {
        foreach ($triggeredAlerts as $triggered) {
            $this->sendAlertNotification($triggered);
        }
    }

    /**
     * Send notification for a single triggered alert
     */
    private function sendAlertNotification($triggered)
    {
        $alert = $triggered['alert'];
        $recipients = $this->getRecipients($alert);

        if (empty($recipients)) {
            return;
        }

        $subject = Piwik::translate('RealtimeAlerts_EmailSubject', [
            $alert['name'],
            $triggered['siteName']
        ]);

        $body = $this->buildEmailBody($triggered);

        foreach ($recipients as $email) {
            $this->sendEmail($email, $subject, $body);
        }
    }

    /**
     * Get all recipients for an alert
     */
    private function getRecipients($alert)
    {
        $recipients = [];

        // Add alert owner if email_me is enabled
        if (!empty($alert['email_me'])) {
            try {
                $user = UsersManagerAPI::getInstance()->getUser($alert['login']);
                if (!empty($user['email'])) {
                    $recipients[] = $user['email'];
                }
            } catch (\Exception $e) {
                // User not found, skip
            }
        }

        // Add additional emails
        if (!empty($alert['additional_emails']) && is_array($alert['additional_emails'])) {
            foreach ($alert['additional_emails'] as $email) {
                if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $recipients[] = $email;
                }
            }
        }

        return array_unique($recipients);
    }

    /**
     * Build the email body
     */
    private function buildEmailBody($triggered)
    {
        $alert = $triggered['alert'];

        $conditionText = $this->getConditionText($alert['metric_condition']);

        $body = Piwik::translate('RealtimeAlerts_EmailBody', [
            $alert['name'],
            $triggered['siteName'],
            $alert['metric'],
            $conditionText,
            $alert['metric_matched'],
        ]);

        $body .= "\n\n";
        $body .= Piwik::translate('RealtimeAlerts_MeasuredValue') . ': ' . $triggered['valueMeasured'];

        return $body;
    }

    /**
     * Get human-readable condition text
     */
    private function getConditionText($condition)
    {
        $conditions = [
            'less_than' => Piwik::translate('RealtimeAlerts_ConditionLessThan'),
            'greater_than' => Piwik::translate('RealtimeAlerts_ConditionGreaterThan'),
            'equals' => Piwik::translate('RealtimeAlerts_ConditionEquals'),
        ];

        return $conditions[$condition] ?? $condition;
    }

    /**
     * Send an email
     */
    private function sendEmail($to, $subject, $body)
    {
        try {
            $mail = new Mail();
            $mail->addTo($to);
            $mail->setSubject($subject);
            $mail->setBodyText($body);
            $mail->send();
        } catch (\Exception $e) {
            // Log error but don't throw
        }
    }
}
