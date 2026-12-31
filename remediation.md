# Task given to Claude 28 November 2026
For each project in the folder git:

1. identify tasks that update the database by using ToolsHelper::buildButton to invoke a task, and are therefore potentially insecure.

2. identify cases where SQL queries are being built without quoting and are therefore open to SQL injection. Ignore cases where an id value has been accepted via the input stack an validated by getInt

3. identify usage of getDbo and SidebarHelper

Document the resultant tasks in a new document /git/ra-tools/remediation.md, with a separate section for each project

# Security and Joomla 6/7 remediation

Audit date: 28/11/2026. Read-only review of every PHP file in the nine projects under `/git`. No code was changed.

What was checked, in each project:

1. Tasks invoked through `ToolsHelper::buildButton` that write to the database. `buildButton` emits a plain GET link with no CSRF token, so a crafted link or `<img>` tag on any page can trigger the task in the browser of a logged-in user.
2. SQL built without quoting, and therefore open to SQL injection. Values read with `getInt` or cast to `(int)` are ignored.
3. Use of `getDbo` (deprecated, removed in Joomla 7) and `Sidebar` / `SidebarHelper` (deprecated admin sidebar).

The same token-less GET pattern is often produced by other helpers (`buildLink`, `imageButton`, `iconButton`, raw `<a href>`). Where those reach a task that writes to the database, they are listed under **Related findings**, because the risk and the fix are the same.

Code as audited (working tree, including uncommitted changes):

| Project | Branch | Commit |
|---|---|---|
| ra-delivery | show-friendly-name | c1999f4 |
| ra-develop | show-friendly-name | ef0dcc4 |
| ra-events | booking-reports | dbb23e8 |
| ra-mailman | new-subscription-method | 82119b0 |
| ra-members | fix-access-permissions | 1252883 |
| ra-setup | main | 2e00986 |
| ra-tools | TokenHelper-and-cleanup | 5cb2136 |
| ra-treasurer | bump-package-version | 6f8cea5 |
| ra-walks | main | 01a4b4e |

Line numbers refer to those versions.

## Severity

| Level | Meaning |
|---|---|
| **Critical** | Exploitable by a visitor who is not logged in, or lets an attacker gain Super User rights |
| **High** | Request data reaches SQL unquoted, or a GET task makes destructive changes with no token |
| **Medium** | Needs admin access, or the input is restricted (e.g. `getCmd`) but still unquoted in a numeric context |
| **Low** | Second-order (value read back from the database), configuration values, `getCmd`/`getWord` values inside quote marks, or unreachable code. Fix while editing the file |

## Standard fixes

**Token-less GET task that writes:** replace `buildButton` / `buildLink` / `imageButton` / raw `<a href>` with `ToolsHelper::buildTaskButton()`, which submits a POST form with a token. In the handler, add `$this->checkToken();` as the first line and a permission check (`$user->authorise('core.edit', 'com_x')`, `core.delete`, `core.admin`, or `isSuperuser()`), even when the button itself is only shown to authorised users.

**Unquoted SQL:** use the query builder with `$db->quote()` / `$db->quoteName()` or bound parameters (`->bind(':code', $code)`), and `(int)` for ids. Read ids with `getInt`, not `getCmd`.

**List filters from `filter[...]` and ordering:** Joomla copies the request's `filter[...]` array into model state without filtering it. Cast numeric filters with `(int)`, whitelist column-name filters, and accept only `ASC` / `DESC` for the direction.

**`getDbo`:** in MVC classes (Model, Table, View) use `$this->getDatabase()`; elsewhere use `Factory::getContainer()->get(DatabaseInterface::class)`.

**`Sidebar`:** remove `use Joomla\CMS\HTML\Helpers\Sidebar`, `Sidebar::render()` and `Sidebar::setAction()`. Joomla 4 and later use the admin menu and the list filter bar instead.

## Priority list

Fix these first:

| # | Project | Issue | Severity |
|---|---|---|---|
| 1 | ra-tools, ra-members | **ra-tools fixed 28/11/26; removed from ra-tools and ra-members 29/11/26 (replaced by view access_permissions).** `users.toggleAccess`: a GET link with no token or permission check, and unquoted SQL, inserts or deletes rows in `#__user_usergroup_map`. A crafted link clicked by an admin can make any user a Super User (group 8) | Critical |
| 2 | ra-develop | Site view `schema&layout=show` runs `SELECT * FROM <table from URL>` for a visitor who is not logged in. It can dump `#__users` (password hashes). The site `schemata` view lists every table name | Critical |
| 3 | ra-mailman, ra-events | **Fixed 09/12/26 on branch new-tokens in both projects (ra-mailman pushed, not yet merged into beta; ra-events committed, not pushed).** Email-link tokens (`Mailhelper::encode`, `BookingHelper::encode`) are reversible obfuscation, not encryption. Anyone can forge one to unsubscribe, cancel or renew any subscription, or make bookings as another user. Replace with `TokenHelper` (ra-tools) | Critical |
| 4 | ra-tools | **Fixed 28/11/26 (tasks removed).** Site `clusters.update`, `clusters.init`, `clusters.checkSchema`: no login, permission or token check. A visitor who is not logged in can update clusters, areas and nations, or run CREATE/ALTER TABLE | Critical |
| 5 | ra-events | Site `event.registerEmails` / `event.cancelSending`: no login check. A visitor who is not logged in can queue or cancel any mailshot | Critical |
| 6 | ra-events, ra-walks, ra-develop | Public list views put the sort direction (`filter_order_Dir`) or `filter[area_code]` into SQL unvalidated | High |
| 7 | ra-walks | `reports_matrix` drill-down: `convert_from_ASCII()` turns `getCmd` digits back into any characters, including quote marks, which are then concatenated into SQL on a public page | High |
| 8 | ra-walks | Hard-coded external database credentials in `WalksController.php:107-111`, printed to the browser by `MergeHelper.php:120` (`var_dump`). Change the password and move it to component configuration | High |
| 9 | ra-mailman | **Fixed 09/12/26 on branch remediation (not yet committed), except `mailshot.schedule` and `system.checkRenewalsForList`; see the ra-mailman section.** `buildButton` tasks with no token that delete users and subscriptions (`system.purgeUser`, `purgeAllUsers`, `mail_lst.purge`, `reports.duffProfiles&mode=P`) or queue mailshots (`mailshot.send`) | High |
| ~~10~~ | ra-tools | **Fixed 31/12/26:** `ToolsHelper::createAuditRecord()` now builds the insert with a query object and quotes all values and the audit-table identifier; reached from the ra-members membership import | ~~Medium~~ |

## Shared code in ra-tools used by every project

Several `ToolsHelper` functions are called from the other components with request values, so fixing them here fixes the callers too:

