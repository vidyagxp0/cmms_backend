# CMMS Backend – Performance Optimization Report

Date: 2026-12-14 · Branch: `configuration-changes` (on top of `1f1f15f`) · Environment measured: local Laragon (Windows 11, Apache 2.4.71, PHP 8.3.37 ZTS, MySQL 8.4.3)

> **Measured vs. estimated.** Every number marked *measured* came from a test run during this work. Production was **not** accessed, so nothing here is a production measurement. Production effects are marked *expected*.

---

## 1. Summary

> **Deployment and stale-version handling** (automatic cache invalidation, OPcache reload, release ids, safe auto-update of open tabs, frontend cache headers, deploy scripts): see **§16**.
>
> **API request parallelization and page loading** (why pages loaded their APIs one after another, concurrent backend, CORS preflights, duplicate requests, record-switch races): see **§17**. Measured on five pages, cold loads in the local dev setup: all page APIs finished **76–86% sooner** (e.g. Preventive Maintenance edit page 10.9 s → 2.1 s).

| Area | Result | Status |
|---|---|---|
| Runtime: OPcache is **disabled** in Laragon's `php.ini` | Each request spends ~0.8–0.9 s compiling PHP before any app code runs. With OPcache: authenticated API calls go from **0.90–1.05 s to 0.16–0.22 s** (about 5–6x) | Measured. **Needs a php.ini change (not in this repo), see §12** |
| Concurrency bug: Windows Apache + `.env` | Under parallel requests some requests booted as `production` + **sqlite** (random 500s). `config:cache` removes it: **0 failures at c=10/25/50** (was 1–13 per run) | Measured. Deployment step added |
| Concurrency bug: duplicate approvals | Before: two simultaneous identical stage moves **both succeeded** (duplicate activity-history + audit rows) in 2 of 3 runs, and 1 run deadlocked (500). After: **exactly one approval; the second request gets the normal 422** in 3 of 3 runs | Measured. Fixed in all 17 `moveStage` flows |
| Eloquent JSON serialization | ~0.13 ms per date → ~0.008 ms. 100-row listing **56→32 ms**, full equipment list **147→81 ms** | Measured, byte-identical output |
| Dashboard | **52.8→8.1 ms** (−85%). No longer loads ~5,000 full rows to count them | Measured, identical output |
| Field-instrument planner PDF | **1025→671 ms** (−35%). The logo alone cost ~1.1 s per PDF in dompdf | Measured |
| `route:cache` | Previously **failed** (duplicate route names). Now works | Measured |
| Audit trail index | Full scan + filesort → index lookup | EXPLAIN verified |
| Token `last_used_at` write | One `UPDATE` (2–42 ms measured) removed from most API calls | Measured |
| Regression | 120/128 GET responses **byte-identical** (the other 8 explained in §9); 12/12 write scenarios identical | Measured |

---

## 2. Architecture overview

- **Stack:** Laravel 13 (PHP ≥ 8.3), MySQL 8 (InnoDB), Sanctum personal-access tokens, barryvdh/laravel-dompdf (plus an optional external PDF API via `PdfHelper`), maatwebsite/excel with a `database` queue for Excel imports.
- **Request lifecycle:** `public/index.php` → `bootstrap/app.php` → `api` group (`PerformanceMonitor`, new and off by default) → `auth:sanctum` (token lookup, user lookup, `last_used_at` write) → `users` or `role:Admin` middleware (one role query) → controller (thin `try/catch` wrapper) → static service class → `ResponseHelper` JSON.
- **Domain:** 16 processes (calibration planner/management, addendum and unplanned variants, preventive planner/maintenance variants, 4 master registers). Each process has its own service with `store`, `show`, `update`, `moveStage`, an audit-trail builder, and a single-record report. Workflow: `activities(from_stage → to_stage)`, re-verification of username/password (e-signature) on every stage move, `record_activity_histories`, `audits` via `UserAuditHelper`, and `record_notifications` plus email via `ActivityNotificationService`.
- **Local dataset:** field_instrument_masters 4.3k, equipment_masters 1.1k, audits ~250, process_records 25.

---

## 3. Bottlenecks found (root causes)

1. **OPcache off** (`;zend_extension=opcache` in `C:\laragon\bin\php\php-8.3.37-Win32-vs16-x64\php.ini`). Every request recompiles the framework and the app: about 0.8–0.9 s of the ~0.9 s observed per API call on Apache. This is by far the largest local cost.
2. **`.env` loading is not thread-safe on Windows Apache (mpm_winnt + ZTS PHP).** Laravel's dotenv uses process-wide `putenv`/`getenv`, so concurrent threads race and some requests see no `.env` (`APP_ENV=production`, `DB_CONNECTION=sqlite`), which logs "Database file … database.sqlite does not exist". This is pre-existing and reproduced under load.
3. **Stage moves are not serialized.** `moveStage` reads the record without a row lock, validates `from_stage`, re-checks the password with bcrypt (~250 ms), then writes. Two simultaneous submits both pass validation, so you get duplicate approvals or deadlocks.
4. **Slow date serialization.** Eloquent's `serializeDate()` → `Carbon::toJSON()` → `isoFormat()` costs ~0.13 ms per call. Every model carries `created_at`/`updated_at`, and related models (stage, process, initiator) multiply this. Serialization was 80–95% of listing CPU time.
5. **Dashboard:** `DB::table(...)->get()->count()` on 4 master tables (loads every row, including JSON columns) plus one `SELECT *` per process.
6. **Audit-trail queries** filter `audits` by `model` + `record_id` but the table has only a `user_id` index.
7. **Repeated lookups:** `UserAuditHelper` resolves user/process/stage names with one query per call, repeated for old and new values and per audit row. Audit and report builders query `instrument_masters`/`departments` per grid row or field.
8. **PDF logo:** a 1214×346 RGBA PNG goes through dompdf's per-pixel PHP alpha processing, about 1.1 s per PDF.
9. **`route:cache` impossible:** duplicate route names (`instrument.audit.details` ×3, `calibrationManagement-record-stage` ×2).
10. **Token bookkeeping write:** Sanctum updates `personal_access_tokens.last_used_at` on every request (one write plus redo-log flush plus row lock). Nothing in the app reads it.
11. **Synchronous SMTP:** notification emails go out inside the stage-move request, once per recipient. Cancel activities email every active user.

---

## 4. Implemented optimizations

### 4.1 Models / serialization
- **New** `app/Models/Concerns/FastDateSerialization.php`, used by all 20 models plus the new token model. It produces exactly the same string as the framework (`Y-m-d\TH:i:s.u\Z`, converted to UTC) using native `DateTime::format`. Years outside 1000–9999 fall back to the framework implementation.
  - Verified **0 mismatches across 80,005 dates** (mutable/immutable Carbon, `DateTime`, 5 timezones including +12:45, microseconds, edge years). 16x faster per call.

### 4.2 Controllers / services / helpers
- `DashboardService`: `COUNT(*)` for the master tables, and **one** grouped query `process_id, stage_id, COUNT(*)` instead of one `SELECT *` per process. The aggregation logic (`in_array` with the same stage-ID maps) and output order are unchanged.
- `UserAuditHelper`: user/process/stage/department name lookups are memoized **per request** (the department cache was a `static` array that could go stale in the queue worker; it is now request-scoped).
- `CalibrationManagementAuditService`, `UnplannedCalibrationManagementAudit`: instrument-name lookup memoized per request.
- 10 report services: per-row `InstrumentMaster::find` / `Department` name lookups memoized per request.
- **New** `app/Support/RequestCache.php`, registered as a **scoped** binding. Laravel discards it after each HTTP request and between queue jobs, so values can never leak between users or requests or go stale in workers. It is only used for id→name lookups that cannot change within a request (verified: no code path renames a user, stage, process or department and then audits in the same request).
- `ActivityNotificationService::deliver`: the `RecordNotification` row is still written synchronously. Only the SMTP send (and its `mailed_at` update) runs in `app()->terminating()`, i.e. after the response is flushed under PHP-FPM. In console or queue context it sends immediately, as before. Mail errors were already caught and logged; that is unchanged.

### 4.3 Workflow integrity (concurrency)
- All 17 `moveStage` implementations (process records and the 4 master registers) now fetch the record with `->lockForUpdate()` inside their existing transaction. A concurrent identical submit waits for the first to commit, then sees the new stage and receives the existing 422. Nothing else in those flows changed: the same validation order, credential re-check, history, audit, notification and response.

### 4.4 Middleware / auth
- **New** `app/Models/PersonalAccessToken.php` (registered via `Sanctum::usePersonalAccessTokenModel`): it skips the `last_used_at`-only save when the stored value is less than `SANCTUM_LAST_USED_THROTTLE` seconds old (default 60; `0` restores the stock behavior). Token lookup, hash verification, abilities and logout are untouched. Verified: request 1 writes, requests 2–3 skip it.
- `UserAuthMiddleware` / `RoleMiddleware` are unchanged. Each already does a single indexed `EXISTS` query (~1 ms). Caching role checks across requests was rejected for security reasons (permission changes must apply immediately).

### 4.5 Database
- Migration `2026_12_14_120000_add_performance_indexes_to_audits_table.php`: `audits(model, record_id, created_at)`. It is additive and idempotent, and `down()` drops it. Tested `migrate` → `rollback` → `migrate` locally.
  - EXPLAIN before: `type=ALL, Using where; Using filesort`. After: `type=ref (const,const), Backward index scan`, no filesort.
- Indexes reviewed and **not** added (justification):
  - `process_records.parent_id` is a `TEXT` column compared to integer bindings, so MySQL casts per row and cannot use an index. Fixing it requires changing the column to `BIGINT`, which changes `parent_id` in JSON from `"2"` to `2`: **an API contract change, so not done** (see §11).
  - `record_notifications`, `record_activity_histories`, `grid_records`, `checklist_records`, `user_activity_logs`, `process_records(process_id, …)`: existing indexes already cover the observed WHERE/ORDER BY shapes (InnoDB secondary indexes include the PK, so `ORDER BY id DESC` is served).
  - Leading-wildcard `LIKE '%term%'` searches cannot use B-tree indexes. Acceptable at the current sizes; see §11 for FULLTEXT.

### 4.6 Reports / files
- `public/uploads/ReportLogo/vidyagxp_logo_flat.png`: the same 1214×346 logo pre-composited onto white, which is the background it is drawn on. Maximum per-channel deviation from the original composited on white: **≤1/255** (rounding). `FieldInstrumentPlannerReport.blade.php` now uses it, and the original file is kept. In isolation dompdf goes from 1320 ms to 385 ms per PDF, and the file is ~40 KB smaller.

### 4.7 Routing / configuration
- `routes/api.php`: unique names for 3 duplicate **route names** (URLs, methods and controllers unchanged; no `route()` call uses them; the last-registered route keeps the original name, matching the old name resolution). This makes `php artisan route:cache` / `optimize` possible.
- `public/.htaccess`: `mod_deflate` block for JSON/text, wrapped in `<IfModule>` so it is inert if the module is absent (it is absent locally). PDFs and images are intentionally excluded.
- **New** `config/performance.php` plus `app/Http/Middleware/PerformanceMonitor.php` (prepended to the `api` group) and a `performance` daily log channel. **Off by default** (it returns immediately when disabled). When on, it records a correlation ID (`X-Request-Id`, reused if a well-formed one is supplied), total/DB time, query count, peak memory, response size, status and user id. It logs slow requests, slow queries (SQL text only, **no bindings**), requests over N queries, and 5xx responses, and can optionally send `Server-Timing`. Payloads, tokens and passwords are never logged (verified with a search term in the URL: it does not appear in the log).

| Env var | Default | Meaning |
|---|---|---|
| `PERF_MONITORING` | false | master switch |
| `PERF_SLOW_REQUEST_MS` | 1000 | slow-request threshold |
| `PERF_SLOW_QUERY_MS` | 300 | slow-query threshold |
| `PERF_MAX_QUERIES` | 50 | N+1 detector threshold |
| `PERF_LOG_ALL` | false | log every request (local profiling) |
| `PERF_EXPOSE_HEADERS` | false | `X-Request-Id`, `Server-Timing` headers |
| `PERF_LOG_DAYS` | 14 | retention of `storage/logs/performance-*.log` |
| `SANCTUM_LAST_USED_THROTTLE` | 60 | seconds between `last_used_at` writes (0 = every request) |

### 4.8 N+1 / query-in-loop review
A scan of every PHP file for queries inside loops found that the code mostly batches already (eager loading, `whereIn` + `pluck` for user names, per-chunk bulk inserts in the Excel import). The real per-iteration queries were the audit/report lookups in §4.2, now memoized. No confirmed classic N+1 relation loading remains in the GET endpoints tested: query counts per endpoint stay at 4–18 regardless of row count.

