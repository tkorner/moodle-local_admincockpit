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
 * Health signals for the optional lifecycle plugin integration (SPEC section 12).
 *
 * Kept apart from local_listener: these signals depend on third-party plugins being
 * installed, and on their database schema, while the built-in ones only depend on core.
 *
 * @package   local_admincockpit
 * @copyright 2026 Thomas Korner <thomas.korner@edu.zh.ch>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_admincockpit\hook;

use local_admincockpit\health_signal;
use local_admincockpit\metrics\course_lifecycle;
use local_admincockpit\metrics\user_lifecycle;

/**
 * Adds the lifecycle signals, for site administrators only.
 *
 * The lifecycle plugins guard every page these tiles link to with require_admin(), so a
 * viewer who only holds local/admincockpit:view would get tiles they cannot follow.
 */
final class lifecycle_listener {
    /**
     * db/hooks.php callback target.
     *
     * @param health_signals $hook
     * @return void
     */
    public static function add_lifecycle_signals(health_signals $hook): void {
        if (!is_siteadmin()) {
            return;
        }

        if (course_lifecycle::is_enabled()) {
            $hook->add_signal(self::course_lifecycle_errors_signal());
            if (course_lifecycle::adminapprove_installed()) {
                $hook->add_signal(self::course_lifecycle_approvals_signal());
            }
        }

        if (user_lifecycle::is_enabled()) {
            $hook->add_signal(self::user_lifecycle_signal());
        }
    }

    /**
     * Failed course lifecycle processes.
     *
     * @return health_signal
     */
    private static function course_lifecycle_errors_signal(): health_signal {
        $errors = course_lifecycle::process_errors();

        return new health_signal(
            component: 'local_admincockpit',
            key: 'courselifecycleerrors',
            label: get_string('courselifecycleerrors', 'local_admincockpit'),
            value: $errors->count ?? get_string('lifecycle_unavailable', 'local_admincockpit'),
            severity: self::severity($errors->count, 'error'),
            url: '/admin/tool/lifecycle/errors.php',
        );
    }

    /**
     * Courses waiting for an admin decision in an "admin approve" step.
     *
     * @return health_signal
     */
    private static function course_lifecycle_approvals_signal(): health_signal {
        $approvals = course_lifecycle::pending_approvals();

        return new health_signal(
            component: 'local_admincockpit',
            key: 'courselifecycleapprovals',
            label: get_string('courselifecycleapprovals', 'local_admincockpit'),
            value: $approvals->count ?? get_string('lifecycle_unavailable', 'local_admincockpit'),
            severity: self::severity($approvals->count, 'warning'),
            url: '/admin/tool/lifecycle/step/adminapprove/index.php',
        );
    }

    /**
     * Whether the user lifecycle is processing its workflows.
     *
     * Checked in this order, the first match decides: the plugin's own switch off or the
     * scheduled task unable to run while workflows are active (warning - possibly deliberate,
     * but then nothing gets processed), failed task runs (error), otherwise ok. Each case links
     * to where it is fixed.
     *
     * @return health_signal
     */
    private static function user_lifecycle_signal(): health_signal {
        $status = user_lifecycle::status();
        $workflowsurl = '/admin/tool/userautodelete/workflows.php';

        if ($status->unavailable) {
            $value = get_string('lifecycle_unavailable', 'local_admincockpit');
            $severity = 'warning';
            $url = $workflowsurl;
        } else if ($status->activeworkflows > 0 && $status->pluginoff) {
            $value = get_string('userlifecycle_pluginoff', 'local_admincockpit', $status->activeworkflows);
            $severity = 'warning';
            $url = (new \core\url('/admin/settings.php', ['section' => 'tool_userautodelete_settings']))->out(false);
        } else if ($status->activeworkflows > 0 && $status->taskoff) {
            $value = get_string('userlifecycle_taskoff', 'local_admincockpit', $status->activeworkflows);
            $severity = 'warning';
            $url = (new \core\url('/admin/tool/task/scheduledtasks.php', [
                'action' => 'edit',
                'task' => '\\' . user_lifecycle::TASK,
            ]))->out(false);
        } else if ($status->failedruns24h > 0) {
            $value = get_string('userlifecycle_failedruns', 'local_admincockpit', $status->failedruns24h);
            $severity = 'error';
            $url = \core\task\database_logger::get_url_for_task_class(user_lifecycle::TASK)->out(false);
        } else if ($status->activeworkflows === 0) {
            $value = get_string('userlifecycle_noworkflows', 'local_admincockpit');
            $severity = 'ok';
            $url = $workflowsurl;
        } else {
            $value = get_string('userlifecycle_running', 'local_admincockpit', $status->activeworkflows);
            $severity = 'ok';
            $url = $workflowsurl;
        }

        return new health_signal(
            component: 'local_admincockpit',
            key: 'userlifecycle',
            label: get_string('userlifecycle', 'local_admincockpit'),
            value: $value,
            severity: $severity,
            url: $url,
        );
    }

    /**
     * Severity for a count: ok at 0, $whenpositive above, warning if unavailable.
     *
     * @param int|null $count
     * @param string $whenpositive
     * @return string
     */
    private static function severity(?int $count, string $whenpositive): string {
        if ($count === null) {
            return 'warning';
        }
        return $count > 0 ? $whenpositive : 'ok';
    }
}