| Function | File:line | Problem |
|---|---|---|
| `lookupGroup`, `lookupArea`, `lookupUser`, `expandArea`, `buildGroups`, `countGroupFollowers` | ra-tools/com_ra_tools/site/src/Helpers/ToolsHelper.php (around :533-541, :703, :818, :1357, :1444, :1448) | Codes and emails concatenated inside hand-written quote marks. Callers pass `getCmd` values, and ra-walks passes `convert_from_ASCII()` output, which can contain quote marks. Use `$db->quote()`. **Fixed 28/11/26**: all values quoted (`lookupUser` uses `(int)`), also in `getNearestOrganisations` and `getVersions` |
| `createAuditRecord` | ToolsHelper.php:766-818 | **Fixed 31/12/26:** uses the query builder, quotes the audit-table identifier and all values, and preserves apostrophes in the stored field value |
| `convert_from_ASCII` | ToolsHelper.php:685 | Not a vulnerability itself, but its output must always be treated as untrusted and quoted |
| `createLog` | ToolsHelper.php (`createLog`) | Echoes its SQL to the page (`echo "Helper::createLog: ..."`) |
| `buildGroups` | ToolsHelper.php:533 | Declared `static` but uses `$this`. Fatal error when a comma-separated group list is passed (`ReportsController::showUsersForGroup`). **Fixed 28/11/26**: no longer `static`; codes quoted |

---

## ra-tools

### 1. Database-updating tasks invoked by buildButton

| Task | Button (file:line) | Handler (file:line) | What it writes | Token | Permission |
|---|---|---|---|---|---|
| com_ra_mailman `system.purgeUser&id=` | com_ra_tools/administrator/src/Controller/ReportsController.php:77 (URL :66) | ra-mailman/…/administrator/src/Controller/SystemController.php:441 → `purgeUserRecord` :461 | Deletes the Joomla user (if blocked) | **Fixed 28/11/26** | `isSuperuser()` |
| com_ra_mailman `system.purgeAllUsers` | ReportsController.php:87 (URL :86) | ra-mailman/…/SystemController.php:418 | Deletes every blocked user | **Fixed 28/11/26** | `isSuperuser()` |
| com_ra_mailman `system.deleteSubscriptionsNoProfile` | ReportsController.php:221 (URL :148) | ra-mailman/…/SystemController.php:337 | DELETE from subscriptions and audit (:353-355) | **Fixed 28/11/26** | `isSuperuser()` |
| com_ra_mailman `system.deleteSubscriptionsNoList` | ReportsController.php:221 (URL :156) | ra-mailman/…/SystemController.php:310 | DELETE from subscriptions and audit (:326-328) | **Fixed 28/11/26** | `isSuperuser()` |
| com_ra_mailman `system.deleteSubscriptionAuditNoSub` | ReportsController.php:221 (URL :164) | ra-mailman/…/SystemController.php:295 | DELETE from subscription audit (:302) | **Fixed 28/11/26** | `isSuperuser()` |
| `apisites.testDeliveryActivity&id=` | com_ra_tools/administrator/tmpl/apisites/default.php:150 (URL :36) | com_ra_tools/administrator/src/Controller/ApisitesController.php:280 → ra-delivery `SmtpHelper::testApiSite` / `pollConfiguredEvents` | INSERT `#__ra_delivery_events`, watermark in `#__ra_control`, DELETE old events, `UPDATE #__users SET block=1` on hard bounces; may send a report email | **Fixed 28/11/26** | `core.edit` on com_ra_delivery (added) |

All six now use `buildTaskButton` (POST with token); the handlers call `checkToken('post')`. MailMan's own Blocked users report (ra-mailman ReportsController::blockedUsers) was converted too, because it calls the same purge tasks.

Read-only, no action needed: `reports.showEvents`, `reports.showLogfile`, `system.showUsers`, `apisites.refreshEvents&mode=1`. `system.backfillProfiles` and `system.deleteProfilesWithoutUsers` already use `buildTaskButton`.

**Related findings (same risk, different helper):**

- **Critical, fixed 28/11/26** (token in link, `core.admin`, RA component groups only, bound parameters); **removed 29/11/26**, with the access columns in view users, as view access_permissions replaces it: `users.toggleAccess`, com_ra_tools/administrator/src/Controller/UsersController.php:81, linked by `imageButton` (plain GET) from administrator/src/View/Users/HtmlView.php:170. No token or permission check; inserts or deletes `#__user_usergroup_map` rows for any user and group taken from the URL (see SQL below).
- **Critical, fixed 28/11/26** (`update`, `init`, `checkSchema` and their helpers `checkColumn` / `checkTable` removed; nothing linked to them, and the install SQL, admin `clusters.updateClusters` and the admin Cluster form already do the same jobs): site `ClustersController` has no login, permission or token check anywhere: `update()` :413 (UPDATE `#__ra_clusters`), `init()` :231 (INSERT/UPDATE areas and nations), `checkSchema()` :77 (CREATE/ALTER TABLE).
- **Low, fixed 28/11/26:** site `ClustersController` debug tasks `email()` (outbound DNS lookup, `var_dump`) and `showRemote()` (`var_dump` of remote API data) are now restricted to Super Users; `docs_duff()` (`die()` revealing a server path) deleted.
- **Medium, fixed 28/11/26:** `ApisitesController` and `EmailsController` `delete()` / `publish()` accept POST without `checkToken()`.
- **Low, Fixed 28/11/26 (code removed)** site/tmpl/misc/committee.php:108 runs an UPDATE while the page renders, and matches the wrong id (`$row->UserId` against `contact_details.id`).
- **Low, Fixed 28/11/26 (task removed)** admin `SystemController::createUsergroup` (:272) inserts with no token or permission check (currently fails: the table name `#__usergroup` is wrong).

### 2. SQL injection risks

Paths below are under `ra-tools/com_ra_tools/`.

