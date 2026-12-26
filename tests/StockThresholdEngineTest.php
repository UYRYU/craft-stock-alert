<?php
/**
 * Unit tests for StockThresholdEngine (pure PHP, no Craft required).
 * Run: php tests/StockThresholdEngineTest.php
 * Cases mirror tests/threshold_engine_mirror_test.py exactly.
 */
declare(strict_types=1);

require __DIR__ . '/../src/services/StockThresholdEngine.php';

use dotslab\stockalert\services\StockThresholdEngine;

$engine = new StockThresholdEngine();
$pass = 0;
$fail = 0;

function check(string $name, array $actual, array $expected, int &$pass, int &$fail): void
{
    if ($actual === $expected) {
        $pass++;
        echo "PASS {$name}\n";
    } else {
        $fail++;
        echo "FAIL {$name}: expected " . json_encode($expected) . ", got " . json_encode($actual) . "\n";
    }
}

// 1. Crossing above -> low stock notifies (low)
check('cross_to_low',
    $engine->evaluate(true, 3, 5, 10, StockThresholdEngine::STATE_ABOVE),
    ['notify' => true, 'kind' => 'low', 'newState' => 'below'], $pass, $fail);

// 2. Crossing above -> zero notifies (out)
check('cross_to_out',
    $engine->evaluate(true, 0, 5, 2, StockThresholdEngine::STATE_ABOVE),
    ['notify' => true, 'kind' => 'out', 'newState' => 'below'], $pass, $fail);

// 3. Already below: no duplicate notify
check('stay_below_no_notify',
    $engine->evaluate(true, 2, 5, 3, StockThresholdEngine::STATE_BELOW),
    ['notify' => false, 'kind' => null, 'newState' => 'below'], $pass, $fail);

// 4. Still above: no notify
check('stay_above_no_notify',
    $engine->evaluate(true, 9, 5, 10, StockThresholdEngine::STATE_ABOVE),
    ['notify' => false, 'kind' => null, 'newState' => 'above'], $pass, $fail);

// 5. Re-arm: below -> above updates state without notify
check('rearm_below_to_above',
    $engine->evaluate(true, 20, 5, 0, StockThresholdEngine::STATE_BELOW),
    ['notify' => false, 'kind' => null, 'newState' => 'above'], $pass, $fail);

// 6. After re-arm, a new crossing notifies again
check('cross_after_rearm',
    $engine->evaluate(true, 5, 5, 20, StockThresholdEngine::STATE_ABOVE),
    ['notify' => true, 'kind' => 'low', 'newState' => 'below'], $pass, $fail);

// 7. Untracked/unlimited never notifies
check('untracked_never',
    $engine->evaluate(false, 0, 5, 10, StockThresholdEngine::STATE_ABOVE),
    ['notify' => false, 'kind' => null, 'newState' => 'above'], $pass, $fail);

// 8. First observation below threshold: record only, no flood
check('first_observation_below',
    $engine->evaluate(true, 1, 5, null, null),
    ['notify' => false, 'kind' => null, 'newState' => 'below'], $pass, $fail);

// 9. First observation above threshold
check('first_observation_above',
    $engine->evaluate(true, 50, 5, null, null),
    ['notify' => false, 'kind' => null, 'newState' => 'above'], $pass, $fail);

// 10. Threshold boundary: exactly at threshold counts as below
check('boundary_equal_threshold',
    $engine->evaluate(true, 5, 5, 6, StockThresholdEngine::STATE_ABOVE),
    ['notify' => true, 'kind' => 'low', 'newState' => 'below'], $pass, $fail);

// 11-13. effectiveThreshold
$cases = [
    ['override_wins', $engine->effectiveThreshold(2, 5), 2],
    ['fallback_global', $engine->effectiveThreshold(null, 5), 5],
    ['negative_override_ignored', $engine->effectiveThreshold(-1, 5), 5],
];
foreach ($cases as [$name, $actual, $expected]) {
    if ($actual === $expected) { $pass++; echo "PASS {$name}\n"; }
    else { $fail++; echo "FAIL {$name}: expected {$expected}, got {$actual}\n"; }
}

echo "---\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);
