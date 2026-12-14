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
 * Tests for the course lifecycle metrics (SPEC section 12).
 *
 * Skipped on sites without tool_lifecycle - the integration is optional, so the plugin's own
 * test run must not depend on it.
 *
 * @package   local_admincockpit
 * @copyright 2026 Thomas Korner <thomas.korner@edu.zh.ch>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_admincockpit\metrics;

/**
 * Class course_lifecycle_test
 */
final class course_lifecycle_test extends \advanced_testcase {
    /**
     * Skips without tool_lifecycle and purges the metrics cache, see
     * tests/metrics/health_signals_test.php.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        if (!course_lifecycle::is_installed()) {
            $this->markTestSkipped('tool_lifecycle is not installed.');
        }
        \core_cache\cache::make('local_admincockpit', 'dashboarddata')->purge();
    }

    /**
     * Every row in tool_lifecycle_proc_error counts as one failed process.
     *
     * @covers \local_admincockpit\metrics\course_lifecycle::process_errors
     * @return void
     */
    public function test_process_errors_counts_error_rows(): void {
        global $DB;
        $this->resetAfterTest(true);

        $this->assertSame(0, course_lifecycle::process_errors()->count);

        foreach ([1, 2] as $i) {
            $course = $this->getDataGenerator()->create_course();
            $DB->insert_record('tool_lifecycle_proc_error', (object) [
                'courseid' => $course->id,
                'workflowid' => 1,
                'stepindex' => 1,
                'waiting' => 0,
                'timestepchanged' => time(),
                'errormessage' => 'Error ' . $i,
                'errortrace' => '',
                'errorhash' => sha1('Error ' . $i),
                'errortimecreated' => time(),
            ]);
        }
        \core_cache\cache::make('local_admincockpit', 'dashboarddata')->purge();

        $this->assertSame(2, course_lifecycle::process_errors()->count);
    }

    /**
     * Only undecided approvals (status 0) count; approved (1) and rolled back (2) rows are
     * merely waiting for the next cron run to be cleaned up.
     *
     * @covers \local_admincockpit\metrics\course_lifecycle::pending_approvals
     * @return void
     */
    public function test_pending_approvals_counts_only_undecided(): void {
        global $DB;
        $this->resetAfterTest(true);

        if (!course_lifecycle::adminapprove_installed()) {
            $this->markTestSkipped('lifecyclestep_adminapprove is not installed.');
        }

        foreach ([0, 0, 1, 2] as $processid => $status) {
            $DB->insert_record('lifecyclestep_adminapprove', (object) [
                'processid' => $processid + 1,
                'status' => $status,
            ]);
        }

        $this->assertSame(2, course_lifecycle::pending_approvals()->count);
    }
}