| Severity | File:line(s) | Code / variable | Source of value | Fix |
|---|---|---|---|---|
| ~~High~~ **Fixed 28/11/26** | administrator/src/Controller/UsersController.php:90, 93, 99, 100 | `$user_id`, `$group_id` unquoted in INSERT/DELETE | `getCmd('user')`, `getCmd('group')` (:84-85) | `getInt`, bind; plus token and `core.admin` check |
| ~~High~~ **Fixed 28/11/26** | site/src/Model/ArticlesModel.php:143, 145; re-run from session at site/src/Controller/ArticleController.php:63, 116 | `'a.created >="' . $filter_year . '/01/01"…'` | `filter[year]` from the request (unfiltered). Public | `(int)` |
| ~~High~~ **Fixed 28/11/26** | administrator/src/Controller/ApisitesController.php:65, 69, 83, 87 | `'… WHERE id=' . $id` | `post->get('cid', [], 'array')` (:80, :144) | `ArrayHelper::toInteger($cid)` |
| ~~High~~ **Fixed 28/11/26** | administrator/src/Controller/EmailsController.php:50, 54, 68, 72 | same | `post->get('cid', [], 'array')` (:65, :99) | same |
| ~~High~~ **Fixed 28/11/26** | site/src/Controller/SystemController.php:78, 103, 362 | `'WHERE c.id=' . $id` | `getCmd('id')` (:68, :91, :356). Public tasks | `getInt` |
| ~~High~~ **Fixed 28/11/26** | site/tmpl/area_list/default.php:153 | `'… WHERE nation_id=' . $nation_id` | `getCmd('nation')` (:152). Public | `getInt` |
| ~~Medium~~ **Fixed 31/12/26** | site/src/Helpers/ToolsHelper.php:766-818 (`createAuditRecord`) | see "Shared code" above | ra-members membership import (LoadHelper.php:960) | query builder + `quote()` |
| Medium | site/src/Helpers/UserHelper.php:72, 82, 93, 94, 112, 353 | email, name, group code in `"…"`; id unquoted | Method parameters; no current callers in /git | `quote()` / `(int)` |
| Medium | administrator/src/Controller/Area_listController.php:154, 309, 526; Group_listController.php:163 | `$item->group_code`, `$row->code` in quote marks | Ramblers API JSON; local `groups.json` | `quote()` |
| Low | site/src/Controller/AreaController.php:63, 87, 98; site/src/Controller/ReportsController.php:290, 463; site/src/Controller/ClustersController.php:222, 227; site/tmpl/area/default.php:48; site/tmpl/area_list/default.php:158; site/tmpl/misc/circle.php:42; site/tmpl/programme/default.php:41; administrator/src/Controller/AreaController.php:48, 66, 70; Area_listController.php:81, 86; administrator/src/Controller/ReportsController.php:519, 816, 1003, 1004, 1421; administrator/src/Controller/SystemController.php:275; | `'…="' . $code . '"'` | `getCmd` / `getAlnum` / `getWord` inside quote marks (cannot contain a quote today) | `quote()` |
| Low | site/tmpl/misc/committee.php:108; administrator/src/Controller/Group_listController.php:258, 290; administrator/src/Controller/ClustersController.php:94, 96; site/tmpl/group_list/default.php:79; site/tmpl/area_list/default.php:98; administrator/tmpl/area_list/default.php:86; site/tmpl/clusters/default.php:39; site/src/Controller/ClustersController.php:175; site/src/Controller/ReportsController.php:71, 241 | Database values inside quote marks | Second-order | `quote()` |
| ~~Low~~ **Fixed 28/11/26** | site/src/Helpers/SchemaHelper.php (`showTableSchema`, `checkColumn`, `checkTable`, `showSchema`); ToolsHelper.php (`buildGroups`, `countGroupFollowers`, `expandArea`, `getNearestOrganisations`, `getVersions`, `lookupArea`, `lookupGroup`, `lookupUser`, year/month in the two matrix reports) | Request, database and parameter values in quote marks | Various | `$db->quote()` / `(int)` |
| Low | site/tmpl/misc/routes.php:34; neighbouring.php:74, 117; programme_day/default.php:74; site/src/View/Programme_day/HtmlView.php:73; misc/contacts.php:69; remoteitem.php:36; remotelist.php:32; standardarticle.php:12; site/src/Helpers/JsonHelper.php:150; site/src/Model/ArticlesModel.php:112; UserHelper.php:502; mod_ra_tools/tmpl/default.php:42 | Menu / component parameters | Configuration | `(int)` / `quote()` |

### 3. getDbo and SidebarHelper

None in live code. The only mentions are change-log comments ("09/11/26 CB Replaced getDbo / removing SidebarHelper").

---

## ra-events

There is no custom admin Dispatcher, so Joomla only checks `core.manage` for backend tasks. "core.manage only" below means no other permission check.

### 1. Database-updating tasks invoked by buildButton

Paths below are under `ra-events/com_ra_events/`.

| Task | Button (file:line) | Handler (file:line) | What it writes | Token | Permission |
|---|---|---|---|---|---|
| `event.registerEmails` | site/src/View/Event/HtmlView.php:212 | site/src/Controller/EventController.php:194 → `EventsHelper::sendEmails` | Queues the mailshot (`#__ra_events.emails_outstanding`); may update `#__ra_mail_shots` | No | **None, not even login** |
| `event.cancelSending` | site/src/View/Event/HtmlView.php:193 | site/src/Controller/EventController.php:204 | `UPDATE #__ra_events SET emails_outstanding=0` | No | **None, not even login** |
| `profiles.createBooking` | site/tmpl/profiles/default.php:183 | site/src/Controller/ProfilesController.php:89 → `BookingHelper::createBooking` :304 | INSERT `#__ra_bookings`, update `num_bookings` | No | Login; organiser / superuser / self only |
| `profiles.confirmBooking` | site/tmpl/profiles/default.php:183 | ProfilesController.php:76 → `BookingHelper::confirmBooking` :195 | UPDATE booking state; sends email | No | Login only: any user can confirm any booking |
| `profiles.cancelBooking` | site/tmpl/profiles/default.php:183 | ProfilesController.php:62 → `BookingHelper::cancelBooking` :182 | UPDATE booking state; sends email | No | Login only: any user can cancel any booking |
| `booking.confirmBooking` | site/src/Controller/BookingController.php:701; Booking_reportsController.php:671 | BookingController.php:86 | UPDATE booking state | No | Login only (button gated on `$canEdit`, handler is not) |
| `eventform.edit` | site/src/View/Event/HtmlView.php:178 | site/src/Controller/EventformController.php:34 | Check-out / check-in of the event row | No | None in controller |
| `event.forceSend` (admin) | administrator/tmpl/event/send.php:60 | administrator/src/Controller/EventController.php:158 | Updates `#__ra_mail_shots` and `#__ra_events`; sends emails immediately | No | core.manage only |
| `event.purge` (admin) | administrator/src/Controller/EventController.php:115 | EventController.php:174 | DELETE FROM `#__ra_events` (:192-194) | No | `core.delete` |
| `dataload.processFile&mode=2` (admin) | administrator/src/Controller/DataloadController.php:217 | DataloadController.php:128 | Creates Joomla users and profiles, inserts bookings | No | core.manage only |
| `reports.createProfiles` (admin) | administrator/src/Controller/ReportsController.php:307 (button not rendered, task reachable) | ReportsController.php:239 | INSERT `#__ra_profiles` | No | core.manage only |
| com_ra_tools `apisites.deleteSharedEvents` | administrator/src/Controller/ReportsController.php:522 | ra-tools/com_ra_tools/administrator/src/Controller/ApisitesController.php:98 → `EventsHelper::deleteShared` | Deletes every imported event | No | com_ra_tools core.manage only (button gated on `isSuperuser()`, handler is not) |

Read-only, no action needed: `eventform.add`, `booking.showBookings`, `booking.selectUsers`, `booking.makeBooking`, `booking.joinWaitlist`, `event.showEmails`, `booking_reports.showMenu`, `apisites.refreshEvents&mode=3`.

**Related findings:**

- **Critical:** the booking email token (`BookingHelper::encode/decode`, :406) is obfuscation only. `booking.makeBooking&token=` skips the login check (BookingController.php:186-208) and books as the user in the token. In `processEmail`, `decode()` returns null, so the `=== false` check (:263) never rejects a bad token. Replace with `TokenHelper`.
- ~~**High:** `booking.cancelBooking` (BookingController.php:631, :705; Booking_reportsController.php:675), `booking.resendConfirmation` (:612, :617) and `booking.markPaid/markUnpaid` (:625) use a private `iconButton()` GET link with no token. `cancelBooking` and `resendConfirmation` have no ownership or organiser check either.~~ **Fixed 29/11/26:** all are POST forms with a token (`BookingHelper::iconTaskButton`), and each task calls `checkToken('post')` and `BookingHelper::requireManageBooking()` (event organiser or `core.edit`). `booking.confirmBooking` fixed the same way. The broken `Booking_reportsController::waitingList` buttons now work.
- ~~**Medium:** admin `events.publish/unpublish` (administrator/src/Controller/EventsController.php:148) has no `checkToken()`.~~ **Fixed 29/11/26:** `checkToken()`, `core.edit.state` and integer ids.
- **Bug:** `event.purge` builds the bookings DELETE (:184-185) but never runs it, leaving orphan bookings.

