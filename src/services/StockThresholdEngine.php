<?php
/**
 * Stock Alert for Commerce — threshold crossing engine.
 *
 * Pure PHP, framework-thin by design (see V1_SPEC.md):
 * - No Craft/Commerce classes are referenced here so the engine can be
 *   unit-tested without a Craft install.
 * - The Commerce-specific reading lives in CommerceStockReader.
 *
 * Rules (V1_SPEC §3):
 * - Only tracked, non-unlimited variants are evaluated (caller filters;
 *   the engine also guards via $tracked).
 * - Notify exactly once when stock crosses from above threshold to
 *   at-or-below threshold ("crossing"). Re-arm when stock rises back
 *   above the threshold.
 * - Out of stock (0) is a distinct kind from low stock.
 */
declare(strict_types=1);

namespace dotslab\stockalert\services;

final class StockThresholdEngine
{
    public const STATE_ABOVE = 'above';
    public const STATE_BELOW = 'below';

    public const KIND_LOW = 'low';
    public const KIND_OUT = 'out';

    /**
     * Evaluate one variant.
     *
     * @param int|null $previousStock Previous observed stock, or null on first observation.
     * @param string|null $previousState Previous engine state ('above'|'below'), or null on first observation.
     * @return array{notify: bool, kind: string|null, newState: string}
     */
    public function evaluate(
        bool $tracked,
        int $currentStock,
        int $threshold,
        ?int $previousStock,
        ?string $previousState,
    ): array {
        // Unlimited / untracked variants never alert.
        if (!$tracked) {
            return ['notify' => false, 'kind' => null, 'newState' => self::STATE_ABOVE];
        }

        $isBelow = $currentStock <= $threshold;
        $newState = $isBelow ? self::STATE_BELOW : self::STATE_ABOVE;

        // First observation: record state, do not notify (avoid a flood
        // of alerts for everything already low when the plugin is enabled).
        if ($previousState === null) {
            return ['notify' => false, 'kind' => null, 'newState' => $newState];
        }

        // Crossing: above -> below only.
        if ($previousState === self::STATE_ABOVE && $isBelow) {
            $kind = $currentStock === 0 ? self::KIND_OUT : self::KIND_LOW;
            return ['notify' => true, 'kind' => $kind, 'newState' => $newState];
        }

        // Already below (no re-notify), or still above, or re-armed
        // (below -> above simply updates state via $newState).
        return ['notify' => false, 'kind' => null, 'newState' => $newState];
    }

    /**
     * Resolve the effective threshold for a variant:
     * per-variant override wins over the global default.
     */
    public function effectiveThreshold(?int $override, int $globalDefault): int
    {
        if ($override !== null && $override >= 0) {
            return $override;
        }
        return max(0, $globalDefault);
    }
}
