# LibreNMS Maintenance v0.0.18

By [Daryl Peterson](https://github.com/daryl-peterson)

[![Sponsor on GitHub](https://img.shields.io/badge/Sponsor-GitHub-ea4aaa?logo=githubsponsors&logoColor=white)](https://github.com/sponsors/daryl-peterson) [![Buy Me a Coffee](https://img.shields.io/badge/Buy_Me_a_Coffee-FFDD00?logo=buymeacoffee&logoColor=black)](https://buymeacoffee.com/daryl.peterson)

LibreNMS Maintenance helps administrators manage maintenance notices and device-specific to-dos. Publish scheduled work and progress updates on a [customer maintenance page](#customer-maintenance-page) with your [company name and logo](#customize-the-public-page). Internal notices, staff notes, device assignments and to-dos stay private.

[Screenshot gallery](https://daryl-peterson.github.io/librenms-maint/gallery.html) · [Install](#install-from-packagist) · [Update](#update-the-plugin) · [Public page](#customer-maintenance-page) · [Public calendar](#public-calendar) · [Branding](#customize-the-public-page) · [WordPress JSON feed](#public-json-feed-for-wordpress)

## New in v0.0.18

[Release notes](releases/v0.0.18.md) · See open work and provider contacts on the device **Maintenance** tab. Link circuits to interfaces and meters to devices or locations. Choose a primary provider phone number and download a single circuit or meter as a PDF from its row.

**Database upgrade required from v0.0.17.** Update through Composer, then [apply the two migrations](#after-updating).

[![Power meter directory showing location, sortable headings and PDF export actions](screenshots/power.png)](https://daryl-peterson.github.io/librenms-maint/gallery.html)

[Browse the screenshot gallery](https://daryl-peterson.github.io/librenms-maint/gallery.html) · [Mobile views](https://daryl-peterson.github.io/librenms-maint/gallery.html#mobile)

## New in v0.0.17

[Release notes](releases/v0.0.17.md) · Track circuit addresses, provider ASNs, physical link speeds and purchased bandwidth. Save sales contacts for circuit and power providers and [export private reports](#circuit-and-power-meter-reports) for offline use.

**Database upgrade required.** Back up both databases before updating, then [apply the three migrations](#after-updating).

[Earlier release notes](https://github.com/daryl-peterson/librenms-maint/tree/main/releases) · [GitHub releases](https://github.com/daryl-peterson/librenms-maint/releases)

## Planned for the next release

- Attach network maps to LibreNMS locations.
- Attach documents to circuit records, such as Letters of Authorization (LOAs), agreements and contracts.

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
2. Open **Maintenance → Settings → Database**. Use the shared plugin database used by CSR Alerts and Device Backups, separate from the core database. The defaults come from `PLUGIN_DB_HOST`, `PLUGIN_DB_PORT`, `PLUGIN_DB_DATABASE`, `PLUGIN_DB_USERNAME` and `PLUGIN_DB_PASSWORD`. Alternatively, test and save a login here. LibreNMS stores the encrypted override in this plugin’s settings.
3. Select **Test Migrations**. If the database login is missing, enter the plugin database credentials and select **Test and Save Settings**. The database must already exist. The account needs permission to create and alter tables and indexes. When migrations are pending, back up the LibreNMS and plugin databases, then select **Run Database Upgrade** to create or update the Maintenance tables, including `maint_contacts` and the `maint_items.priority` field. Run **Test Migrations** again to confirm the database is up to date.
4. Open **Notices → + (Add new notice)** or **Notices → To-Do → + (Add new to-do)**. Choose a monitored device, enter an unmonitored device name or leave **Device (optional)** blank for general work.

On **Notices**, select the status badge or the pencil icon to open the same form with the notice filled in. Use **Save and Publish** in the editor or **Progress** for timeline updates. Expand **Details** for the checklist, quick updates, schedule management, closing and deletion. Open **Resources** for Circuits and Power. The **Settings** gear opens Audit Log, Branding, Database, Notifications, Reports, Subscriptions and Templates.

## Update the plugin

### Packagist installation

Run the following as the LibreNMS service account to update Maintenance. This also switches an installation pinned to a release such as `0.0.2` to `dev-main`.

```bash
cd /opt/librenms
./lnms plugin:add daryl-peterson/librenms-maint dev-main && ./lnms route:clear
```

If Composer reports “Nothing to install, update or remove” while Maintenance still shows an older version, see [Troubleshooting](#troubleshooting).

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

### Route cache

After Laravel successfully runs `package:discover`, Maintenance checks the cached routes for its pages, widgets and JSON feed. If a required route name is missing, the plugin clears the shared route cache. LibreNMS loads the current routes on the next request. A complete cache is left in place.

If discovery was skipped, you pulled a linked checkout, a URL changed without a route name change, or the cache could not be removed, run `./lnms route:clear` from the LibreNMS directory as the service account. The explicit cache clear in the commands above also covers older releases.

### After updating

Open **Maintenance → Settings → Database** and select **Test Migrations**. If migrations are pending, back up the LibreNMS and plugin databases, select **Run Database Upgrade**, then test again. Open **Notices** and **To-Do** to verify that your items load.

## Troubleshooting

### Force a one-time update while keeping dev-main

Use this procedure for a Packagist installation when the normal update leaves Maintenance on an older commit. For a linked checkout, follow the [symlink instructions](#symlinked-local-checkout).

As the LibreNMS service account, check the installed version and confirm that both files specify `dev-main` for Maintenance.

```bash
cd /opt/librenms
grep 'const VERSION' vendor/daryl-peterson/librenms-maint/src/PluginProvider.php
grep 'daryl-peterson/librenms-maint' composer.json composer.plugins.json
```

The example below upgrades **v0.0.9 to v0.0.10**. For a later release, replace the full hash after `dev-main#` with the commit for the intended [GitHub tag](https://github.com/daryl-peterson/librenms-maint/tags). Reusing the example hash on a newer installation can downgrade the plugin.

```bash
FORCE=1 php scripts/composer_wrapper.php update \
  'daryl-peterson/librenms-maint:dev-main#560462635a53c8f7ada0bb21155bcc8b9c9eb017' \
  --no-dev --no-cache
```

After Composer succeeds, clear the caches and verify the installation.

```bash
./lnms route:clear
./lnms view:clear
php scripts/composer_wrapper.php show daryl-peterson/librenms-maint
grep 'const VERSION' vendor/daryl-peterson/librenms-maint/src/PluginProvider.php
grep 'daryl-peterson/librenms-maint' composer.json composer.plugins.json
```

For this example, the source commit should start with `5604626` and the plugin version should be `0.0.10`. The command updates the locked commit while leaving both version constraints at `dev-main`. Use the [normal update command](#packagist-installation) for future updates.

## Circuits and power meters

Back up both databases before upgrading. When upgrading from v0.0.16 or earlier, run **Settings → Database → Run Database Upgrade** to add the optional network, capacity and sales contact fields. Confirm readiness with **Test Migrations**. Existing provider, circuit and meter records are preserved.

| Open | Manage contacts | Device assignment |
| --- | --- | --- |
| Resources → Circuits | Circuit providers | Circuit ID |
| Resources → Power | Power providers | Meter ID |

1. Select the building icon beside the page heading and select **+**. Enter the provider name, labeled phone numbers, support website and private notes. Circuit and power providers have separate lists.
2. Select **+** beside a provider or return to Circuits or Power and select **+**. Enter the circuit or meter ID, choose a provider, select a LibreNMS device and add notes. Each provider’s IDs must be unique. You can leave the device blank until installation.
3. A device can have multiple circuits and meters. On Notices and To-Do, use the link icon beside the device for circuits or the lightning bolt for power. The list is filtered to that device, which is preselected when adding a record.
4. Select a provider name to see its assignments. Search by ID, hostname, provider, phone or notes. Use the eye icon to view contacts and notes without editing. Use the pencil to edit or reassign a record. The editor shows the selected provider’s phone numbers, website and notes. Tap a recognized number to open your dialer, including in the offline copy. Use **Add phone** for each additional number. Enter a label such as **Support** and a number such as `+1 (555) 010-1234 ext. 2`. Lists show the selected primary number. Detail pages and exports show all numbers. Meter and circuit notes are saved separately. Edit shared contact details on the provider page. Reassign or delete linked records before deleting a provider.

Under **Resources → Circuits → Circuit providers**, enter the provider’s ASN as a number, for example `64512`. On each circuit, enter **Our interface IP** (IPv4 or IPv6, optionally with a prefix such as `192.0.2.2/30`) and **Gateway** (an address such as `192.0.2.1`). All three fields are optional.

Select the eye icon beside a circuit to see the provider ASN and both addresses. Search circuits by ASN, interface IP or gateway. Refresh your private emergency export to include these details.

Select **Physical link speed** for the port capacity and **Purchased bandwidth** for the contracted service rate. For example, select **10 Gbps** and **500 Mbps**. Choose **Custom (Mbps)** for other whole-number rates or **Not specified** to leave a field blank. Physical speeds range from 100 Mbps to 400 Gbps and purchased rates from 1 Mbps to 400 Gbps.

Under **Circuit providers** or **Power providers**, add the sales representative’s name, direct phone number and email separately from support contacts. Select the eye icon beside a circuit or power meter to see the provider’s sales contact. You can search by sales contact and tap the phone or email links. These details are also included in new private emergency exports.

These records are for plugin administrators and respect device visibility. Contact details and notes stay out of the public page, customer email and WordPress feed. Do not store credentials in notes.

### Device Maintenance tab

Open a LibreNMS device and select **Maintenance** to see open notices and tasks, circuit and meter assignments, and provider phone numbers. The add buttons prefill the device. The tab requires a LibreNMS version with the device tab registry and access to both the plugin and device.

In the circuit editor, select a device to load its LibreNMS interfaces. You can also record the circuit type and role, account number, service address, contract expiration and provider ticket. Meter records support the same account, address, expiration and ticket fields. Assign a meter to a location, a device, or both. Location-only meters appear on the Maintenance tab for devices at that location.

Select a column heading to reverse its sort order. The mobile lists also offer a sort menu. Search remembers your filters, and **Clear** resets them. Set **Primary** beside the phone number you want listed.

On **Power providers**, select the download icon to export all provider contacts and notes as a private, printable HTML directory.

### Circuit and power meter reports

Select the **PDF** icon in a circuit or meter row under **Actions** to download a formatted report for that record. The PDF includes the same private information as the HTML report, including provider contacts and notes. Keep downloaded copies private.

Select **Resources → Circuits → Export all circuits** for every visible circuit, including unassigned circuits, regardless of list filters. For one circuit, open its eye icon and choose **Export circuit**.

Select **Resources → Power → Export all power meters** for all visible meters, including unassigned meters, regardless of list filters. For one meter, open its eye icon and choose **Export power meter**. Each meter starts on a fresh printed page with its ID, assigned device, provider, phone numbers, website, sales contact, provider notes and meter notes.

Open the downloaded HTML file offline or use **Print → Save as PDF**. Each circuit starts on a fresh printed page and includes network addresses, physical and purchased speeds, device, provider ASN, support and sales contacts, website, and both sets of private notes. Store these files securely and replace them after changes.

### Emergency offline copy

Choose **Resources → Emergency export** while connected. Save the dated HTML file on an encrypted device available during an outage. Open it in a browser without internet or LibreNMS access. Use **Ctrl+F** or **Command+F** to find a hostname, ID or provider. Use Print for paper or PDF.

The download includes both provider directories, contacts, private notes and all visible assignments, including unassigned records. List filters do not limit the download. Offline copies do not update or expire. Replace them after changes and dispose of old copies securely.

[Sample circuit report](screenshots/circuit-report.png) · [Sample power meter report](screenshots/power-meter-report.png)

## Planning, assignments and notifications

### Calendar and workload

On small screens, expand **Maintenance** to navigate. **Resources** and **Settings** group their links in expandable cards. On taller phones, the notice, task, template and resource editors keep save and cancel actions within reach as you scroll. On **Progress**, review the completion warnings beside the publishing actions.

Expand **Filters** on Notices, To-Do or Calendar. **Apply** remembers notice filters and the calendar view and filters for your signed-in session. Reopening Calendar from the menu starts on today’s date. Use **Clear** on Notices or **Reset filters and view** on Calendar to start over. To-Do filters and list sorting are remembered in the current browser tab.

Notices and To-Do use sortable cards with labeled fields. On the calendar, tap any date to see its notices or **No events scheduled** below the grid, use **Back to dates** to return, or expand **Filters** to narrow the list.

Open **Calendar** and select Month, Week or 30-day agenda. Choose a date, then filter by device hostname, location, technician or status. Select an event to open Progress. **Check overlap** flags shared devices with concurrent notices or overlapping schedule coverage. The private iCalendar download covers the displayed date range and active filters. It contains internal descriptions. Share the public event link with customers instead.

### Assign technicians

**Primary technician** lists enabled LibreNMS users by real name. If a name is missing, the list shows the username. If two names match, the list includes each username in parentheses.

To add someone without an account, select **+** beside **Primary technician** on a notice or to-do form. Enter the full name and select **Add technician**. The contact is saved immediately and selected without reloading the form.

Contacts marked with an asterisk (`*`) have no login and are available for future assignments and in the calendar technician filter. They receive no technician emails or LibreNMS access. Adding a contact creates an entry in **Audit**.

Notices also support **Supporting technicians**. Use **Manage checklist → Assign** for individual tasks. **My Maintenance** includes your primary and supporting assignments. **My To-Do List** includes your assigned checklist tasks. Both views require plugin administrator access.

### Configure email and reminders

1. Confirm that LibreNMS sends mail and its scheduler runs every minute. From the LibreNMS directory, `php artisan schedule:list` should list `maintenance-todos:tick`. Ensure the application URL is reachable by recipients.
2. Open **Settings → Notifications**. Delivery is off until you select rules. Select technician and customer events separately. Start with test addresses. The template is shared, so keep literal text suitable for customers. Use `{company}`, `{title}`, `{event}`, `{start}`, `{end}`, `{message}` and `{url}`. The mail uses the configured accent, company name and optional logo.
3. On a notice, enter customer addresses under **Customer email and automatic start**. Each recipient receives a separate message. Customer messages require published updates. Staff messages can contain internal descriptions. Assign only authorized staff. Recipients and assignments never appear on the public page or in the JSON feed.
4. Enable reminders for the day or hour before work. The scheduler checks the remaining time each minute and sends once per recipient, window and reminder type. A new notice inside a reminder period can qualify immediately. A technician can also receive a warning in the final 15 minutes of a linked suppression window. Delivery failures retry at five-minute intervals for up to three attempts. Check Audit for failures.

### Automation and customer links

Automatic starts require both the global rule and the checkbox on a notice. The scheduler publishes the configured start message only during an open, published Scheduled window with matching internal dates. It never declares work completed. Enable the native end option in Settings if operators should be able to explicitly end an eligible schedule in the same action as confirming completion. Normal permissions, one-time schedule and target checks still apply.

Use the notice pencil to edit the customer-visible title, affected service and area. Enter an estimated restoration time in **Quick update** or **Progress**. The estimate does not change alert suppression. Share **Customer link** after publishing. Each event has a link such as `/maintenance-status/125` and a calendar download at `/maintenance-status/125/calendar.ics`. Public links follow the feed, including withdrawal and the seven-day completion window. Downloaded calendars are snapshots. The public version 1 feed includes optional `service`, `area`, `restoration_at`, `url` and `calendar_url` fields.

### Planning and approval

- Under **Notices → Details → Recurring notices and plan approval**, create 1–24 additional daily, weekly or monthly notices. Each is independent and private. Copies retain the maintenance scope, assignments, duration and checklist. Review recipients and configure alert schedules separately for each copy. Monthly dates use the original day or the last available day of a shorter month.
- Request optional plan approval before first publication. Another plugin administrator can approve or reject with a reason. Review decisions appear in Audit. Saving changes to the scope, targets or dates requires fresh approval before publication. Approval does not publish anything.
- Drag an open notice in the month or week calendar to another date. Review the proposed start and stop in the editor before saving. Use the pencil to edit without dragging. Rescheduling does not move LibreNMS alert schedules or publish customer times.
- The Notices toolbar now uses labeled icons for **Import LibreNMS schedule** and **My Maintenance**. The active personal filter switches to **Show all maintenance**.

### Email

- **Settings → Notifications** can repeat enabled overdue reminders every 1, 4, 12 or 24 hours while work remains open. The default remains one reminder. Intervals are measured from the window end. Technician reminders use internal times. Customer reminders use published times.
- **Settings → Subscriptions** lets administrators add consenting customers to all public notice emails or unsubscribe them. Only enabled customer events are sent. An address also listed directly on a notice receives one copy per event. Remove it from that notice separately to stop direct mail.

### Reporting

- Open **Settings → Reports** to filter by completion date and review closed notices, completed tasks, late closures and average minutes from scheduled start to closure. This measures recorded closure time, which can differ from service downtime.
- Download private CSV history from History or export the selected date range from Reports. The export includes internal to-do text. Share it only with authorized staff.

### Managing notices

- Search by text or filter by device, technician, status, publication and date range. A window matches when it overlaps the selected dates. Summary cards count the filtered notices. **In progress** includes delayed work and verification.
- **Internal** means no customer update is published. **Draft changes** means the saved customer details differ from the last publication. **Published** means they match. The **Unpublished** count includes internal notices and draft changes. The last customer update time excludes internal notes.
- Select **Duplicate** on Notices or History to open an unsaved copy. Review the description, affected services, device targets, technicians and checklist. Set a new window and recipients. Publication history and linked alert schedules stay with the original.
- The browser warns before leaving a changed form. If another technician saves first, copy your edits, reload and review the newer record before retrying. This protection covers notice and to-do edits, customer updates, checklist changes to existing tasks and template edits.
- Time selectors offer 15-minute intervals and retain exact existing minutes. Use **Today** to return to the current calendar period with your filters intact. **Settings → Database** shows the installed plugin version and database status.

## Manage notices and to-dos

### Add and organize to-dos

Open **Notices → To-Do → + (Add new to-do)**, enter a **Title**, optionally add a **Note**, and select **Add to-do**. You can choose a technician, device, maintenance notice and priority. The task column shows the title or a task number for older untitled entries. Select the eye icon to read the note without editing. Select the pencil icon on a row to open the same form with the task filled in. Save or cancel to return to the list.

**Priority** defaults to **Normal**. Choose **Low**, **Normal**, **High** or **Urgent**. The table opens newest first. Click **Priority** to put urgent work first, then click again to reverse the order. You can also sort by task, device, technician, maintenance or creation time.

**Maintenance (optional)** defaults to **Standalone**. Choose one open notice to add the task to its checklist. Select the notice in the **Maintenance** column to open **Progress**. To move a task, edit it and select another open notice. Choose **Standalone** to detach it. Both actions preserve the technician and priority and record the link changes in **Audit**.

An unfinished task can stay linked to a closed notice. The label includes **Closed**. You can keep that link when editing, detach the task or move it to an open notice. Closed notices cannot receive new assignments.

Select a priority count to filter the list. On narrow screens, each task appears as a card with labeled fields and touch controls. Use **Search** to match task titles, devices, technicians or notice names. Combine **Technician** and **Maintenance** to narrow the results. For example, select **Unassigned** and **Standalone** to find work without a technician or a notice. Select **Clear** to reset both filters and the search. If you opened **My To-Do List**, select **Show all** to see other technicians’ work.

Use the pencil to edit a task or the trash icon to review a deletion. **Complete** moves the task to **History** and updates any linked checklist. Select **Audit** beside the creation time to review changes.

### Schedule and verify maintenance

1. On **Notices → + (Add new notice)**, enter a customer-safe **Maintenance title**. Optionally specify **Affected service** and **Affected area**. Choose a primary device or use **Additional devices, groups and locations** to select multiple targets. Choose start and stop times in 15-minute intervals. Existing times and template durations keep their exact minutes. Enter the **Internal Maintenance Description** and select **Save changes**. The Notices page checks coverage for the current members of each assignment.
2. Expand **Details** and select **Schedule**. Review any existing or partially overlapping schedules. Choose a title and **Skip Alerts**, **Mute Alerts** or **Run Alerts**. Confirm the change to create a native one-time schedule. Review and acknowledge any conflicts before proceeding.
3. Before the window expires, open **Schedule** again to extend the notice and native stop time together by 15, 30 or 60 minutes. An expiring suppression warning appears within 15 minutes on refresh. Use **Progress** to publish a revised customer finish time.
4. Close the notice when the work is done. Review the linked schedule and confirm **End native maintenance now** if suppression should stop early. You can return from **History**. Closing or deleting a notice leaves the schedule in place unless you explicitly request ending it during completion.

Native changes require the corresponding LibreNMS permissions and visible targets. Automatic matches are informational. Only schedules created or imported with this version and linked to the notice can be changed here. The dates and all targets must still match. Review recurring series, broader assignments and mismatches in LibreNMS. Editing the notice or publishing a customer update does not silently change a native schedule.

### Checklists

Enter one task per line when posting a notice or expand **Manage checklist** to add tasks later. In **Progress → Manage checklist**, attach an existing open to-do. Both views share the same task records. Completing or reopening a to-do updates progress on the notice and dashboard. Detach a task to keep it as an independent to-do. Acknowledge outstanding work before closing. Unfinished tasks remain open. Deleting a notice detaches its tasks.

### Templates, preview and audit

Open **Settings → Templates** and select **+ (Add new template)** or the pencil icon on an existing row. The separate form lets you save a name, duration in minutes, internal description, checklist and optional customer draft with title, service, area and impact. Choose **Use template** and enter the start time to calculate the stop. Review the fields before saving. Each notice retains its own copy. Templates never publish automatically.

Select **Preview update** or **Preview completion** in Quick update or Progress. The private preview opens in another tab with the current branding and earlier public updates. It does not save the draft, change status or update the public feed. Return to the form to publish.

**Audit** lists the operator, time, item ID, action and details for changes made after the upgrade. Filter by item ID. Deleting an item preserves its audit entries. The audit log, targets, templates and checklists are private.

### Import existing work

To reuse a native maintenance window, choose **Notices → Import LibreNMS schedule → Review schedule**. Select one assigned device and review the proposed window, then select **Import private notice**. You need permission to view the schedule and device. A recurring schedule suggests the current or next occurrence. You can choose another covered window. Import copies the schedule ID and title into the internal message. Later changes to the schedule affect coverage checks but do not rewrite the notice.


Enter a start date and time and a later stop date and time in the LibreNMS time zone. Overnight windows are supported. **Progress** starts with those times. Publishing a customer update saves the selected times on the notice and in the public feed. Internal edits remain private until the next customer update. To-dos have no window.

### Choose a device

On a notice or to-do, open **Device (optional)** to browse monitored devices or type to search. Select a monitored result to link its LibreNMS overview. If you later lose access or the device disappears, the item remains visible with the label **Device unavailable**.

For equipment outside LibreNMS, type a name such as `Spare switch 3` and select the result marked **Unmonitored**. Select **Save changes** or **Add to-do**. The name is saved on that item and stays visible in **History**.

An unmonitored name is a text label. It does not create a device, suppress alerts or match the calendar hostname filter. For schedule coverage, select a monitored device or add monitored targets under **Additional devices, groups and locations** on a notice.

Select the pencil icon beside an active notice or open to-do to change its message or device. Clear the device picker to remove the assignment. Select **Save changes** to update the existing item or **Cancel** to return without saving. Reopen a closed item from History before editing it.

Select **Delete** on an active item or in History to review its details. **Cancel** leaves it unchanged. **Delete permanently** removes the plugin record without changing the device or any LibreNMS maintenance schedule. Close or complete an item instead if you want to keep it in History.

## Customer maintenance page

Customers can view scheduled work, current progress and maintenance completed in the past seven days. The page refreshes every minute without requiring a LibreNMS login. It displays times in your LibreNMS time zone.

Open **Notices → Public status page** or use the link on the Branding page. For a local installation at `http://local-libre.org`, use the following URLs.

| Page | Example URL | Access |
| --- | --- | --- |
| Customer status | `http://local-libre.org/maintenance-status` | Anyone who can reach the page |
| Public calendar | `http://local-libre.org/maintenance-status/calendar` | Anyone who can reach the page |
| Public JSON feed | `http://local-libre.org/maintenance-status/json` | Anyone who can reach the feed |
| Branding settings | `http://local-libre.org/maint/branding` | Plugin administrators |

For external customers, share `https://YOUR-PUBLIC-HOST/maintenance-status`. If LibreNMS is internal, configure your HTTPS reverse proxy to expose the read-only `/maintenance-status` and `/maintenance-status/calendar` paths (including query parameters) and, if needed, `/maintenance-status/json`. Verify the page from outside your network before sharing the link.

### Public calendar

Select **Maintenance calendar** on the customer status page. Badges count distinct notices using their latest published planned windows in the LibreNMS time zone. Overnight work counts on each day it covers. A window ending at midnight does not count on the following day.

Select any date to see that day's public notices and progress updates or **No events scheduled**. Use the arrows to move between months or days. **Today** opens the current day. Share a month with `/maintenance-status/calendar?month=2027-01` or a day with `/maintenance-status/calendar?day=2027-01-15`.

The calendar follows the public status page's seven-day completion policy. Private drafts, internal notes, technician assignments, tasks and withdrawn notices are excluded. Keep the administrative `/maint/calendar` private.

### Public JSON feed for WordPress

Send an anonymous `GET` to `https://YOUR-PUBLIC-HOST/maintenance-status/json`. The local example is `http://local-libre.org/maintenance-status/json`. Copy the URL from **Maintenance → Branding → JSON feed**. No LibreNMS API token is required. The WordPress server must be able to reach the URL.

To verify the feed, open the link in a private browser window or run the following against your own host. A successful request returns HTTP 200 and JSON.

```bash
curl -i https://your-public-host.example/maintenance-status/json
```

The version 1 response includes `generated_at`, `timezone`, `branding` (company name, optional PNG data URI and colors) and a `notices` array. Each notice has an integer `id`, `title`, optional `service` and `area`, `status`, `status_label`, `starts_at`, `ends_at`, nullable `completed_at` and an `updates` array. Each update contains `status`, `status_label`, `message` and `created_at`, newest first. Timestamps use ISO 8601 with a UTC offset.

Read `notices[].updates[0].message` for the most recent customer update. Use the notice's top-level `status` for its current state because closing a notice can change that state after the last written update.

| Status code | Customer label |
| --- | --- |
| `scheduled` | Scheduled |
| `working` | In progress |
| `delayed` | Delayed |
| `checking` | Verifying service |
| `completed` | Completed |

Version 0.0.5 adds a boolean `overdue` on each notice and an optional `impact` on notices and updates. Impact values are `none`, `degraded`, `intermittent`, `outage` or null. A final update can have status `completed`. Internal notes and native identifiers remain private.

The feed follows the public page's visibility rules, including the seven-day completion window. A successful response with `"notices": []` means there are no published notices to show. Treat HTTP errors as unavailable. For a 404, check the public proxy path, plugin activation and route cache. For a 503, open **Maintenance → Settings → Database → Test Migrations** and check the database connection and pending upgrades.

The [Maintenance Status for LibreNMS WordPress plugin](https://github.com/daryl-peterson/maintenance-status-for-librenms) uses this feed. In builds with calendar support, use `[librenms_maintenance]` to open the list with a calendar link or `[librenms_maintenance view="calendar"]` to open the month first. Both views stay on WordPress.

The example below is a standalone alternative for sites without the companion plugin. Avoid registering the same shortcode twice. Replace the hostname, then add `[librenms_maintenance]` to a page.

```php
add_shortcode('librenms_maintenance', static function () {
    $response = wp_safe_remote_get('https://YOUR-PUBLIC-HOST/maintenance-status/json', ['timeout' => 5]);
    $unavailable = '<p>Maintenance status is temporarily unavailable.</p>';
    if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
        return $unavailable;
    }

    $feed = json_decode(wp_remote_retrieve_body($response), true);
    if (($feed['version'] ?? null) !== 1 || !is_array($feed['notices'] ?? null)) {
        return $unavailable;
    }

    $html = '';
    foreach ($feed['notices'] as $notice) {
        $html .= '<article><h3>' . esc_html($notice['title']) . '</h3>';
        $html .= '<strong>' . esc_html($notice['status_label']) . '</strong>';
        $html .= '<p>' . esc_html($notice['starts_at'] . ' – ' . $notice['ends_at']) . '</p>';
        $html .= '<p>' . esc_html($notice['updates'][0]['message'] ?? '') . '</p></article>';
    }

    return $html ?: '<p>No maintenance notices have been posted.</p>';
});
```

### Customize the public page

1. Open **Maintenance → Branding**.
2. Enter a **Company name** to display it in the page header and browser title. Leave the field blank to hide the name.
3. Choose a **Company logo** in PNG, JPEG or WebP format, up to 2 MB and 3000 × 3000 pixels. PHP GD resizes it proportionally to fit within 480 × 160 pixels. The page embeds the saved image, so no separate image host is needed.
4. Choose page and card backgrounds, text, company name, accent, border, link and timeline colors. Check the live preview for readable contrast. **Restore default colors** resets the color controls without changing the name or logo.
5. Select **Save branding**. Check the saved logo preview and open the public link above the form to verify the result.

To replace a logo, upload a new file. To remove it, select **Remove saved logo** and save. Changing just the company name keeps the existing logo.

### Publish and track maintenance

1. Open **Notices** and select **+** or the pencil beside an existing notice. Enter a public title and window, then fill in the internal description. Under **Customer update**, choose a status, service impact and optional restoration estimate. Enter a customer-safe message. Keep device names and staff notes out of public fields.
2. Select **Save changes** to save privately, even without a customer message. Existing public details stay unchanged. To publish, select **Save and Publish**. Review the branded preview, including earlier public updates. Previewing alone saves nothing and sends no email.
3. Select **Back to editing** to revise the form, or **Confirm and publish** to save and post immediately. A future **Scheduled** notice appears immediately with its planned dates. Enabled notification rules may send email. Each preview is valid once for 30 minutes. Preview again if the form or saved notice changes.
4. Use the editor, **Details → Quick update** or **Progress** for later updates. Use **Progress → Save internal note** for a private timeline entry. Choose **Scheduled**, **In progress**, **Delayed** or **Verifying service**. Status changes are manual unless automatic starts are enabled for this notice. The newest update appears first, with earlier updates available below it.
5. To finish an existing notice, select the pencil and choose **Completed** under **Status**. If any checklist tasks remain, finish them first or confirm that they should stay open in To-Do. Ending a linked LibreNMS schedule is optional and requires permission.
   - **Save, Publish & Close** opens a customer preview. Write a final message and check the service impact before confirming. Enabled completion emails may be sent.
   - **Close without publishing** saves the notice and closes it without posting a new message or sending customer email. The customer message in the editor is ignored. An existing public notice still shows as completed with its previous published message. A private notice stays private.

Both actions require confirmation and record the closing time. You can also use **Publish and close** on Progress. Published completions remain visible for seven days. **History → Progress** retains the full timeline. **Remove from public page** hides the entire public timeline without deleting internal records. Reopening a notice also withdraws its prior updates. Publish a new update to share it again.

The impact selector offers **No impact**, **Degraded service**, **Intermittent connectivity**, **Outage** or **Not specified**. An open notice becomes overdue after its expected finish. Review alert coverage and update the expected finish or close the work. Customers see warnings based on published times only.

Public windows are independent of LibreNMS alert schedules. The page does not automatically publish those schedules or suppress alerts. Deleting a notice also deletes its progress records.

## History

Open **History** to review closed maintenance notices and completed to-dos, newest first. Each page shows up to 25 records with their original messages, monitored device links or unmonitored names where available, and creation and completion dates.

Select **Reopen notice** or **Reopen to-do** to restore the original item and device assignment. The item leaves History and returns to its active page and dashboard widget. Closing it again records a new completion time. Reopening a notice does not change LibreNMS alert schedules.

## Dashboard and maintenance reminders

In **Edit Dashboard → Add Widgets**, select **Active Maintenance Notices** or **Open To-Do List**. Both widgets require plugin administrator access. The **Active Maintenance Notices** widget shows only open notice titles, newest first. Select a notice title to open Progress or a task title to read its note and assignment details. Use **Manage notices** or **Manage To-Do List** to post or close items. Completed items disappear on refresh.

The **Open To-Do List** widget lists urgent work first, with newer tasks first within each priority. Each row shows only the clickable title and a priority color stripe. Untitled tasks use their task number. Notes appear on the read-only detail page.

Select a monitored device when posting a notice to check alert coverage. Each refresh matches the full planned window to one-time and recurring LibreNMS schedules assigned directly or through a device group or location. Expand a matching schedule to see its ID, title, alert behavior and dates. Matches reflect current assignments, including in History. The reminder remains when coverage is partial, unverified or a matching schedule runs alerts. A future schedule using Skip Alerts or Mute Alerts can cover the notice before work begins.

Posting a notice does not change alert behavior. Use **Open scheduled maintenance** to assign the affected devices and set the alert behavior in LibreNMS.

## Development

Run `composer install` then `composer test` with PHP 8.4 or 8.5, GD and PDO SQLite. Tests load dependencies from a LibreNMS checkout at `/opt/librenms` (override with `LIBRENMS_ROOT`) and use isolated in-memory databases.

### Test coverage

Run `composer test` for the full suite or `vendor/bin/phpunit --bootstrap tests/bootstrap.php tests/Unit` for unit tests alone.

Run `composer coverage` with PCOV enabled for PHP CLI. The runner also accepts a matching local extension at `vendor/pcov.so`. It measures all PHP files under `src/`, writes `.coverage/clover.xml` and fails below 80% line coverage. Views and database migrations are exercised by the integration tests but excluded from that percentage.

### GitHub Pages

The static project guide is generated from this README. Run `bash scripts/build-pages.sh` with Pandoc installed after editing the documentation, then commit the updated `index.html`. To publish it on GitHub Pages, select **Settings → Pages → Deploy from a branch** and choose **main** and **/ (root)**. The live customer page and JSON feed run on your LibreNMS server.