### 2. SQL injection risks

| Severity | File:line(s) | Code / variable | Source of value | Fix |
|---|---|---|---|---|
| High | site/src/Model/EventsModel.php:120, 217, 232 | `->order($db->escape($orderCol . ' ' . $orderDirn))`: column is whitelisted, direction is not | `filter_order_Dir` from the request. Public events list | Accept only `ASC`/`DESC` |
| High | site/src/Helpers/BookingHelper.php:1437-1438 (`validateEmail`) | `'WHERE email="' . $email . '"'` | Raw `jform['email']` from ProfileformController.php:94/112 (token, no login) | `quote()` |
| High | site/src/Helpers/BookingHelper.php:776 (`lookupBooking`) | `' AND u.email="' . $email . '"'` | Hidden field `addressee_email` on the public ra-tools email form (EmailformModel.php:387) | `quote()`; `(int)$event_id` |
| High | administrator/src/Controller/EventsController.php:54-55, 73 | `'…WHERE id=' . $id` | `cid` read with the `array` filter, no `toInteger` (:149) | `ArrayHelper::toInteger`; `checkToken()` |
| High | administrator/src/Controller/DataloadController.php:169-170; also BookingHelper.php:313, :761 | `"WHERE id='" . $this->event_id . "'"` | User state from raw `jform['event']` (:386). Admin, token on save | `(int)` |
| Medium | administrator/src/Table/BookingsTable.php:258, 265 | `'WHERE e.id=' . $this->event_id` | Admin booking form (no int filter on the field) | `(int)` |
| Medium | administrator/tmpl/event/edit.php:43, 47 | `$api_site_id`, `contact_id` unquoted | Database, or the raw form data reloaded after a failed save | `(int)` |
| Low | administrator/src/Controller/ReportsController.php:233-234 | `preferred_name` in INSERT | `#__users.name` (user-controlled, second-order); reachable by GET `reports.createProfiles` | `quote()` |
| Low | site/src/Controller/BookingController.php:770, 775 | `` `custom1/2` ="' . $row->value . '"' `` | Free text entered by bookers (second-order) | `quote()` |
| Low | administrator/src/Controller/ReportsController.php:766, 821, 831, 910 | `$group_code`, `$area` inside quote marks | `getCmd` | `quote()` |
| Low | site/ra_renewals.php:73 | `"<= " . $notify_interval` | Configuration (legacy Joomla 3 script, probably dead) | `(int)` or delete the file |
| Low | site/src/Helpers/UserHelper.php:65, 76-77, 95, 244, 315, 322-323, 353, 420; BookingHelper.php:802 | email, username, codes unquoted | Unreachable: no live callers | Quote, or delete the class |
| Low | script.php:69-76, 98-99, 114, 122, 132, 243, 276, 291 | ALTER/CREATE/SELECT by concatenation | Installer literals | `quoteName()` |

### 3. getDbo and SidebarHelper

| Type | File:line |
|---|---|
| getDbo | administrator/src/Controller/ReportsController.php:53 |
| getDbo | administrator/src/Model/ApisiteModel.php:242; ApisitesModel.php:121; BookingModel.php:290; BookingsModel.php:119; EventsModel.php:130; EventtypeModel.php:270; EventtypesModel.php:112; ProfileModel.php:242; ProfilesModel.php:121 |
| getDbo | administrator/src/Table/BookingsTable.php:177; ProfileTable.php:332, 377 |
| getDbo | api/src/Model/EventsModel.php:172, 192, 219 |
| getDbo | script.php:212, 220, 253, 266 (`JFactory::getDbo`) |
| getDbo | site/ra_renewals.php:103 (`JFactory::getDbo`, legacy script) |
| getDbo | site/src/Controller/Booking_reportsController.php:46; ManagebookingController.php:114 |
| getDbo | site/src/Helpers/BookingHelper.php:66, 1079, 1475; EventsHelper.php:66, 334, 343 (343: `$this->getDbo()` in a plain class; would be a fatal error); IceHelper.php:83; UserHelper.php:102, 121, 232, 305, 334 |
| getDbo | site/src/Model/BookingsModel.php:122; EventsModel.php:257 |
| getDbo | ra-events/plg_ra_eventscli/script.php:20; src/Command/EventscopyCommand.php:72; src/Command/WalksloadCommand.php:75 |
| Sidebar | administrator/src/View/Bookings/HtmlView.php:22, 59, 137 |
| Sidebar | administrator/src/View/Profiles/HtmlView.php:20, 63, 100 |
| Sidebar | administrator/src/View/Eventtypes/HtmlView.php:23, 73, 108 |
| Sidebar | administrator/src/View/Events/HtmlView.php:34, 95 (render commented out at :80) |

Commented out: getDbo at administrator/src/Controller/DataloadController.php:64, EventsController.php:41, site/src/Helpers/UserHelper.php:357, site/src/Model/EventModel.php:172.

---

## ra-mailman

The admin component has no Dispatcher of its own, so only `core.manage` is checked by default. At the audit, none of the handlers below checked a CSRF token; see the Status column for what has since been fixed.

### 1. Database-updating tasks invoked by buildButton

Paths below are under `ra-mailman/com_ra_mailman/`.

Status as at 09/12/26, on ra-mailman branch `remediation` (not yet committed). Fixed tasks use `buildTaskButton` (POST with token), or submit the page's `adminForm`; each handler calls `checkToken()`. Line numbers in this table are those of the original audit.

