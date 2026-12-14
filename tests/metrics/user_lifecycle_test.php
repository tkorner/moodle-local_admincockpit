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
 * Tests for the user lifecycle metrics (SPEC section 12).
 *
 * Skipped on sites without tool_userautodelete - the integration is optional.
 *
 * @package   local_admincockpit
 * @copyright 2026 Thomas Korner <thomas.korner@edu.zh.ch>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_admincockpit\metrics;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/admincockpit/tests/fixtures/user_lifecycle_fixtures.php');

/**
 * Class user_lifecycle_test
 */
final class user_lifecycle_test extends \advanced_testcase {
    /**
     * Skips without tool_userautodelete and purges the metrics cache, see
     * tests/metrics/health_signals_test.php.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        if (!user_lifecycle::is_installed()) {
            $this->markTestSkipped('tool_userautodelete is not installed.');
        }
        \core_cache\cache::make('local_admincockpit', 'dashboarddata')->purge();
    }

    /**
     * Only active workflows count; a fresh install has the plugin and its task switched on.
     *
     * @covers \local_admincockpit\metrics\user_lifecycle::status
     * @return void
     */
    public function test_status_counts_active_workflows(): void {
        $this->resetAfterTest(true);
        set_config('enable', 1, 'tool_userautodelete');
        user_lifecycle_fixtures::create_workflow(true);
        user_lifecycle_fixtures::create_workflow(true);
        user_lifecycle_fixtures::create_workflow(false);

        $status = user_lifecycle::status();

        $this->assertSame(2, $status->activeworkflows);
        $this->assertFalse($status->pluginoff);
        $this->assertFalse($status->taskoff);
        $this->assertSame(0, $status->failedruns24h);
        $this->assertFalse($status->unavailable);
    }

    /**
     * The plugin's own enable setting and a disabled scheduled task are both detected.
     *
     * @covers \local_admincockpit\metrics\user_lifecycle::status
     * @return void
     */
    public function test_status_detects_plugin_and_task_switched_off(): void {
        $this->resetAfterTest(true);
        set_config('enable', 0, 'tool_userautodelete');
        $task = \core\task\manager::get_scheduled_task('\\' . user_lifecycle::TASK);
        $task->set_disabled(true);
        \core\task\manager::configure_scheduled_task($task);

        $status = user_lifecycle::status();

        $this->assertTrue($status->pluginoff);
        $this->assertTrue($status->taskoff);
    }

    /**
     * Failed runs of the task in the last 24 hours count; successful and older ones don't.
     *
     * @covers \local_admincockpit\metrics\user_lifecycle::status
     * @return void
     */
    public function test_status_counts_recent_failed_runs(): void {
        $this->resetAfterTest(true);
        user_lifecycle_fixtures::log_task_run(1, time() - HOURSECS);
        user_lifecycle_fixtures::log_task_run(1, time() - 2 * HOURSECS);
        user_lifecycle_fixtures::log_task_run(0, time() - HOURSECS);
        user_lifecycle_fixtures::log_task_run(1, time() - 2 * DAYSECS);

        $this->assertSame(2, user_lifecycle::status()->failedruns24h);
    }
}
