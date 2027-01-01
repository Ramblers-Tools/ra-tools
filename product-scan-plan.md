# Product scan: design and project plan

*RA Tools / RA Develop · Revision 14, 1 January 2027: RA Tools 4.7.15 reports how far RA SSO is set up in `meta.sso`, and RA Develop 2.6.0 shows it (section 3.2). Revision 13 (1 January 2027): Phase 5d built for RA Tools and RA Delivery in RA Develop 2.5.0: `ra_product_tasks`, `ra_site_tasks` (latest scan per organisation, not per scan), and four task categories in Exceptions; the "times_failed rising" rule is dropped (section 3.8.5). What remains of Phase 5d is task routines in RA MailMan, RA Events and RA Members. Revision 12 (1 January 2027): Phase 5d started: task routine and plugin names settled (decision 15); RA Develop 2.4.1 adds the extension type Plugin - Scheduled task and the task plugins' `ra_extensions` rows; RA Tools 4.7.14 reports the sites' scheduled tasks in `meta.tasks` when asked with `filter[tasks]` (section 3.8.5). Revision 11 (31 December 2026): Phase 0 is done and rollout has started; the overdue margin (decision 13) and the Exceptions e-mail (decision 14) are RA Develop options, built in 2.4.0; nothing is left open. Revision 10 (31 December 2026): the scan user is set up on existing sites from the Product scan token view, and the console command `ra_tools:scanuser` is being removed (section 3.3); RA Develop 2.3.0 writes the software catalogue (section 3.7). Revision 9 (31 December 2026): the scan runs daily at 23:30 (decision 5); RA Tweaks, RA Walks Notifier and Ramblers Walks stay private and out of scope (decision 12); products installed without their package settled (decision 11); text brought up to date with RA Develop 2.2.2 and RA Tools 4.7.12. Revision 8 (20 December 2026): new Phase 5, monitoring (section 3.8): the batch scan as a Joomla scheduled task, enabled state, discovery of unlisted extensions, an exceptions report, and checking the remote sites' batch jobs. Rollout and Hardening become Phases 6 and 7. Revision 7 (16 December 2026): product_id is the only link between a product and its extensions (section 3.1); the ra-tools inventory endpoint and scan user are built (sections 3.2 and 3.3); the public software catalogue, the report Extensions and versions and the API self-test (section 3.7)*

**Summary:** A Joomla scheduled task on ramblers.tools runs daily at 23:30 and sends each of the ~15 remote sites the list of extensions it tracks. The list comes from `ra_extensions` and covers active extensions of active products with a public repository. Each site replies with the version it has installed of each one, and the master replaces that site's rows in `ra_product_usage`. A product's version is the version of its package or, if it has none, of its single component. The remote side is one new read-only API endpoint in **ra-tools**, which every site already has. ra-tools also creates the API user the master needs. The master side is in **RA Develop**: one scan helper, run by Run now in the admin screens and by the scheduled task (section 3.8.1). Product usage is no longer edited by hand.

## Contents

