<?php
/**
 * Stock Alert for Commerce — plugin main class.
 *
 * Role: Wires everything together (V1_SPEC, frozen 2026-12-25):
 * - registers the stockCheck / alertMailer components,
 * - CP section + CP routes (stock-alert, stock-alert/history),
 * - CP settings screen,
 * - user permissions (view screens / change settings & thresholds),
 * - console controllers (`stock-alert/check`, digest alias),
 * - an auxiliary immediate check on the Commerce order-completed event
 *   (§4: auxiliary only — the periodic console check is the primary path).
 *
 * Commerce's order event name is not assumed: the handler is registered
 * only when the Order element class and its event constant actually
 * exist, so a Commerce API difference disables the auxiliary path safely
 * instead of breaking the site.
 */
declare(strict_types=1);

namespace dotslab\stockalert;

use Craft;
use craft\base\Plugin;
use craft\console\Application as ConsoleApplication;
use craft\events\RegisterTemplateRootsEvent;
use craft\events\RegisterUrlRulesEvent;
use craft\events\RegisterUserPermissionsEvent;
use craft\services\UserPermissions;
use craft\web\UrlManager;
use craft\web\View;
use dotslab\stockalert\console\controllers\CheckController;
use dotslab\stockalert\models\Settings;
use dotslab\stockalert\services\AlertMailer;
use dotslab\stockalert\services\CommerceStockReader;
use dotslab\stockalert\services\StockCheckService;
use dotslab\stockalert\services\StockThresholdEngine;
use yii\base\Event;

/**
 * @property StockCheckService $stockCheck
 * @property AlertMailer $alertMailer
 * @method Settings getSettings()
 */
class StockAlert extends Plugin
{
    public string $schemaVersion = '1.0.0';
    public bool $hasCpSettings = true;
    public bool $hasCpSection = true;

    public static ?StockAlert $plugin = null;

    public function init(): void
    {
        parent::init();
        self::$plugin = $this;

        $this->setComponents([
            'stockCheck' => StockCheckService::class,
            'alertMailer' => AlertMailer::class,
            'stockReader' => CommerceStockReader::class,
            'thresholdEngine' => StockThresholdEngine::class,
        ]);

        if (Craft::$app instanceof ConsoleApplication) {
            $this->controllerNamespace = 'dotslab\\stockalert\\console\\controllers';
            // Alias so `stock-alert/digest` resolves to the same controller
            // file as `stock-alert/check` (its digest action). The canonical
            // route `stock-alert/check/digest` works regardless.
            $this->controllerMap = [
                'digest' => CheckController::class,
            ];
        }

        $this->registerCpRoutes();
        $this->registerPermissions();
        $this->registerOrderCompletedHandler();
        $this->registerSiteTemplateRoot();
    }

    /**
     * The base Plugin class registers this plugin's templates directory
     * as a CP template root only. AlertMailer renders the e-mail
     * templates (`stock-alert/emails/...`) during storefront order
     * completion and console checks, where the view is in site template
     * mode, so the same directory must also be a site template root —
     * otherwise every alert silently falls back to the plain-text body
     * (verified on a real install, 2026-12-27).
     */
    private function registerSiteTemplateRoot(): void
    {
        Event::on(
            View::class,
            View::EVENT_REGISTER_SITE_TEMPLATE_ROOTS,
            function (RegisterTemplateRootsEvent $event): void {
                $dir = $this->getBasePath() . DIRECTORY_SEPARATOR . 'templates';
                if (is_dir($dir)) {
                    $event->roots[$this->id] = $dir;
                }
            },
        );
    }

    protected function createSettingsModel(): Settings
    {
        return new Settings();
    }

    /**
     * Normalise settings on save: the CP form submits notification
     * e-mails as free text (one per line), the model stores a list.
     */
    public function setSettings(array $settings): void
    {
        if (isset($settings['notificationEmails'])) {
            $settings['notificationEmails'] = Settings::normalizeEmails($settings['notificationEmails']);
        }
        parent::setSettings($settings);
    }

    protected function settingsHtml(): ?string
    {
        return Craft::$app->getView()->renderTemplate('stock-alert/settings', [
            'settings' => $this->getSettings(),
            'plugin' => $this,
        ]);
    }

    public function getCpNavItem(): ?array
    {
        $item = parent::getCpNavItem();
        if ($item === null) {
            return null;
        }
        // Only show the section to users allowed to view it.
        $user = Craft::$app->getUser()->getIdentity();
        if ($user === null || (!$user->admin && !$user->can('stock-alert:view'))) {
            return null;
        }
        $item['subnav'] = [
            'alerts' => ['label' => 'Alerts', 'url' => 'stock-alert'],
            'history' => ['label' => 'History', 'url' => 'stock-alert/history'],
        ];
        return $item;
    }

    private function registerCpRoutes(): void
    {
        Event::on(
            UrlManager::class,
            UrlManager::EVENT_REGISTER_CP_URL_RULES,
            static function (RegisterUrlRulesEvent $event): void {
                $event->rules['stock-alert'] = 'stock-alert/alerts/index';
                $event->rules['stock-alert/history'] = 'stock-alert/alerts/history';
            },
        );
    }

    private function registerPermissions(): void
    {
        Event::on(
            UserPermissions::class,
            UserPermissions::EVENT_REGISTER_PERMISSIONS,
            static function (RegisterUserPermissionsEvent $event): void {
                $event->permissions[] = [
                    'heading' => 'Stock Alert for Commerce',
                    'permissions' => [
                        'stock-alert:view' => ['label' => 'View stock alerts and history'],
                        'stock-alert:manage' => ['label' => 'Change settings and per-variant thresholds'],
                    ],
                ];
            },
        );
    }

    /**
     * Auxiliary immediate check after an order completes (V1_SPEC §4).
     * Defensive: only registered when Commerce's Order element class and
     * a known completion-event constant exist. Commerce 5 documents
     * Order::EVENT_AFTER_COMPLETE_ORDER ('afterCompleteOrder'); if neither
     * that nor the legacy service event is present, the auxiliary path is
     * disabled with a log line and the periodic check remains primary.
     */
    private function registerOrderCompletedHandler(): void
    {
        $orderClass = 'craft\\commerce\\elements\\Order';
        if (!class_exists($orderClass)) {
            Craft::info('Stock Alert: Commerce Order element not found; order-completed hook disabled.', __METHOD__);
            return;
        }

        $handler = static function (Event $event): void {
            try {
                // Full pass through the same service as the console command;
                // crossing logic prevents duplicate notifications.
                StockAlert::getInstance()->stockCheck->runCheck();
            } catch (\Throwable $e) {
                Craft::warning("Stock Alert: order-completed check failed: {$e->getMessage()}", __METHOD__);
            }
        };

        if (defined("{$orderClass}::EVENT_AFTER_COMPLETE_ORDER")) {
            Event::on($orderClass, $orderClass::EVENT_AFTER_COMPLETE_ORDER, $handler);
            return;
        }

        // Fallback: some Commerce versions expose completion on the Orders
        // service. Checked defensively for the same reason.
        $ordersService = 'craft\\commerce\\services\\Orders';
        if (class_exists($ordersService) && defined("{$ordersService}::EVENT_AFTER_COMPLETE_ORDER")) {
            Event::on($ordersService, $ordersService::EVENT_AFTER_COMPLETE_ORDER, $handler);
            return;
        }

        Craft::info('Stock Alert: no known order-completed event constant found; auxiliary hook disabled (periodic check remains primary).', __METHOD__);
    }
}
