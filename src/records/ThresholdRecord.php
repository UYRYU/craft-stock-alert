<?php
/**
 * Stock Alert for Commerce — per-variant threshold override record.
 *
 * Role: ActiveRecord for {{%stockalert_thresholds}}. One row per variant
 * that has an explicit threshold overriding the global default (V1_SPEC §2).
 */
declare(strict_types=1);

namespace dotslab\stockalert\records;

use craft\db\ActiveRecord;

/**
 * @property int $id
 * @property int $variantId
 * @property string|null $sku
 * @property int $threshold
 */
class ThresholdRecord extends ActiveRecord
{
    public static function tableName(): string
    {
        return '{{%stockalert_thresholds}}';
    }
}
