<?php
/**
 * Stock Alert for Commerce — periodic stock check service.
 *
 * Role: The single evaluation path used by both entry points (console
 * command `stock-alert/check` and the order-completed event, V1_SPEC §4):
 *   enumerate tracked variants → snapshot via CommerceStockReader →
 *   StockThresholdEngine crossing decision → persist state → notify only
 *   on crossing (mail + history row). Also sends the daily digest.
 *
 * Commerce API usage is defensive throughout: query methods and element
 * classes are checked for existence before use, so an API difference
 * degrades to "check nothing, log why" instead of a fatal error. The
 * verified API surface is documented in GATE_VERIFICATION_2026-12-25.md
 * (Gate B): Variant::find(), Purchasable::getStock() (total Available
 * across locations), Purchasable::$inventoryTracked.
 */
declare(strict_types=1);

namespace dotslab\stockalert\services;

use Craft;
use craft\helpers\Db;
use dotslab\stockalert\models\Settings;
use dotslab\stockalert\records\HistoryRecord;
use dotslab\stockalert\records\StateRecord;
use dotslab\stockalert\records\ThresholdRecord;
use dotslab\stockalert\StockAlert;
use yii\base\Component;

class StockCheckService extends Component
{
    private StockThresholdEngine $engine;
    private CommerceStockReader $reader;

    public function init(): void
    {
        parent::init();
        $this->engine = new StockThresholdEngine();
        $this->reader = new CommerceStockReader();
    }

    /**
     * Run one full check pass.
     *
     * @return array{checked: int, notified: int, skipped: int}
     */
    public function runCheck(): array
    {
        $variants = $this->trackedVariants();
        /** @var Settings $settings */
        $settings = StockAlert::getInstance()->getSettings();
        $checked = 0;
        $notified = 0;
        $skipped = 0;

        foreach ($variants as $variant) {
            try {
                if ($this->checkVariant($variant, (int) $settings->globalThreshold)) {
                    $notified++;
                }
                $checked++;
            } catch (\Throwable $e) {
                $skipped++;
                Craft::warning("Stock Alert: variant check failed: {$e->getMessage()}", __METHOD__);
            }
        }

        return ['checked' => $checked, 'notified' => $notified, 'skipped' => $skipped];
    }

    /**
     * Check a single variant; returns true when a notification was sent.
     */
    public function checkVariant(object $variant, int $globalThreshold): bool
    {
        $variantId = isset($variant->id) ? (int) $variant->id : 0;
        if ($variantId <= 0) {
            return false;
        }

        $snap = $this->reader->snapshot($variant);
        if (!$snap['tracked']) {
            return false;
        }

        $override = ThresholdRecord::find()->where(['variantId' => $variantId])->one();
        $threshold = $this->engine->effectiveThreshold(
            $override ? (int) $override->threshold : null,
            $globalThreshold,
        );

        $state = StateRecord::find()->where(['variantId' => $variantId])->one();
        $result = $this->engine->evaluate(
            true,
            $snap['stock'],
            $threshold,
            $state ? (int) $state->lastStock : null,
            $state ? (string) $state->state : null,
        );

        $now = Db::prepareDateForDb(new \DateTimeImmutable());
        if (!$state) {
            $state = new StateRecord();
            $state->variantId = $variantId;
        }
        $wasBelow = $state->state === StockThresholdEngine::STATE_BELOW;
        $state->sku = $snap['sku'];
        $state->lastStock = $snap['stock'];
        $state->state = $result['newState'];
        if ($result['newState'] === StockThresholdEngine::STATE_BELOW && !$wasBelow) {
            $state->firstDetectedAt = $now;
        } elseif ($result['newState'] === StockThresholdEngine::STATE_ABOVE) {
            $state->firstDetectedAt = null;
        }
        $state->save(false);

        if (!$result['notify'] || $result['kind'] === null) {
            return false;
        }

        $title = null;
        if (isset($variant->title)) {
            $title = (string) $variant->title;
        } elseif (method_exists($variant, 'getProduct')) {
            try {
                $product = $variant->getProduct();
                $title = $product->title ?? null;
            } catch (\Throwable) {
                $title = null;
            }
        }

        /** @var AlertMailer $mailer */
        $mailer = StockAlert::getInstance()->alertMailer;
        $sentTo = $mailer->sendAlert($result['kind'], $snap['sku'], $title, $snap['stock'], $threshold, $variantId);
        if ($sentTo === []) {
            // No recipients / send failure: do not record a history row for
            // a notification nobody received, and keep state as-is so the
            // crossing is not re-sent (state already advanced above).
            Craft::warning("Stock Alert: alert for variant {$variantId} was not delivered.", __METHOD__);
            return false;
        }

        $history = new HistoryRecord();
        $history->variantId = $variantId;
        $history->sku = $snap['sku'];
        $history->kind = $result['kind'];
        $history->stock = $snap['stock'];
        $history->threshold = $threshold;
        $history->notifiedAt = $now;
        $history->recipients = json_encode($sentTo, JSON_UNESCAPED_SLASHES);
        $history->save(false);

        return true;
    }

    /**
     * Send the daily digest (settings-gated): all notifications recorded
     * today, in one mail. Returns the number of rows included.
     */
    public function sendDailyDigest(): int
    {
        /** @var Settings $settings */
        $settings = StockAlert::getInstance()->getSettings();
        if (!$settings->dailyDigestEnabled) {
            return 0;
        }
        $start = (new \DateTimeImmutable('today'))->format('Y-m-d H:i:s');
        $end = (new \DateTimeImmutable('tomorrow'))->format('Y-m-d H:i:s');
        $rows = HistoryRecord::find()
            ->where(['>=', 'notifiedAt', $start])
            ->andWhere(['<', 'notifiedAt', $end])
            ->orderBy(['notifiedAt' => SORT_ASC])
            ->asArray()
            ->all();
        if ($rows === []) {
            return 0;
        }
        /** @var AlertMailer $mailer */
        $mailer = StockAlert::getInstance()->alertMailer;
        $sentTo = $mailer->sendDigest($rows, date('Y-m-d'));
        return $sentTo !== [] ? count($rows) : 0;
    }

    /**
     * Enumerate inventory-tracked variants, defensively.
     *
     * @return object[]
     */
    private function trackedVariants(): array
    {
        $variantClass = 'craft\\commerce\\elements\\Variant';
        if (!class_exists($variantClass) || !method_exists($variantClass, 'find')) {
            Craft::warning('Stock Alert: Commerce Variant element not available; check skipped.', __METHOD__);
            return [];
        }

        $query = $variantClass::find();
        // Gate B: PurchasableQuery::inventoryTracked() exists in Commerce 5.
        // Use it when present; otherwise fall back to filtering in PHP via
        // the reader snapshot (tracked flag) in checkVariant().
        if (method_exists($query, 'inventoryTracked')) {
            $query = $query->inventoryTracked(true);
        }
        if (method_exists($query, 'status')) {
            // Only enabled variants; method exists on ElementQuery.
            try {
                $query = $query->status('enabled');
            } catch (\Throwable) {
                // Keep the unfiltered query.
            }
        }
        $all = method_exists($query, 'all') ? $query->all() : [];
        return is_array($all) ? $all : iterator_to_array($all);
    }
}
