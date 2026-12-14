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
 * Database errors are turned into "unavailable", see lifecycle_plugin.
 *
 * @package   local_admincockpit
 * @copyright 2026 Thomas Korner <thomas.korner@edu.zh.ch>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_admincockpit\metrics;

/**
 * Course lifecycle (tool_lifecycle) numbers for the admin cockpit.
 */
class course_lifecycle extends lifecycle_plugin {
    /** @var string frankenstyle name of the integrated plugin */
    protected const COMPONENT = 'tool_lifecycle';

    /** @var string local_admincockpit setting that switches the integration on or off */
    protected const SETTING = 'courselifecycle_enabled';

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
        }, (object) ['count' => null]);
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
        }, (object) ['count' => null]);
    }
}
