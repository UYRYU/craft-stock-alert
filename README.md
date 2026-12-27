# Stock Alert for Commerce

Seller-side low-stock and out-of-stock e-mail alerts for Craft Commerce 5.

Stock Alert periodically checks the available stock of every
inventory-tracked Commerce variant and sends an e-mail to your team when
stock **crosses** a threshold — once when it drops to or below the
threshold, and not again until the variant has been restocked above the
threshold and drops back down. Out of stock (0) is reported as its own
alert type. No external services, no customer-facing e-mails.

## Requirements

- Craft CMS 5.0 or later
- Craft Commerce 5.0 or later (Lite edition is fine)
- PHP 8.2 or later

## Installation

1. Copy this plugin into your project (or require it via Composer once
   published: `composer require dotslab/craft-stock-alert`).
2. In the Control Panel, go to **Settings → Plugins** and install
   **Stock Alert for Commerce**.
3. Open **Settings → Plugins → Stock Alert for Commerce** and set the
   global threshold and notification recipients.

## Scheduling the check (required)

The plugin does not run checks by itself. Schedule the console command
with cron (adjust the interval under the plugin settings; hourly is a
good default):

```cron
0 * * * *  cd /path/to/project && php craft stock-alert/check
```

Optionally, enable the daily digest in the settings and schedule:

```cron
0 8 * * *  cd /path/to/project && php craft stock-alert/check/digest
```

As an auxiliary path, the plugin also runs a check when a Commerce order
completes, so order-driven stock drops are usually reported immediately;
the cron check remains the primary, reliable path (it also catches
imports, transfers and manual inventory adjustments).

## Settings

| Setting | Description |
|---|---|
| Global low-stock threshold | Default `5`. Variants at or below this available-stock level (summed across all inventory locations) alert. |
| Notification e-mail addresses | One per line. Leave empty to use the system e-mail address. |
| Daily digest | When on, the digest command sends one summary of the day's alerts. |
| Suggested check interval | Guidance for your cron schedule only. |

Per-variant thresholds: open **Stock Alert** in the CP sidebar, search by
SKU, and save an override. Clearing the field removes the override.
Currently alerting variants and the last 100 notifications are shown in
the same CP section (**Alerts** / **History** tabs).

## E-mail templates

Alert bodies live in `src/templates/emails/` (`low.twig`, `out.twig`,
`digest.twig`) inside the plugin. To customise them, place your own
versions at `templates/stock-alert/emails/` in your site templates
folder — site templates take precedence. If a template cannot be
rendered, a built-in plain-text body is used so alerts are never lost.

## How it works / data

- Stock is read through Commerce's own totals:
  `Purchasable::getStock()` (total *Available* across all locations) and
  `Purchasable::$inventoryTracked`. Untracked / unlimited variants never
  alert.
- The plugin stores its data in three of its own tables
  (`stockalert_thresholds`, `stockalert_states`, `stockalert_history`)
  and nothing else. Note: the original spec sketched two tables
  (overrides / state+history); state and history are kept separate
  because state is one mutable row per variant while history is an
  append-only log — merging them would corrupt one of the two.
- Uninstalling the plugin drops its three tables.

## Support

Support is provided by DotsLab via the e-mail address listed on the
plugin's Craft Plugin Store page. Please include your Craft and Commerce
versions and the output of `php craft stock-alert/check` when reporting
an issue.

Not in scope for v1: customer back-in-stock notifications, Slack /
webhook / SMS alerts, stock editing, dashboard widgets, Craft 4 or
Craft 6 support.
