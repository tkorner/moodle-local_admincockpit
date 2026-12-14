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
 * Tests for the lifecycle health signal listener (SPEC section 12).
 *
 * @package   local_admincockpit
 * @copyright 2026 Thomas Korner <thomas.korner@edu.zh.ch>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_admincockpit\hook;

use local_admincockpit\health_signal;
use local_admincockpit\metrics\course_lifecycle;

/**
 * Class lifecycle_listener_test
 */
final class lifecycle_listener_test extends \advanced_testcase {
    /**
     * Purges the metrics cache, see tests/hook/health_signals_test.php.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        \core_cache\cache::make('local_admincockpit', 'dashboarddata')->purge();
    }

    /**
     * Dispatches the hook and returns the signals keyed by key.
     *
     * @return health_signal[]
     */
    private function dispatch(): array {
        $hook = new health_signals();
        \core\hook\manager::get_instance()->dispatch($hook);

        $bykey = [];
        foreach ($hook->get_signals() as $signal) {
            $bykey[$signal->key] = $signal;
        }
        return $bykey;
    }

    /**
     * A site administrator gets the course lifecycle tiles when tool_lifecycle is installed.
     *
     * @covers \local_admincockpit\hook\lifecycle_listener::add_lifecycle_signals
     * @return void
     */
    public function test_admin_sees_course_lifecycle_signals(): void {
        $this->resetAfterTest(true);
        if (!course_lifecycle::is_installed()) {
            $this->markTestSkipped('tool_lifecycle is not installed.');
        }
        $this->setAdminUser();

        $signals = $this->dispatch();

        $this->assertArrayHasKey('courselifecycleerrors', $signals);
        $this->assertSame(0, $signals['courselifecycleerrors']->value);
        $this->assertSame('ok', $signals['courselifecycleerrors']->severity);
        $this->assertSame('/admin/tool/lifecycle/errors.php', $signals['courselifecycleerrors']->url);

        if (course_lifecycle::adminapprove_installed()) {
            $this->assertArrayHasKey('courselifecycleapprovals', $signals);
        }
    }

    /**
     * Turning the course lifecycle switch off removes its tiles, even for an admin.
     *
     * @covers \local_admincockpit\hook\lifecycle_listener::add_lifecycle_signals
     * @covers \local_admincockpit\metrics\course_lifecycle::is_enabled
     * @return void
     */
    public function test_switch_off_hides_course_lifecycle_signals(): void {
        $this->resetAfterTest(true);
        if (!course_lifecycle::is_installed()) {
            $this->markTestSkipped('tool_lifecycle is not installed.');
        }
        $this->setAdminUser();
        set_config('courselifecycle_enabled', '0', 'local_admincockpit');

        $signals = $this->dispatch();

        $this->assertFalse(course_lifecycle::is_enabled());
        $this->assertArrayNotHasKey('courselifecycleerrors', $signals);
        $this->assertArrayNotHasKey('courselifecycleapprovals', $signals);
    }

    /**
     * Without tool_lifecycle the switch has no effect and no tile appears - runs only on a
     * site without the plugin (the CI job that deliberately leaves it out).
     *
     * @covers \local_admincockpit\hook\lifecycle_listener::add_lifecycle_signals
     * @covers \local_admincockpit\metrics\course_lifecycle::is_enabled
     * @return void
     */
    public function test_missing_plugin_adds_no_course_lifecycle_signals(): void {
        $this->resetAfterTest(true);
        if (course_lifecycle::is_installed()) {
            $this->markTestSkipped('tool_lifecycle is installed.');
        }
        $this->setAdminUser();
        set_config('courselifecycle_enabled', '1', 'local_admincockpit');

        $signals = $this->dispatch();

        $this->assertFalse(course_lifecycle::is_enabled());
        $this->assertArrayNotHasKey('courselifecycleerrors', $signals);
        $this->assertArrayNotHasKey('courselifecycleapprovals', $signals);
    }

    /**
     * A viewer who may open the dashboard but is no site administrator gets no lifecycle
     * tiles - the pages they link to are require_admin() only.
     *
     * @covers \local_admincockpit\hook\lifecycle_listener::add_lifecycle_signals
     * @return void
     */
    public function test_non_admin_sees_no_lifecycle_signals(): void {
        $this->resetAfterTest(true);
        $this->setUser($this->getDataGenerator()->create_user());

        $signals = $this->dispatch();

        $this->assertArrayNotHasKey('courselifecycleerrors', $signals);
        $this->assertArrayNotHasKey('courselifecycleapprovals', $signals);
    }
}
