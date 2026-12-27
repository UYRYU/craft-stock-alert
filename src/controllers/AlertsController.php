<?php
/**
 * Stock Alert for Commerce — CP controller.
 *
 * Role: Backs the CP screens (V1_SPEC §2/§6/§7):
 * - actionIndex:   variants currently in alert state (below threshold),
 *                  plus the SKU-search → per-variant threshold override form.
 * - actionHistory: latest 100 notification history rows.
 * - actionSaveThreshold: persist (or clear) a per-variant threshold override.
 *
 * Every action requires a logged-in CP user with the plugin's view
 * permission (admins always pass); saving additionally requires the
 * manage permission. No anonymous access.
 */
declare(strict_types=1);

namespace dotslab\stockalert\controllers;

use Craft;
use craft\web\Controller;
use dotslab\stockalert\models\Settings;
use dotslab\stockalert\records\HistoryRecord;
use dotslab\stockalert\records\StateRecord;
use dotslab\stockalert\records\ThresholdRecord;
use dotslab\stockalert\StockAlert;
use yii\web\Response;

class AlertsController extends Controller
{
    protected array|int|bool $allowAnonymous = false;

    public function beforeAction($action): bool
    {
        if (!parent::beforeAction($action)) {
            return false;
        }
        $this->requireCpRequest();
        $this->requirePermission('stock-alert:view');
        if ($action->id === 'save-threshold') {
            $this->requirePermission('stock-alert:manage');
        }
        return true;
    }

    /** Currently-alerting variants + threshold override form. */
    public function actionIndex(?string $sku = null): Response
    {
        $states = StateRecord::find()
            ->where(['state' => 'below'])
            ->orderBy(['firstDetectedAt' => SORT_ASC])
            ->all();

        $overrides = [];
        foreach (ThresholdRecord::find()->all() as $row) {
            $overrides[(int) $row->variantId] = (int) $row->threshold;
        }

        /** @var Settings $settings */
        $settings = StockAlert::getInstance()->getSettings();

        $searchResult = null;
        if ($sku !== null && trim($sku) !== '') {
            $searchResult = $this->findVariantBySku(trim($sku));
        }

        return $this->renderTemplate('stock-alert/index', [
            'states' => $states,
            'overrides' => $overrides,
            'globalThreshold' => (int) $settings->globalThreshold,
            'skuQuery' => $sku,
            'searchResult' => $searchResult,
        ]);
    }

    /** Notification history, latest 100 rows. */
    public function actionHistory(): Response
    {
        $history = HistoryRecord::find()
            ->orderBy(['notifiedAt' => SORT_DESC])
            ->limit(100)
            ->all();

        // Recipients are stored as a JSON list; present them as a plain
        // comma-separated list in the CP instead of raw JSON.
        foreach ($history as $row) {
            $decoded = is_string($row->recipients) ? json_decode($row->recipients, true) : null;
            if (is_array($decoded)) {
                $row->recipients = implode(', ', $decoded);
            }
        }

        return $this->renderTemplate('stock-alert/history', [
            'history' => $history,
        ]);
    }

    /**
     * Save or clear a per-variant threshold override.
     * POST params: variantId (int), sku (string), threshold (int|'').
     * An empty threshold deletes the override (falls back to global).
     */
    public function actionSaveThreshold(): Response
    {
        $this->requirePostRequest();
        $request = Craft::$app->getRequest();
        $variantId = (int) $request->getBodyParam('variantId', 0);
        $sku = $request->getBodyParam('sku');
        $thresholdRaw = $request->getBodyParam('threshold', '');

        if ($variantId <= 0) {
            Craft::$app->getSession()->setError('Stock Alert: a variant is required.');
            return $this->redirect('stock-alert');
        }

        if ($thresholdRaw === '' || $thresholdRaw === null) {
            ThresholdRecord::deleteAll(['variantId' => $variantId]);
            Craft::$app->getSession()->setNotice('Stock Alert: threshold override cleared.');
            return $this->redirect('stock-alert');
        }

        $threshold = (int) $thresholdRaw;
        if ($threshold < 0) {
            Craft::$app->getSession()->setError('Stock Alert: threshold must be 0 or greater.');
            return $this->redirect('stock-alert');
        }

        $record = ThresholdRecord::find()->where(['variantId' => $variantId])->one() ?? new ThresholdRecord();
        $record->variantId = $variantId;
        $record->sku = $sku !== null && $sku !== '' ? (string) $sku : $record->sku;
        $record->threshold = $threshold;
        if (!$record->save(false)) {
            Craft::$app->getSession()->setError('Stock Alert: could not save the threshold override.');
        } else {
            Craft::$app->getSession()->setNotice('Stock Alert: threshold override saved.');
        }
        return $this->redirect('stock-alert');
    }

    /**
     * Look up a Commerce variant by exact SKU, defensively.
     *
     * @return array{variantId: int, sku: string, title: string, threshold: int|null}|null
     */
    private function findVariantBySku(string $sku): ?array
    {
        $variantClass = 'craft\\commerce\\elements\\Variant';
        if (!class_exists($variantClass) || !method_exists($variantClass, 'find')) {
            return null;
        }
        $query = $variantClass::find();
        if (method_exists($query, 'sku')) {
            $query = $query->sku($sku);
        }
        $variant = method_exists($query, 'one') ? $query->one() : null;
        if (!$variant) {
            return null;
        }
        $override = ThresholdRecord::find()->where(['variantId' => (int) $variant->id])->one();
        $title = '';
        if (isset($variant->title)) {
            $title = (string) $variant->title;
        } elseif (method_exists($variant, 'getProduct')) {
            try {
                $title = (string) ($variant->getProduct()->title ?? '');
            } catch (\Throwable) {
                $title = '';
            }
        }
        return [
            'variantId' => (int) $variant->id,
            'sku' => isset($variant->sku) ? (string) $variant->sku : $sku,
            'title' => $title,
            'threshold' => $override ? (int) $override->threshold : null,
        ];
    }
}