---

## 5. Performance comparison (in-process backend time, local)

**Method.** A harness boots the app once and sends every GET API route (128 cases including search/pagination variants) through the HTTP kernel with real Sanctum tokens, as 4 different users, 7 iterations each. Baseline = pristine `HEAD` in a separate worktree, run against the same cloned DB. Runs alternated baseline/optimized twice; the table shows the better of the two runs for each version to damp machine noise. These times **exclude PHP bootstrap** (see §6 for end-to-end numbers).

| API Endpoint | Before Response Time (p50 ms) | After Response Time (p50 ms) | Improvement % | Before Query Count | After Query Count | Test Status |
|---|---|---|---|---|---|---|
| `GET /api/user/dashboard-count` | 52.8 | 8.1 | 85% | 11 | 9 | Pass (identical) |
| `GET /api/user/all-department-equipment-masters-data` (1.1k rows) | 147.3 | 80.5 | 45% | 5 | 4 | Pass (identical) |
| `GET /api/user/fields-instrument-master-listing?per_page=100&page=5` | 56.1 | 32.4 | 42% | 8 | 8 | Pass (identical) |
| `GET /api/user/field-instrument-planner-singleReport/{id}` (PDF) | 1025.1 | 670.6 | 35% | 10 | 9 | Pass (logo file changed by design) |
| `GET /api/user/department-equipment-master-listing?search=a&per_page=25` | 24.1 | 16.2 | 33% | 9 | 9 | Pass (identical) |
| `GET /api/user/equipment-master-listing?search=a&per_page=25` | 19.6 | 13.6 | 30% | 8 | 8 | Pass (identical) |
| `GET /api/user/record-notifications` | 15.0 | 11.1 | 26% | 8 | 8 | Pass (identical) |
| `GET /api/user/department-equipment-master-listing` | 14.1 | 11.0 | 22% | 9 | 9 | Pass (identical) |
| `GET /api/user/equipment-master-listing` (Instrument Master) | 12.1 | 9.5 | 21% | 8 | 8 | Pass (identical) |
| `GET /api/user/fields-instrument-master-listing?search=a&per_page=25` | 24.1 | 19.0 | 21% | 8 | 8 | Pass (identical) |
| `GET /api/user/fields-instrument-master-listing` | 12.5 | 10.2 | 19% | 9 | 8 | Pass (identical) |
| `GET /api/user/show-calibration-management-record/{id}` | 12.9 | 10.4 | 19% | 13 | 13 | Pass (identical) |
| `GET /api/admin/users-listing` | 10.1 | 8.9 | 12% | 7 | 7 | Pass (identical) |
| `GET /api/user/get-calibration-planner-records` | 9.7 | 9.1 | 6% | 9 | 9 | Pass (identical) |
| `GET /api/user/calibration-audit-report/{id}` (PDF) | 1311.4 | 1260.3 | 4% | 16 | 15 | Pass (identical size) |
| `GET /api/user/calibration-audit-listing/{id}` | 19.5 | 20.2 | −3% (noise) | 15 | 15 | Pass (identical) |
| `GET /api/profile` | 4.0 | 4.0 | 0% | 4 | 4 | Pass (identical) |
| **All 110 non-report GET cases (sum of p50)** | 1295.2 | 1105.2 | 14.7% | | | 0 status changes |
| **All 18 report/PDF cases (sum of p50)** | 6758.3 | 6275.3 | 7.1% | | | 0 status changes |
| **Total queries across 128 cases** | | | | 1090 | 1067 | |

On a dataset this small, most single-record endpoints are already 4–20 ms in-process. Their per-request time is dominated by bootstrap (§6), not app code. Gains on listings and audit trails grow with row counts (serialization cost is linear in rows; the audit index turns a full scan into a lookup), so they are *expected* to be larger on production-size data. The complete 128-row table is in Appendix A.

### Write paths (rolled-back transaction on a cloned DB, mail forced to the in-memory `array` driver)

| Scenario | Before (ms / queries) | After (ms / queries) | Result |
|---|---|---|---|
| Cancel calibration planner (notifies 7 users) | 1010.9 / 46 | 412.7 / 46 | Identical response, rows, 7 mails |
| Repeat same transition (must be rejected) | 10.6 / 12 | 7.9 / 11 | Identical 422 |
| Submit calibration planner (validation) | 284.3 / 28 | 273.2 / 28 | Identical |
| Wrong e-signature password | 7.3 / 11 | 8.0 / 11 | Identical 422 |
| Submit instrument / field / equipment master | 266–334 / 20–28 | 261–309 / 20–27 | Identical |
| Check credentials | 241.3 / 4 | 247.3 / 4 | Identical |

The ~250 ms floor on stage moves is the intentional bcrypt (cost 12) re-verification of the e-signature password. It was kept as is. The "cancel" improvement mostly comes from first-request warm-up differences and should not be read as a pure code gain.

---

## 6. End-to-end and load tests (local)

**End-to-end HTTP, same code, PHP built-in server, median of 5 warm requests (measured):**

| Endpoint | OPcache off | OPcache on |
|---|---|---|
| `/api/user/dashboard-count` | 935 ms | 156 ms |
| `/api/user/fields-instrument-master-listing?per_page=25` | 1051 ms | 216 ms |
| `/api/profile` | 904 ms | 156 ms |
| `/up` (framework only) | 250–330 ms | 40–75 ms; 65–75 ms → ~45 ms more with config/route/event caches |

**Load test, Laragon Apache, optimized code, OPcache still off (ApacheBench, measured):**

| Endpoint | Concurrency | Without config cache: failed / req·s⁻¹ / p50 / p95 ms | With `config`+`route`+`event` cache: failed / req·s⁻¹ / p50 / p95 ms |
|---|---|---|---|
| dashboard-count | 1 | 0 / 1.10 / 885 / 1467 | 0 / 1.15 / 845 / 1100 |
| dashboard-count | 10 | **1** / 5.00 / 1530 / 2061 | 0 / 7.48 / 987 / 1300 |
| dashboard-count | 25 | **2** / 6.95 / 2974 / 4421 | 0 / 8.21 / 2420 / 3072 |
| dashboard-count | 50 | **11** / 7.23 / 6167 / 8122 | 0 / 9.27 / 4785 / 5565 |
| field-instrument listing (25 rows) | 10 | 0 / 5.87 / 1289 / 1405 | 0 / 7.00 / 1115 / 1217 |
| field-instrument listing (25 rows) | 25 | **3** / 6.40 / 3206 / 5175 | 0 / 7.85 / 2532 / 3574 |
| field-instrument listing (25 rows) | 50 | **13** / 6.56 / 7115 / 8709 | 0 / 6.82 / 5991 / 11227 |

Load was capped at c=50 because the machine is CPU-saturated at ~7–9 req/s without OPcache. Each failed request was the `.env` thread race (§3.2). With OPcache enabled, throughput is *expected* to rise roughly 5x (it was not load-tested because that requires restarting your Apache). A before/after load test of the *code* changes on Apache was not possible without re-pointing the vhost; the in-process comparison in §5 covers that.

---

## 7. Caching rules

| Cache | Scope | Keys | Invalidation | Why safe |
|---|---|---|---|---|
| `RequestCache` (audit/report id→name, instrument names) | One HTTP request / one queue job (scoped container binding) | `audit.user.{id}`, `audit.stage.{id}`, `audit.process.{id}`, `audit.department.{id}`, `audit.instrument_master*.{id}`, `report.instrument_master.{id}`, `report.department_*.{id}` | Discarded automatically at the end of the request/job | No cross-request or cross-user state. Lookups are display names only, never permissions, stages of the record being moved, or calibration results |
| Sanctum `last_used_at` throttle | Per token | – | n/a | Field is unused by the app; auth is still verified on every request |
| Laravel config/route/event caches | Deployment artifact | – | `php artisan optimize` on every deploy | Standard Laravel practice; no `env()` calls exist outside `config/` (verified) |

No cross-request caching of permissions, workflow states, calibration/maintenance data or approval states was introduced. Redis was not introduced: the measured bottlenecks were not cache-shaped.

---

## 8. Security and data-integrity verification

- Authentication, `role`/`users` middleware, FormRequest validation and the e-signature re-check are unchanged. Verified: wrong password still gets 422, and the record-permission endpoints are identical.
- All new SQL goes through the query builder (parameterized). `DB::raw('COUNT(*) as aggregate')` contains no input.
- Audit trail completeness: the created `audits`, `record_activity_histories` and `record_notifications` rows are **identical** before and after in every write scenario. No audit write was skipped, deferred or batched.
- Concurrency: duplicate approvals reproduced on the baseline and eliminated (§1). The lock is a row lock on the single record, held only inside the existing transaction.
- The monitoring log never contains bodies, bindings, tokens or passwords (verified).
- Notification emails: the in-app notification row is still created before the response. Only the SMTP hop is deferred, and only in HTTP context.

---

## 9. Regression testing

- **GET:** 128 cases, response bodies compared byte-for-byte against baseline. **120 identical, 0 status changes.** The 8 that differ:
  - 1 PDF (`field-instrument-planner-singleReport`): different embedded logo file by design; visually identical (≤1/255 deviation on white).
  - 7 routes that **already returned 500 before this work** because their controller methods do not exist: `equipment-master-records`, `filter-equipment-masters`, `get-field-instrument-planner-records`, `get-all-field-instrument-planner-records`, `addendum-calibration-management-records`, `addendum-preventive-management-records`, `unplanned-calibration-management-records`. Their bodies differ only in debug stack-trace line numbers (`APP_DEBUG=true`). **Pre-existing; not changed.**
  - Two more pre-existing results, unchanged: `fields-instrument-master-checklist` returns 404 for the sample, and `get-master-data-global/{field_instrument_master|equipment_master}` returns 422 by design.
- **Writes:** 12 scenarios (stage moves on process records and on instrument/field/equipment masters, rejection paths, credential check, plus reads after writes), all identical (§5).
- **Unit-level:** the date serializer was checked against 80,005 cases.
- **Migration:** up → rollback → up tested.
- **Not covered by automated runs:** create/update (`store*`/`update*`) payloads for every process, file upload, Excel import. Their payloads are large dynamic forms that cannot be synthesized faithfully. The code they share (audit helper, models, date serialization) is covered by the scenarios above, but **please smoke-test one create + one update + one attachment upload in the UI**.
- The project's own test suite contains only Laravel's example tests (`tests/Feature/ExampleTest.php`), so there was no existing regression suite to run.

---

## 10. Complete list of modified files

**New:** `app/Models/Concerns/FastDateSerialization.php`, `app/Models/PersonalAccessToken.php`, `app/Support/RequestCache.php`, `app/Http/Middleware/PerformanceMonitor.php`, `config/performance.php`, `database/migrations/2026_12_14_120000_add_performance_indexes_to_audits_table.php`, `public/uploads/ReportLogo/vidyagxp_logo_flat.png`, `CMMS_BACKEND_OPTIMIZATION_REPORT.md`.

**Modified:**
- Bootstrap/config: `bootstrap/app.php`, `app/Providers/AppServiceProvider.php`, `config/logging.php`, `config/sanctum.php`, `routes/api.php` (3 route *names*), `public/.htaccess`.
- Models (trait added): all 20 files in `app/Models/`.
- Helpers: `app/Helpers/UserAuditHelper.php`.
- Services: `Dashboard/DashboardService.php`, `Notification/ActivityNotificationService.php`, `CalibrationPlanner/CalibrationManagementAuditService.php`, `UnplannedCalibrationManagement/UnplannedCalibrationManagementAudit.php`. Row lock in `moveStage` of: `AddendumCalibrationManagementRecord`, `AddendumFieldInstrumentService`, `AddendumPreventiveManagementRecord`, `CalibrationManagementService`, `CalibrationPlannerService`, `DepartmentEquipmentMasterService`, `EquipmentMasterService`, `FieldInstrumentCalibrationPlanner`, `FieldInstrumentMasterService`, `PreventiveAddendumPlannerService`, `PreventiveMaintenanceService`, `PreventiveRecordService`, `SpareInstrumentMasterService`, `UnplannedCalibrationManagementService`, `UnplannedCalibrationService`, `UnplannedPreventiveMaintenanceService`, `UnplannedPreventivePlannerService`.
- Reports (memoized lookups): `AddendumCalibrationManagementReport`, `AddendumFieldInstrumentReportService`, `AddendumPreventiveManagementReport`, `CalibrationManagementReportService`, `CalibrationReportService`, `PreventiveAddendumPlannerReportService`, `PreventiveMaintenanceReportService`, `UnplannedCalibrationManagementReport`, `UnplannedCalibrationReportService`, `UnplannedPreventiveMaintenanceReport`.
- View: `resources/views/Reports/User/FieldInstrumentPlannerReport.blade.php`.

