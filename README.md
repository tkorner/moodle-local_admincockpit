# Moodle Admin Cockpit (`local_admincockpit`)

[![Moodle Plugin CI](https://github.com/tkorner/moodle-local_admincockpit/actions/workflows/ci.yml/badge.svg)](https://github.com/tkorner/moodle-local_admincockpit/actions/workflows/ci.yml)
[![Moodle Version](https://img.shields.io/badge/Moodle-4.1%2B%20%7C%204.5%2B%20%7C%205.0%2B-orange.svg)](https://moodle.org)
[![License: GPL v3](https://img.shields.io/badge/License-GPLv3-blue.svg)](https://www.gnu.org/licenses/gpl-3.0)
[![Moodle Plugin Type](https://img.shields.io/badge/Plugin%20Type-local-green.svg)](https://docs.moodle.org/dev/Local_plugins)

**`local_admincockpit`** is an executive single-page dashboard plugin for Moodle administrators. It consolidates global and group-level user metrics, data-hygiene indicators, and infrastructure health signals into one actionable view with direct click-through targets for instant investigation and resolution.

---

## 🌟 Why This Plugin Exists

Getting a clear picture of a Moodle site's health today requires navigating through half a dozen disparate core pages: user management, cohort lists, security reports (`report_security`), scheduled task logs (`tool_task`), and course categories. 

`local_admincockpit` solves this by:
1. **Aggregating Key Indicators**: Putting all essential operational metrics on a single dashboard.
2. **Actionable Health Signals**: Transforming passive statistics into clickable diagnostic links.
3. **Group-Level Data Hygiene**: Grouping user counts, active logins, and course metrics per organizational unit (e.g. Department, Faculty, School, Site).

---

## ✨ Key Features

- 🚦 **Interactive Health Signals**: Real-time traffic-light indicators for:
  - **Cron Execution Status**: Detects stalled or delayed task execution using core `lastcronstart`.
  - **Security Overview**: Directly surfaces `report_security` check results via core `\core\check\manager`.
  - **Data Hygiene Alerts**: Identifies duplicate user emails and courses missing end dates or visibility.
  - **Enrolment Hygiene**: Flags still-active enrolments whose end date has passed, and self-enrolment methods left open without an enrolment key or an end date.
  - **Course Staffing**: Flags visible courses with no students or no teachers, using the site's own "Graded roles" and "Course contacts" settings to decide which roles count.
- 🏢 **Organizational Grouping ("Groupings / Schools")**: Automatically matches system-wide **Cohorts** with top-level **Course Categories** using `idnumber`.
- 🔗 **Grouped Admin Shortcuts**: Quick access to high-frequency administrative tools (restore course, bulk user actions, course creation).
- 🎭 **One-Click Impersonation**: Search for a user and switch into their session straight from the dashboard, using core's own `loginas_helper` authorisation rules plus a stricter guard that never allows a site administrator as the target.
- 🧹 **Cache & Debugging Controls**: Refresh the dashboard's own cached numbers, purge all site caches, or switch developer debugging on and off (`debug` + `debugdisplay`) straight from the dashboard. The site-wide actions require `moodle/site:config` and a valid sesskey, and every debugging change is recorded in the config change log. If `config.php` fixes the debugging settings, the dashboard shows that instead of a switch.
- ♻️ **Lifecycle Integration (optional)**: If [Course Life Cycle (`tool_lifecycle`)](https://github.com/learnweb/moodle-tool_lifecycle) or [User Autodelete (`tool_userautodelete`)](https://github.com/ngandrass/moodle-tool_userautodelete) is installed, site administrators get:
  - **Health signals**: failed course lifecycle processes, courses awaiting an admin approval, and whether the user lifecycle is actually running (plugin or its task switched off while workflows are active, or failed task runs in the last 24 hours).
  - **A lifecycle panel**: active workflows and processes, links to the plugins' own admin pages, and their ten latest log entries.
  - Each integration has its own on/off switch in the plugin settings. Neither plugin is a dependency: without them, nothing changes. Managing workflows stays in the plugins themselves; the cockpit only links there.
- 🧩 **Extensible via Hooks**: Third-party plugins can inject custom health signals into the dashboard using Moodle's native Hook API.
- ⚡ **Zero Database Overhead**: Computes metrics dynamically at request time without maintaining custom database tables.

---

## 📐 Design Principles & Architecture

- **No Custom Database Tables**: Operates on live Moodle core tables (`timecreated`, `timeadded`, `lastaccess`), ensuring 100% data integrity and zero schema drift.
- **Strict `idnumber` Matching**: Matches cohorts to top-level course categories exclusively by `idnumber` (never by display name) to prevent accidental collisions.
- **Separation of Concerns**: Metric calculation classes (`classes/metrics/*.php`) are completely decoupled from rendering (`classes/output/`).
- **Core API Reuse**: Prefers native Moodle core APIs over custom logic:
  - Security checks: `\core\check\manager::get_checks('security')`
  - Cron monitoring: `admin/tool/task/classes/check/cronrunning.php`
  - Category tree traversal: `core_course_category` prefix-matching (`path LIKE '{path}/%'`)
  - Status formatting: `format_time()` and core `lib/templates/check/result/*.mustache` templates.
- **Third-party Lifecycle Data**: Neither `tool_lifecycle` nor `tool_userautodelete` offers an API for these numbers, so the integration reads their tables directly (schema verified against `tool_lifecycle` 2026120700 and `tool_userautodelete` 2026120400). A database error from a future schema change turns the affected tile or card into "unavailable" instead of breaking the dashboard. Course lifecycle events are read through core's log reader API, not from `logstore_standard_log` directly.

---

## 🔌 Extending: Adding Custom Health Signals

Any third-party Moodle plugin can register custom health signals on the Admin Cockpit dashboard using the `local_admincockpit\hook\health_signals` hook:

### 1. Register the Callback in `db/hooks.php`
```php
// your_plugin/db/hooks.php
$callbacks = [
    [
        'hook' => \local_admincockpit\hook\health_signals::class,
        'callback' => [\your_plugin\hook_listener::class, 'add_signal'],
    ],
];
```

### 2. Implement the Listener Class
```php
// your_plugin/classes/hook_listener.php
namespace your_plugin;

use local_admincockpit\health_signal;
use local_admincockpit\hook\health_signals;

class hook_listener {
    public static function add_signal(health_signals $hook): void {
        $hook->add_signal(new health_signal(
            component: 'your_plugin',
            key: 'yoursignal',
            label: get_string('yoursignallabel', 'your_plugin'),
            value: 5,
            status: health_signal::STATUS_WARNING,
            url: new \moodle_url('/your_plugin/admin_action.php')
        ));
    }
}
```

---

## 🚀 Installation & Setup

1. Clone or extract this plugin into your Moodle installation at `local/admincockpit`:
   ```bash
   git clone https://github.com/tkorner/moodle-local_admincockpit.git local/admincockpit
   ```
2. Run the Moodle CLI upgrade command:
   ```bash
   php admin/cli/upgrade.php
   ```
3. Purge Moodle caches:
   ```bash
   php admin/cli/purge_caches.php
   ```
4. Access the dashboard under **Site Administration → Reports → Admin Cockpit** (or via URL `/local/admincockpit/index.php`).

---

## 🧪 Testing & Quality Assurance

- **PHPUnit Tests** (run from the Moodle root):
  ```bash
  vendor/bin/phpunit --testsuite local_admincockpit_testsuite
  ```
- **Behat Acceptance Tests** (run from the Moodle root):
  ```bash
  vendor/bin/behat --config /path/to/behatdata/behatrun/behat/behat.yml --tags=@local_admincockpit
  ```

---

## 🔒 Privacy & GDPR Compliance

This plugin implements the Moodle Privacy API (`\core_privacy\local\metadata\null_provider`). It does not store or process any personal data independently.

---

## ☕ Support

Questions, bug reports and feature requests: please open an issue on [GitHub](https://github.com/tkorner/moodle-local_admincockpit/issues).

If this plugin saves you time, you can buy me a coffee:

[![Support me on Ko-fi](https://ko-fi.com/img/githubbutton_sm.svg)](https://ko-fi.com/tkorner)

---

## 📜 License

Licensed under the [GNU General Public License v3.0 or later](http://www.gnu.org/licenses/gpl.html).  
Copyright (C) 2026 Thomas Korner.
