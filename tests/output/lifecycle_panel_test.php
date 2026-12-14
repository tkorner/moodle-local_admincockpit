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
 * Tests for the dashboard's lifecycle panel (SPEC section 12).
 *
 * @package   local_admincockpit
 * @copyright 2026 Thomas Korner <thomas.korner@edu.zh.ch>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_admincockpit\output;

use local_admincockpit\metrics\course_lifecycle;
use local_admincockpit\metrics\user_lifecycle;

/**
 * Class lifecycle_panel_test
 */
final class lifecycle_panel_test extends \advanced_testcase {
    /**
     * Purges the metrics cache, see tests/metrics/health_signals_test.php.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        \core_cache\cache::make('local_admincockpit', 'dashboarddata')->purge();
    }

    /**
     * Returns the cards keyed by title.
     *
     * @return \stdClass[]
     */
    private function cards(): array {
        $cards = [];
        foreach (lifecycle_panel::export() as $card) {
            $cards[$card->title] = $card;
        }
        return $cards;
    }

    /**
     * Non-admins get no panel at all, whatever is installed.
     *
     * @covers \local_admincockpit\output\lifecycle_panel::export
     * @return void
     */
    public function test_non_admin_gets_no_cards(): void {
        $this->resetAfterTest(true);
        $this->setUser($this->getDataGenerator()->create_user());

        $this->assertSame([], lifecycle_panel::export());
    }

    /**
     * Course lifecycle card: status numbers and tool_lifecycle's own events from the log store,
     * newest first, with course and workflow resolved; the switch removes the card.
     *
     * @covers \local_admincockpit\output\lifecycle_panel::export
     * @covers \local_admincockpit\metrics\course_lifecycle::overview
     * @return void
     */
    public function test_course_card_lists_lifecycle_events(): void {
        global $DB;
        $this->resetAfterTest(true);
        if (!course_lifecycle::is_installed()) {
            $this->markTestSkipped('tool_lifecycle is not installed.');
        }
        $this->setAdminUser();
        $this->preventResetByRollback();
        set_config('enabled_stores', 'logstore_standard', 'tool_log');
        set_config('buffersize', 0, 'logstore_standard');
        get_log_manager(true);

        $workflowid = $DB->insert_record('tool_lifecycle_workflow', (object) [
            'title' => 'Delete old courses',
            'timeactive' => time(),
        ]);
        $course = $this->getDataGenerator()->create_course(['fullname' => 'Lifecycle course']);
        \tool_lifecycle\event\process_triggered::create([
            'courseid' => $course->id,
            'context' => \core\context\course::instance($course->id),
            'other' => ['processid' => 1, 'workflowid' => $workflowid],
        ])->trigger();

        $card = $this->cards()[get_string('courselifecycle_enabled', 'local_admincockpit')];

        $this->assertSame(get_string('courselifecycle_status', 'local_admincockpit', (object) [
            'workflows' => 1,
            'processes' => 0,
        ]), $card->statusline);
        $this->assertTrue($card->hasentries);
        $this->assertSame(\tool_lifecycle\event\process_triggered::get_name(), $card->entries[0]->what);
        $this->assertSame('Lifecycle course', $card->entries[0]->subject);
        $this->assertSame('Delete old courses', $card->entries[0]->workflow);
        $this->assertStringContainsString('/report/log/index.php', $card->fullurl);

        set_config('courselifecycle_enabled', '0', 'local_admincockpit');
        $this->assertArrayNotHasKey(get_string('courselifecycle_enabled', 'local_admincockpit'), $this->cards());
    }

    /**
     * User lifecycle card: users in active processes and the plugin's action log, with action
     * labels resolved like the plugin's own log page and unknown actions shown raw.
     *
     * @covers \local_admincockpit\output\lifecycle_panel::export
     * @covers \local_admincockpit\metrics\user_lifecycle::overview
     * @return void
     */
    public function test_user_card_lists_action_log(): void {
        global $DB;
        $this->resetAfterTest(true);
        if (!user_lifecycle::is_installed()) {
            $this->markTestSkipped('tool_userautodelete is not installed.');
        }
        $this->setAdminUser();
        set_config('enable', 1, 'tool_userautodelete');

        $user = $this->getDataGenerator()->create_user();
        $DB->insert_record('tool_userautodelete_process', (object) [
            'userid' => $user->id, 'stepid' => 1, 'state' => 0, 'timecreated' => time(), 'timemodified' => time(),
        ]);
        $DB->insert_record('tool_userautodelete_process', (object) [
            'userid' => $user->id, 'stepid' => 1, 'state' => 1, 'timecreated' => time(), 'timemodified' => time(),
        ]);
        foreach (['!process_timeout' => 3, 'delete' => 2, 'nosuchaction' => 1] as $action => $age) {
            $DB->insert_record('tool_userautodelete_actionlog', (object) [
                'workflowid' => null, 'stepid' => null, 'timestamp' => time() - $age * MINSECS,
                'affectedusers' => 4, 'action' => $action, 'details' => null,
            ]);
        }

        $card = $this->cards()[get_string('userlifecycle_enabled', 'local_admincockpit')];

        $this->assertSame(get_string('userlifecycle_status', 'local_admincockpit', (object) [
            'workflows' => 0,
            'users' => 1,
        ]), $card->statusline);
        $this->assertCount(3, $card->entries);
        $this->assertSame('nosuchaction', $card->entries[0]->what);
        $this->assertSame(get_string('pluginname', 'userdeleteaction_delete'), $card->entries[1]->what);
        $this->assertSame(get_string('log_event_process_timeout', 'tool_userautodelete'), $card->entries[2]->what);
        $this->assertSame(get_string('userlifecycle_affectedusers', 'local_admincockpit', 4), $card->entries[0]->subject);
        $this->assertSame('-', $card->entries[0]->workflow);
        $this->assertStringContainsString('/admin/tool/userautodelete/log.php', $card->fullurl);
    }
}