---

## 11. Remaining limitations and unresolved bottlenecks

1. **OPcache is off on this machine.** It is the largest remaining cost (≈80–85% of local latency). It is outside the repository; see §12.
2. **PDF generation** is still 270–1300 ms per report locally. That is intrinsic dompdf table layout. Locally every report also first throws and logs "PDF API URL is not configured", because `PDF_API_ENABLED` defaults to `true` while `PDF_API_URL` is commented out in `.env`. Set `PDF_API_ENABLED=false` locally to remove that exception and log write per report. In production the external PDF API's latency dominates and should be measured there.
3. **`process_records.parent_id` is `TEXT`.** It cannot be indexed for the integer comparisons used. Converting it to `BIGINT UNSIGNED` (plus an index) is the right fix but changes the JSON type of `parent_id`, so it needs frontend sign-off.
4. **Leading-wildcard searches** (`LIKE '%term%'`) on masters scan the table. They are fine at ~5k rows. If masters grow past ~100k, consider MySQL FULLTEXT or a prefix search, which would need a product decision because search semantics change.
5. **Audit trail builders load all audits of a record and paginate in PHP** (rows are flattened per changed field before paging, so SQL pagination would change page contents). With the new index this is fast per record; extremely long histories (thousands of audits on one record) would still be linear.
6. **Update endpoints** (`update*`) do not lock the record, so two users editing the same record simultaneously can lose one update (last write wins). This is pre-existing. Adding optimistic locking (an `updated_at` check) needs a frontend contract change; not done.
7. **The 7 routes pointing at missing controller methods** (§9) return 500. They are pre-existing and left untouched. Either remove the routes or implement the methods.
8. **Mail deferral only helps under PHP-FPM.** Under Apache mod_php the connection still waits for the deferred mails, which is no worse than before. A queued mailer would help everywhere, but it requires a permanently running `queue:work`, which this project does not guarantee today.
9. Duplicate `POST /api/logout` route definition (harmless) left as is.
10. `public/uploads/recordAttachment/` was untracked and non-empty at the start of this session. It is now an empty directory with a modification time of 13:16, which is before any action in this optimization work, and nothing in this work deletes attachments (the upload endpoint was never called). Please check whether that was intentional.

---

## 12. Required production / server configuration

**PHP (`php.ini`), required:**
```ini
zend_extension=opcache
opcache.enable=1
opcache.enable_cli=0
opcache.memory_consumption=256
opcache.interned_strings_buffer=16
opcache.max_accelerated_files=20000
opcache.validate_timestamps=0        ; only where deploy/deploy.sh can reload PHP (see §16.3); otherwise 1; keep 1 locally
opcache.revalidate_freq=0
realpath_cache_size=4096K
realpath_cache_ttl=600
zend.assertions=-1                   ; production
```
Locally (Laragon): uncomment `zend_extension=opcache` and set `opcache.enable=1` in `C:\laragon\bin\php\php-8.3.37-Win32-vs16-x64\php.ini`, keep `validate_timestamps=1` and `revalidate_freq=0`, then restart Apache. This affects every site served by that Laragon PHP. Exact block and measured effect: §16.3.

**Laravel `.env` (production):** `APP_ENV=production`, `APP_DEBUG=false` (it is currently `true` in `.env`, which exposes stack traces as seen in §9), `LOG_LEVEL=warning`. Keep `PERF_MONITORING=false` unless investigating, or enable with `PERF_SLOW_REQUEST_MS=1000`.

**Apache:** enable `mod_deflate` (and optionally `mod_brotli`); the `.htaccess` rules activate automatically. Keep `KeepAlive On`, `KeepAliveTimeout 5`. On Windows, `config:cache` is **mandatory** (see §3.2). On Linux, prefer PHP-FPM (`pm=dynamic`, size `pm.max_children` to RAM ÷ ~40–60 MB per worker; measured peak 26 MB per request here), which also activates the deferred-mail gain.