| Task | Button (file:line) | Handler (file:line) | What it writes | Status | Permission now |
|---|---|---|---|---|---|
| `system.purgeUser` | administrator/src/Controller/ReportsController.php:101 (URL :90) | administrator/src/Controller/SystemController.php:441 → `purgeUserRecord` :461 | Deletes a blocked Joomla user | **Fixed 28/11/26** | `isSuperuser()` |
| `system.purgeAllUsers` | ReportsController.php:111 (URL :110) | SystemController.php:418 | Deletes every blocked user | **Fixed 28/11/26** | `isSuperuser()` |
| `reports.duffProfiles&mode=P` | ReportsController.php:567 (URL :566) | ReportsController.php:528 → ra-tools `UserHelper::purgeProfiles` :359 | DELETE from group map, profiles, recipients and more | **Fixed 09/12/26** | `isSuperuser()` in the handler |
| `mailshot.cancelSending` (admin) | ReportsController.php:813 (URL :810-812); also the Mailing lists Actions dropdown | administrator/src/Controller/MailshotController.php:78 | UPDATE `#__ra_mail_lists`, `#__ra_mail_shots` | **Fixed 09/12/26** | `core.edit` or Author of the list |
| `mailshot.send` (admin) | ReportsController.php:817 (URL :815-816); also the Actions dropdown | MailshotController.php:436 → `Mailhelper::send` :1130 | Queues the mailshot to every subscriber | **Fixed 09/12/26** | `core.edit` or Author of the list. `force` is now read from the request |
| `mailshot.discard` (admin) | Actions dropdown (administrator/tmpl/mail_lsts/default.php:200) | MailshotController.php:112 | Deletes the mailshot | **Fixed 09/12/26** | `core.edit` or Author (unchanged) |
| `mail_lst.purge` | administrator/src/Controller/Mail_lstController.php:162 (URL :161) | Mail_lstController.php:233 | Deletes the list and all its subscriptions, recipients, mailshots and reports | **Fixed 09/12/26** | `core.delete` |
| `mail_lst.subscribe` / `unsubscribe` (admin) | administrator/tmpl/user_select/default.php:174; administrator/tmpl/list_select/default.php:137 | Mail_lstController.php:782 / :798 → `Mailhelper::updateSubscription` :1936 | INSERT/UPDATE subscriptions; `record_type` from the URL can grant Author | **Fixed 09/12/26** | `core.edit` |
| `dataload.continue` | administrator/tmpl/process/default.php:71, :109 | administrator/src/Controller/DataloadController.php:64 | Starts processing a pending upload: creates users and subscriptions, blocks or purges lapsed members | **Fixed 09/12/26** | `core.create` |
| `mail_lst.subscribe` (site) | site/src/View/Mail_lsts/HtmlView.php:132; site/tmpl/list_select/default.php:120, :138 | site/src/Controller/Mail_lstController.php:418 | INSERT/UPDATE subscription | **Fixed 09/12/26** | Yourself; another user needs `core.edit` or `core.create`. Closed lists are still not checked |
| `mail_lst.unsubscribe` (site) | site/src/View/Mail_lsts/HtmlView.php:117; site/tmpl/list_select/default.php:138 | site/src/Controller/Mail_lstController.php:490 → `Mailhelper::unsubscribe` :1883 | Unsubscribe | **Fixed 09/12/26** | Yourself; another user needs `core.edit` or `core.create`. **Still open:** the closed-list check at Mailhelper.php:1900 (`!$item->record_type == 'O'`) can never be true |
| `mail_lst.renew` (site) | site/tmpl/profile/subscriptions.php:76 | site/src/Controller/Mail_lstController.php:236 | Renews the subscription (previously wrote nothing: undefined `$row`, now fixed) | **Fixed 09/12/26** | Own subscription only (user id from the session, not the request) |
| `mailshot.send` (site) | site/src/View/Mail_lsts/HtmlView.php:266 | site/src/Controller/MailshotController.php:44 | Queues the mailshot (the fatal error at :57 is fixed) | **Fixed 09/12/26** | Author of the list |
| `mailshot.cancelSending` (site) | site/src/View/Mail_lsts/HtmlView.php:290 | site/src/Controller/MailshotController.php:79 | UPDATE lists and mailshots | **Fixed 09/12/26** | `isAuthor` (unchanged) |
| `mailshot.discard` (site) | site/src/View/Mail_lsts/HtmlView.php:279 | site/src/Controller/MailshotController.php | Deletes the mailshot | **Fixed 09/12/26** | `isAuthor` (unchanged) |
| `system.checkRenewalsForList` (via `buildLink`) | ReportsController.php:1165 | SystemController.php:122 | `UPDATE #__ra_mail_subscriptions SET expiry_date=created WHERE state=1 and list_id=2` (:124-125) | Open | core.manage only |

Read-only, no action needed: `mailshot.showMailshot`, `dataload.cancel`. (`profile.showSubscriptionDetails` is read-only but does not check ownership, so any logged-in user can read any subscription.)

Unused admin view methods that built token-less links (`Mail_lsts\HtmlView::defineActions`, `sendButton`, `scheduleButton`, `discardButton`, `cancelButton`) were deleted 09/12/26.

**Related findings:**

- **Critical:** **Fixed 09/12/26 on branch new-tokens.** `mail_lst.processEmail` (site/src/Controller/Mail_lstController.php:151) trusted tokens from `Mailhelper::encode` (:476), which are reversible obfuscation. Anyone could forge one to unsubscribe, cancel or renew any subscription, or cancel all of a user's subscriptions (mode 4), without logging in. Now uses `TokenHelper`, with link validity periods and a legacy fallback until 1 Feb 2027.
- **High:** more token-less GET links that write:
  - Discard links (site/src/View/Mail_lsts/HtmlView.php:279, administrator/tmpl/mail_lsts/default.php:200) and the `$addAction` send/cancel links (mail_lsts/default.php:215, :221, :320): **fixed 09/12/26**.
  - `reports.checkDatabase`, which deleted orphan rows when the page was viewed (ReportsController.php:240-275, :488): **fixed 09/12/26**, method deleted (superseded by com_ra_tools `reports.checkDatabase`). Its unique checks (users without a preferred name, duplicated profile names, users receiving system emails, profiles with id 0, orphan `#__user_usergroup_map` rows) were not carried across.
  - **Still open:** Schedule via JavaScript GET (`mailshot.schedule`, mail_lsts/default.php:81); `subscription.persist` dropdown link; `system.checkRenewals` (SystemController.php:59, mass UPDATE).
- **High:** **Fixed 09/12/26.** `mail_lst.prime` (Mail_lstController.php:212) had no token or permission check (and unquoted SQL, below). It now checks the token and `core.edit`.
- **Bugs:** admin `mail_lst.purge` used `(INT) $row->$id` (:266), so recipients were never deleted: **fixed 09/12/26**. Admin `mailshot.send` took `$force` as a method parameter, so `&force=Y` was ignored: **fixed 09/12/26**.

### 2. SQL injection risks

All High items fixed 09/12/26 on ra-mailman branch `remediation` (not yet committed). Medium and Low items are still open.

| Severity | File:line(s) | Code / variable | Source of value | Fix |
|---|---|---|---|---|
| High | administrator/src/Model/SubscriptionsModel.php:158-160, 169-171 | `'l.id = ' . $list_id`, `'a.method_id = ' . $method_id` | `filter[list_id]`, `filter[method_id]` (unfiltered) | `(int)`. **Fixed 09/12/26** |
| High | administrator/src/Model/Import_reportsModel.php:151-153, 157-159 | same | same | `(int)`. **Fixed 09/12/26** |
| High | administrator/src/Model/MailshotsModel.php:148, 154; RecipientsModel.php:147, 153 | `mail_list_id = ' . $this->list_id` | Falls back to `filter[list_id]` | `(int)`. **Fixed 09/12/26** |
| High | administrator/src/Controller/Mail_lstController.php:218 → `setPrime` :345, :353, :359 | `group_primary ="' . $group_code . '"` | Raw POST `jform['group_code']` | `quote()`; add token and permission check. **Fixed 09/12/26**: group code quoted, `prime` checks the token and `core.edit` |
| High | administrator/src/Controller/Mail_lstController.php:673 → :718; site/src/Helpers/Mailhelper.php:587 | `'AND s.list_id=' . $list_id` | `getCmd('list_id')`: `list_id=s.list_id` returns every list's subscribers. The failed access check (:664-668) does not `return` | `(int)`; `return` after the check. **Fixed 09/12/26**: `getInt`, `return` added, `getDescription` casts to `(int)` |
| Medium | site/src/Helpers/DataLoadProcessor.php:180, 272 | `$this->list_id` | Session form data (admin, token on POST) | `(int)` |
| Low | administrator/src/Controller/ReportsController.php:433 | `preferred_name="' . $row->preferred_name . '"` | User-editable profile name (second-order) | `quote()` |
| Low | ReportsController.php:75, 176, 178, 182, 729; site/src/Helpers/Mailhelper.php:208; administrator/tmpl/reports/corporate.php:39 | `code="' . $code . '"`, `LIKE "' . $area_code . '%"` | `getDefaultGroup()` (profile or user state) | `quote()` |
| Low | site/src/Model/ProfileformModel.php:429; site/src/Controller/ProfileController.php:116; site/src/Model/ProfileModel.php:261 | `group_primary="' . $item->home_group . '"` | Database | `quote()` |
| Low | administrator/src/Controller/SystemController.php:90; plg_ra_mailman/src/Command/RenewalsCommand.php:132; site/ra_renewals.php:75 | `< " . $notify_interval` | Configuration | `(int)` |
| Low | mod_ra_mailman/src/Helper/Ra_mailmanHelper.php:51, 75 | `->from($table_name)` | Module parameters | `quoteName()` / whitelist |

