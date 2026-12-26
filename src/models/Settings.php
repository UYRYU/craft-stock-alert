<?php
/**
 * Stock Alert for Commerce — plugin settings model.
 *
 * Role: Holds the global configuration edited on the CP settings screen
 * (V1_SPEC §1): global threshold, notification recipients, daily digest
 * toggle and the cron interval hint. Validation lives here so both the CP
 * form and programmatic saves are guarded.
 */
declare(strict_types=1);

namespace dotslab\stockalert\models;

use craft\base\Model;

class Settings extends Model
{
    /** Global low-stock threshold applied when a variant has no override. */
    public int $globalThreshold = 5;

    /**
     * Notification recipient e-mail addresses.
     * Stored as a list; the CP form submits them newline/comma separated
     * and StockAlert normalises them before save (see normalizeEmails()).
     *
     * @var string[]
     */
    public array $notificationEmails = [];

    /** Whether the daily digest e-mail is sent by `stock-alert/check/digest`. */
    public bool $dailyDigestEnabled = false;

    /**
     * Human-facing hint (minutes) for how often the cron check should run.
     * This is display/configuration guidance only — the plugin itself does
     * not schedule anything; cron (or Craft queue) drives the checks.
     */
    public int $checkIntervalMinutes = 60;

    /**
     * Normalise raw CP input (string or array) into a clean e-mail list.
     *
     * @param mixed $value Raw value from the settings form.
     * @return string[]
     */
    public static function normalizeEmails(mixed $value): array
    {
        if (is_string($value)) {
            $value = preg_split('/[\s,;]+/', $value) ?: [];
        }
        if (!is_array($value)) {
            return [];
        }
        $emails = [];
        foreach ($value as $item) {
            $email = trim((string) $item);
            if ($email !== '') {
                $emails[] = $email;
            }
        }
        return array_values(array_unique($emails));
    }

    public function rules(): array
    {
        $rules = parent::rules();
        $rules[] = [['globalThreshold'], 'integer', 'min' => 0, 'max' => 100000];
        $rules[] = [['checkIntervalMinutes'], 'integer', 'min' => 1, 'max' => 10080];
        $rules[] = [['dailyDigestEnabled'], 'boolean'];
        $rules[] = [['notificationEmails'], 'validateEmails'];
        return $rules;
    }

    public function validateEmails(string $attribute): void
    {
        $value = $this->$attribute;
        if (!is_array($value)) {
            $this->addError($attribute, 'Notification e-mails must be a list.');
            return;
        }
        foreach ($value as $email) {
            if (!is_string($email) || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                $this->addError($attribute, "“{$email}” is not a valid e-mail address.");
            }
        }
    }

    public function attributeLabels(): array
    {
        return [
            'globalThreshold' => 'Global low-stock threshold',
            'notificationEmails' => 'Notification e-mail addresses',
            'dailyDigestEnabled' => 'Daily digest',
            'checkIntervalMinutes' => 'Suggested check interval (minutes)',
        ];
    }
}