1. [Decisions from review](#1-decisions-from-review)
2. [What already exists](#2-what-already-exists)
3. [Design](#3-design)
4. [Data model](#4-data-model)
5. [Security](#5-security)
6. [Plan](#6-plan)
7. [Prerequisites](#7-prerequisites-issues-found-in-the-current-code)
8. [Still open](#8-still-open)

## 1. Decisions from review

| # | Question | Decision | Effect on the design |
|---|---|---|---|
| 1 | Should the master pull, or should the sites push? | **The master pulls.** | ramblers.tools runs one cron job that calls each site. No remote site holds a credential for ramblers.tools, and no remote cron jobs are needed. |
| 2 | How is a site identified? | **Trust the ra-tools `default_group`.** It is 2 characters for an Area or 4 for a Group, and either way it must exist in `ra_organisations`. | `ra_api_sites` gets no new column. A scan that reports a code missing from `ra_organisations` fails with the status `unknown_organisation`, and nothing is written. |
| 3 | What happens to manual rows? | **A successful scan replaces them.** Manual updating will be deprecated. | The scan is authoritative for the products in scope. A site's rows for those products become exactly what it reported. History is kept in the scan log. The manual edit screens have been removed, and Product usage is a read-only report. |
| 4 | What should sites report? | **Every extension of each product.** | The extensions are the active rows in `ra_extensions` for the product. The master sends the list, so ra-tools doesn't need a list of its own. |
| 5 | How often should scans run? | **Daily at 23:30.** | The Product scan scheduled task runs at 23:30 each day (section 3.8.1). The time is set in the task, so it can change without code changes. |
| 6 | Who creates the API user on each site? | **Created automatically** when ra-tools is installed. On existing sites, a super user sets it up from the RA Tools admin view Product scan token. | ra-tools gets an install step, and the Product scan token view, which sets up the API user, shows the token to copy to the master, issues a new token and tests the API. |
| 7 | Where does ra-develop live? | **`Ramblers-Tools/ra-develop`.** | Access is now set up, through the CharlieBigley-Tools account and the `github-tools` SSH alias. The product scan work is merged into its `beta` branch. |
| 8 | Which products are scanned? | **Only active, public products:** `ra_products.state = 1` and `public_repo = 1`, and within those, extensions with `ra_extensions.state = 1`. | The scan list is a single query on the master. Products that are inactive or private are never requested, and their usage rows are left alone. Every product in scope has a public repository, so its latest release can be read from GitHub without logging in. |
| 9 | What happens to usage rows for a product that drops out of scope? | **Ignore them.** They can be deleted by hand if necessary. | The scan never reads, updates or deletes rows for out-of-scope products. The matrix only shows in-scope products, so those rows stay out of view. |
| 10 | How is a product's version found? | **Every product is either a single component or has a package.** This replaces the earlier 0.0.1 fallback, which is no longer needed. | Each product has one *main extension*: its package, or its component if it has no package. The product's version is the main extension's version, and the product counts as installed on a site only if its main extension is installed (but see decision 11). |
| 11 | What if a product's component is installed but its package isn't? | **Count the product as installed, at the component's version, and mark it.** Older sites installed components on their own, before packages existed. | Done in RA Develop 2.1.0: `ra_product_usage.without_package` is set, Product usage shows the version with *, and the Exceptions report lists it. The report Extensions and versions in RA Tools does the same. |
| 12 | Are RA Tweaks, RA Walks Notifier and Ramblers Walks in scope? | **No: all three stay private and out of scope.** Ramblers Walks has been on hold for months. If it restarts, its repository moves from CharlieBigley to Ramblers-Tools, and it can then be added as a product. | RA Tweaks and RA Walks Notifier keep `public_repo = 0`, so they are never scanned and aren't in the catalogue. Ramblers Walks has no `ra_products` row. Nothing changes in the code. On a site that has Ramblers Walks installed, discovery (section 3.8.3) still finds `com_ra_walks`, so the Exceptions report lists it as not in the catalogue. (Neither RA Tweaks, a single system plugin, nor RA Walks Notifier, a desktop app, would fit decision 10 if they were brought into scope later.) |
| 13 | How late may a site be before it is flagged? | **48 hours, set in the RA Develop options (Overdue margin).** With a daily scan, that allows one missed run. | Built in RA Develop 2.4.0. A site with no successful scan for longer is Not scanned in the Exceptions report, and greyed in Product usage (this was a fixed 7 days). Phase 5d will use the same margin for the remote sites' tasks. |
| 14 | Should the scan e-mail the Exceptions report? | **Yes: after each scheduled scan, to support@ramblers.tools, set in the RA Develop options (Exceptions e-mail).** | Built in RA Develop 2.4.0 (`ExceptionsMailer`). Sent only when the report has something in it; an empty address sends nothing; Run now never sends it. The task log says whether it was sent, and a failure to send doesn't fail the task. |
| 15 | How are scheduled task routines and their plugins named? | **Routine id `<product prefix>.<action>`, the same as the console command it replaces (`ra_tools.walksnotify`, `ra_delivery.pollactivity`). One task plugin per product, preferably `plg_task_<prefix>`; a product may have more.** | RA Tools keeps its second plugin, `plg_task_ra_housekeeping`, whose routine became `ra_tools.housekeeping` in 4.7.13. RA Develop 2.4.1 adds the type Plugin - Scheduled task (plugin, folder task) and `ra_extensions` rows for the four task plugins so far: RA Tools (2), RA Delivery and RA Develop. The prefix is what the master sends in `filter[tasks]` (section 3.8.5). |

## 2. What already exists

This is what existed when the design started: ra-tools, ra-events and ra-develop as of 13 and 14 December 2026 (ra-develop 2.0.5). It's kept as a record. Where a gap has since been closed, the Gap column says where.

| Asset | Where | What it gives us | Gap |
|---|---|---|---|
| `ra_products` | com_ra_develop install SQL | Product name, GitHub repository name, `state`, and **`public_repo`** (defaults to 1). | None. `public_repo` was added in 2.0.4, and `script.php` adds it to existing installations. |
| `ra_extensions` | com_ra_develop install SQL | One row per Joomla extension, with `name` (the Joomla element), `product_id`, `extension_type_id` and `state`. **This is the master list for the scan.** | Every seed row has `product_id = 1`. There are no package rows, and no plugin rows apart from the types. *Fixed in RA Develop 2.1.0.* |
| `ra_extension_types` | com_ra_develop install SQL | Component, Module, Plugin - cli, Plugin - system. | No Package type. No mapping to Joomla's `type` and plugin `folder`, which the scan needs to match `#__extensions` exactly. *Fixed in RA Develop 2.1.0*, which also adds Library and Template. |
| `ra_product_usage` | com_ra_develop install SQL | One row per product and organisation code, with a unique key on the pair. `organisation_code` is CHAR(4), which fits both Area and Group codes. | No version and no last-seen date. *Fixed in RA Develop 2.1.0.* |
| `ra_organisations` | com_ra_tools | The list of valid Area and Group codes. | None. It's used to validate reported codes. |
| `ra_api_sites` | com_ra_tools | URL, token and `sub_system` for each remote site. The calling site holds the keys. | None for this design. |
| ra-tools `default_group` option | com_ra_tools config.xml | Each site's own code. | The option is required but **defaults to `NS03`**, so a site that never set it reports NS03. The master's duplicate-code check catches this. |
| `JsonHelper::getRemoteData` | ra-tools site helpers | An authenticated GET with `X-Joomla-Token`. Decodes JSON:API and reports 401 and other errors clearly. | Timeouts are fixed at 5 minutes, `meta` is thrown away, and `$site_id` is concatenated into the SQL. *Not used by the scanner* (section 3.5). |
| `ra_events:eventscopy` | ra-events, plg_ra_eventscli | A console command that cron runs on the master. It loops over `ra_api_sites` filtered by `sub_system` and logs as it goes. | None. It was the model for the scanner, which became a scheduled task instead (section 3.8.1). |
| `ra_tools:housekeeping` | ra-tools, plg_cli_ra_houskeeping | An existing ra-tools console plugin. | It hosted `ra_tools:scanuser` (RA Tools 4.6.3), which is being removed (section 3.3). The `ra_tools:housekeeping` command itself is retired, replaced by the scheduled task below. |
| `ra_tools.housekeeping` | ra-tools, `plg_task_ra_housekeeping` | The scheduled task replacing the retired `ra_tools:housekeeping` console command. Its routine id was `ra_housekeeping.housekeeping` until RA Tools 4.7.13; it starts with `ra_tools.` so that Phase 5d can tell it belongs to RA Tools. | None for product-scan cleanup. |
| Webservices plugins | plg_webservices_ra_tools, plg_ra_events | Examples of registering routes in `onBeforeApiRoute`, both public and token-protected. | No inventory route yet. *Added in RA Tools 4.6.3.* |
| `DevelopHelper::getLatest` | com_ra_develop site helper | The latest GitHub release for each repository. | Requests are unauthenticated, limited to 60 an hour. That's enough for the products in scope, because they are all public. |
| `ProductusageModel` | com_ra_develop admin | A matrix of organisations against products, showing Y for each product in use. | The repository list is hard-coded (7 repositories) rather than read from `ra_products`. *Fixed in RA Develop 2.1.0.* |

## 3. Design

```mermaid
flowchart LR
  subgraph M["ramblers.tools (master)"]
    cron["scheduled task, daily 23:30<br/>or Run now"] -- runs --> scan["ProductScanHelper<br/>loops over sites"]
    cfg["ra_extensions + ra_products<br/>active, public only"] -- "builds list" --> scan
    org["ra_api_sites · ra_organisations"] -- "reads, validates" --> scan
    scan -- "replaces in-scope rows" --> usage["ra_product_usage<br/>+ ra_product_usage_extensions<br/>+ ra_unlisted_extensions"]
    scan -- logs --> log["ra_product_scans<br/>status + inventory JSON"]
  end
  subgraph R["Each remote site (×15)"]
    auth["API user 'ramblers.tools scan'<br/>created by ra-tools"] -- authenticates --> ep["GET v1/ra_tools/inventory<br/>plg_webservices_ra_tools"]
    ext["#__extensions<br/>manifest_cache → version"] -- reads --> ep
    opt["ra-tools default_group"] -- reads --> ep
  end
  scan == "HTTPS GET + token + extension list" ==> ep
  ep == "JSON: versions of listed and discovered extensions" ==> scan
```

*Only the two thick arrows cross between sites. Every write happens on ramblers.tools, and the remote side is read-only.*

### 3.1 The scan list, on the master

The list of extensions to ask about comes from one query:

```sql
SELECT e.id, e.name AS element, t.joomla_type, t.folder, p.id AS product_id, p.name AS product
FROM #__ra_extensions e
JOIN #__ra_products p        ON p.id = e.product_id
JOIN #__ra_extension_types t ON t.id = e.extension_type_id
WHERE e.state = 1 AND p.state = 1 AND p.public_repo = 1
```

**`product_id` is the only link between a product and its extensions.** Every extension the product owns has a row in `ra_extensions` with that `product_id`, whether or not it is installed through a package. A package is just another of those rows, with the type Package. There is no `package_id` column, and nothing records which extensions a package contains: the scan doesn't need to know.

The package row is there for one reason: it gives the product's version. A component's version is not the release version (when only the package changes, the package moves on, to 4.6.1 say, while the component stays at 4.6.0), and plugins and modules have numbers of their own. The package version is the one that matches the GitHub release.

So each product has one **main extension**, which supplies its version and decides whether it counts as installed on a site: its package if it has one, otherwise its single component (decision 10). When the master builds the list, it checks that every product has exactly one main extension: one package row, or no package and exactly one component row. A product that breaks this rule is left out of the scan and logged as `product_misconfigured`, so a data entry mistake can't produce a wrong version.

Setting a product to unpublished, or `public_repo = 0`, takes it out of the scan. Adding an extension to a product means adding a row to `ra_extensions`. No code changes are needed, on the master or on the sites.

`joomla_type` and `folder` are new columns on `ra_extension_types` (section 4). For example, "Plugin - cli" maps to type `plugin`, folder `console`. They're needed because plugin elements aren't unique on their own: `ra_events` could be a webservices plugin or a console plugin.

### 3.2 Remote endpoint, in ra-tools

ra-tools gets a new token-protected route, `GET /api/index.php/v1/ra_tools/inventory`, registered in `plg_webservices_ra_tools` next to the existing `walks` and `clusters` routes. Behind it is `InventoryController` in `com_ra_tools/api`, built like the existing walks feed. The parsing, lookup and formatting are in `InventoryHelper` (site helpers), so that `tests/InventoryHelperTest.php` can check them without Joomla. The caller needs the RA Tools permission "Report installed extensions" (`ra_tools.inventory`).

The master passes the list in the request, using Joomla's filter convention, for example (wrapped here for readability; it is one line):

```
/api/index.php/v1/ra_tools/inventory
    ?filter[extensions]=package:pkg_ra_events,component:com_ra_events,
                        plugin.webservices:ra_events
```

The model looks up exactly those entries in `#__extensions`, matching on type, folder and element. For each one it finds, it returns the element, type, folder, version (from `manifest_cache`) and enabled flag. Extensions in the list that aren't installed are left out of the response. Anything not in the list is never reported, so the master's scope rules also limit what a site reveals. The response also carries the site's identity in `meta`. The endpoint doesn't write anything, returns no personal data, and rejects lists longer than 200 entries.

Response (sample; the values are illustrative):

```json
{
  "data": [
    { "type": "extensions", "id": "package:pkg_ra_events",
      "attributes": { "element": "pkg_ra_events", "type": "package", "folder": null,
                      "version": "2.20.9", "enabled": 1 } },
    { "type": "extensions", "id": "component:com_ra_events",
      "attributes": { "element": "com_ra_events", "type": "component", "folder": null,
                      "version": "2.20.9", "enabled": 1 } },
    { "type": "extensions", "id": "plugin.webservices:ra_events",
      "attributes": { "element": "ra_events", "type": "plugin", "folder": "webservices",
                      "version": "1.0.2", "enabled": 1 } }
  ],
  "meta": {
    "organisation_code": "NS03",
    "website": "https://staffordshireramblers.org",
    "joomla_version": "5.2.4",
    "php_version": "8.2.26",
    "ra_tools_version": "4.5.3",
    "app_users": 12,
    "sso": {"installed": true, "started": true, "provider": true, "mapping": true, "enabled": true, "plugins": true},
    "requested": 3,
    "generated": "2026-12-14T02:30:05+00:00"
  }
}
```

**Discovery** (from RA Tools 4.7.11). With `filter[discover]=ra` the reply also lists every Ramblers extension installed that wasn't asked for, with `"discovered": true` and `"package"` (the Ramblers package it belongs to, or null). `meta.discovered` gives how many, and `meta.discover_truncated` whether the list stopped at 200. See section 3.8.3.

`app_users` (from RA Tools 4.7.10) is how many members use the Ramblers Tools app on the site: distinct, unblocked users with an app sign-in that isn't revoked and was used, or made, in the last 90 days. It is a count only. It is `null` if the site can't read it. RA Develop 2.1.1 stores it in `ra_product_scans.app_users` and shows it as the App column in Product usage.

`sso` (from RA Tools 4.7.15) is how far RA SSO is set up on the site, as yes or no answers only, never a setting's value. It is `{"installed": false}` without RA SSO, and `null` if the site can't read it. `started`: any setting is filled in. `provider`: the client ID, client secret, scope, and authorise and token endpoints are all filled in. `mapping`: the email and username attributes are both chosen, which RA SSO only allows after a successful Test Configuration. `enabled`: RA SSO's Enable SSO switch. `plugins`: its system and web services plugins are both enabled. RA Develop 2.6.0 turns these into one status, kept in `ra_product_scans.sso_status`: **Live** (provider, mapping, enabled and plugins), **Switched off** (set up, but the switch or a plugin is off), **Partly set up**, **Not set up** or **Not installed**; NULL, shown as Unknown, for an older RA Tools. Live means set up and switched on; it does not prove that a login works today.

### 3.3 API user, created by ra-tools

The endpoint is called with the token of a dedicated API user on each site.

- **New installations.** `com_ra_tools/script.php` creates, on install, a user group "RA API scan" with only API login and the ra-tools permission the endpoint checks. It also creates a blocked-for-site-login user "ramblers.tools scan" in that group and enables its Joomla API token. If the group or user already exists, the step does nothing.
- **Existing sites (rollout).** A super user opens RA Tools → Product scan token and uses "Set up the scan user". Doing it again is safe: it only sets up what is missing. The same view issues a new token on request, for rotation.
- **Getting the token to the master.** Joomla only shows a user's token in that user's own profile. So a small ra-tools admin view, "Product scan token", shows the token with a Copy button, for super users only. The administrator pastes it into the master's `ra_api_sites` row for that site, with `sub_system = 'RA Develop'` and `title` = the website's `default_group`.

The user creation, group, ACL and token code goes in one helper, used by both the install script and the Product scan token view.

*As built (4.6.3):* the helper is `ScanUserHelper` (administrator helpers). The group sits under Public, so its user can't log in to the site or the administrator; it gets `core.login.api` at site level and `ra_tools.inventory` on RA Tools. Joomla only accepts tokens from groups listed in the "User - Joomla API Token" plugin's allowed groups, which by default is Super Users only, so the helper adds the scan group to that list. The view warns if that plugin, "API Authentication - Token" or "Web Services - RA Tools" is disabled. `tests/ScanUserHelperSiteTest.php` checks all of this against a development site inside a rolled-back transaction.

*Revision 10:* 4.6.3 also added a console command, `ra_tools:scanuser`, to the housekeeping console plugin, with `--renew` and `--show-token`. It is being removed, because the Product scan token view does everything it did, and also tests the API. The view is the only way to set up the scan user on an existing site.

*Found in the first live test (NS03, 4.6.3):* Joomla 5.4.11 and later also refuse any API route that needs a token, with HTTP 403 "Access Denied", unless the user has "Access Web Services" (`core.api`) on the route's component. From the next release, the helper also gives the scan group `core.api` on RA Tools only, never site-wide: site-wide it would open the users and content APIs too. `access.xml` now lists the action, so it can be seen and set in the RA Tools permissions. Sites already set up need "Set up the scan user" once more after updating.

### 3.4 Scanner, in RA Develop on ramblers.tools

Built in RA Develop 2.1.0 as `ProductScanHelper`. It runs in three ways: Run now for one site or Scan all sites in the Product scans view, Run now on the master's API sites (RA Tools 4.7.9), and daily at 23:30 as the Product scan scheduled task (section 3.8.1). There is no console command: the scheduled task replaced the planned `ra_develop:productscan`.

1. Build the scan list with the query in section 3.1, and find each product's main extension. Leave out and log any product that breaks the main-extension rule. If the list is empty, log that and stop.
2. Load the sites from `ra_api_sites` where `sub_system = 'RA Develop'` and `state = 1`.
3. Call each site's inventory endpoint over HTTPS, with the scan list as the filter and discovery on (section 3.8.3). Each call has a 10-second connection limit and a 30-second overall limit, and replies over 1 MB are refused. Redirects are not followed, so the token can't be sent on to another host.
4. If the call fails, write a `ra_product_scans` row with its status (unreachable, 401, 404 meaning ra-tools hasn't been updated yet, or a bad response). Leave the usage rows alone, so the last known versions survive with their `last_seen` date.
5. If it succeeds, read `meta.organisation_code` and check that it exists in `ra_organisations`. If it doesn't, log `unknown_organisation` and stop processing this site. If another site reported the same code in this run, log `duplicate_organisation` and stop processing this site. (This is how an unset `default_group` of `NS03` gets caught.)
6. Ignore any entry in the response that wasn't in the scan list, apart from discovered extensions, which are kept in `ra_unlisted_extensions` (section 3.8.3).
7. In one transaction, **replace** the organisation's rows for the products in scope. For each in-scope product, delete its `ra_product_usage` and `ra_product_usage_extensions` rows. Then, if the site reported the product's main extension, insert one usage row with the main extension's version, the component's enabled flag (section 3.8.2) and `last_seen` = now, plus one detail row per reported extension, linked by `extension_id`. If the package wasn't reported but the component was, record the component's version and set `without_package` (decision 11). If neither was reported, the product isn't installed on that site and no rows are written; any of its other extensions that the site did report can still be seen in the scan log. Rows for out-of-scope products are not touched (decision 9); they can be deleted by hand if necessary.
8. Store the raw inventory JSON in the scan log row, so earlier states can still be seen after a replace.
9. Return a summary. Run now shows it on screen. The scheduled task reports a failure if any site failed, which shows in System → Scheduled Tasks and in the Product scans view.

### 3.5 JsonHelper: not needed

The plan was to extend ra-tools `JsonHelper::getRemoteData` for the scanner, with a timeout argument, the whole document including `meta`, and `$site_id` bound as an integer. Instead, `ProductScanHelper` makes its own request (step 3 of section 3.4), so `JsonHelper` was not changed. Its 5-minute timeout and the concatenated `$site_id` are still there for its other callers, and ra-develop still has its own copy with `postApiData`. Tidying them is no longer part of this project.

### 3.6 Admin screens, in RA Develop

- **Product usage matrix.** Built from the active, public products in `ra_products`. It shows the installed version instead of "Y", greyed when the site hasn't been scanned successfully for 7 days, with * for a component installed without its package, "off" for a disabled component, a count of other disabled extensions, and the App column (RA Develop 2.1.0 to 2.2.0). *Not built:* highlighting a version that's behind the latest release, which the Exceptions report and the Releases report (2.2.1) show instead, and clicking a cell to list that product's extensions on that site.
- **Scan log.** Built as the Product scans view (the latest scan for each site, with Run now and Scan all sites), the Scan history report and a Scan detail page per scan, which shows each extension asked for and what was found.
- **Manual editing is retired.** Done: Product usage is a read-only report and has no edit screens. The form `forms/productusage.xml` is no longer used and can be deleted.

### 3.7 Software catalogue, and the report Extensions and versions

Every site can see the complete list of software that ramblers.tools makes publicly available. The System Report "Extensions and versions", and the site menu item "Show software versions", list each product and its extensions. For each one they show whether it's installed, whether it's enabled, the version installed and the latest release. They replace the old report, which used a fixed list of 20 extensions.

**The catalogue.** It's a JSON file that RA Develop publishes on ramblers.tools, at `https://ramblers.tools/media/com_ra_develop/catalogue.json`. A site can read it from somewhere else by setting the RA Tools option "Software catalogue". The file holds the same products and extensions as the scan list in section 3.1, plus each product's latest GitHub release. It's a static file rather than an API, so RA Develop still has no API of its own (section 5). All its contents are public anyway.

```json
{"meta": {"format": 1, "generated": "2026-12-16T12:00:00Z", "source": "https://ramblers.tools"},
 "data": [{"type": "products", "id": "ra-tools",
           "attributes": {"name": "RA Tools", "repository": "ra-tools",
                          "url": "https://github.com/Ramblers-Tools/ra-tools",
                          "latest_version": "4.6.0", "latest_published": "2026-12-15",
                          "extensions": [{"id": "package:pkg_ra_tools", "name": "RA Tools package", "main": true},
                                         {"id": "plugin.webservices:ra_tools", "name": "Web Services - RA Tools"}]}}]}
```

- **Extension ids** are those of the inventory endpoint: `type[.folder]:element`. Each product has exactly one `main` extension.
- **Problems.** A product with a problem is left out and named in the report, so one bad entry doesn't hide the rest. Problems include no main extension, an id the endpoint would refuse, or a duplicate. A different `format` is refused as a whole.
- **Limit.** At most 200 extensions in all: the endpoint's limit.

*As built (4.6.3):*

- **Code.** `CatalogueHelper` (site helpers) reads and checks the catalogue, compares versions and builds the rows. `ExtensionsReport` renders the report.
- **Reading the catalogue.** A copy is cached for a day; "Read it again" fetches it at once. A site whose cache can't be written simply reads the catalogue each time. If the catalogue can't be read, the report says why and still lists the Ramblers extensions found on the site.
- **Below the products,** the report lists installed Ramblers extensions that the catalogue doesn't, such as private, retired or uncatalogued ones.
- **Shared code with the endpoint.** The extensions are looked up with `InventoryHelper::lookup`, the same code the endpoint uses. So the report shows what a scan of the site will record, and missing or wrong `ra_extensions` rows show up before any scan is run.
- **Products installed without their package.** A product whose package isn't installed, but whose component is, counts as installed at the component's version. The report marks it "Installed without its package". Older sites installed components on their own, before packages existed.
- **Version comparison.** It uses `version_compare` and ignores a leading "v" or "CVS: ". A version that can't be read isn't marked either way. A version newer than the latest release, such as a beta, is shown as "Newer than the latest release".
- **The first copy** of the catalogue is in ra-tools at `docs/catalogue.json`. It was written by hand from the package manifests and the GitHub releases, and covers the eight public products: RA Tools, Events, MailMan, Members, Delivery, Setup, SSO and Treasurer. From RA Develop 2.3.0 the catalogue is generated instead (below). The first copy stays in ra-tools as test data: `tests/CatalogueHelperTest.php` checks it, and RA Develop's `tests/CatalogueWriterTest.php` checks that RA Develop writes it again exactly from the same products and extensions.

**API self-test.** The Product scan token view has a "Test the API" button. It calls the site's own `GET /api/index.php/v1/ra_tools/inventory` with the scan user's token, exactly as ramblers.tools will. It asks about the extensions in the catalogue, or RA Tools' own if the catalogue can't be read, and checks the reply against the database.

- **Failures** are explained: no connection, 404 (route or web services plugin), 401 (token, plugins, allowed groups), 403 (permissions), a reply that isn't JSON:API, or an answer that doesn't match the database.
- **Purpose.** It proves each site's route, plugins, token and permission before the token is given to the master.
- **Caveat.** Some hosts don't let a site call itself, so a connection failure there is not conclusive. The message says so.
- **Code.** `ApiSelfTestHelper` (administrator helpers); `tests/ApiSelfTestHelperTest.php` checks how it reads each kind of reply.

**RA Develop's part (Phase 4, built in RA Develop 2.3.0).** Every scan, Run now or the scheduled task, writes the catalogue to `media/com_ra_develop/catalogue.json` after building the scan list and looking up the latest releases. It uses the same query, the main extensions it has already found, and the latest releases kept in `ra_products` (section 3.8.4), so the catalogue is as up to date as the scan.

- **Code.** `CatalogueWriter` (administrator helpers). Products are in order of name, each with its main extension first. An extension is shown by its new `ra_extensions.title`, or by its element if it has none. The titles were seeded from the hand-written catalogue.
- **Safety.** The file is written beside the old one and then renamed, so a site never reads half a catalogue. If no product is valid, nothing is written, so a data entry mistake can't empty every site's report.
- **Reporting.** Run now shows what was written, and the scheduled task logs it. A failure to write is a warning, and the scan goes on.
- **Adding a product or extension** now only needs a change to `ra_products` or `ra_extensions` on ramblers.tools. The next scan publishes it.

### 3.8 Monitoring (Phase 5)

Run now works. The next step is to run the scan unattended, and to watch three things on each remote site:

1. which `com_ra_*` components are installed, and whether each is enabled;
2. for every other extension (plugins, modules and so on), its version and whether it is enabled;
3. whether the site's batch jobs are actually running.

#### 3.8.1 The batch scan: a Joomla scheduled task

The daily scan becomes a **Joomla scheduled task** rather than a console command run directly from cron.

- A task plugin, `plg_task_ra_develop`, offers one routine, "Product scan", which calls `ProductScanHelper::run()`: the same code as Run now. It returns a failure status if any site failed.
- Joomla keeps the run history itself in `#__scheduler_tasks`: last run, next due, last exit code, times run and times failed. The task can also be run by hand from System → Scheduled Tasks.
- The schedule is set in the task, not in cron: daily at 23:30 (decision 5).
- ramblers.tools triggers due tasks with **one cron line**, for example every five minutes:
  ```
  */5 * * * * php /path/to/site/cli/joomla.php scheduler:run
  ```
  The "lazy scheduler", which runs tasks during visitors' page requests, is not used: it depends on traffic and a scan of every site can take several minutes.
- **Packaging.** RA Develop is a single component today. Adding the plugin means building `pkg_ra_develop` (component and task plugin), with the update server changed to the package.
- `scans.run` records who ran a scan in `created_by`. A scheduled run has no user, so it records 0, shown as "Scheduled".

#### 3.8.2 Enabled state

The enabled flag is already collected for every reported extension (`ra_product_usage_extensions.enabled`), but nothing shows it, and the product-level flag is misleading:

- `ra_product_usage.enabled` is taken from the product's main extension, which is usually its package. A package is effectively always enabled; what matters is the **component**. The product's enabled flag should come from its component (or, for a product with no component, its package).
- **Product usage** shows a disabled component clearly, for example a red "off" after the version, with a title explaining it.
- The extension detail view (Phase 4, still to do) shows each extension's version and enabled state for one site.

#### 3.8.3 Discovery: extensions not in the catalogue

The inventory only answers for the extensions the master asks about: the 35 in the catalogue. An installed `com_ra_*` component that isn't in the catalogue, or an extra plugin of a known product, is invisible.

- **ra-tools.** The inventory endpoint gets a discovery option, `filter[discover]=ra`. With it, the reply adds every installed extension that is either
  - a component named `com_ra_*` or a package named `pkg_ra_*`, or
  - part of one of those packages (Joomla's `#__extensions.package_id`).

  This catches plugins whose names don't follow a pattern, such as `ramblerswalks`. Still read only, still versions and enabled flags only. The 200-extension limit applies to the whole reply.
- **RA Develop.** The scanner asks for discovery. Reported extensions that match the catalogue are handled as now. A site that doesn't do discovery keeps the unlisted extensions recorded before. The rest are stored in a new table, `ra_unlisted_extensions`, replaced on each successful scan, and listed as "not in catalogue". Adding one to the catalogue (a row in `ra_extensions`) brings it into the normal scan.
- A site whose RA Tools predates discovery ignores the unknown filter and simply returns the normal reply.

#### 3.8.4 Exceptions report

A new report under RA Develop → Reports lists only what needs attention, site by site:

- a component or extension that is **disabled**;
- an extension of an installed product that is **missing**, for example a product's webservices plugin, without which its API fails;
- a version **behind the latest release**: the scan looks up each product's latest full GitHub release at most daily and keeps it in `ra_products`. Private repositories, and those with no full release yet, have no latest version and are never flagged;
- a component installed **without its package** (`without_package`);
- an extension **not in the catalogue** (section 3.8.3);
- a site whose last successful scan is **older than 7 days**;
- from section 3.8.5: a batch task that is **overdue, failing, disabled or missing**.

After each scheduled scan the report is e-mailed, when it has something in it, to the address in the RA Develop options (decision 14).

#### 3.8.5 The remote sites' batch jobs

**Today this can't be monitored.** The remote sites run console commands from cron: `ra_tools:walksnotify`, `ra_mailman:sendemails`, `ra_mailman:renewals`, `ra_events:sendemails`, `ra_events:eventscopy`, `ra_members:loadusers`, `ramblerswalks:walksload`, `ramblerswalks:walkslist` and `ra_delivery:pollactivity`. Joomla records nothing about a console command run from cron. Only `loadusers`, `eventscopy` and `walksload` write to `ra_logfile`; the RA Tools housekeeping command is being replaced by a scheduled task.

**As Joomla scheduled tasks it can.** `#__scheduler_tasks` holds, for each task: its routine (`type`), title, state (enabled, disabled or trashed), `last_execution`, `next_execution`, `last_exit_code`, `times_executed` and `times_failed`.

- **Each product** adds a task routine to its existing console plugin (or a new task plugin) that calls the same code as its console command. Console commands stay while sites move over, except where a command is explicitly retired; RA Tools housekeeping is replaced by its scheduled task.
- **Each site** then replaces its separate cron lines with the single `scheduler:run` line and creates the tasks with their schedules.
- **ra-tools inventory** adds `meta.tasks` (*done in RA Tools 4.7.14*) when the master sends `filter[tasks]`, a list of routine prefixes such as `ra_tools,ra_delivery` (at most 20; a bad list gets 400). For each task whose routine starts with one of them and a dot, in id order and at most 200: `id`, `routine`, `title`, `state` (1 enabled, 0 disabled, -2 trashed), `last_execution`, `next_execution` and `locked` (UTC, ISO 8601, or null), `last_exit_code` (null if never run), `times_executed` and `times_failed`. Never the task's parameters or note, and nothing about members. `meta.tasks_truncated` says if the list was cut short; `meta.tasks` is null if the tasks can't be read. `meta.lazy_scheduler` says whether the lazy scheduler is on. A site on an older RA Tools ignores `filter[tasks]`, so its reply has no `meta.tasks`: the master treats that as unknown, not missing.
- **RA Develop** (*done in 2.5.0*) asks each site with the prefixes of the routines in a new table, `ra_product_tasks` (`product_id`, `routine`, `title`, `required`), and keeps what the site reported in `ra_site_tasks`, replaced on each successful scan like `ra_unlisted_extensions`; the scan log records `tasks_reported` and `lazy_scheduler`. The Exceptions report (and its e-mail) flags:
  - **Task overdue:** an enabled task whose `next_execution` is more than the overdue margin (decision 13) before the scan, or that has been locked (running) for longer than that. If every task on a site is overdue, the site's cron line isn't running at all; if the site uses the lazy scheduler, the text says so;
  - **Task failing:** an enabled task whose `last_exit_code` is not 0 (OK) or 123 (Will resume). The earlier idea of also flagging `times_failed` rising between scans is dropped: with daily tasks and a daily scan, a failure that has since recovered adds little;
  - **Task disabled / Task missing:** a `required` routine of a product installed on the site has no enabled task (disabled if one exists, missing if none, or only a trashed one).
  - A site on RA Tools before 4.7.14 reports no tasks: they are unknown, not missing, so nothing is flagged.
  - Seeded routines: `ra_tools.housekeeping` (required), `ra_tools.walksnotify`, `ra_delivery.pollactivity` and `ra_develop.productscan` (optional: checked for failing and overdue if a site has the task, never missing). There is no screen for `ra_product_tasks` yet; rows are added with SQL (RA Develop README).
- A long job started by cron still runs in PHP's CLI, so jobs like `sendemails` keep their current time limits. Sites must use the cron trigger, not the lazy scheduler; the rollout notes say so.
- Until a product has a task routine, its jobs remain unmonitored. As an interim, its console command could write a "last run" row to `ra_logfile`, and the inventory could report the latest per command, but this is not worth doing for products about to move.

## 4. Data model

| Table | Repository | Change | Purpose |
|---|---|---|---|
| `ra_products` | ra-develop | `public_repo` TINYINT(1), default 1. Done in 2.0.4, for new and existing installations. `latest_version`, `latest_published`, `latest_checked` (2.2.0). | Together with `state`, decides which products are scanned. Holds each product's latest full GitHub release. |
| `ra_extensions` | ra-develop | Seed data corrected in 2.1.0 from `docs/catalogue.json`: each row's `product_id` points at the right product, and packages are added. Each in-scope product has one package row, or a single component row. `title` VARCHAR(100) added in 2.3.0. | The master list of extensions to scan. `name` is the Joomla element; `title` is the name the catalogue shows. |
| `ra_extension_types` | ra-develop | Add `joomla_type` VARCHAR(20) and `folder` VARCHAR(50). Add a 'Package' row. Done in 2.1.0, with Library and Template rows too. | Maps each type to Joomla's `#__extensions.type` and `folder`, so remote lookups are exact. |
| `ra_product_usage` | ra-develop | Add `installed_version` VARCHAR(20), `enabled` TINYINT, `last_seen` DATETIME, `api_site_id` INT, and `without_package` (decision 11). Done in 2.1.0. | One row per product per organisation, with the version of the product's main extension. Rows for in-scope products are rewritten by each successful scan. |
| `ra_product_usage_extensions` (**new**) | ra-develop | `id`, `usage_id`, `extension_id` (→ `ra_extensions.id`), `version`, `enabled` | Every scanned extension of that product on that site. |
| `ra_product_scans` (**new**) | ra-develop | `id`, `api_site_id`, `organisation_code`, `started`, `http_code`, `status`, `extensions_requested`, `requested` (the ids asked for, 2.2.0), `extensions_found`, `joomla_version`, `php_version`, `app_users`, `message`, `inventory` (JSON) | One row per site per run. Shows when each site was last reached, why a scan failed, and what it reported. Listed in RA Develop's Scan history report (2.2.0), with a Scan detail page per scan that shows each extension asked for as OK, disabled, missing, package not installed, left over or not installed. The `ra_tools.housekeeping` scheduled task deletes rows older than 90 days. |
| `ra_unlisted_extensions` (**new**, Phase 5) | ra-develop | `id`, `organisation_code`, `api_site_id`, `type`, `folder`, `element`, `version`, `enabled`, `package_element`, `last_seen` | Extensions a site reported through discovery that aren't in the catalogue (section 3.8.3). Replaced on each successful scan. |
| `ra_product_tasks` (**new**, Phase 5, 2.5.0) | ra-develop | `id`, `product_id`, `routine`, `title`, `required` TINYINT | The scheduled-task routines each product provides, and whether a site with the product must have one enabled (section 3.8.5). |
| `ra_site_tasks` (**new**, Phase 5, 2.5.0) | ra-develop | `id`, `organisation_code`, `api_site_id`, `task_id`, `routine`, `title`, `state`, `last_execution`, `next_execution`, `last_exit_code`, `times_executed`, `times_failed`, `locked`, `last_seen` | The RA scheduled tasks each site reported in its latest successful scan (section 3.8.5). Replaced on each successful scan. |
| `ra_product_scans` | ra-develop | `tasks_reported` INT and `lazy_scheduler` TINYINT added in 2.5.0 (NULL when the site reported no tasks). `sso_status` VARCHAR(20) added in 2.6.0 (NULL when the site didn't report it). | The scan log. |
| `ra_api_sites` | ra-tools | No schema change. New `sub_system` value 'RA Develop'. | One row per remote site, holding the token for that site's scan user. |

Every schema change goes in a new update file in `sql/updates`, named for the com_ra_develop version that brings it. The manifest is at 2.2.2, and the latest update file is `2.2.0.sql`, so the next is 2.2.3 or later. Existing installations, including ramblers.tools, only receive new columns and tables through these files.

## 5. Security

- Each site has its own **dedicated API user**, which ra-tools creates (section 3.3). Its group has only API login and the permission the endpoint checks, and it can't log in to the site. If one site's token leaks, the exposure is the versions of the listed extensions on that site.
- The endpoint is **not public**. It uses Joomla's API Authentication – Token plugin, which ra-events already relies on. It only reads, it only reports extensions it is asked about, and the response holds no personal data.
- Only super users can see the "Product scan token" view. The same view can issue a new token to rotate it.
- Calls use HTTPS only, and certificate verification stays on.
- The scanner rejects codes missing from `ra_organisations` and codes reported by two sites, so one site can't overwrite another site's rows.
- RA Develop no longer ships an API or a web services plugin; both were removed in 2.0.5, together with the builds API that skipped authentication. The ra-tools inventory endpoint is the only API this design adds.

## 6. Plan

ra-tools has to be released and installed on each site before that site can be scanned. **Status at revision 13:** Phases 0 to 4 are done, and so is Phase 5 apart from the task routines of RA MailMan, RA Events and RA Members (5d). Rollout has started, and the scheduled task on ramblers.tools is being monitored. Left to do: those task routines, the rest of rollout, and hardening.

| Phase | Repository | Work | Size | Needs |
|---|---|---|---|---|
| 0 · Prerequisites | ra-develop | *Done in 2.0.4:* the `public_repo` column with its update path, and the seed corrections for RA Setup and ra-tweaks. *Done in 2.1.0:* `product_id` corrected on the `ra_extensions` rows, and `ProductusageModel` reads its list from `ra_products`. *Done:* `public_repo = 0` is set for the private repositories on ramblers.tools, including RA Tweaks and RA Walks Notifier (decision 12). | S | None |
| 1 · Data model | ra-develop | Add the SQL update file covering `public_repo`, the `ra_extension_types` mapping columns, the Package type, the usage columns, `ra_product_usage_extensions` and `ra_product_scans`. Fill in `ra_extensions` for every in-scope product, including packages and plugins, so that each has one package or a single component. Update the Table and Form classes. *Done in 2.1.0* (`sql/updates/2.1.0.sql`): the extension rows come from `docs/catalogue.json`, existing rows are moved to the right product, and rows named `plg_...` (never a real element) are unpublished. Also adds `ra_product_usage.without_package`. | S | 0 |
| 2 · Remote endpoint | ra-tools | Build `InventoryController`, `InventoryModel`, the JSON:API view and the route. Filter by the requested list. Add the ACL check and tests. *Done in RA Tools 4.6.3*; discovery added in 4.7.11. The JsonHelper changes were not needed (section 3.5). | M | None |
| 3 · Scan user | ra-tools | Write the shared helper that creates the group, user and token. Call it from the `script.php` install step. Add the "Product scan token" admin view. (A console command, `ra_tools:scanuser`, was built too and is being removed: section 3.3.) *Added:* the report Extensions and versions from the software catalogue, and the API self-test (section 3.7). Release Phases 2 and 3 together in `pkg_ra_tools`. *Done in RA Tools 4.6.3.* | M | None |
| 4 · Scanner and screens | ra-develop | Build the console plugin and `ra_develop:productscan`: scan list query with the main-extension check, validation, replacing in-scope rows, scan log, `--site` option and exit codes. Write the software catalogue (section 3.7) on each run. Show versions in the matrix, add the extension detail and scan log views, and retire manual editing. *Done in RA Develop 2.1.0:* `ProductScanHelper` (scan list with the main-extension check, validation, replacing in-scope rows, scan log), the Product scans view with Run now and Scan all sites, versions in the matrix, and Joomla type and folder on Extension types; RA Tools 4.7.9 adds Run now to API sites. *Since done:* manual editing is retired (section 3.6), and the Scan detail page (2.2.0) lists each scan's extensions. *Done in RA Develop 2.3.0:* writing the catalogue (section 3.7). *Optional:* if the Scan detail page isn't enough, a per-site, per-product extension view from the matrix. The batch run moves to Phase 5, as a scheduled task instead of `ra_develop:productscan`. *RA Develop 2.1.1 / RA Tools 4.7.10:* the App column (members using the Ramblers Tools app). | M–L | 1, 2 |
| 5 · Monitoring | ra-develop, ra-tools, each product | Section 3.8, in this order. **a.** Build `pkg_ra_develop` with `plg_task_ra_develop` and its Product scan routine; one `scheduler:run` cron line on ramblers.tools (3.8.1). **b.** Take the product's enabled flag from its component, and show disabled components and extensions (3.8.2). **c.** Discovery in the inventory (ra-tools) and `ra_unlisted_extensions` (ra-develop) (3.8.3), then the exceptions report (3.8.4). **d.** Task routines product by product, RA Tools first, then RA MailMan, RA Events, RA Members and RA Delivery (Ramblers Walks only if it restarts, decision 12); `meta.tasks` in the inventory, `ra_product_tasks` and `ra_site_tasks`, and the overdue / failing flags (3.8.5). a and b need only RA Develop; c and d need RA Tools releases on each site. *Done in RA Develop 2.2.0:* a: `pkg_ra_develop` with `plg_task_ra_develop` (routine `ra_develop.productscan`), the GitHub workflows build the package, and Product scans shows the scheduled task's last and next runs; b: the product's enabled flag comes from its component, and Product usage marks a disabled component "off" and counts disabled extensions. *c done in RA Tools 4.7.11 and RA Develop 2.2.0:* discovery, `ra_unlisted_extensions`, each product's latest GitHub release kept in `ra_products` (`latest_version`, `latest_published`, `latest_checked`), and the Exceptions report under Reports. *d done for RA Tools (4.7.13, 4.7.14) and RA Develop 2.5.0:* routine naming (decision 15), `meta.tasks` in the inventory, `ra_product_tasks`, `ra_site_tasks`, and the task categories in Exceptions; RA MailMan, RA Events and RA Members still need task routines, each then gets rows in `ra_product_tasks`. | a S, b S, c M, d M plus S per product | 4 |
| 6 · Rollout | Sites | *Started 31 December 2026.* Install RA Develop 2.4.0 on ramblers.tools and run a scan, so that the catalogue is published. Check the RA Develop options Overdue margin and Exceptions e-mail, and that ramblers.tools can send e-mail (Global Configuration → Server → Mail). Pilot on ramblers.tools itself and two remote sites. Then for each site: update ra-tools, use "Set up the scan user" in RA Tools → Product scan token (new installations get the user automatically), check `default_group`, use "Test the API", and paste the token into the master's `ra_api_sites`. A site on a subdomain, such as test.ramblers.tools, needs its own valid HTTPS certificate. Add the `scheduler:run` cron line on ramblers.tools and create the Product scan task, daily at 23:30 (Phase 5a, decision 5). As products gain task routines (Phase 5d), each site replaces its cron lines with one `scheduler:run` line and creates its tasks. | S per site | 2, 3, 4 |
| 7 · Hardening | ra-develop | Document operation, token rotation, how to add a product to the scan, and how to add a product's task routines to the monitoring. | S | 4, 5 |

*S is a day or two, M is roughly a week. These are rough sizes for review, not commitments.*

**Done means:**

- Every active site in `ra_api_sites` has a successful scan within the agreed schedule, or a known reason in the scan log.
- The usage matrix shows the installed version of every active, public product on every site, with each product's extensions available as detail. It highlights anything behind the latest release.
- Adding or removing a product or extension from the scan only needs a change to `ra_products` or `ra_extensions`.
- `ra_product_usage` is no longer edited by hand for products in scope.
- No remote site holds a credential for ramblers.tools.
- The scan runs unattended as a scheduled task, and its history is visible in Joomla.
- For each site, the exceptions report shows disabled, missing, outdated and unlisted extensions, and RA batch tasks that are overdue, failing, disabled or missing.

## 7. Prerequisites: issues found in the current code

*Revision 9: the `public_repo` default, the `ra_extensions` seed rows and the hard-coded list in `ProductusageModel` are no longer listed; the last two were fixed in RA Develop 2.1.0. The items below are still true on `beta`.*

- **`default_group` defaults to `NS03`.** A site that never set it reports Staffordshire's code. The duplicate check in step 5 catches this, but checking the option should also be part of each site's rollout.
  *Where: ra-tools com_ra_tools/administrator/config.xml*
- **An ra-tools update script would fail.** `updates/2.4.sql` defines `sub_system` twice and has no `title` column. Any site that got `ra_api_sites` through that update path would hit an error. With the pull design, only the master's copy matters, so check that copy.
  *Where: ra-tools com_ra_tools/administrator/sql/updates/2.4.sql*

## 8. Still open

Nothing is open. Settled in revision 12: task routine and plugin names (decision 15). Settled in revision 9: scan frequency (decision 5), products installed without their package (decision 11), and RA Tweaks, RA Walks Notifier and Ramblers Walks, which stay out of scope (decision 12). Settled in revision 11: the overdue margin (decision 13) and the Exceptions e-mail (decision 14).

---

*Revision 9 is based on ra-tools `beta` at 1f1d56c (4.7.12) and ra-develop `beta` at 4c18d7e (2.2.2), as of 31 December 2026. Section 2 records ra-tools, ra-events and ra-develop as of 13 and 14 December 2026.*
