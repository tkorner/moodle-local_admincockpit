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
 * Test data helpers for the user lifecycle tests (SPEC section 12).
 *
 * @package   local_admincockpit
 * @copyright 2026 Thomas Korner <thomas.korner@edu.zh.ch>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_admincockpit\metrics;

/**
 * Creates tool_userautodelete workflows and task_log rows.
 */
final class user_lifecycle_fixtures {
    /**
     * Creates a workflow row.
     *
     * @param bool $active
     * @return void
     */
    public static function create_workflow(bool $active): void {
        global $DB;
        $DB->insert_record('tool_userautodelete_workflow', (object) [
            'title' => 'Workflow',
            'description' => '',
            'sort' => 1,
            'active' => (int) $active,
            'createdby' => 2,
            'modifiedby' => 2,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
    }

    /**
     * Adds a task_log row for the executeworkflows task.
     *
     * @param int $result 0 = success, 1 = failed
     * @param int $timestart
     * @return void
     */
    public static function log_task_run(int $result, int $timestart): void {
        global $DB;
        $DB->insert_record('task_log', (object) [
            'type' => 0,
            'component' => 'tool_userautodelete',
            'classname' => user_lifecycle::TASK,
            'userid' => 0,
            'timestart' => $timestart,
            'timeend' => $timestart + 1,
            'dbreads' => 0,
            'dbwrites' => 0,
            'result' => $result,
            'output' => '',
        ]);
    }
}
