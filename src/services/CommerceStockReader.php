<?php
/**
 * Stock Alert for Commerce — Commerce 5 inventory adapter.
 *
 * This is the ONLY class that talks to Craft Commerce APIs, keeping the
 * threshold engine framework-free and unit-testable.
 *
 * Verified against Commerce 5 documentation on 2026-12-25
 * (see ../../GATE_VERIFICATION_2026-12-25.md, Gate B):
 * - Purchasable::getStock(): int
 *     Cached total *available* stock across all inventory locations
 *     for the purchasable's store. This is the value a periodic check
 *     must compare against the threshold.
 * - Purchasable::$inventoryTracked (bool) / hasUnlimitedStock
 *     Only tracked purchasables participate.
 * - Purchasable::getInventoryLevels(): Collection<InventoryLevel>
 *     Per-location breakdown (availableTotal etc.) if ever needed.
 * - Inventory service: Inventory::getInventoryLevelsForPurchasable()
 *     Alternative source used by other shipping plugins (e.g. Fold);
 *     we deliberately read via Commerce's own totals instead of
 *     summing the ledger ourselves.
 *
 * NOTE: This file is a skeleton for the minimal-implementation phase.
 * It is not yet wired into a full Craft plugin (Plugin.php, console
 * command, CP screens) — that is the next step.
 */
declare(strict_types=1);

namespace dotslab\stockalert\services;

// The use-statements below resolve only inside a Craft + Commerce
// install. They are kept here to document the exact API surface.
// use craft\commerce\elements\Variant;
// use craft\commerce\base\Purchasable;

final class CommerceStockReader
{
    /**
     * Return a plain snapshot for one purchasable/variant.
     *
     * @param object $purchasable A Commerce Purchasable (Variant) instance.
     * @return array{tracked: bool, stock: int, sku: string|null}
     */
    public function snapshot(object $purchasable): array
    {
        // inventoryTracked is the Craft 5 property; hasUnlimitedStock
        // is its inverse from earlier versions.
        $tracked = false;
        if (isset($purchasable->inventoryTracked)) {
            $tracked = (bool) $purchasable->inventoryTracked;
        } elseif (isset($purchasable->hasUnlimitedStock)) {
            $tracked = !(bool) $purchasable->hasUnlimitedStock;
        }

        $stock = 0;
        if ($tracked && method_exists($purchasable, 'getStock')) {
            // Total available stock across all locations for the store.
            $stock = (int) $purchasable->getStock();
        }

        $sku = null;
        if (isset($purchasable->sku)) {
            $sku = (string) $purchasable->sku;
        } elseif (method_exists($purchasable, 'getSku')) {
            $sku = (string) $purchasable->getSku();
        }

        return ['tracked' => $tracked, 'stock' => $stock, 'sku' => $sku];
    }

    /**
     * Pseudocode for the periodic enumeration (implemented in the
     * console command in the next step):
     *
     *   $variants = Variant::find()->inventoryTracked(true)->all();
     *   foreach ($variants as $variant) {
     *       $snap = $this->snapshot($variant);
     *       // feed $snap into StockThresholdEngine::evaluate()
     *   }
     *
     * VariantQuery/PurchasableQuery::inventoryTracked() is documented
     * in the Commerce 5 class reference (Gate B).
     */
    public function enumerationNote(): string
    {
        return 'Variant::find()->inventoryTracked(true) + Purchasable::getStock()';
    }
}