**MySQL:** the local server runs `innodb_buffer_pool_size=128M` (default). In production size it to hold the working set (e.g. 50–70% of a dedicated DB host's RAM). Keep `max_connections` ≥ the total PHP workers. Persistent PDO connections are *not* recommended.

---

## 13. Deployment instructions

Superseded by the automated procedure in **§16.10** (`deploy/deploy.sh`), which runs these steps in the right order, reloads the PHP runtime and verifies the result. The manual equivalent:

```bash
git pull                                   # this branch
composer install --no-dev --optimize-autoloader
php artisan migrate --force                # adds one index on `audits` (online DDL in MySQL 8, additive)
php artisan config:clear && php artisan route:clear && php artisan event:clear && php artisan view:clear
php artisan optimize                       # config + route + event + view caches — now succeeds
php artisan queue:restart
# reload PHP-FPM / Apache gracefully so OPcache picks up the new code
```
Locally, do **not** keep `config:cache` unless you accept re-running `php artisan optimize` after every `.env` edit. The Windows Apache `.env` race (§3.2) is now fixed in code (§17.4), so local concurrency no longer depends on `config:cache`; production deployments still cache config as before.

## 14. Rollback instructions

- Code: `git revert <commit>` (or `git checkout -- <files>` before committing). All changes are independent; any single file can be reverted on its own.
- Index: `php artisan migrate:rollback --path=database/migrations/2026_12_14_120000_add_performance_indexes_to_audits_table.php`.
- Token write throttle only: `SANCTUM_LAST_USED_THROTTLE=0`, then `php artisan config:cache`.
- Monitoring: `PERF_MONITORING=false` (default).
- Caches: `php artisan config:clear`, `route:clear`, `event:clear`, `view:clear`. Avoid `optimize:clear`: it also runs `cache:clear`, which flushes the database cache store (rate-limiter counters, locks, queue restart signal).
- Deployments: see §16.11.

## 15. Production readiness

**Ready to deploy**, after a UI smoke test of one create, one update and one attachment upload (§9) and after running `migrate` + `optimize` as above. Production performance has **not** been measured. The biggest production gains are *expected* from OPcache (if it is also off there), `config:cache`/`route:cache` (newly possible), the audit index (grows with data), and the serialization fix (grows with rows per response).

---

## 16. Automatic Deployment Cache Invalidation and Application Version Management

Goal: after a successful deployment, every user gets the new backend code and the new frontend without Ctrl+Shift+R, without logging out and without losing unsaved work. Covers both repositories: `cmms_backend` (branch `configuration-changes`) and `cmms_frontend` (branch `New-Opt`, `c:\laragon\www\cmms_frontend`).

> **What was and was not verified.** Everything below was tested locally: a separate Apache 2.4.71 instance with mod_php 8.3 and OPcache, serving a copy of the backend (throwaway database `cmms_deploy_test`, since dropped) and a live frontend directory, plus headless Chrome with a normal profile (HTTP cache on). The frontend API was mocked inside Chrome. **Production was not accessed** apart from one header request each to `https://cmms-shilpa-api.mydemosoftware.com/up` and `/api/profile`: the API sits behind **Cloudflare**, which hides the origin server type. The production frontend host is not known to me (`cmms-shilpa.mydemosoftware.com` does not resolve). The backend's atomic (symlink) mode could not be run on this Windows account (symlinks need Developer Mode); see §16.13.

### 16.1 Root causes of stale versions

| # | Cause | Evidence |
|---|---|---|
| RC-1 | The frontend's server config is not in the repository. Without `Cache-Control` on `index.html`, browsers cache it heuristically (typically 10% of the time since `Last-Modified`), so a reopened tab or a plain refresh can load the **old HTML referencing the old bundles**. Only Ctrl+Shift+R bypasses that. | No `.htaccess`, nginx or IIS config existed in `cmms_frontend`. The previous frontend report (§9.1 there) listed this as blocked. |
| RC-2 | Laravel config, route and event caches live on after a code update unless they are rebuilt. | Measured: with the Release B code in place and Release A caches, the new route answered **404** and config and event listeners were Release A's. |
| RC-3 | With the recommended production `opcache.validate_timestamps=0`, PHP keeps executing the old compiled files. **Rebuilding caches from the CLI does not help**, because the CLI and the web server have separate OPcaches. | Measured: after `artisan optimize` from the CLI, Apache still returned `code-A`, `config-A` and `X-App-Release: rel-A-0001`. |
| RC-4 | Queue workers are long-running processes that keep the code they started with. | Measured: the worker kept running until it received `queue:restart`. |
| RC-5 | Open tabs only applied an update on in-app navigation. A tab left idle stayed on the old release indefinitely, and nothing checked the version at start-up (stale cached HTML went unnoticed). Report downloads were not protected from an update reload. | Code review of `src/app/update/*`. |
| RC-6 | The production API sends `Cache-Control: no-cache, private`. That is not a reuse problem by itself (it forces revalidation), but it still lets browsers **store** sensitive records and audit data on disk and in the back/forward cache. | Production header request (Cloudflare `cf-cache-status: DYNAMIC`, so no edge caching). |
| RC-7 | There was no defined deployment order. Replacing `index.html` before the new assets exist, or deleting the old assets, breaks open tabs. | Measured in the earlier frontend rehearsal, and again in §16.12 (stale-chunk scenario). |

### 16.2 Caching mechanisms and what happens to each at deployment

| Mechanism | Where | Kept? | Invalidation |
|---|---|---|---|
| Config, route, event and compiled view caches | `bootstrap/cache/*.php`, `storage/framework/views` | Yes | Cleared individually, then rebuilt by `php artisan optimize` from the new code (§16.3) |
| Application cache store (`CACHE_STORE=database`) | `cache` table: rate limiters, locks, queue restart signal | Yes, **never flushed** | Not cleared. `optimize:clear` is deliberately not used because it runs `cache:clear`. The app stores no release-dependent data there (checked: only rate limiting and framework use). |
| Request-scoped memoization (`RequestCache`) | Memory, one request | Yes | Ends with each request, so it can never be stale |
| PHP OPcache | Web server memory | Yes (enable it in production) | Graceful reload of php-fpm or Apache by the deploy script, verified by the release header |
| Sanctum `last_used_at` throttle | Token rows | Yes | Not release-dependent; tokens and sessions are untouched by deployments |
| Browser HTTP cache | Each user's browser | Yes, for hashed assets only | Hashed filenames, plus no-store HTML and `version.json` (§16.5) |
| Frontend in-memory request cache (`requestCache.js`, 60 s) | Tab memory | Yes | Gone on reload; already token-scoped and invalidated by writes |
| Service worker, Cache Storage, IndexedDB, persisted React Query or Zustand | — | **None exist** (checked) | Nothing to invalidate; none introduced |
| `localStorage` | `LAST_WORKSPACE_KEY`, workflow choice | Yes | UI preferences that do not depend on the release; not cleared. `sessionStorage` (tokens) is never cleared by updates. |

### 16.3 Backend: Laravel caches, OPcache, queue workers

**Deploy script: `deploy/deploy.sh`** (bash; Linux servers, or Git Bash). Order of operations:
1. New code and `composer install --no-dev --optimize-autoloader` are in place.
2. `RELEASE` is written atomically (write a temporary file, then rename). The release id is `<UTC timestamp>-<git commit>` (e.g. `20261214103000-1f1f15f0`) or `--release-id`.
3. `config:clear`, `route:clear`, `event:clear`, `view:clear` and `clear-compiled`, then `php artisan optimize` (config, events, routes and views rebuilt from the new code). If `optimize` fails, the app runs *uncached on the new code*: slower, but never stale.
4. Migrations, only with `--migrate` (approved migrations only).
5. Atomic mode only: the `current` symlink is switched with one `rename`.
6. `php artisan queue:restart`. Workers finish their current job, then exit; the process manager starts them on the new code. Queued jobs are untouched.
7. Graceful PHP runtime reload: auto-detects running `php*-fpm` units, or Apache with mod_php, and runs `systemctl reload`. Override with `--php-reload "<command>"`. This is never done from PHP: `opcache_reset()` in the CLI does not touch the web server's OPcache, and there is no HTTP reset endpoint.
8. **Health check**: `GET <APP_URL>/up` must return 200 with `X-App-Release: <new id>`. This is the only reliable proof that the process serving HTTP runs the new code and config. If it fails, the script exits 1. Atomic mode rolls back automatically.

Concurrent deployments are prevented by a lock directory. Never touched: `.env`, sessions, tokens, the cache store, uploaded files, and the database (except `--migrate`).

**Release header: `App\Http\Middleware\PreventStaleResponses`** (global middleware) adds `X-App-Release` from `config('app.release')`. That value is read from `RELEASE` (or `APP_RELEASE`), restricted to `[A-Za-z0-9._-]{1,64}`, and baked into the config cache, so it is constant for the release and costs nothing per request.

**OPcache strategy (decide per server):**

| Server can be reloaded by the deploy (php-fpm / Apache with sudo or a sudoers rule) | Server cannot be reloaded (shared hosting, no sudo) |
|---|---|
| `opcache.validate_timestamps=0`, `revalidate_freq=0`, and keep the deploy script's reload. Fastest. | `opcache.validate_timestamps=1`, `revalidate_freq=0`. Changed files are picked up on the next request without a reload. OPcache stays on. |

Measured cost of `validate_timestamps=1` on this Windows machine: **8.9–13.5 ms → 35.4–37.3 ms per request** (alternating runs, `/api/release-probe`). Each request checks the modification time of about 500 included files, and that is slow on Windows. It was **not measured on Linux**, where those checks are much cheaper; expect a few milliseconds. Either setting is far better than OPcache off (about 850 ms of compile time per request locally, §3). `revalidate_freq=2` would amortize the checks but allows up to 2 s of stale code after a deployment. In both cases the deploy script's health check proves the result.

**Local development:** recommended Laragon block (not applied; see §16.13):
```ini
zend_extension=opcache
opcache.enable=1
opcache.enable_cli=0
opcache.memory_consumption=128
opcache.interned_strings_buffer=16
opcache.max_accelerated_files=20000
opcache.validate_timestamps=1
opcache.revalidate_freq=0
```
Measured with these settings: an edited PHP file was served on the very next request, with no restart. Keep the Laravel caches cleared locally, as before, so `.env`, config and route edits also apply immediately.

**Long-running processes found:** only the database queue worker (`ProcessExcelImportChunkJob`). There is no Octane, Horizon, scheduler entry (`routes/console.php` schedules nothing), or supervisor config in the repository. The workers' process manager must run `php <app>/artisan queue:work`. In atomic mode, point it at `<base>/current/artisan`.

### 16.4 Backend: HTTP cache policy for dynamic responses

`PreventStaleResponses` is registered **globally** (`bootstrap/app.php`), so it also covers responses that never reach a route: 401 from `auth:sanctum`, unknown-route 404, 405, 419, 422, 429, 5xx and CORS preflights. Every Laravel response (login, profile, permissions, dashboard, masters, planners, workflow stages and approvals, notifications, activity logs, audit trails, PDF reports, attachment downloads) gets:
```http
Cache-Control: no-store, no-cache, must-revalidate, private, max-age=0
Pragma: no-cache
Expires: 0
X-App-Release: <release id>
```
Symfony prints the directives in alphabetical order (`max-age=0, must-revalidate, no-cache, no-store, private`); the meaning is identical. A response that explicitly opts into caching (`public`, `max-age>0` or `s-maxage>0`) is left alone. No current endpoint does that (checked: the only explicit header is `PdfHelper`'s `private, no-store`, which the policy extends). Bodies, status codes, other headers, CORS and gzip are unchanged (tests and real Apache headers, §16.12).

Apache `public/.htaccess` (guarded by `<IfModule mod_headers.c>`): files served straight from `public/uploads/` (record attachments, report images) get the same no-store policy. Other static files are untouched.

### 16.5 Frontend: cache-control policy by resource type

Shipped in the build as `public/.htaccess` (Vite copies it into `dist/`; Apache or LiteSpeed needs `mod_rewrite` and `mod_headers`). nginx equivalent: `deploy/nginx-frontend.conf`.

| Resource | Cache-Control | Why |
|---|---|---|
| `index.html`, and **every SPA route** (`/login`, `/user/...`, deep links) | `no-cache, no-store, must-revalidate, max-age=0` + `Pragma`/`Expires` | Always the latest entry point, which names the latest bundles |
| `version.json` (and `manifest.json`, `*.webmanifest`, `sw.js` should they ever exist) | same | Open tabs must see the real deployed release |
| `/assets/*` (Vite content-hashed JS, CSS, fonts and images: 221 of 221 files hashed) | `public, max-age=31536000, immutable` | A changed file gets a new name, so a year-long cache is always safe |
| Other public files (`vidyagxp_logo.png`, `cmms_bg.jpg`, ...) | `no-cache` + ETag | Not hashed: stored but revalidated (cheap 304) |
| A missing `/assets/*` file | real **404** (never `index.html`) | An old tab learns that a new release exists instead of parsing HTML as JavaScript |
| `/.cmms-releases/`, `/.deploy.lock` | 404 | Deployment metadata is not public |

Compression: `mod_deflate` for HTML, CSS, JS, JSON and SVG (inert if the module is absent). Code splitting, lazy loading, minification and tree shaking are unchanged.

**CDN (Cloudflare fronts the API; probably the frontend too):** keep *Browser Cache TTL = Respect Existing Headers* and do not use *Cache Everything* on HTML. `scripts/deploy.mjs` can purge exactly `/`, `/index.html` and `/version.json` after each deployment (`CLOUDFLARE_ZONE_ID`, `CLOUDFLARE_API_TOKEN`, `--purge-url`), or run any CDN's command via `CDN_PURGE_COMMAND`. Hashed assets are never purged.

### 16.6 Release versioning

- **Frontend:** each build gets `<UTC timestamp>-<git commit>` (e.g. `20261214094911-a0cc82f7`, or a random suffix outside git; `CMMS_BUILD_ID` overrides it). It is compiled into the bundle and written to `dist/version.json` as `{ "version", "buildTime", "builtAt", "commit" }` (`builtAt` kept for compatibility). It is fixed at build time, never generated per request. The publisher refuses a build whose `version.json` does not match the id inside its JavaScript.
- **Backend:** separate id (§16.3), exposed as `X-App-Release`. Frontend and backend are versioned independently. A backend-only deployment does **not** reload any browser tab, because tabs compare frontend versions only.

### 16.7 Automatic version detection (open tabs)

`src/app/update/appVersion.js` fetches `/version.json?t=…` with `cache: "no-store"` (a few bytes):
- 2.5 s after start-up (catches HTML that came from a stale cache);
- when the tab gets focus or becomes visible again;
- when the browser comes back online;
- every `VITE_VERSION_CHECK_INTERVAL_MS` (default **5 min**, minimum 1 min) while visible;
- on in-app navigation;
- when a chunk fails to load, including Vite's `vite:preloadError` event.

Checks are de-duplicated, throttled to one a minute (except start-up, online, periodic and chunk failures), and skipped while offline or hidden. API calls never trigger checks. A tab that learns a version announces it to the other CMMS tabs over `BroadcastChannel("cmms-app-version")`, so they do not each have to poll.

### 16.8 Safe automatic refresh

A detected update is applied by a reload, but only when nothing can be lost:
- **Automatically when idle:** no keyboard, pointer, scroll or touch input for `VITE_UPDATE_IDLE_MS` (default **60 s**). Also requires:
  - no dirty form (`useUnsavedChanges`);
  - no open e-signature modal, nor any other visible dialog;
  - no write in flight (save, approval or workflow move, e-sign verification, upload);
  - **no report or attachment download in flight** (new: blob and arraybuffer GETs are counted);
  - no API request in flight;
  - **nothing typed on the current screen**. This new DOM-level check covers forms and dynamic grids that do not report themselves as dirty, such as calibration readings or checklist entries.
- **At a natural break:** route change (whatever was on the previous screen is gone with it), or right after start-up.
- **Otherwise deferred**, with a small non-blocking notice: *"A new version is available. The application will update automatically when your current work is complete."* (plus "Save or discard your changes first" when a form is dirty). "Update now" is available when safe.
- Before reloading, `index.html` is re-fetched with `cache: "reload"`, then a last safety check runs. The reload keeps the URL, so the user stays on the same screen.
- **No loops:** each version is attempted once (sessionStorage marker, 10 min). If a reload lands on the old build again (stale CDN or proxy), auto-reload stops and the notice says the browser is still loading the previous version.
- Never cleared: `sessionStorage` tokens (no logout), `localStorage` preferences, cookies.

### 16.9 Lazy-loaded chunk errors after a deployment

`src/routes/lazyPage.js` (existing, kept) classifies a failed chunk load:
- If `version.json` shows a newer release, it reloads onto it once, when safe.
- Otherwise it retries once.
- It ends in a recoverable error screen, never a blank page.

`vite:preloadError` now triggers an immediate version check. It is not prevented, so this recovery still runs. To make the failure rare in the first place, `scripts/deploy.mjs` **keeps previous releases' assets**: by default the newest 5 releases and anything deployed in the last 14 days.

### 16.10 Deployment automation

**Backend** (on the server):
```bash
# in place, after the code was updated (or let the script pull):
bash deploy/deploy.sh --git-pull [--migrate] --health-url https://<api-host>/up
# atomic releases (recommended where the vhost can point at <base>/current/public):
bash deploy/deploy.sh --atomic --base /var/www/cmms-api --repo <git url> --ref <branch|tag> [--migrate]
```
Atomic layout: `releases/<id>/`; `shared/.env`, `shared/storage`, `shared/public/uploads` (symlinked into each release; repository files such as `ReportLogo/` are copied in, user files are never deleted); `current` points at the live release. The new release is built and cached completely before the switch. Old releases are pruned to `--keep` (5).

**Frontend** (CI or the build machine; `--target` is the directory the web server serves):
```bash
npm ci && npm run build
node scripts/deploy.mjs --target /var/www/cmms-frontend --verify-url https://<frontend-host> [--purge-url https://<frontend-host>]
```
`scripts/deploy.mjs` steps:
1. Validates the build (all assets referenced by `index.html` exist; `version.json` matches the bundle).
2. Takes a lock.
3. Uploads new hashed assets next to the old ones.
4. Copies the other public files.
5. Verifies every asset is in place.
6. Atomically renames `index.html`, **then** `version.json`, so the new id is only announced once the release is complete.
7. Records the release (`.cmms-releases/`) and prunes expired assets.
8. Optionally purges the CDN and verifies the public URL (`version.json`, SPA fallback, `immutable` header on the entry bundle).

A failure before step 6 changes nothing visible. A failure while swapping restores the previous `index.html`.

No CI/CD pipeline exists in either repository (no `.github/`, GitLab or Jenkins config). These two scripts are the deployment automation. A pipeline only needs to call them with the server's paths and secrets.

### 16.11 Rollback

- Backend, atomic mode: `bash deploy/deploy.sh --atomic --base <base> --rollback` switches `current` to the previous release, restarts the workers, reloads PHP and checks health.
- Backend, in place: deploy the previous commit with `deploy/deploy.sh` (`git checkout <commit>`, then the script).
- Frontend: `node scripts/deploy.mjs --target <dir> --rollback [<version>]`. Its assets are still retained, so it is instant. Open tabs on the bad release see a different `version.json` and move back automatically, under the same safety rules.
- The release-header middleware can be disabled by removing one line in `bootstrap/app.php` (the response bodies never depended on it).

### 16.12 Test results

Automated:
- **Backend:** `php artisan test` passes 15 of 15. That is 13 new tests in `tests/Feature/PreventStaleResponsesTest.php` (200/401/404/405/422/500, preflight, PDF-style response, explicit public caching left alone, release header) plus the 2 existing tests.
- **Frontend:** `vitest` passes 145 of 145 across 22 files. That includes 19 new tests:
  - `autoUpdate.test.js`: idle, typed field, dirty form, write, download, in-flight request, dialog, start-up, interval configuration, `vite:preloadError`, cross-tab, once per version.
  - `deploy.test.mjs`: publish order, asset retention, invalid build, lock, rollback, pruning.
  - one download-tracking test.
- **Production build:** succeeds, 221 of 221 assets are content-hashed, and `.htaccess` and `version.json` are emitted.
- **Lint:** the frontend's ESLint config declares only 4 globals, so the repository already reports 927 `no-undef` errors (`setTimeout`, `fetch`, `process`, ...). New code adds only that same kind; the one real finding (an unused variable) was fixed. Not changed: fixing the ESLint config is unrelated cleanup.

Backend, Release A → B on a real Apache with mod_php and OPcache (`validate_timestamps=0`):

| Step | `code` | `config` | event listeners | new route | `X-App-Release` | queue job |
|---|---|---|---|---|---|---|
| A deployed with the script (11.6 s) | A | A | A | 404 | rel-A-0001 | job-A |
| B files copied in, nothing else | **A (stale)** | **A (stale)** | **A (stale)** | **404** | rel-A-0001 | — |
| Script with `--no-php-reload` (CLI rebuild only) | **A (stale)** | **A (stale)** | **A (stale)** | **404** | rel-A-0001 → **script exits 1**: "PHP is still running release rel-A-0001" | — |
| Full script | **B** | **B** | **A + B** | **200** | rel-B-0003 (health check passed) | **job-B** (worker exited with code 0 on the restart signal, was restarted, ran B with B's config) |

OPcache stayed enabled and all four Laravel caches were active after each deployment. Lock released on failure.

Real Apache headers (backend): 401, 404, 422, preflight 204 and 200 JSON all carried the full no-store policy and `X-App-Release`. `Access-Control-Allow-Origin` and `Content-Encoding: gzip` were unchanged. `/uploads/...` got no-store; `robots.txt` was untouched. The `HTTP/1.0` status line on 404 and 204 is **pre-existing**: it is identical with the middleware removed.

Backend performance, middleware on vs. off (ab, 400 sequential requests, OPcache on, same conditions):

| Endpoint | Without middleware | With middleware |
|---|---|---|
| `/up` | 8.0 / 8.4 ms | 7.6 / 8.0 ms |
| `/api/profile` (401) | 8.4 / 9.1 ms | 8.0 / 8.3 ms |
| `/api/release-probe` | 8.7 / 8.5 ms | 8.2 / 8.5 ms |

The overhead is not measurable. A first "with" run read about 22 ms on every endpoint; it was not reproducible under the same conditions and is discarded. Concurrency 10, 1,000 requests: 0 failures, 614 req/s.

Frontend, Release A → B through `scripts/deploy.mjs` on the real Apache with the shipped `.htaccess`, headless Chrome (`scripts/perf/release-e2e.mjs`): **42 of 42 checks passed.**

| # | Requirement | Result |
|---|---|---|
| 1 | Normal refresh loads Release B | PASS: `Page.reload` without cache bypass → B entry and B CSS |
| 2 | A tab opened after the deployment loads B | PASS |
| 8 | New JS and CSS bundles are used | PASS: entry hash changed; `--cmms-release-probe: "B"` applied |
| 9 | `version.json` names the new release and is never stored | PASS |
| 10, 11 | An idle open tab detects and applies B by itself | PASS: 5 s after the deployment (announced by another tab); exactly 1 reload |
| 12 | Unsaved form is not interrupted | PASS: not reloaded, typed value intact, notice shown; after the change was discarded and the user moved on, it updated |
| 13 | Work in progress is not interrupted | PASS: a tab with a request in flight was not reloaded for 15 s; it updated once the request completed (writes and e-sign are covered by unit tests) |
| 14 | Authentication survives | PASS: token kept in every reloaded tab; no redirect to `/login` |
| 15 | Lazy routes work on B | PASS: 3 routes |
| 16 | Outdated chunk references recover | PASS: Release A's chunk returned 404 → recovered onto B on the requested screen, no error screen |
| 17 | No infinite reload loop | PASS: 1 reload, then the "still loading the previous version" notice for 45 s, with `version.json` naming an unreachable release |
| 18, 19 | Cache headers | PASS: HTML and SPA routes no-store; hashed assets `immutable` and gzip; logo `no-cache` + 304; missing asset 404; metadata 404 |

Requirements 3–7 and 22 are covered by the backend table above, 20 by the unchanged `RequestCache`, 21 by `opcache_enabled: true` after every deployment, 23 by the test suites, 24 by the benchmarks, and 25 by the `--no-php-reload` run plus the publisher's validation and lock tests.

`scripts/deploy.mjs` command line against the live Apache: publish with `--verify-url` passed; rollback to the retained release worked. It correctly refused to roll back when nothing was retained, to re-publish the live release, to run with an unknown option, and to run while the lock was held.

The earlier frontend deploy rehearsal (`scripts/perf/deploy-rehearsal.mjs`, re-run as a regression check): **14 of 14 passed** (clean-tab update, stale-chunk recovery, dirty form blocks the update). Its first check was widened to accept the new idle update as well as the update on navigation. A first attempt stalled because the harness's DevTools calls have no timeout; it was running alongside my Apache restarts and benchmarks. The tab it was driving had updated correctly and kept its session; six minutes later the app's existing 5-minute idle logout ended that session. Re-run on its own, it passed. The new `release-e2e.mjs` passed 42 of 42 in **two** runs (idle tab updated 5 s and 4 s after the deployment).

### 16.13 Remaining production configuration and limitations

1. **Not verified in production.** The origin web server behind Cloudflare is unknown. On the server, run the backend script once and read its PHP-reload output; if it cannot reload, pass `--php-reload` or use `validate_timestamps=1`.
2. **Frontend host:** serve `scripts/deploy.mjs`'s `--target` directory with `AllowOverride All` (Apache or LiteSpeed) or include `deploy/nginx-frontend.conf` (nginx). For IIS, translate the table in §16.5. Then check once:
   ```bash
   curl -sI https://<frontend-host>/user/x | grep -i cache-control      # no-store
   curl -sI https://<frontend-host>/version.json | grep -i cache-control # no-store
   ```
3. **Backend PHP reload rights:** the deploy user needs root or a sudoers rule for `systemctl reload php8.3-fpm` (or `apache2`/`httpd`).
4. **Queue workers:** must run under supervisor or systemd with automatic restart. Otherwise `queue:restart` stops them and nothing restarts them.
5. **Atomic backend mode was not executed here.** Native symlinks are not permitted on this Windows account. It was syntax-checked only (`bash -n`), and the shared logic (caches, reload, health check, lock, failure exit) was exercised through in-place mode. Run it once on a staging Linux server before relying on it.
6. **Local Laragon OPcache was not changed.** Editing the shared Laragon `php.ini` was blocked in this session. Apply the §16.3 block and restart Laragon to get the local speed-up (about 850 ms → about 35 ms per request measured with these settings on this machine).
7. Tabs opened before this frontend version is deployed run the old update logic. They pick up this version on their next navigation or reload, and from then on the full behavior applies.
8. The frontend CSS probe used in testing existed only in a temporary copy of the source. No test markers were added to the shipped code.

### 16.14 Modified files

**cmms_backend**
- New: `app/Http/Middleware/PreventStaleResponses.php`: no-store policy for all Laravel responses, plus `X-App-Release`.
- New: `deploy/deploy.sh`: in-place and atomic deployment, cache rebuild, queue restart, PHP reload, health check, rollback.
- New: `tests/Feature/PreventStaleResponsesTest.php`: 13 tests.
- `bootstrap/app.php`: registers the middleware globally.
- `config/app.php`: `release` (from `RELEASE` or `APP_RELEASE`, validated).
- `public/.htaccess`: no-store for `/uploads/*` (guarded by `mod_headers`).
- `.gitignore`: `/RELEASE`, `/RELEASE.tmp`.
- `CMMS_BACKEND_OPTIMIZATION_REPORT.md`: this section, plus §12–14 pointers.

**cmms_frontend**
- `src/app/update/appVersion.js`:
  - start-up check;
  - configurable interval (5 min) and idle window (60 s);
  - automatic update when idle;
  - "typed on this screen" and open-dialog safety checks;
  - BroadcastChannel cross-tab announcements;
  - `vite:preloadError` hook.
- `src/app/update/UpdateManager.jsx`: resets the screen state on navigation; new notice wording.
- `src/services/api.js`: report and attachment downloads (blob/arraybuffer) block update reloads.
- `vite.config.js`: build id `<timestamp>-<git commit>`; `version.json` gains `buildTime` and `commit`; the id is validated.
- New: `public/.htaccess`: SPA fallback and cache policy (§16.5).
- New: `deploy/nginx-frontend.conf`: nginx equivalent.
- New: `scripts/deploy.mjs`: release publisher with rollback, retention, CDN purge and live verification.
- `package.json`: `npm run deploy`.
- New: `scripts/deploy.test.mjs`, `src/app/update/autoUpdate.test.js`; one new test in `src/services/apiOptimizations.test.js`.
- `vitest.config.js` and `src/test/setup.js`: run Node-environment script tests.
- New: `scripts/perf/release-e2e.mjs`: Release A → B browser test against a real server.
- `scripts/perf/deploy-rehearsal.mjs`: first check accepts the idle update.

No API endpoint, payload, response body, status code, business logic, authentication or audit behavior was changed.

---

## 17. API Request Parallelization, Concurrent Execution, and Page Loading Optimization

All numbers in this section are *measured* locally (Windows 11, 8 logical CPUs, 7.4 GB RAM) unless marked *expected*. Production was not load-tested. The only production contact was one TLS handshake to read the negotiated protocol (§17.7).

### 17.1 What actually caused "API 1 → API 2 → … → API 10"

The frontend was **not** awaiting its requests one after another. Earlier frontend passes had already parallelized page loading: a scan of every page found no sequential `await` chains between independent API calls. A real browser waterfall (headless Chrome, CDP) showed the page *creating* 9–12 requests within ~2 ms of each other. They still *completed* one after another, for these reasons (largest first):

| # | Cause | Where | Evidence (measured) |
|---|---|---|---|
| 1 | **The local backend processed one request at a time.** The dev frontend (`.env.development`) called `http://127.0.0.1:8000` = `php artisan serve`, PHP's built-in server. On Windows it cannot run multiple workers. | dev setup | Fetching the PM page's 12 APIs took 3.3–3.7 s **at every concurrency level 1–12**; per-request latency grew linearly with concurrency |
| 2 | **A CORS preflight before every API call, never cached.** The frontend (`:5173`) and the API (`:8000`) are different origins and every call carries `Authorization`, so the browser sends an `OPTIONS` first. Laravel's default `max_age` is 0. | backend config | 12 APIs → 24 HTTP requests. Each preflight boots Laravel (≈0.4–0.5 s locally without OPcache) |
| 3 | **Preflights answered as `HTTP/1.0` + `Connection: close`.** `HandleCors` returns before routing, so `Response::prepare()` never sets HTTP/1.1. | Laravel quirk | Every preflight opened and closed its own TCP connection (curl `-v`) |
| 4 | **Browser HTTP/1.1 limit of 6 connections per origin** in front of a slow server | browser | Requests waited up to 5.5 s in the browser queue (`queued` column below) |
| 5 | **OPcache off** in Laragon's `php.ini` (§3.1) | machine | Every request and every preflight ≈ 0.25–0.9 s of compile time |
| 6 | **Duplicate requests** from React StrictMode's dev double-mount: effects run, clean up and run again; uncached GETs (permissions, activity history, notifications, dashboard lists) went out twice | frontend (dev only) | 2–4 duplicates per page |
| 7 | **Dependent requests started after rendering, not after the data arrived.** Stage activities are fetched in an effect on `activeStageId`, which runs only after the whole panel form has rendered | frontend | `activities-list` started ≈ 700 ms after the record detail arrived (dev build) |
| 8 | **Windows Apache could not safely run requests in parallel either** (the `.env` thread race, §3.2), so moving to Apache alone produced random 500s | backend | 6 of 432 concurrent requests failed (`production.ERROR … sqlite`) |

Not causes (checked): no Axios queue, mutex, shared loading flag or token-refresh lock (Sanctum tokens, no refresh); API routes run no session middleware (no session locking) and no rate limiter (no per-request cache write); the profile request is shared with the start-up prefetch; the database is not a bottleneck (backend app time per request 30–120 ms, see `Server-Timing` below); MySQL `max_connections` 151 versus at most a few dozen concurrent PHP threads.

### 17.2 Frontend request dependency analysis (record panels)

| Level | Requests | Why it must wait |
|---|---|---|
| 0 | `GET /profile` | Auth gate (`AuthInitializer`/`ProtectedRoute`). Already started from `main.jsx` in parallel with the code download |
| 1 | Record detail, stage list (process id is a constant per page), permissions, activity history, departments, master lists, users, notifications | Independent. All start together, bounded only by the connection limit |
| 2 | Stage activities (needs the record's stage), calibration master data (needs the record's department and type), checklist (needs equipment and frequency, and loads only when its tab is opened) | Genuine dependencies on the record |

Classification: **critical** = profile, record detail, permissions (form editability and workflow buttons depend on them); **non-critical / background** = notifications badge, activity history, dropdown masters (each has its own loading state); **user-triggered** = checklist tab, saves, workflow moves, e-signatures, reports.

Equipment, Spare Instrument and Field Instrument panels wait for the record detail before loading activity history because *imported* records show none. That is a real dependency and was kept.

### 17.3 Frontend changes

1. **In-flight GET de-duplication** (`src/services/api.js`). A GET identical to one still in flight (same session token, URL, params, headers) shares that request. It is not a cache: the entry is removed when the request settles. Safety rules (covered by 7 new unit tests):
   - a write starting or finishing opens a new "epoch", so a GET issued after a save never joins a GET started before it;
   - every caller gets its own deep copy of the data;
   - blob/arraybuffer downloads and callers with their own `signal` are never shared;
   - failures reach every caller and are not remembered.
   This removes the StrictMode duplicates without removing StrictMode, and also covers components that request the same data at the same moment. Writes are never de-duplicated or retried (unchanged).
2. **Stage activities start as soon as the stage is known** (`prefetchStageActivities`, `workflowCommonApi.js`, called in all 17 record panels right after `setActiveStageId`). It goes through the existing shared `getAllActivites` cache, so the panel's effect joins the same request. There is no extra request, and error handling stays in the effect. Panels that skip activities for imported records only prefetch when the record is not imported.
3. **No stale record data after switching records** (`src/routes/KeyedByParams.jsx`, applied to all 50 parameterized routes). React Router reused the page instance when only `:recordId`/`:id` changed, so a slow response for record 17 could fill record 18's form. The page now remounts per parameter set: old responses go to an unmounted instance and are ignored, and form, stage and permission state start clean. Covered by a test that fails without the wrapper.
4. **Equipment Master panel:** activity history no longer waits for the record detail (it needs only the route id and the constant process id). **Equipment, Equipment Master, Spare and Field Instrument panels:** `setProcessId` keeps the previous value when the record returns the same id with a different type (`"16"` vs `16`), so activity history is not fetched twice.
5. **Dev server proxy** (`vite.config.js`, `.env.development`). The dev frontend now calls `/api` on its own origin, and Vite forwards `/api`, `/uploads` and `/storage` to `CMMS_API_PROXY_TARGET` (default `http://cmms_backend.test`, Laragon Apache, which is multi-threaded). Same origin means **no preflights at all** in development. Attachment and certificate links already resolve relative API URLs against the page origin, which the proxy serves. Override per machine in `.env.development.local`. Production builds are unaffected (`.env.production` is unchanged, and the proxy exists only in the dev server).

**React Query:** `@tanstack/react-query` is installed but unused; the app uses its own `requestCache` (shared promises, TTL, session-scoped keys, invalidation on writes) plus the new in-flight de-duplication. Migrating ~200 files to React Query would be a redesign with no measured benefit over this, so it was not done.

**Progressive rendering:** layout, header and navigation already render independently of page data, and dropdowns, activity history, permissions and stages each have their own loading state. The record form still waits for the record detail, which is deliberate: it prevents editing or saving a half-loaded record. With the changes above the detail arrives ≈ 1.2–1.3 s after navigation in the dev build instead of ≈ 5–9 s.

**Bounded concurrency:** not added. The measured optimum for this 8-CPU machine is 6–8 concurrent requests (§17.5), and the browser's HTTP/1.1 limit of 6 per origin already enforces that bound. A JavaScript queue would only add the serialization this work removes. Under HTTP/2 (production) the server's worker pool is the bound.

### 17.4 Backend changes

1. **Windows thread race fixed in code** (`bootstrap/app.php`, `app/Support/ReadOnlyProcessEnvAdapter.php`). On thread-safe PHP only (`PHP_ZTS`), `.env` values are written to the per-request `$_ENV`/`$_SERVER` instead of process-wide `putenv()`. The real OS/service environment is still **read** (an adapter over `getenv()` that never writes), so environment variables keep overriding `.env` exactly as before. Non-thread-safe builds (Linux PHP-FPM) are unaffected.
   - First attempt (`Env::disablePutenv()` alone): it fixed the race but stopped reading OS environment variables under the built-in server. That was caught in testing and replaced.
   - Verified: `DB_DATABASE=… php artisan …` and `DB_DATABASE=… php -S …` still override `.env`, plain CLI still reads `.env`, Apache `SetEnv` works.
   - **0 failures in 2 × 2,520 concurrent requests** (c = 1…24, Apache with and without OPcache, no config cache). Before the fix: 6 of 432.
2. **CORS preflight cache** (`config/cors.php`). Identical to Laravel's defaults except `max_age` = `CORS_MAX_AGE` (default 7200 s; browsers cap it, Chrome at 2 h). A browser that has checked a URL skips the `OPTIONS` round trip for it afterwards. The preflight answer only lists the allowed methods and headers; every real request is still authenticated and authorized (tests in `tests/Feature/CorsPreflightTest.php`).
3. **Preflights keep the connection open** (`app/Http/Middleware/MatchResponseProtocolVersion.php`, global). It aligns the status-line version of responses built before routing with the request (HTTP/1.1). Status, headers and body are unchanged. Verified: two preflights now reuse one connection.

No transaction, row lock (`moveStage` `lockForUpdate`), validation, audit or authorization code was touched.

### 17.5 Backend concurrency (measured)

The 12 APIs of the PM edit page were fetched as one batch, 6–15 batches per level, against a cloned database (`scripts/perf/concurrency.mjs`). Batch = wall time for all 12:

| Concurrency | Built-in server (`artisan serve`), OPcache off | Apache, OPcache off | Apache, OPcache on |
|---|---|---|---|
| 1 | 3,720 ms | 3,562 ms | 721–823 ms |
| 2 | 3,617 ms | 1,909–2,114 ms | 403–472 ms |
| 4 | 3,478 ms | 1,290–3,124 ms | 199–264 ms |
| 6 | 3,541 ms | 1,126–2,158 ms | 167–213 ms |
| 8 | 3,333 ms | 1,157–1,997 ms | **164–234 ms** |
| 12 | 3,416 ms | 1,096–1,596 ms | 182–239 ms |

The flat first column is the proof that the built-in server serializes. With OPcache the optimum is 6–8 concurrent requests; 12 and 24 are no faster (CPU-bound). Backend time per request (`Server-Timing app;dur`) is 30–45 ms with OPcache and 80–270 ms without. Apache without OPcache is noisy because the CPUs are busy compiling PHP.

### 17.6 Page loads: before and after (measured)

Headless Chrome against the real frontend (Vite dev server) and a real backend (cloned DB), cold browser profile per run, median of 3 runs (`scripts/perf/api-waterfall.mjs`). "Before" = original frontend code + `php artisan serve`-equivalent server + original CORS settings. "After" = new frontend code + Vite proxy + Apache with OPcache. The *after* runs were taken before change 17.3-2 (early stage activities), so that change's gain is **not** included below.

| Page | API Count Before | API Count After | Sequential Requests Before | Sequential Requests After | Loading Time Before | Loading Time After | Improvement % |
|---|---|---|---|---|---|---|---|
| Preventive Maintenance edit (`/user/preventive-maintenance-panel/17`) | 12 (+12 preflights) | 9 (0 preflights) | all 24 served one at a time | 0 (6 in parallel) | 10,877 ms | 2,129 ms | 80% |
| Calibration Planner edit (`/user/calibration-planner-panel/1`) | 14 (+14) | 10 (0) | all 28 | 0 | 15,296 ms | 2,082 ms | 86% |
| Unplanned PM edit (`/user/unplanned-preventive-maintenance-panel/24`) | 11 (+11) | 8 (0) | all 22 | 0 | 9,032 ms | 1,691 ms | 81% |
| Equipment Master edit (`/user/equipment-master-panel/1242`) | 10 (+10) | 8 (0) | all 20 | 0 | 7,612 ms | 1,632 ms | 79% |
| Engineering dashboard (`/user/engineering-dashboard`) | 7 (+7) | 4 (0) | all 14 | 0 | 5,473 ms | 1,292 ms | 76% |

"Loading time" = navigation start until the last API response. Time until the record form showed data: PM 7,860 → 2,040 ms, Calibration 9,645 → 1,774 ms, Unplanned PM 6,859 → 1,608 ms, Equipment Master 4,903 → 1,549 ms. Duplicates per page before: 2–4; after: 0. The dashboard's two remaining `record-notifications` calls are different queries (header badge and notification popup). Error rate: 0 in both. An earlier, separate *before* run showed the same pattern (PM 9.6 s, Calibration 12.7 s). Absolute numbers vary ±20% between runs on this machine.

Waterfall, PM edit page, median run. `queued` = time spent waiting in the browser before sending:

```
BEFORE (artisan serve, OPcache off)           start  queued   end
  OPTIONS /profile                               398      0    822
  GET     /profile                               393    431   1336
  GET     record-notifications (x2, + 2 OPTIONS) 1660   3820   7874
  GET     show-preventive-maintenance-record/17 1970   1664   6138
  GET     user-record-permission/17 (x2)        1970   5086   8382
  GET     user-activity-history/17/8 (x2)       1971   5519   8669
  … 6 more OPTIONS, each 0.2–0.4 s, one at a time
  GET     activities-list/43                    6667   1420   8973   (+1 OPTIONS)
AFTER (Vite proxy → Apache + OPcache)
  GET     /profile                               405      1    535
  GET     record-notifications                   864      1    998
  GET     departments, equipment masters, record/17,
          stages-list/8, permission/17,
          activity-history/17/8   (all six)     1184    1–3   1299–1344
  GET     activities-list/43                    2041      2   2129
```

Not measured (the user stopped the remaining test matrix): warm reloads with the preflight cache in cross-origin mode, SPA navigation between records, multiple tabs, and the production build. Unit and regression tests cover the behaviour of these paths (§17.9), but not their timing.

### 17.7 Production

- **Protocol:** the production API (`cmms-shilpa-api…`) negotiates **HTTP/2 over TLS 1.3** (ALPN, one handshake). Browsers therefore multiplex all API calls over one connection there; the 6-connection limit (cause 4) is a local-only problem.
- **Preflights:** production is cross-origin too, so cause 2 applies there. After deployment each preflighted URL is checked at most once per 2 h per browser. Record-specific URLs (`/show-…/17`) still get one preflight on first visit. Removing preflights entirely needs the API served under the frontend's own origin (e.g. a reverse-proxied `/api` path on the frontend host). That is an infrastructure change that was not made.
- **Backend:** production must keep OPcache on and enough PHP workers for 6–12 parallel requests per open page (PHP-FPM `pm.max_children` sized to RAM, §12). Unknown whether production runs Windows; if it does, the §17.4-1 fix applies there too.
- *Expected:* smaller gains than locally, because production already has HTTP/2 and presumably OPcache. The preflight cache and the frontend fixes still remove round trips there.

### 17.8 Compatibility with automatic deployment cache invalidation (§16)

- Nothing new is cached across releases: the in-flight de-duplication lives only for the duration of a request, and the shared lookup cache (`requestCache`) is unchanged.
- API responses keep `Cache-Control: no-store` and `X-App-Release` (both still set by `PreventStaleResponses`, which now runs inside `MatchResponseProtocolVersion`).
- The preflight cache stores only "this origin may send GET with Authorization", which no release changes (`allowed_*` = `*`). It is not an HTTP response cache, and it does not affect `version.json` (same-origin, fetched with `no-store`).
- `deploy/deploy.sh` needs no change: `config/cors.php` is picked up by `config:cache`.

### 17.9 Regression testing

- Frontend: `npx vitest run` → **23 files, 153 tests passed** (new: 7 de-duplication tests in `api.test.js`, 1 record-switch test in `KeyedByParams.test.jsx`). ESLint on all changed files: 212 errors before and 212 after (all pre-existing `react-hooks` findings; none added).
- Backend: `php artisan test` → **19 tests passed** (new: 4 in `CorsPreflightTest.php`).
- Concurrency: 0 errors in 5,040 concurrent requests after the fix (§17.4).
- Page loads: all 30 measured page loads ended on the requested page with 0 failed API calls.
- Not done: a manual click-through of save, workflow-move and e-sign flows in a browser. Those code paths were not modified, but a smoke test before release is recommended.

### 17.10 Local configuration

Done in this work (no machine-level change):
- `.env.development`: `VITE_API_URL=/api`, `CMMS_API_PROXY_TARGET=http://cmms_backend.test`. Restart `npm run dev` if it does not restart itself. `php artisan serve` is no longer needed.

Still needed, by you (machine-level, it affects every Laragon site):
- **Enable OPcache** in `C:\laragon\bin\php\php-8.3.37-Win32-vs16-x64\php.ini`, then restart Apache from Laragon. This is the largest remaining local gain: about 5x per request (§17.5).
  ```ini
  zend_extension=opcache
  opcache.enable=1
  opcache.validate_timestamps=1   ; picks up code edits without manual clearing
  opcache.revalidate_freq=0
  opcache.memory_consumption=256
  opcache.max_accelerated_files=20000
  ```
- Apache threads: the default `ThreadsPerChild` (64) is enough; the measured optimum is 6–8 concurrent requests per page, and MySQL allows 151 connections. No change recommended.
- HTTP/2 locally needs TLS (`mod_http2` plus Laragon SSL). Not worth it with the proxy: one page's 9–12 requests within 6 connections cost about one extra round trip of ~100 ms.

### 17.11 Remaining limitations

1. One genuine dependency level remains on record pages (stage activities, calibration master data). An additive "page initialization" endpoint (record + current-stage activities) was evaluated. It would save one round trip (~85–120 ms measured) but requires changing 17 panels and a new endpoint contract, so it was **not** implemented. Starting the dependent request early (17.3-2) removes most of that gap without an API change.
2. After a record arrives, rendering the large antd form takes ≈ 0.7 s of main-thread time in the **dev** build (StrictMode double render, unminified React). Production builds are faster. The form itself was not redesigned.
3. Requests for a page the user has already left are not aborted (no `AbortController` per page). Their results are ignored (unmounted page) and they finish within ~100 ms on a concurrent backend. Aborting them globally would trigger the pages' error toasts, which would need changes in every page.
4. StrictMode still double-mounts in development. Duplicate *requests* are gone, but effects still run twice in dev (this does not happen in production builds).

### 17.12 Modified files

**cmms_backend**
- `bootstrap/app.php`: thread-safe `.env` loading; registers `MatchResponseProtocolVersion`.
- New: `app/Support/ReadOnlyProcessEnvAdapter.php`, `app/Http/Middleware/MatchResponseProtocolVersion.php`, `config/cors.php`, `tests/Feature/CorsPreflightTest.php`.
- `CMMS_BACKEND_OPTIMIZATION_REPORT.md`: this section, the §1 pointer and the §13 note.

**cmms_frontend**
- `src/services/api.js` (in-flight GET de-duplication), `src/services/api.test.js`.
- `src/services/usersApi/workflowCommonApi.js` (`prefetchStageActivities`), and the 17 record panels (one call each).
- New: `src/routes/KeyedByParams.jsx`, `src/routes/KeyedByParams.test.jsx`; `src/routes/UserRoutes.jsx`, `src/routes/AdminRoutes.jsx` (50 parameterized routes wrapped).
- `src/pages/user/{Equipment,EquipmentMaster,SpareInstrumentMaster,FieldInstruments}/*Panel.jsx`: process-id stability; Equipment Master activity history ungated.
- `vite.config.js` (dev proxy), `.env.development`.
- New tools: `scripts/perf/api-waterfall.mjs` (browser waterfall), `scripts/perf/concurrency.mjs` (concurrency sweep), `scripts/perf/waterfall-compare.mjs` (table).

### 17.13 Deployment

1. Backend: deploy as usual with `deploy/deploy.sh` (§16.10). It runs `config:cache`, so `config/cors.php` takes effect. Optional `.env`: `CORS_MAX_AGE` (default 7200).
2. Frontend: `npm run build` and `node scripts/deploy.mjs --target <web root>` (§16.10). Production uses `.env.production` (unchanged).
3. Verify once after deployment:
   ```bash
   curl -si -X OPTIONS https://<api-host>/api/profile -H "Origin: https://<frontend-host>" \
        -H "Access-Control-Request-Method: GET" -H "Access-Control-Request-Headers: authorization" \
        | grep -iE "^HTTP|access-control-max-age"      # HTTP/1.1 (or 2) 204, max-age 7200
   ```
4. Rollback: revert the commits; or set `CORS_MAX_AGE=0` and re-run `config:cache` to restore the old preflight behavior alone.

---

## Appendix A – Full GET benchmark (in-process, p50/p95 ms, best of 2 alternating runs × 7 iterations)

Improvement %: positive = faster. "Pass (identical, N)" = byte-identical body with status N. "Pass*" = body differs for the documented reasons in §9.

| Endpoint | Before p50 | After p50 | Improvement % | Before p95 | After p95 | Before Queries | After Queries | Test Status |
|---|---|---|---|---|---|---|---|---|
| `api/profile` | 4.0 | 4.0 | +1% | 47.9 | 51.5 | 4 | 4 | Pass (identical, 200) |
| `api/role-based-users` | 4.8 | 4.7 | +2% | 8.2 | 6.7 | 5 | 5 | Pass (identical, 200) |
| `api/admin/user-activity-logs` | 5.9 | 5.4 | +8% | 15.9 | 15.7 | 6 | 6 | Pass (identical, 200) |
| `api/admin/departments-listing` | 4.6 | 4.6 | -0% | 9.2 | 6.8 | 4 | 4 | Pass (identical, 200) |
| `api/admin/department-detail/2` | 3.6 | 3.5 | +2% | 4.5 | 5.6 | 4 | 4 | Pass (identical, 200) |
| `api/admin/roles-listing` | 8.8 | 6.2 | +30% | 12.0 | 10.6 | 6 | 6 | Pass (identical, 200) |
| `api/admin/role-detail/2` | 5.7 | 5.4 | +6% | 7.0 | 7.1 | 6 | 6 | Pass (identical, 200) |
| `api/admin/users-pid` | 3.2 | 4.3 | -34% | 5.5 | 5.4 | 4 | 4 | Pass (identical, 200) |
| `api/admin/users-listing` | 10.1 | 8.9 | +12% | 13.1 | 12.7 | 7 | 7 | Pass (identical, 200) |
| `api/admin/user-detail/2` | 5.5 | 5.5 | -1% | 7.6 | 7.4 | 6 | 6 | Pass (identical, 200) |
| `api/admin/audit-listing` | 4.5 | 4.2 | +8% | 21.8 | 18.8 | 4 | 4 | Pass (identical, 200) |
| `api/user/process-list` | 6.0 | 4.7 | +22% | 11.8 | 7.1 | 4 | 4 | Pass (identical, 200) |
| `api/user/stages-list/1` | 4.8 | 4.6 | +4% | 7.4 | 7.1 | 5 | 5 | Pass (identical, 200) |
| `api/user/activities-list/1` | 3.8 | 3.6 | +6% | 5.5 | 5.5 | 4 | 4 | Pass (identical, 200) |
| `api/user/get-calibration-planner-records` | 9.7 | 9.1 | +6% | 13.9 | 13.1 | 9 | 9 | Pass (identical, 200) |
| `api/user/get-calibration-management-records` | 11.8 | 9.9 | +16% | 18.0 | 43.6 | 9 | 9 | Pass (identical, 200) |
| `api/user/get-preventive-planner-records` | 9.1 | 8.4 | +7% | 12.0 | 9.7 | 9 | 9 | Pass (identical, 200) |
| `api/user/get-preventive-maintenance-records` | 10.6 | 8.9 | +16% | 12.1 | 9.4 | 9 | 9 | Pass (identical, 200) |
| `api/user/show-calibration-planner-record/8` | 12.4 | 11.8 | +5% | 19.8 | 17.4 | 14 | 14 | Pass (identical, 200) |
| `api/user/calibration-planner-singleReport/8` | 341.9 | 329.9 | +4% | 446.3 | 422.6 | 18 | 17 | Pass (identical, 200) |
| `api/user/calibration-audit-listing/8` | 19.5 | 20.2 | -3% | 33.0 | 25.0 | 15 | 15 | Pass (identical, 200) |
| `api/user/calibration-audit-report/8` | 1311.4 | 1260.3 | +4% | 1346.1 | 1342.8 | 16 | 15 | Pass (identical, 200) |
| `api/user/show-calibration-management-record/9` | 12.9 | 10.4 | +19% | 72.8 | 18.0 | 13 | 13 | Pass (identical, 200) |
| `api/user/calibration-management-singleReport/9` | 310.8 | 289.6 | +7% | 339.9 | 336.8 | 14 | 14 | Pass (identical, 200) |
| `api/user/calibration-management-audit/9` | 26.5 | 25.5 | +4% | 28.6 | 29.0 | 17 | 15 | Pass (identical, 200) |
| `api/user/show-preventive-planner-record/16` | 9.8 | 9.0 | +8% | 59.4 | 11.9 | 11 | 11 | Pass (identical, 200) |
| `api/user/preventive-planner-singleReport/16` | 327.6 | 320.0 | +2% | 384.0 | 339.1 | 15 | 14 | Pass (identical, 200) |
| `api/user/preventive-planner-audit-listing/16` | 32.8 | 35.0 | -7% | 69.7 | 51.1 | 15 | 15 | Pass (identical, 200) |
| `api/user/show-preventive-maintenance-record/17` | 9.2 | 8.2 | +11% | 59.1 | 10.4 | 10 | 10 | Pass (identical, 200) |
| `api/user/preventive-maintenance-audit-listing/17` | 13.5 | 14.3 | -6% | 17.3 | 17.7 | 16 | 16 | Pass (identical, 200) |
| `api/user/preventive-maintenance-singleReport/17` | 289.6 | 291.4 | -1% | 361.7 | 350.5 | 14 | 11 | Pass (identical, 200) |
| `api/user/equipment-master-records` | 4.4 | 4.4 | -1% | 11.4 | 5.9 | 3 | 3 | Pass* (500) |
| `api/user/generate-record-number/1` | 4.8 | 4.2 | +12% | 6.8 | 6.0 | 5 | 5 | Pass (identical, 200) |
| `api/user/user-record-permission/8` | 5.3 | 6.6 | -24% | 8.1 | 7.4 | 7 | 7 | Pass (identical, 200) |
| `api/user/view-instrument-master-attachment/1` | 4.3 | 4.0 | +6% | 5.5 | 6.9 | 4 | 4 | Pass (identical, 200) |
| `api/user/user-activity-history/8/1` | 7.4 | 8.5 | -15% | 8.3 | 10.5 | 8 | 8 | Pass (identical, 200) |
| `api/user/all-equipment-masters` | 7.9 | 7.0 | +11% | 14.2 | 10.7 | 4 | 4 | Pass (identical, 200) |
| `api/user/equipment-master-listing` | 12.1 | 9.5 | +21% | 19.4 | 13.2 | 8 | 8 | Pass (identical, 200) |
| `api/user/equipment-master-detail/1` | 6.2 | 7.0 | -12% | 10.4 | 8.6 | 7 | 7 | Pass (identical, 200) |
| `api/user/equipment-master-checklist/1242/monthly` | 3.5 | 4.8 | -37% | 7.2 | 6.6 | 4 | 4 | Pass (identical, 200) |
| `api/user/instruments/audit-trail/1` | 4.5 | 5.3 | -19% | 6.6 | 6.6 | 5 | 5 | Pass (identical, 200) |
| `api/user/instrument-record-permission/1` | 5.5 | 6.3 | -16% | 6.5 | 7.5 | 7 | 7 | Pass (identical, 200) |
| `api/user/instrument-singleReport/1` | 223.5 | 219.3 | +2% | 268.1 | 253.3 | 6 | 6 | Pass (identical, 200) |
| `api/user/all-fields-instrument-masters` | 9.9 | 9.0 | +9% | 15.6 | 13.0 | 5 | 5 | Pass (identical, 200) |
| `api/user/fields-instrument-master-listing` | 12.5 | 10.2 | +19% | 15.8 | 11.1 | 9 | 8 | Pass (identical, 200) |
| `api/user/fields-instrument-master-detail/11399` | 7.8 | 6.1 | +22% | 8.3 | 8.2 | 7 | 7 | Pass (identical, 200) |
| `api/user/fields-instrument-master-checklist/1242/monthly` | 3.9 | 3.6 | +7% | 5.2 | 4.8 | 4 | 4 | Pass (identical, 404) |
| `api/user/fields-instruments/audit-trail/11399` | 5.4 | 4.9 | +10% | 6.5 | 6.0 | 5 | 5 | Pass (identical, 200) |
| `api/user/fieldInstrument-singleReport/11399` | 231.4 | 233.1 | -1% | 306.5 | 251.0 | 8 | 8 | Pass (identical, 200) |
| `api/user/field-instrument-record-permission/11399` | 6.5 | 7.6 | -16% | 50.1 | 8.5 | 7 | 7 | Pass (identical, 200) |
| `api/user/filter-equipment-masters` | 4.1 | 4.7 | -15% | 6.3 | 8.2 | 3 | 3 | Pass* (500) |
| `api/user/equipment-master-audit-listing/1242` | 4.9 | 4.2 | +13% | 6.4 | 5.8 | 4 | 4 | Pass (identical, 200) |
| `api/user/get-field-instrument-planner-records` | 4.8 | 4.2 | +12% | 5.8 | 5.5 | 3 | 3 | Pass* (500) |
| `api/user/get-all-field-instrument-planner-records` | 4.7 | 4.2 | +10% | 6.1 | 6.9 | 3 | 3 | Pass* (500) |
| `api/user/show-field-instrument-planner-record/8` | 9.5 | 8.1 | +15% | 17.7 | 14.8 | 10 | 10 | Pass (identical, 200) |
| `api/user/field-instrument-planner-singleReport/8` | 1025.1 | 670.6 | +35% | 1183.5 | 735.8 | 10 | 9 | Pass* (200) |
| `api/user/field-instrument-planner-audit-listing/8` | 20.6 | 20.3 | +2% | 32.6 | 26.2 | 15 | 15 | Pass (identical, 200) |
| `api/user/addendum-field-instrument-planner-records` | 8.9 | 10.2 | -14% | 11.1 | 11.3 | 9 | 9 | Pass (identical, 200) |
| `api/user/show-addendum-field-instrument-planner-record/12` | 10.7 | 10.8 | -1% | 14.2 | 20.8 | 13 | 13 | Pass (identical, 200) |
| `api/user/addendum-field-instrument-planner-audit/12` | 11.4 | 11.4 | -1% | 16.6 | 17.1 | 15 | 15 | Pass (identical, 200) |
| `api/user/addendum-field-instrument-planner-singleReport/12` | 314.6 | 301.7 | +4% | 338.9 | 368.3 | 15 | 13 | Pass (identical, 200) |
| `api/user/all-spare-instrument-masters` | 7.6 | 6.7 | +12% | 15.4 | 11.7 | 5 | 5 | Pass (identical, 200) |
| `api/user/spare-instrument-master-listing` | 10.4 | 8.2 | +22% | 11.1 | 9.8 | 8 | 8 | Pass (identical, 200) |
| `api/user/spare-instrument-master-detail/1` | 5.9 | 7.0 | -18% | 8.4 | 9.6 | 7 | 7 | Pass (identical, 200) |
| `api/user/spare-instruments/audit-trail/1` | 4.9 | 5.3 | -7% | 6.1 | 5.8 | 5 | 5 | Pass (identical, 200) |
| `api/user/spare-instrument-singleReport/1` | 225.0 | 225.3 | -0% | 293.4 | 245.9 | 6 | 6 | Pass (identical, 200) |
| `api/user/all-department-equipment-masters` | 9.1 | 7.5 | +17% | 12.9 | 11.9 | 5 | 5 | Pass (identical, 200) |
| `api/user/all-department-equipment-masters-data` | 147.3 | 80.5 | +45% | 201.6 | 89.1 | 5 | 4 | Pass (identical, 200) |
| `api/user/department-equipment-master-listing` | 14.1 | 11.0 | +22% | 16.4 | 12.7 | 9 | 9 | Pass (identical, 200) |
| `api/user/department-equipment-master-detail/1242` | 7.5 | 6.8 | +10% | 9.2 | 8.4 | 7 | 7 | Pass (identical, 200) |
| `api/user/equipment-master/audit-trail/1242` | 6.0 | 5.0 | +16% | 6.9 | 6.8 | 5 | 5 | Pass (identical, 200) |
| `api/user/equipment-master-report/1242` | 229.0 | 229.3 | -0% | 286.2 | 267.8 | 8 | 7 | Pass (identical, 200) |
| `api/user/department-equipment-record-permission/1242` | 6.3 | 6.7 | -6% | 8.2 | 9.4 | 7 | 7 | Pass (identical, 200) |
| `api/user/preventive-addendum-listing` | 8.5 | 8.9 | -4% | 9.6 | 10.0 | 9 | 9 | Pass (identical, 200) |
| `api/user/preventive-addendum-detail/18` | 9.8 | 9.8 | -0% | 12.9 | 14.6 | 11 | 11 | Pass (identical, 200) |
| `api/user/preventive-addendum-report/18` | 302.4 | 294.6 | +3% | 354.2 | 323.1 | 15 | 14 | Pass (identical, 200) |
| `api/user/preventive-addendum/audit-trail/18` | 13.5 | 14.9 | -10% | 15.5 | 17.8 | 15 | 15 | Pass (identical, 200) |
| `api/user/import-excel/45` | 4.4 | 4.7 | -6% | 8.0 | 8.6 | 4 | 4 | Pass (identical, 200) |
| `api/user/dashboard-count` | 52.8 | 8.1 | +85% | 62.1 | 10.3 | 11 | 9 | Pass (identical, 200) |
| `api/user/user-departments-listing` | 5.3 | 4.9 | +8% | 6.8 | 7.1 | 4 | 4 | Pass (identical, 200) |
| `api/user/get-master-data/2/instrument_masters` | 5.0 | 5.3 | -6% | 8.2 | 8.4 | 5 | 5 | Pass (identical, 200) |
| `api/user/get-master-data/2/field_instrument_master` | 35.6 | 37.6 | -6% | 39.4 | 41.6 | 5 | 5 | Pass (identical, 200) |
| `api/user/get-master-data/2/spare_instrument_master` | 4.6 | 6.0 | -31% | 6.9 | 8.4 | 5 | 5 | Pass (identical, 200) |
| `api/user/get-master-data/2/equipment_master` | 12.2 | 13.6 | -11% | 14.9 | 15.2 | 5 | 5 | Pass (identical, 200) |
| `api/user/get-master-data-global/instrument_masters` | 4.3 | 5.5 | -28% | 6.6 | 8.4 | 4 | 4 | Pass (identical, 200) |
| `api/user/get-master-data-global/field_instrument_master` | 3.8 | 4.5 | -19% | 6.2 | 5.3 | 3 | 3 | Pass (identical, 422) |
| `api/user/get-master-data-global/spare_instrument_master` | 5.2 | 4.5 | +15% | 6.1 | 6.3 | 4 | 4 | Pass (identical, 200) |
| `api/user/get-master-data-global/equipment_master` | 3.9 | 3.8 | +2% | 5.2 | 5.5 | 3 | 3 | Pass (identical, 422) |
| `api/user/addendum-calibration-management-records` | 5.8 | 4.2 | +27% | 9.3 | 6.0 | 3 | 3 | Pass* (500) |
| `api/user/show-addendum-calibration-management-record/13` | 13.3 | 15.0 | -12% | 24.8 | 20.1 | 18 | 18 | Pass (identical, 200) |
| `api/user/addendum-calibration-management-singleReport/13` | 279.0 | 280.4 | -1% | 336.5 | 310.3 | 13 | 13 | Pass (identical, 200) |
| `api/user/addendum-calibration-management-audit/13` | 26.9 | 27.6 | -3% | 31.6 | 30.5 | 16 | 15 | Pass (identical, 200) |
| `api/user/addendum-preventive-management-records` | 5.9 | 4.5 | +24% | 7.2 | 6.0 | 3 | 3 | Pass* (500) |
| `api/user/show-addendum-peventive-management-record/19` | 10.1 | 8.3 | +18% | 19.2 | 10.7 | 10 | 10 | Pass (identical, 200) |
| `api/user/addendum-peventive-management-singleReport/19` | 292.8 | 297.8 | -2% | 463.2 | 326.1 | 15 | 13 | Pass (identical, 200) |
| `api/user/addendum-peventive-management-audit/19` | 13.7 | 13.9 | -2% | 15.7 | 16.2 | 16 | 16 | Pass (identical, 200) |
| `api/user/unplanned-calibration-records` | 9.3 | 10.2 | -9% | 15.8 | 11.4 | 9 | 9 | Pass (identical, 200) |
| `api/user/show-unplanned-calibration-record/14` | 9.9 | 12.5 | -27% | 15.4 | 13.3 | 14 | 14 | Pass (identical, 200) |
| `api/user/unplanned-calibration-singleReport/14` | 291.9 | 276.3 | +5% | 340.4 | 285.0 | 16 | 14 | Pass (identical, 200) |
| `api/user/unplanned-calibration-audit/14` | 13.2 | 12.6 | +5% | 16.8 | 18.6 | 15 | 15 | Pass (identical, 200) |
| `api/user/unplanned-calibration-management-records` | 4.7 | 4.4 | +6% | 8.3 | 5.2 | 3 | 3 | Pass* (500) |
| `api/user/show-unplanned-calibration-management-record/23` | 9.7 | 9.6 | +1% | 16.3 | 13.6 | 11 | 11 | Pass (identical, 200) |
| `api/user/unplanned-calibration-management-singleReport/23` | 267.8 | 264.3 | +1% | 315.3 | 290.2 | 13 | 13 | Pass (identical, 200) |
| `api/user/unplanned-calibration-management-audit/23` | 24.9 | 19.9 | +20% | 38.5 | 24.3 | 14 | 14 | Pass (identical, 200) |
| `api/user/record-notifications` | 15.0 | 11.1 | +26% | 62.5 | 13.2 | 8 | 8 | Pass (identical, 200) |
| `api/user/unplanned-preventive-planner-records` | 9.7 | 9.7 | +0% | 12.2 | 10.6 | 9 | 9 | Pass (identical, 200) |
| `api/user/show-unplanned-preventive-planner-record/22` | 8.9 | 8.5 | +4% | 12.8 | 12.0 | 10 | 10 | Pass (identical, 200) |
| `api/user/unplanned-preventive-planner-report/22` | 269.5 | 274.5 | -2% | 331.4 | 294.4 | 12 | 12 | Pass (identical, 200) |
| `api/user/unplanned-preventive-planner-audit/22` | 11.5 | 12.4 | -8% | 36.0 | 16.4 | 15 | 15 | Pass (identical, 200) |
| `api/user/show-unplanned-preventive-maintenance-record/25` | 9.4 | 9.3 | +2% | 16.8 | 11.9 | 10 | 10 | Pass (identical, 200) |
| `api/user/unplanned-preventive-maintenance-report/25` | 225.0 | 216.9 | +4% | 273.0 | 233.3 | 13 | 13 | Pass (identical, 200) |
| `api/user/unplanned-preventive-maintenance-audit/25` | 13.8 | 11.9 | +14% | 21.4 | 17.5 | 16 | 16 | Pass (identical, 200) |
| `api/user/equipment-master-listing?search=a&per_page=25` | 19.6 | 13.6 | +30% | 25.1 | 15.5 | 8 | 8 | Pass (identical, 200) |
| `api/user/equipment-master-listing?page=2` | 12.2 | 10.8 | +11% | 16.5 | 13.6 | 8 | 8 | Pass (identical, 200) |
| `api/user/fields-instrument-master-listing?search=a&per_page=25` | 24.1 | 19.0 | +21% | 29.2 | 23.7 | 8 | 8 | Pass (identical, 200) |
| `api/user/fields-instrument-master-listing?page=2` | 13.6 | 11.0 | +19% | 15.1 | 14.0 | 8 | 8 | Pass (identical, 200) |
| `api/user/spare-instrument-master-listing?search=a&per_page=25` | 11.1 | 9.6 | +13% | 12.2 | 11.4 | 8 | 8 | Pass (identical, 200) |
| `api/user/spare-instrument-master-listing?page=2` | 5.3 | 5.7 | -8% | 6.6 | 7.4 | 5 | 5 | Pass (identical, 200) |
| `api/user/department-equipment-master-listing?search=a&per_page=25` | 24.1 | 16.2 | +33% | 30.3 | 16.9 | 9 | 9 | Pass (identical, 200) |
| `api/user/department-equipment-master-listing?page=2` | 14.2 | 10.3 | +27% | 15.5 | 12.8 | 10 | 9 | Pass (identical, 200) |
| `api/user/get-calibration-planner-records?search=a&per_page=25` | 11.9 | 10.4 | +12% | 15.6 | 12.4 | 9 | 9 | Pass (identical, 200) |
| `api/user/get-calibration-planner-records?page=2` | 5.6 | 5.5 | +2% | 8.3 | 9.6 | 5 | 5 | Pass (identical, 200) |
| `api/user/get-calibration-management-records?search=a&per_page=25` | 13.8 | 17.4 | -26% | 16.7 | 21.4 | 9 | 9 | Pass (identical, 200) |
| `api/user/get-calibration-management-records?page=2` | 6.1 | 6.8 | -11% | 7.5 | 10.6 | 5 | 5 | Pass (identical, 200) |
| `api/user/get-preventive-maintenance-records?search=a&per_page=25` | 13.2 | 11.2 | +15% | 14.9 | 14.9 | 9 | 9 | Pass (identical, 200) |
| `api/user/get-preventive-maintenance-records?page=2` | 7.2 | 5.8 | +20% | 8.3 | 7.8 | 5 | 5 | Pass (identical, 200) |
| `api/user/fields-instrument-master-listing?per_page=100&page=5` | 56.1 | 32.4 | +42% | 60.5 | 43.8 | 8 | 8 | Pass (identical, 200) |
| `api/user/record-notifications?status=pending` | 8.8 | 9.7 | -11% | 10.6 | 14.8 | 8 | 8 | Pass (identical, 200) |

TOTAL p50 sum before 8053.3 after 7380.6 (8.4%), queries 1090 -> 1067 over 128 cases
