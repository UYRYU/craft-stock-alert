<?php
/**
 * Stock Alert for Commerce — per-variant alert state record.
 *
 * Role: ActiveRecord for {{%stockalert_states}}. Holds the last observed
 * stock and the engine state ('above'|'below') per variant so crossing
 * detection survives between periodic checks (V1_SPEC §3). firstDetectedAt
 * records when the current below-threshold episode was first detected and
 * is cleared when the variant re-arms above the threshold.
 */
declare(strict_types=1);

namespace dotslab\stockalert\records;

use craft\db\ActiveRecord;

/**
 * @property int $id
 * @property int $variantId
 * @property string|null $sku
 * @property int $lastStock
 * @property string $state
 * @property string|null $firstDetectedAt
 */
class StateRecord extends ActiveRecord
{
    public static function tableName(): string
    {
        return '{{%stockalert_states}}';
    }
}
