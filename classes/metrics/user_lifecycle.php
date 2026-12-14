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
 * User lifecycle metrics (SPEC section 12, optional tool_userautodelete integration).
 *
 * "Is the user lifecycle actually running?" - tool_userautodelete (ngandrass) processes its
 * workflows only from the scheduled task executeworkflows, and only while its own
 * tool_userautodelete/enable setting is on (classes/manager.php). It writes errors only to the
 * task output (logger::error() -> mtrace), not to its own tables, so a failed task run in
 * core's task_log is the only persisted error trace. Schema of tool_userautodelete_workflow
 * (active = 1 for an active workflow) verified against db/install.xml of version 2026120400.
 *
 * Database errors are turned into "unavailable", see lifecycle_plugin.
 *
 * @package   local_admincockpit
 * @copyright 2026 Thomas Korner <thomas.korner@edu.zh.ch>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_admincockpit\metrics;

/**
 * User lifecycle (tool_userautodelete) status for the admin cockpit.
 */
class user_lifecycle extends lifecycle_plugin {
    /** @var string frankenstyle name of the integrated plugin */
    protected const COMPONENT = 'tool_userautodelete';

    /** @var string local_admincockpit setting that switches the integration on or off */
    protected const SETTING = 'userlifecycle_enabled';

    /** @var string the scheduled task that runs the workflows, as stored in task_log (get_class()) */
    public const TASK = 'tool_userautodelete\task\executeworkflows';

    /**
     * Whether the user lifecycle is processing its workflows.
     *
     * @return \stdClass with activeworkflows (int), pluginoff (bool: the plugin's own enable
     *         setting is off), taskoff (bool: the scheduled task cannot run - disabled, or its
     *         component disabled), failedruns24h (int: failed runs of the task in the last
     *         24 hours, same window as the cron signal), unavailable (bool) and computedat
     */
    public static function status(): \stdClass {
        return self::from_cache('userlifecycle_status', fn() => self::compute_status(), (object) [
            'activeworkflows' => 0,
            'pluginoff' => false,
            'taskoff' => false,
            'failedruns24h' => 0,
            'unavailable' => true,
        ]);
    }

    /**
     * Computes status().
     *
     * @return \stdClass
     */
    private static function compute_status(): \stdClass {
        global $DB;

        $task = \core\task\manager::get_scheduled_task('\\' . self::TASK);

        return (object) [
            'activeworkflows' => $DB->count_records('tool_userautodelete_workflow', ['active' => 1]),
            'pluginoff' => empty(get_config('tool_userautodelete', 'enable')),
            'taskoff' => $task === false || !$task->is_enabled(),
            'failedruns24h' => $DB->count_records_select(
                'task_log',
                'classname = :classname AND result = :fail AND timestart >= :since',
                ['classname' => self::TASK, 'fail' => 1, 'since' => time() - DAYSECS]
            ),
            'unavailable' => false,
        ];
    }
}