Integer ids read back from database rows are concatenated without casts throughout (Low; not listed individually).

### 3. getDbo and SidebarHelper

None in live code. Change-log comments only (SubscriptionController.php:12 for getDbo; ten View files for SidebarHelper).

---

## ra-members

### 1. Database-updating tasks invoked by buildButton

None. Every `buildButton` call in ra-members opens a view or a read-only report (CSV exports).

**Related findings (same risk, different helper):**

| Task | Link (file:line) | Handler (file:line) | What it writes | Token | Permission |
|---|---|---|---|---|---|
| ~~`users.toggleAccess` (`imageButton`)~~ **Removed 29/11/26** | com_ra_members/administrator/src/View/Users/HtmlView.php:178-180 | com_ra_members/administrator/src/Controller/UsersController.php:82-105 | INSERT/DELETE `#__user_usergroup_map` for any user and group in the URL: can grant Super User | No | core.manage only |
| `organisations.loadMembers` (raw `<a href>`) | com_ra_members/administrator/tmpl/organisations/default.php:139-140 | com_ra_members/administrator/src/Controller/OrganisationsController.php:51-68 → `LoadHelper::loadMembers` | Profiles, `UPDATE #__users`, DELETE/INSERT `#__ra_roles`, `#__ra_organisations` | No | core.manage only |

Note added by CB: users.toggle access may be redundant, as it is also present in ra-tools

Also reachable by URL with no token or permission check: `role.deleteRole` (RoleController.php:45-72), `member.deleteRole` (MemberController.php:64-87), `system.createLists` (SystemController.php:222), `system.test` (:272-292, runs `loadMembers`). `system.purgeAllUsers` (:251) calls an undefined method and would fail with a fatal error.

### 2. SQL injection risks

Paths below are under `ra-members/com_ra_members/`.

| Severity | File:line(s) | Code / variable | Source of value | Fix |
|---|---|---|---|---|
| High | administrator/src/Controller/UsersController.php:91, 94, 98 | `$user_id`, `$group_id` unquoted | `getCmd` (:85-86). `user=user_id&group=8` deletes every Super User mapping | `getInt`, bind; token; `core.admin` |
| High | administrator/src/Model/OrganisationsModel.php:78; site/src/Model/OrganisationsModel.php:77 | `->where('a.' . $usageFilter . ' = 1')` | `filter[usage_filter]` (unfiltered). The site copy is public | Whitelist (`mailman_active`), `quoteName()` |
| High | administrator/src/Model/Import_reportsModel.php:142, 148 | `'l.id = ' . $list_id`, `'a.method_id = ' . $method_id` | `filter[...]` (admin) | `(int)` |
| Low | administrator/src/Controller/ReportsController.php:79, 228, 230, 234; administrator/tmpl/reports/default.php:46 | `code="' . $code . '"` | `getDefaultGroup()` (validated session value or database) | `quote()` |
| Low | ReportsController.php:196, 413, 419, 898 | `$list->id`, `$row->id`, `preferred_name`, `home_group` | Database (preferred_name is member-supplied) | `quote()` / `(int)` |
| Low | administrator/src/View/Member/HtmlView.php:103, 127, 154; administrator/src/View/Users/HtmlView.php:164-165, 187, 194; administrator/tmpl/users/default.php:47, 115; administrator/tmpl/organisations/default.php:113, 127, 129 | Ids and codes from loaded records | Database | `(int)` / `quote()` |

### 3. getDbo and SidebarHelper

| Type | File:line |
|---|---|
| getDbo | com_ra_members/site/tmpl/organisations/default.php:27 |
| getDbo | com_ra_members/site/src/Helper/LoadHelper.php:74 |
| getDbo | plg_ra_members/src/Command/LoadusersCommand.php:58 |
| getDbo | com_ra_members/site/src/Model/OrganisationsModel.php:53 |
| getDbo | com_ra_members/administrator/src/Model/OrganisationModel.php:79; UsersModel.php:115; OrganisationsModel.php:54; DataloadModel.php:273, 320 |
| getDbo | com_ra_members/administrator/src/Controller/RoleController.php:37; MemberController.php:39; Import_reportsController.php:43; SystemController.php:46, 235; ReportsController.php:57 |
| Sidebar | com_ra_members/administrator/src/View/Members/HtmlView.php:14, 61, 110 |
| Sidebar | com_ra_members/administrator/src/View/Roles/HtmlView.php:22, 61, 92 |
| Sidebar | com_ra_members/administrator/src/View/Users/HtmlView.php:25, 66, 81 |
| Sidebar | com_ra_members/administrator/src/View/Import_reports/HtmlView.php:19, 60, 107 |

Also: Import_reportsController.php:85-86 leaves debug output (`echo $sql; var_dump($item)`).

---

## ra-develop

### 1. Database-updating tasks invoked by buildButton

None. The only `buildButton` calls (installer, com_ra_develop/script.php:362-363) open views.

**Related finding:** `product.deleteClient` is a raw GET link (com_ra_develop/site/src/Helper/DevelopHelper.php:232, shown on administrator/tmpl/product/edit.php:49) to com_ra_develop/administrator/src/Controller/ProductController.php:66-81, which runs `DELETE FROM #__ra_product_usage` with no token (id is cast to int; core.manage only). Medium.

### 2. SQL injection risks

Paths below are under `ra-develop/com_ra_develop/`.

| Severity | File:line(s) | Code / variable | Source of value | Fix |
|---|---|---|---|---|
| **Critical** | site/tmpl/schema/show.php:28 | `'SELECT * FROM ' . $this->table` | `getCmd('table')` (site/src/View/Schema/HtmlView.php:44). Public page, no login: can read any table, e.g. `#__users` | Require login + permission; whitelist `ra_` tables; `quoteName()` |
| High | site/src/Controller/ReportsController.php:59 | `'SELECT * FROM #__' . substr($table, …)` | `getCmd('table')` (:51). Public task (`reports.showTable`) | Same as above |
| High | site/src/Model/BuildsModel.php:245 | `->order($db->escape($orderCol . ' ' . $orderDirn))` | `filter_order` / `filter_order_Dir` (:120-121), not whitelisted. Public | Whitelist column; `ASC`/`DESC` only |
| High | site/src/Model/BuildformModel.php:52, 62 | `ext.name="' . $component . '"` | POST `jform['component_name']` (login with core.create, token) | `quote()` |
| Medium | administrator/src/Controller/ReportsController.php:59 | Same table pattern | `getCmd('table')` (admin) | Same as above |
| Medium | api/src/Model/BuildsModel.php:151 | `->order(...)` not whitelisted | `filter_order` (`cmd` filter) | Whitelist |
| Low | site/tmpl/schema/default.php:44; site/src/Controller/ReportsController.php:131; administrator/src/Controller/ReportsController.php:130 | `TABLE_NAME ='" . $table . "'` | `getCmd` inside quote marks | `quote()` |
| Low | site/tmpl/schemata/default.php:43, 48, 94; administrator/tmpl/report/default.php:54-55, 86; script.php:95-96, 111, 239, 319 | `$database`, `$dbPrefix`, `$prefix`, `$component` | Configuration, menu parameters, literals | `quote()` |

