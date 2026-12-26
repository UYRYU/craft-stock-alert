<?php
/**
 * Stock Alert for Commerce — notification history record.
 *
 * Role: ActiveRecord for {{%stockalert_history}}. One row per notification
 * actually sent (crossing events only). Powers the CP history screen
 * (latest 100) and the daily digest aggregation (V1_SPEC §6).
 */
declare(strict_types=1);

namespace dotslab\stockalert\records;

use craft\db\ActiveRecord;

/**
 * @property int $id
 * @property int $variantId
 * @property string|null $sku
 * @property string $kind  'low'|'out'
 * @property int $stock
 * @property int $threshold
 * @property string $notifiedAt
 * @property string|null $recipients  JSON-encoded list of e-mail addresses
 */
class HistoryRecord extends ActiveRecord
{
    public static function tableName(): string
    {
        return '{{%stockalert_history}}';
    }
}
