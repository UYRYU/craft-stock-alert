<?php
/**
 * Stock Alert for Commerce — alert e-mail sender.
 *
 * Role: Sends low/out notification mails and the daily digest through
 * Craft's standard mailer (no external API, V1_SPEC §5). Subject/body come
 * from the plugin's Twig templates (templates/emails/*.twig) when they can
 * be rendered; any rendering failure falls back to a built-in plain-text
 * body so a broken template can never silently swallow an alert.
 */
declare(strict_types=1);

namespace dotslab\stockalert\services;

use Craft;
use dotslab\stockalert\models\Settings;
use dotslab\stockalert\StockAlert;
use yii\base\Component;

class AlertMailer extends Component
{
    /**
     * Send a single crossing notification.
     *
     * @param string $kind 'low'|'out'
     * @return string[] Recipients the mail was sent to (empty = not sent).
     */
    public function sendAlert(string $kind, ?string $sku, ?string $title, int $stock, int $threshold, int $variantId): array
    {
        $recipients = $this->recipients();
        if ($recipients === []) {
            Craft::warning('Stock Alert: no notification recipients configured; alert not sent.', __METHOD__);
            return [];
        }

        $label = $kind === StockThresholdEngine::KIND_OUT ? 'Out of stock' : 'Low stock';
        $subject = "[Stock Alert] {$label}: " . ($title ?: $sku ?: "Variant #{$variantId}");
        $vars = [
            'kind' => $kind,
            'sku' => $sku,
            'title' => $title,
            'stock' => $stock,
            'threshold' => $threshold,
            'variantId' => $variantId,
        ];
        $template = $kind === StockThresholdEngine::KIND_OUT ? 'stock-alert/emails/out' : 'stock-alert/emails/low';
        $body = $this->renderBody($template, $vars)
            ?? "{$label}\n\nProduct: " . ($title ?: '-') . "\nSKU: " . ($sku ?: '-') . "\nStock: {$stock}\nThreshold: {$threshold}\n";

        return $this->send($recipients, $subject, $body) ? $recipients : [];
    }

    /**
     * Send the daily digest summarising today's notifications.
     *
     * @param array<int, array<string, mixed>> $rows History rows for the day.
     * @return string[] Recipients the mail was sent to (empty = not sent).
     */
    public function sendDigest(array $rows, string $date): array
    {
        $recipients = $this->recipients();
        if ($recipients === [] || $rows === []) {
            return [];
        }
        $subject = "[Stock Alert] Daily digest {$date}: " . count($rows) . ' alert(s)';
        $body = $this->renderBody('stock-alert/emails/digest', ['rows' => $rows, 'date' => $date]);
        if ($body === null) {
            $lines = ["Stock alerts for {$date}:", ''];
            foreach ($rows as $row) {
                $lines[] = sprintf('- [%s] SKU %s — stock %d (threshold %d) at %s',
                    (string)($row['kind'] ?? ''), (string)($row['sku'] ?? '-'),
                    (int)($row['stock'] ?? 0), (int)($row['threshold'] ?? 0), (string)($row['notifiedAt'] ?? ''));
            }
            $body = implode("\n", $lines) . "\n";
        }
        return $this->send($recipients, $subject, $body) ? $recipients : [];
    }

    /** @return string[] */
    private function recipients(): array
    {
        /** @var Settings $settings */
        $settings = StockAlert::getInstance()->getSettings();
        $emails = Settings::normalizeEmails($settings->notificationEmails);
        if ($emails !== []) {
            return $emails;
        }
        // Fall back to the system e-mail address (V1_SPEC §1 default).
        // Defensive: the exact config path differs across Craft setups, so
        // try the project-config email settings first, then the mailer's
        // configured "from" address if it exposes one.
        $systemEmail = null;
        try {
            $emailConfig = Craft::$app->getProjectConfig()->get('email');
            if (is_array($emailConfig) && !empty($emailConfig['fromEmail'])) {
                $systemEmail = (string) $emailConfig['fromEmail'];
            }
        } catch (\Throwable) {
            $systemEmail = null;
        }
        if (!$systemEmail) {
            try {
                $mailer = Craft::$app->getMailer();
                $from = method_exists($mailer, 'getFrom') ? $mailer->getFrom() : null;
                if (is_string($from) && $from !== '') {
                    $systemEmail = $from;
                } elseif (is_array($from) && $from !== []) {
                    $systemEmail = (string) array_key_first($from);
                }
            } catch (\Throwable) {
                $systemEmail = null;
            }
        }
        return $systemEmail ? [$systemEmail] : [];
    }

    private function renderBody(string $template, array $vars): ?string
    {
        try {
            // Render in site template mode so site-level template overrides
            // (templates/stock-alert/emails/...) win if the site provides them;
            // otherwise the plugin's own templates are used via the plugin
            // template root registered by Craft for CP/site rendering.
            $html = Craft::$app->getView()->renderTemplate($template, $vars);
            return $html !== '' ? $html : null;
        } catch (\Throwable $e) {
            Craft::warning("Stock Alert: template {$template} failed ({$e->getMessage()}); using plain-text fallback.", __METHOD__);
            return null;
        }
    }

    /** @param string[] $recipients */
    private function send(array $recipients, string $subject, string $body): bool
    {
        try {
            $message = Craft::$app->getMailer()
                ->compose()
                ->setTo($recipients)
                ->setSubject($subject)
                ->setTextBody(strip_tags($body));
            // Rendered Twig templates produce HTML; the plain-text fallback
            // does not. Only attach an HTML body in the first case.
            if (str_contains($body, '<')) {
                $message->setHtmlBody($body);
            }
            return (bool) $message->send();
        } catch (\Throwable $e) {
            Craft::error("Stock Alert: mail send failed: {$e->getMessage()}", __METHOD__);
            return false;
        }
    }
}
