# LibreNMS Maintenance v0.0.2

By [Daryl Peterson](https://github.com/daryl-peterson)

[![Sponsor on GitHub](https://img.shields.io/badge/Sponsor-GitHub-ea4aaa?logo=githubsponsors&logoColor=white)](https://github.com/sponsors/daryl-peterson) [![Buy Me a Coffee](https://img.shields.io/badge/Buy_Me_a_Coffee-FFDD00?logo=buymeacoffee&logoColor=black)](https://buymeacoffee.com/daryl.peterson)

The Maintenance plugin lets LibreNMS plugin administrators post internal notices and track open to-dos. Closing a notice or completing a task retains the record with a completion timestamp.

## Install from Packagist

Use `dev-main` to track the latest commit on the `main` branch indexed by [Packagist](https://packagist.org/packages/daryl-peterson/librenms-maint). This includes changes between tagged releases.

Use a LibreNMS installation with PHP 8.4 or later in the 8.x series, PDO MySQL, and a separate MySQL or MariaDB database for plugin data. You can reuse the shared plugin database used by CSR Alerts and Device Backups.

Run these commands as the LibreNMS service account. Adjust the directory if LibreNMS is installed elsewhere.

```bash
cd /opt/librenms
./lnms plugin:add daryl-peterson/librenms-maint dev-main && ./lnms route:clear
```

## Enable and configure

1. In **Plugins → Plugin Admin**, enable `maintenance-todos` if needed. Open **Plugins → Maintenance → Plugin** and verify that the plugin page loads.
2. Open **Maintenance → Settings**. Use the shared plugin database used by CSR Alerts and Device Backups, separate from the core database. The defaults come from `PLUGIN_DB_HOST`, `PLUGIN_DB_PORT`, `PLUGIN_DB_DATABASE`, `PLUGIN_DB_USERNAME` and `PLUGIN_DB_PASSWORD`. Alternatively, test and save a login here. LibreNMS stores the encrypted override in this plugin’s settings.
3. Select **Test Migrations**. Back up the database and select **Run Database Upgrade** to create `maint_migrations` and `maint_items`. The database must already exist and the account needs permission to create tables and indexes.
4. Open **Maintenance Notices** or **To-Dos** from the plugin navigation. Search for a device before posting a notice or adding a to-do, or leave it blank for general work. Select a linked hostname to open its device overview.

## Update the plugin

### Packagist installation

Run the following as the LibreNMS service account to update Maintenance. This also switches an installation pinned to a release such as `0.0.2` to `dev-main`.

```bash
cd /opt/librenms
./lnms plugin:add daryl-peterson/librenms-maint dev-main && ./lnms route:clear
```

To update **all** plugins registered through `plugin:add` instead, run the following from the LibreNMS directory. Each plugin keeps its configured version constraint.

```bash
cd /opt/librenms
./lnms plugin:sync && ./lnms route:clear
```

### Symlinked local checkout

If LibreNMS uses a Composer path repository linked to a local checkout, update the checkout directly. From a clean checkout on `main`, run these commands with the example path replaced by your own.

```bash
git -C /path/to/librenms-maint pull --ff-only origin main
cd /opt/librenms
./lnms route:clear
```

### After updating

Open **Maintenance → Settings** and select **Test Migrations**. If migrations are pending, back up the plugin database, select **Run Database Upgrade**, then test again. Open **Maintenance Notices** and **To-Dos** to verify that your items load.

## Manage notices and to-dos

Items created before device assignments were introduced remain unassigned. If a device disappears or access changes, the item remains visible to plugin administrators with a “Device unavailable” label.

Select **Edit** beside an active notice or open to-do to change its message or device. Clear the device picker to remove the assignment. Select **Save changes** to update the existing item or **Cancel** to return without saving. Reopen a closed item from History before editing it.

Select **Delete** on an active item or in History to review its details. **Cancel** leaves it unchanged. **Delete permanently** removes the plugin record without changing the device or any LibreNMS maintenance schedule. Close or complete an item instead if you want to keep it in History.

## Customer maintenance page

Share the public status page at `https://YOUR-LIBRENMS-HOST/maintenance-status` with customers. The page needs no login and refreshes every minute. If LibreNMS is internal, share only this read-only path through your public HTTPS proxy. The plugin does not configure DNS or external access.

In **Maintenance → Settings → Public maintenance page**, enter your company name and upload a PNG, JPEG or WebP logo (up to 2 MB and 3000 × 3000 pixels). Select **Save branding** and open the link above the form to verify the page. Logo uploads use PHP GD. The saved logo is embedded in the page. Leave the name blank to hide it, or select **Remove saved logo** to clear the image.

1. In **Maintenance → Settings**, test migrations and apply the pending upgrade for `maint_updates`. Existing notices stay private.
2. Open **Maintenance Notices**, post an internal notice and select **Progress**. **Save internal note** adds a private timeline entry.
3. Under **Customer update**, enter the affected service or area, planned start and expected finish in the displayed time zone, status and customer message. Select **Publish customer update**. Only the public fields and timestamps appear on the customer page. Keep internal details out of these fields.
4. Use **Progress** again to publish changes. Choose **Scheduled**, **In progress**, **Delayed** or **Verifying service**. Status changes are manual. The newest update appears first, with earlier updates available below it.
5. **Close notice** marks a published notice completed for seven days. **History → Progress** retains the full timeline. **Remove from public page** hides the entire public timeline without deleting internal records. Reopening a notice also withdraws its prior updates. Publish a new update to share it again.

Public windows are independent of LibreNMS alert schedules. The page does not automatically publish those schedules or suppress alerts. Deleting a notice also deletes its progress records.

## History

Open **History** to review closed maintenance notices and completed to-dos, newest first. Each page shows up to 25 records with their original messages, device links where available, and creation and completion dates.

Select **Reopen notice** or **Reopen to-do** to restore the original item and device assignment. The item leaves History and returns to its active page and dashboard widget. Closing it again records a new completion time. Reopening a notice does not change LibreNMS alert schedules.

## Dashboard and maintenance reminders

In **Edit Dashboard → Add Widgets**, select **Active Maintenance Notices** or **Open To-Dos**. Both widgets require plugin administrator access. Use **Manage notices** or **Manage to-dos** to post or close items. Completed items disappear on refresh.

Select a device when posting a notice. On each page load or widget refresh, LibreNMS checks current maintenance for that device, including group and location assignments. A reminder at the bottom links to scheduled maintenance unless an active window skips or mutes alerts. Future windows, windows that run alerts, and unverified devices keep the reminder visible.

Posting a notice does not change alert behavior. Use **Open scheduled maintenance** to assign the affected devices and set the alert behavior in LibreNMS.

## Development

Run `composer install` then `composer test` with PHP 8.4 or 8.5 and PDO SQLite. Tests load dependencies from a LibreNMS checkout at `/opt/librenms` (override with `LIBRENMS_ROOT`) and use isolated in-memory databases.

### Test coverage

Run `composer test` for the full suite or `vendor/bin/phpunit --bootstrap tests/bootstrap.php tests/Unit` for unit tests alone.

Run `composer coverage` with PCOV enabled for PHP CLI. The runner also accepts a matching local extension at `vendor/pcov.so`. It measures all PHP files under `src/`, writes `.coverage/clover.xml` and fails below 80% line coverage. Views and database migrations are exercised by the integration tests but excluded from that percentage.
