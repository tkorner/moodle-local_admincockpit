<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Course lifecycle metrics (SPEC section 12, optional tool_lifecycle integration).
 *
 * tool_lifecycle (learnweb) offers no public API for these numbers, so they are read from its
 * tables directly - schema verified against db/install.xml of tool_lifecycle 2026120700 and
 * lifecyclestep_adminapprove 2026012004:
 * - tool_lifecycle_proc_error: one row per process that failed; the row disappears once an
 *   admin rolls the process back or lets it proceed on admin/tool/lifecycle/errors.php.
 * - lifecyclestep_adminapprove: one row per process waiting in an "admin approve" step;
 *   status 0 = not decided yet, 1 = approved, 2 = rolled back (see that step's
 *   lib.php::process_waiting_course(); decided rows are deleted on the next cron run).
 *
 * A database error (a future plugin version changing its schema) is caught and reported as
 * "unavailable" instead of propagating: the dashboard wraps the whole health_signals dispatch
 * in a single try/catch, so an exception here would hide every other signal too.
 *
 * @package   local_admincockpit
 * @copyright 2026 Thomas Korner <thomas.korner@edu.zh.ch>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_admincockpit\metrics;

/**
 * Course lifecycle (tool_lifecycle) numbers for the admin cockpit.
 */
class course_lifecycle {
    /**
     * Whether tool_lifecycle is installed on this site.
     *
     * @return bool
     */
    public static function is_installed(): bool {
        return self::plugin_installed('tool_lifecycle');
    }

    /**
     * Whether the integration is in effect: tool_lifecycle installed and the
     * local_admincockpit/courselifecycle_enabled switch not turned off.
     *
     * An unset switch counts as on, matching the setting's default - a site upgraded from
     * an earlier version has no stored value until the settings page is saved.
     *
     * @return bool
     */
    public static function is_enabled(): bool {
        return get_config('local_admincockpit', 'courselifecycle_enabled') !== '0' && self::is_installed();
    }

    /**
     * Whether the "admin approve" step subplugin is installed - it ships with tool_lifecycle
     * but, like any subplugin, can be uninstalled on its own.
     *
     * @return bool
     */
    public static function adminapprove_installed(): bool {
        return self::is_installed() && self::plugin_installed('lifecyclestep_adminapprove');
    }

    /**
     * Number of failed lifecycle processes.
     *
     * @return \stdClass with count (int, null if unavailable) and computedat
     */
    public static function process_errors(): \stdClass {
        return self::from_cache('courselifecycle_errors', function (): \stdClass {
            global $DB;
            return (object) ['count' => $DB->count_records('tool_lifecycle_proc_error')];
        });
    }

    /**
     * Number of courses waiting for an admin decision in an "admin approve" step.
     *
     * @return \stdClass with count (int, null if unavailable) and computedat
     */
    public static function pending_approvals(): \stdClass {
        return self::from_cache('courselifecycle_approvals', function (): \stdClass {
            global $DB;
            return (object) ['count' => $DB->count_records('lifecyclestep_adminapprove', ['status' => 0])];
        });
    }

    /**
     * Whether $component is installed, i.e. present on disk and with a version in the database.
     *
     * @param string $component
     * @return bool
     */
    private static function plugin_installed(string $component): bool {
        $info = \core_plugin_manager::instance()->get_plugin_info($component);
        return $info !== null && !empty($info->versiondb);
    }

    /**
     * Cache-or-compute, turning a database error into count = null ("unavailable").
     *
     * The unavailable result is cached as well, so a broken schema costs one failing query
     * per day instead of one per dashboard view.
     *
     * @param string $cachekey
     * @param callable $computer takes no arguments, returns a \stdClass with count
     * @return \stdClass
     */
    private static function from_cache(string $cachekey, callable $computer): \stdClass {
        $cache = \core_cache\cache::make('local_admincockpit', 'dashboarddata');

        $cached = $cache->get($cachekey);
        if ($cached !== false) {
            return $cached;
        }

        try {
            $result = $computer();
        } catch (\dml_exception $e) {
            debugging('local_admincockpit: course lifecycle query failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
            $result = (object) ['count' => null];
        }
        $result->computedat = time();
        $cache->set($cachekey, $result);
        return $result;
    }
}
