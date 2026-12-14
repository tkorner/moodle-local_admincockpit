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
