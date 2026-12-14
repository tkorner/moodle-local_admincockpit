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

    /**
     * Status numbers and the latest process events for the dashboard's lifecycle panel.
     *
     * The events are tool_lifecycle's own (process_triggered/proceeded/rollback), read through
     * core's log reader API rather than from logstore_standard_log directly, so any SQL-capable
     * log store works. tool_lifecycle_action_log is not used: it only holds teacher interactions.
     * Only raw values are returned (event class names, ids) - display strings are resolved at
     * render time, since the cached result is shared across users and languages.
     *
     * @param int $limit number of events
     * @return \stdClass with activeworkflows, activeprocesses, events (array of stdClass:
     *         timecreated, eventname, courseid, coursename - empty if the course is gone,
     *         workflowid, workflowtitle - empty if unknown), nologreader (bool), unavailable
     *         (bool) and computedat
     */
    public static function overview(int $limit = 10): \stdClass {
        return self::from_cache('courselifecycle_overview_' . $limit, fn() => self::compute_overview($limit), (object) [
            'activeworkflows' => 0,
            'activeprocesses' => 0,
            'events' => [],
            'nologreader' => false,
            'unavailable' => true,
        ]);
    }

    /**
     * Computes overview().
     *
     * @param int $limit
     * @return \stdClass
     */
    private static function compute_overview(int $limit): \stdClass {
        global $DB;

        $result = (object) [
            // Same definition as tool_lifecycle's workflow_manager::get_active_workflows().
            'activeworkflows' => $DB->count_records_select('tool_lifecycle_workflow', 'timeactive IS NOT NULL'),
            'activeprocesses' => $DB->count_records('tool_lifecycle_process'),
            'events' => [],
            'nologreader' => false,
            'unavailable' => false,
        ];

        $readers = get_log_manager()->get_readers('\core\log\sql_reader');
        if (empty($readers)) {
            $result->nologreader = true;
            return $result;
        }

        $events = reset($readers)->get_events_select(
            'component = :component',
            ['component' => 'tool_lifecycle'],
            'timecreated DESC, id DESC',
            0,
            $limit
        );

        $courseids = [];
        $workflowids = [];
        foreach ($events as $event) {
            $courseids[] = (int) $event->courseid;
            $workflowids[] = (int) ($event->other['workflowid'] ?? 0);
        }
        $courses = $courseids ? $DB->get_records_list('course', 'id', array_unique($courseids), '', 'id, fullname') : [];
        $workflows = $workflowids
            ? $DB->get_records_list('tool_lifecycle_workflow', 'id', array_unique($workflowids), '', 'id, title')
            : [];

        foreach ($events as $event) {
            $workflowid = (int) ($event->other['workflowid'] ?? 0);
            $result->events[] = (object) [
                'timecreated' => (int) $event->timecreated,
                'eventname' => $event->eventname,
                'courseid' => (int) $event->courseid,
                'coursename' => isset($courses[$event->courseid]) ? $courses[$event->courseid]->fullname : '',
                'workflowid' => $workflowid,
                'workflowtitle' => isset($workflows[$workflowid]) ? $workflows[$workflowid]->title : '',
            ];
        }

        return $result;
    }
}
