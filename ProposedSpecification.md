# Product scan: design and project plan
**Objective**
Keep an up-to-date record in https:ramblers.tools of all the sites using software from Ramblers-Tools, the list of products and Extensions they have installed and enabled, and the version of each extension.

**Summary:** A nightly cron job on ramblers.tools sends each of the ~15 remote sites the list of extensions it tracks. The list comes from `ra_extensions` and covers active extensions of active products with a public repository. Each site replies with the version it has installed of each one, and the master replaces that site's rows in `ra_product_usage`. A product's version is the version of its package or, if it has none, of its single component. The remote side is one new read-only API endpoint in **ra-tools**, which every site already has. ra-tools also creates the API user the master needs. The master side is a console command in **RA Develop**, built the same way as `ra_events:eventscopy`. Manual editing of product usage will be deprecated.

## Contents

3. [Design](#3-design)
4. [Data model](#4-data-model)
5. [Security](#5-security)
6. [Plan](#6-plan)
7. [Prerequisites](#7-prerequisites-issues-found-in-the-current-code)
8. [Still open](#8-still-open)

## 3. Design

```mermaid
flowchart LR
  subgraph M["ramblers.tools (master)"]
    cron["cron, schedule tbc"] -- runs --> scan["ra_develop:productscan<br/>console command, loops over sites"]
    cfg["ra_extensions + ra_products<br/>active, public only"] -- "builds list" --> scan
    org["ra_api_sites · ra_organisations"] -- "reads, validates" --> scan
    scan -- "replaces in-scope rows" --> usage["ra_product_usage<br/>+ ra_product_usage_extensions"]
    scan -- logs --> log["ra_product_scans<br/>status + inventory JSON"]
  end
  subgraph R["Each remote site (×15)"]
    auth["API user 'ramblers.tools scan'<br/>created by ra-tools"] -- authenticates --> ep["GET v1/ra_tools/inventory<br/>new · plg_webservices_ra_tools"]
    ext["#__extensions<br/>manifest_cache → version"] -- reads --> ep
    opt["ra-tools default_group"] -- reads --> ep
  end
  scan == "HTTPS GET + token + extension list" ==> ep
  ep == "JSON: versions of listed extensions" ==> scan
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

So each product has one **main extension**, which supplies its version and decides whether it counts as installed on a site: its package if it has one, otherwise its single component. When the master builds the list, it checks that every product has exactly one main extension: one package row, or no package and exactly one component row. A product that breaks this rule is left out of the scan and logged as `product_misconfigured`, so a data entry mistake can't produce a wrong version.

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
    "requested": 3,
    "generated": "2026-12-14T02:30:05+00:00"
  }
}
```

### 3.3 API user, created by ra-tools

The endpoint is called with the token of a dedicated API user on each site.

- **New installations.** `com_ra_tools/script.php` creates, on install, a user group "RA API scan" with only API login and the ra-tools permission the endpoint checks. It also creates a blocked-for-site-login user "ramblers.tools scan" in that group and enables its Joomla API token. If the group or user already exists, the step does nothing.
- **Existing sites (rollout).** The same logic runs as a console command, `ra_tools:scanuser`, in the existing ra-tools console plugin. Re-running it is safe. It can also issue a new token on request, for rotation.
- **Getting the token to the master.** Joomla only shows a user's token in that user's own profile. So a small ra-tools admin view, "Product scan token", shows the token with a Copy button, for super users only. The administrator pastes it into the master's `ra_api_sites` row for that site, with `sub_system = 'RA Develop'` and `title` = the website's `default_group`.

The user creation, group, ACL and token code goes in one helper, used by both the install script and the console command.

### 3.4 Scanner, in RA Develop on ramblers.tools

A new console plugin in ra-develop adds the command `ra_develop:productscan`, modelled on `EventscopyCommand`. The scan frequency is deferred. Nightly is the working assumption, for example:

```
30 2 * * * php /path/to/site/cli/joomla.php ra_develop:productscan
```

Adding `--site=ID` scans one site, for testing or for a "Scan now" button.

1. Build the scan list with the query in section 3.1, and find each product's main extension. Leave out and log any product that breaks the main-extension rule. If the list is empty, log that and stop.
2. Load the sites from `ra_api_sites` where `sub_system = 'RA Develop'` and `state = 1`.
3. Call each site's inventory endpoint through `JsonHelper`, with the scan list as the filter and a 30-second timeout.
4. If the call fails, write a `ra_product_scans` row with its status (unreachable, 401, 404 meaning ra-tools hasn't been updated yet, or a bad response). Leave the usage rows alone, so the last known versions survive with their `last_seen` date.
5. If it succeeds, read `meta.organisation_code` and check that it exists in `ra_organisations`. If it doesn't, log `unknown_organisation` and stop processing this site. If another site reported the same code in this run, log `duplicate_organisation` and stop processing this site. (This is how an unset `default_group` of `NS03` gets caught.)
6. Ignore any entry in the response that wasn't in the scan list.
7. In one transaction, **replace** the organisation's rows for the products in scope. For each in-scope product, delete its `ra_product_usage` and `ra_product_usage_extensions` rows. Then, if the site reported the product's main extension, insert one usage row with the main extension's version and enabled flag, and `last_seen` = now, plus one detail row per reported extension, linked by `extension_id`. If the main extension wasn't reported, the product isn't installed on that site and no rows are written; any of its other extensions that the site did report can still be seen in the scan log. Rows for out-of-scope products are not touched; they can be deleted by hand if necessary.
8. Store the raw inventory JSON in the scan log row, so earlier states can still be seen after a replace.
9. Print a summary. The command exits with a non-zero code if any site failed, so cron mails the administrator.

### 3.5 Changes to JsonHelper, in ra-tools

The scanner needs three changes. `getRemoteData` gets a timeout argument, because fifteen unreachable sites at 5 minutes each would take 75 minutes. It gets an option to return the whole document, including `meta`. And it binds `$site_id` as an integer. ra-develop has its own `JsonHelper`, which includes `postApiData`. Merging the two into the ra-tools copy removes the duplication.

### 3.6 Admin screens, in RA Develop

- **Product usage matrix.** The matrix is built from the active, public products in `ra_products` rather than the hard-coded list. It shows the installed version instead of "Y". A version is highlighted when it's behind the latest GitHub release (from `DevelopHelper::getLatest`, cached daily). A row turns grey when its site hasn't been scanned successfully for 7 days. Clicking a cell lists that product's extensions on that site.
- **Scan log.** The latest scan for each site, with status, Joomla and PHP versions, and a "Scan now" button.
- **Manual editing is retired.** The Product usage edit screens become read-only and are then removed.

## 4. Data model

| Table | Repository | Change | Purpose |
|---|---|---|---|
| `ra_products` | ra-develop | `public_repo` TINYINT(1), default 1. Done in 2.0.4, for new and existing installations. | Together with `state`, decides which products are scanned. |
| `ra_extensions` | ra-develop | No schema change. Seed data corrected: each row's `product_id` must point at the right product, and packages are added. Each in-scope product has one package row, or a single component row. | The master list of extensions to scan. `name` is the Joomla element. |
| `ra_extension_types` | ra-develop | Add `joomla_type` VARCHAR(20) and `folder` VARCHAR(50). Add a 'Package' row. | Maps each type to Joomla's `#__extensions.type` and `folder`, so remote lookups are exact. |
| `ra_product_usage` | ra-develop | Add `installed_version` VARCHAR(20), `enabled` TINYINT, `last_seen` DATETIME, `api_site_id` INT | One row per product per organisation, with the version of the product's main extension. Rows for in-scope products are rewritten by each successful scan. |
| `ra_product_usage_extensions` (**new**) | ra-develop | `id`, `usage_id`, `extension_id` (→ `ra_extensions.id`), `version`, `enabled` | Every scanned extension of that product on that site. |
| `ra_product_scans` (**new**) | ra-develop | `id`, `api_site_id`, `organisation_code`, `started`, `http_code`, `status`, `extensions_requested`, `extensions_found`, `joomla_version`, `php_version`, `message`, `inventory` (JSON) | One row per site per run. Shows when each site was last reached, why a scan failed, and what it reported. |
| `ra_api_sites` | ra-tools | No schema change. New `sub_system` value 'RA Develop'. | One row per remote site, holding the token for that site's scan user. |

Every schema change goes in a new update file in `sql/updates`, named for the next com_ra_develop version. The manifest is at 2.0.5, and update files exist for 0.3.0, 2.0.4 and 2.0.5, so the next is 2.0.6 or later. Existing installations, including ramblers.tools, only receive new columns and tables through these files.

## 5. Security

- Each site has its own **dedicated API user**, which ra-tools creates (section 3.3). Its group has only API login and the permission the endpoint checks, and it can't log in to the site. If one site's token leaks, the exposure is the versions of the listed extensions on that site.
- The endpoint is **not public**. It uses Joomla's API Authentication – Token plugin, which ra-events already relies on. It only reads, it only reports extensions it is asked about, and the response holds no personal data.
- Only super users can see the "Product scan token" view. `ra_tools:scanuser` can issue a new token to rotate it.
- Calls use HTTPS only, and certificate verification stays on.
- The scanner rejects codes missing from `ra_organisations` and codes reported by two sites, so one site can't overwrite another site's rows.
- RA Develop no longer ships an API or a web services plugin; both were removed in 2.0.5, together with the builds API that skipped authentication. The ra-tools inventory endpoint is the only API this design adds.

## 6. Plan

ra-tools has to be released and installed on each site before that site can be scanned. That makes Phases 2 and 3 the critical path, and they can run in parallel with Phases 0 and 1. The ra-tools work happens on the `product-scan` branch.

| Phase | Repository | Work | Size | Needs |
|---|---|---|---|---|
| 0 · Prerequisites | ra-develop | *Done in 2.0.4:* the `public_repo` column with its update path, and the seed corrections for RA Setup and ra-tweaks. *Still to do:* correct `product_id` on the `ra_extensions` seed rows, check `public_repo = 0` is set for private repositories on ramblers.tools, and make `ProductusageModel` read its list from `ra_products`. | S | None |
| 1 · Data model | ra-develop | Add the SQL update file covering `public_repo`, the `ra_extension_types` mapping columns, the Package type, the usage columns, `ra_product_usage_extensions` and `ra_product_scans`. Fill in `ra_extensions` for every in-scope product, including packages and plugins, so that each has one package or a single component. Update the Table and Form classes. | S | 0 |
| 2 · Remote endpoint | ra-tools | Build `InventoryController`, `InventoryModel`, the JSON:API view and the route. Filter by the requested list. Add the ACL check and tests. Make the JsonHelper changes. | M | None |
| 3 · Scan user | ra-tools | Write the shared helper that creates the group, user and token. Call it from the `script.php` install step. Add the `ra_tools:scanuser` console command and the "Product scan token" admin view. Release Phases 2 and 3 together in `pkg_ra_tools`. | M | None |
| 4 · Scanner and screens | ra-develop | Build the console plugin and `ra_develop:productscan`: scan list query with the main-extension check, validation, replacing in-scope rows, scan log, `--site` option and exit codes. Show versions in the matrix, add the extension detail and scan log views, and retire manual editing. | M–L | 1, 2 |
| 5 · Rollout | Sites | Pilot on ramblers.tools itself and two remote sites. Then for each site: update ra-tools, run `ra_tools:scanuser` (new installations get the user automatically), check `default_group`, and paste the token into the master's `ra_api_sites`. A site on a subdomain, such as test.ramblers.tools, needs its own valid HTTPS certificate. Add the cron job once the schedule is decided. | S per site | 2, 3, 4 |
| 6 · Hardening | ra-develop | Document operation, token rotation and how to add a product to the scan. | S | 4 |

*S is a day or two, M is roughly a week. These are rough sizes for review, not commitments.*

**Done means:**

- Every active site in `ra_api_sites` has a successful scan within the agreed schedule, or a known reason in the scan log.
- The usage matrix shows the installed version of every active, public product on every site, with each product's extensions available as detail. It highlights anything behind the latest release.
- Adding or removing a product or extension from the scan only needs a change to `ra_products` or `ra_extensions`.
- `ra_product_usage` is no longer edited by hand for products in scope.
- No remote site holds a credential for ramblers.tools.

## 7. Prerequisites: issues found in the current code

- **`ProductusageModel` uses a hard-coded list.** It lists seven repositories, including `ra-SSO`, and leaves out ra-walks, ra-tweaks and ra-develop. It should include all public repos.
  *Where: ra-develop ProductusageModel::PRODUCT_REPOSITORIES*

---

*Based on the code in ra-tools (1208ce9) and ra-events (aeb4d39) as of 13 December 2026, and ra-develop (`Ramblers-Tools/ra-develop` beta at bcf88bb, 2.0.5) as of 14 December 2026.*