### 3. getDbo and SidebarHelper

| Type | File:line |
|---|---|
| getDbo | com_ra_develop/site/src/Model/BuildsModel.php:153, 201; SchemataModel.php:112 |
| getDbo | com_ra_develop/site/src/View/Builds/HtmlView.php:164 |
| getDbo | com_ra_develop/site/src/Helper/JsonHelper.php:27, 97 |
| getDbo | com_ra_develop/api/src/Model/ExtensionsModel.php:117, 184; BuildsModel.php:57, 109, 176 (176 also calls `getErrorMsg()`, which no longer exists) |
| getDbo | com_ra_develop/api/src/Controller/BuildsController.php:60, 141 |
| getDbo | plg_ra_develop/src/Extension/Ra_develop.php:61 |
| getDbo | com_ra_develop/administrator/src/Model/BuildsModel.php:131; ExtensionsModel.php:113, 192; ExtensionModel.php:281; Extension_typesModel.php:120; Extension_typeModel.php:256; BuildModel.php:266; ReportModel.php:116; ProductsModel.php:41 |
| getDbo | com_ra_develop/administrator/src/Controller/ExtensionsController.php:42 |
| Sidebar | com_ra_develop/administrator/src/View/Products/HtmlView.php:12, 38, 53 |
| Sidebar | com_ra_develop/administrator/src/View/Extensions/HtmlView.php:17, 56, 157 |
| Sidebar | com_ra_develop/administrator/src/View/Report/HtmlView.php:22, 45, 66 |
| Sidebar | com_ra_develop/administrator/src/View/Builds/HtmlView.php:21, 60, 163 |
| Sidebar | com_ra_develop/administrator/src/View/Extension_types/HtmlView.php:21, 61, 149 |

Commented out: administrator/src/Controller/ProductController.php:24.

**Other observations:**

- The site part of com_ra_develop has no access control at all (Dispatcher, controllers and views).
- The API `BuildsController` and `ExtensionsController` override `authorizeRequest()` to `return true` ("TEMPORARY public access"), and `BuildsController::create` accepts `created_by` from the payload.
- Request data is written to log files under administrator/logs (site/src/Model/BuildsModel.php:139, api/src/Controller/BuildsController.php:115), and `buildform.save` leaves a `var_dump($data)` (BuildformController.php:163).

---

## ra-walks

### 1. Database-updating tasks invoked by buildButton

None. Every `buildButton` call opens a read-only report.

**Related findings:**

| Task | Link (file:line) | Handler (file:line) | What it writes | Token | Permission |
|---|---|---|---|---|---|
| `area.refreshWalks&code=` (`buildLink`) | com_ra_walks/site/tmpl/area/default.php:141 | com_ra_walks/site/src/Controller/AreaController.php:258 → `writeWalk()` :168 | INSERT/UPDATE `#__ra_walks` from the external API; calls the remote API on every request. Public. (Currently fails at :189: `URI` class not imported) | No | None |
| `walk.publish` (raw `<a href>`) | com_ra_walks/site/tmpl/walks/default.php:154 | com_ra_walks/site/src/Controller/WalkController.php:75 | `model->publish()` | No | `core.edit.state` |
| `walk.remove` (raw `<a href>`) | com_ra_walks/site/tmpl/walk/default.php:246 | WalkController.php:175 | `model->delete()` | No | `core.delete` |
| `walks.merge` / `walks.refresh` (no link; by URL) | — | com_ra_walks/administrator/src/Controller/WalksController.php:102 / :116 | INSERT/UPDATE `#__ra_walks`, `#__ra_logfile` | No | core.manage only |

Several report links point to `com_ra_wf`, which no longer exists (administrator/tmpl/reports/default.php:59, 64, 69; administrator/src/Controller/ReportsController.php:515, 517).

### 2. SQL injection risks

Paths below are under `ra-walks/com_ra_walks/`.

| Severity | File:line(s) | Code / variable | Source of value | Fix |
|---|---|---|---|---|
| High | site/tmpl/reports_matrix/drilldown_list.php:74, 78 | `$this->row_field . "='" . $this->row_value . "'"` (and `col_value`) | `convert_from_ASCII(getCmd(...))` (site/src/View/Reports_matrix/HtmlView.php:60, 62): decodes to any characters, including quote marks. Public | `quote()`; also escape the values echoed at :35, :41 (XSS) |
| High | site/src/Controller/ReportsController.php:750, 758 | `"WHERE group_code='" . convert_from_ASCII($group_token) . "'"` | `getCmd('group')` (:747) decoded. Task `reports.showGroupFollowers`, no permission check | `quote()` |
| High | site/src/Model/WalksModel.php:170 | `'a.group_code LIKE "' . $area_code . '%"'` | `filter[area_code]` (unfiltered). Public walks list | `$db->quote($db->escape($area_code, true) . '%')` |
| Medium | site/src/Controller/ReportsController.php:582, 586, 588 | `"#__" . $table . "_audit"` as a table name | `getCmd('table')` (:563). Task `reports.showAudit`, no permission check | Whitelist; `quoteName()` |
| Medium | site/tmpl/area_list/default.php:195 | `'… WHERE nation_id=' . $nation_id` | `getCmd('nation')` (:194) | `getInt` |
| Low | site/src/Controller/ReportsController.php:108, 421, 422, 529, 534, 610, 640, 696, 1005 | Codes and dates inside quote marks | `getCmd` / `getWord` | `quote()` |
| Low | administrator/src/Controller/ReportsController.php:127, 182, 446, 447 | Same | `getCmd` (admin) | `quote()` |
| Low | site/src/View/Reports_matrix/HtmlView.php:89-123 → drilldown_matrix.php:78-79, drilldown_list.php:68, drilldown_csv.php:36 | `$this->opt` inside quote marks | User state set from `getCmd` / `getWord` / config | `quote()` |
| Low | site/tmpl/reports_group/default.php:25, 40; site/tmpl/area/default.php:33; site/tmpl/area_list/default.php:200; site/tmpl/reports/default_group.php:26, 41; default_area.php:34, 44 | `$this->group_code`, `$this->area`, `$this->code` inside quote marks | `getCmd` (or never set) | `quote()` |
| Low | site/tmpl/area/default.php:65, 117, 127; site/tmpl/area_list/default.php:91, 125, 143; site/tmpl/group_list/default.php:76, 102, 111; site/tmpl/walks/com_ramblers.php:172, 191; com_ramblers-v2.php:180, 199; site/src/Controller/ReportsController.php:706; administrator/src/Controller/ReportsController.php:192 | Database values | Second-order | `quote()` / `(int)` |
| Low | site/src/Controller/AreaController.php:246; site/src/Helpers/LoadHelper.php:186, 351; MergeHelper.php:68-69, 246; plg_ramblerswalks/src/Command/WalksloadCommand.php:170, 431 | `walk_id`, `code`, `$this->table` | External API / remote database / parameters | `(int)` / `quote()` |
| Low | site/src/Controller/ReportsController.php:275, 288, 295, 299, 553, 787; administrator/src/Controller/ReportsController.php:105, 110; site/src/Controller/AreaController.php:57, 80 | Various | Unreachable or dead code | Remove or fix |
| Low | site/src/Helpers/WalkHelper.php and the identical, unused WalksHelper.php (about 20 sites each) | Ids, `$to_email` | Parameters / database | `(int)` / `quote()`; delete WalksHelper.php |

