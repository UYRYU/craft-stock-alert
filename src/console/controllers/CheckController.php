<?php
/**
 * Stock Alert for Commerce — console controller.
 *
 * Role: Cron entry points (V1_SPEC §4):
 * - `php craft stock-alert/check`         — run one full stock check pass.
 * - `php craft stock-alert/check/digest`  — send the daily digest.
 * - `php craft stock-alert/digest`        — alias for the digest action,
 *   routed to this same controller via the plugin's controllerMap; its
 *   runAction() remaps the default action when invoked as `digest`.
 *
 * Example cron (hourly check, digest at 08:00):
 *   0 * * * *  cd /path/to/project && php craft stock-alert/check
 *   0 8 * * *  cd /path/to/project && php craft stock-alert/check/digest
 */
declare(strict_types=1);

namespace dotslab\stockalert\console\controllers;

use craft\console\Controller;
use dotslab\stockalert\StockAlert;
use yii\console\ExitCode;

class CheckController extends Controller
{
    public $defaultAction = 'index';

    /**
     * When invoked as the `digest` controller (stock-alert/digest alias),
     * route the default action to the digest action.
     */
    public function runAction($id, $params = []): int
    {
        if ($this->id === 'digest' && ($id === '' || $id === 'index')) {
            $id = 'digest';
        }
        return parent::runAction($id, $params);
    }

    /** Run one full stock check pass and print a one-line summary. */
    public function actionIndex(): int
    {
        $result = StockAlert::getInstance()->stockCheck->runCheck();
        $this->stdout(sprintf(
            "Stock check complete: %d checked, %d notified, %d skipped.\n",
            $result['checked'],
            $result['notified'],
            $result['skipped'],
        ));
        return ExitCode::OK;
    }

    /** Send the daily digest (no-op unless enabled in settings). */
    public function actionDigest(): int
    {
        $count = StockAlert::getInstance()->stockCheck->sendDailyDigest();
        $this->stdout($count > 0
            ? "Daily digest sent with {$count} alert(s).\n"
            : "Daily digest: nothing to send (disabled or no alerts today).\n");
        return ExitCode::OK;
    }
}