### 3. getDbo and SidebarHelper

| Type | File:line |
|---|---|
| getDbo | plg_ramblerswalks/src/Command/WalksloadCommand.php:75 |
| getDbo | com_ra_walks/site/src/Helpers/LoadHelper.php:42; WalkHelper.php:39, 371; WalksHelper.php:40, 372; MergeHelper.php:39 |
| getDbo | com_ra_walks/site/tmpl/reports_matrix/drilldown_list.php:44 (`JFactory`); drilldown_csv.php:23, 25 (`JFactory`); drilldown_matrix.php:97 |
| getDbo | com_ra_walks/site/src/Controller/ReportsController.php:48 |
| getDbo | com_ra_walks/administrator/src/Controller/WalksController.php:45; ReportsController.php:43 |
| getDbo | com_ra_walks/site/src/Model/WalksModel.php:131; WalksModel_edited.php:125; Area_listModel.php:47; Group_listModel.php:40 |
| getDbo | com_ra_walks/administrator/src/Model/WalksModel.php:130; WalkModel.php:241 |
| Sidebar | com_ra_walks/administrator/src/View/Walks/HtmlView.php:22, 60, 148 |

**Other observations:**

- **Credentials in source code:** external database host, name, user and password are hard-coded in com_ra_walks/administrator/src/Controller/WalksController.php:107-111, and `var_dump($options)` at site/src/Helpers/MergeHelper.php:120 prints them to the browser. The password is in the git history, so change it, then move the details to component configuration.
- **Hard-coded Ramblers API key:** site/src/Controller/AreaController.php:114, 272 (272 shows it in a public link), site/src/Helpers/LoadHelper.php:96, plg_ramblerswalks/src/Command/WalksloadCommand.php:233, and a comment in site/tmpl/area/default.php:137. Move it to configuration.
- site/src/Model/WalksModel.php:189 shows the full SQL to every visitor (the JDEBUG check is commented out).
- `jRequest::getString` (removed class) at site/src/Controller/ReportsController.php:1543 and administrator/src/Controller/ReportsController.php:478: those tasks fail.

---

## ra-treasurer

### 1. Database-updating tasks invoked by buildButton

None. The only calls (com_ra_treasurer/script.php:238-239, pkg_ra_treasurer/script.php:69-70) open views.

Reachable by URL with no token: `reports.checkSchema` (com_ra_treasurer/administrator/src/Controller/ReportsController.php:55) runs CREATE/ALTER TABLE; it checks `isSuperuser()`. Its comment at :53 gives the task as `system.checkSchema`, which is wrong. Low.

### 2. SQL injection risks

| Severity | File:line(s) | Code / variable | Source of value | Fix |
|---|---|---|---|---|
| Low | com_ra_treasurer/administrator/src/Table/BookingsTable.php:246, 253 | `'WHERE e.id=' . $this->event_id` | Table property; probably unused | `(int)` |

Everything else uses `quote()`, `(int)` or typed parameters.

### 3. getDbo and SidebarHelper

| Type | File:line |
|---|---|
| getDbo | com_ra_treasurer/administrator/src/Controller/ReportsController.php:40 |
| getDbo | com_ra_treasurer/administrator/src/Controller/PaymentsController.php:34 |
| getDbo | com_ra_treasurer/administrator/src/Table/BookingsTable.php:165 |
| Sidebar | com_ra_treasurer/administrator/src/View/Reports/HtmlView.php:18, 49 |
| Sidebar | com_ra_treasurer/administrator/src/View/Payments/HtmlView.php:19, 56, 85 |

Also: `BookingsTable::store()` echoes debug output (around :211-219). See also `/git/J6 Compatibility.md` for this project's other Joomla 7 items (`Factory::getConfig()`, `Table::getInstance()`, `Joomla\CMS\Filesystem`).

---

## ra-setup

### 1. Database-updating tasks invoked by buildButton

None. The installer's `buildButton` calls (com_ra_setup/script.php:265-266) open views. The wizard's writing tasks (One to Eight controllers) are POST forms with `checkToken()`.

### 2. SQL injection risks

| Severity | File:line(s) | Code / variable | Source of value | Fix |
|---|---|---|---|---|
| Low | com_ra_setup/site/src/Helper/SetupHelper.php:70, 107 | `'… WHERE code = "' . $code . '"'` | Form input already validated by the groupcode / areacode rules, or configuration | `quote()` |
| Low | SetupHelper.php:223, 230 | `group_code = "' . $group_code . '"'`, `id = ' . $row->id` | Validated home code; database id | `quote()` / `(int)` |
| Low | com_ra_setup/script.php:54-62, 83-84 | ALTER TABLE / information_schema by concatenation | `checkColumn()` is never called | Remove |

**Bug:** SetupHelper.php:225 wraps `$this->db->quote($group_code)` in another pair of quote marks, so the stored value includes the quotes (`'NS03'`).

### 3. getDbo and SidebarHelper

| Type | File:line |
|---|---|
| getDbo | com_ra_setup/script.php:90, 105 (`JFactory::getDbo`; also `JFactory::getConfig()` at :76) |
| getDbo | com_ra_setup/administrator/src/Controller/ReportsController.php:36 |
| getDbo | com_ra_setup/site/src/Helper/SetupHelper.php:22 |

No Sidebar use.

---

## ra-delivery

### 1. Database-updating tasks invoked by buildButton

None. The installer's `buildButton` calls (com_ra_delivery/script.php:165, 169, 174) open views.

Reachable by URL with no token:

| Task | Handler (file:line) | What it writes | Permission |
|---|---|---|---|
| `system.checkSchema` | com_ra_delivery/administrator/src/Controller/SystemController.php:53 | CREATE TABLE `ra_control`, ALTER `ra_api_sites` | `isSuperuser()` |
| `system.test` | SystemController.php:96 | ALTER `#__ra_logfile` | core.manage only |

Note that the com_ra_tools task `apisites.testDeliveryActivity` (see ra-tools above) runs this component's event polling, including blocking users on hard bounces, from a token-less GET link.

### 2. SQL injection risks

None found.

### 3. getDbo and SidebarHelper

| Type | File:line |
|---|---|
| getDbo | com_ra_delivery/site/src/Helper/SmtpHelper.php:50 |
| getDbo | com_ra_delivery/administrator/src/Controller/SystemController.php:48, 80 |
| Sidebar | com_ra_delivery/administrator/src/View/Deliveryevents/HtmlView.php:20, 57, 85 |
| Sidebar | com_ra_delivery/administrator/src/View/Reports/HtmlView.php:20, 53, 76 |

**Bugs:** `SystemController::logMessage` (:88) writes `$record_type` into the `ref` column. script.php:169-173 calls `buildButton($url, 'Dashboard', false, 'granite')`, but the local wrapper's signature is `(url, text, colour)`, so `false` is used as the colour.
