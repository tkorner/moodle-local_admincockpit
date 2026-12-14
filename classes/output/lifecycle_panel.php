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
 * Template data for the dashboard's lifecycle panel (SPEC section 12).
 *
 * @package   local_admincockpit
 * @copyright 2026 Thomas Korner <thomas.korner@edu.zh.ch>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_admincockpit\output;

use local_admincockpit\metrics\course_lifecycle;
use local_admincockpit\metrics\user_lifecycle;

/**
 * One card per enabled lifecycle integration: status line, links to the plugin's own pages,
 * the latest log entries and a link to the full log.
 *
 * Site administrators only, like the lifecycle signals: the plugins guard every linked page
 * with require_admin().
 */
final class lifecycle_panel {
    /** @var int number of log entries per card */
    private const ENTRIES = 10;

    /**
     * Builds the cards.
     *
     * @return array of stdClass: title, statusline, links (label, url), note, entries (time,
     *         what, subject, subjecturl, workflow), hasentries, fullurl, fulllabel
     */
    public static function export(): array {
        if (!is_siteadmin()) {
            return [];
        }

        $cards = [];
        if (course_lifecycle::is_enabled()) {
            $cards[] = self::course_card();
        }
        if (user_lifecycle::is_enabled()) {
            $cards[] = self::user_card();
        }
        return $cards;
    }

    /**
     * The tool_lifecycle card.
     *
     * @return \stdClass
     */
    private static function course_card(): \stdClass {
        $overview = course_lifecycle::overview(self::ENTRIES);

        $entries = [];
        foreach ($overview->events as $event) {
            $entries[] = (object) [
                'time' => userdate($event->timecreated, get_string('strftimedatetimeshort', 'langconfig')),
                'what' => class_exists($event->eventname) ? $event->eventname::get_name() : s($event->eventname),
                'subject' => $event->coursename !== ''
                    ? format_string($event->coursename, true, ['context' => \core\context\system::instance()])
                    : get_string('lifecycle_deletedcourse', 'local_admincockpit', $event->courseid),
                'subjecturl' => $event->coursename !== ''
                    ? (new \core\url('/course/view.php', ['id' => $event->courseid]))->out(false)
                    : '',
                'workflow' => self::workflow_label($event->workflowtitle, $event->workflowid),
            ];
        }

        $note = '';
        if ($overview->unavailable) {
            $note = get_string('lifecycle_panelunavailable', 'local_admincockpit');
        } else if ($overview->nologreader) {
            $note = get_string('lifecycle_nologreader', 'local_admincockpit');
        }

        return self::card(
            get_string('courselifecycle_enabled', 'local_admincockpit'),
            get_string('courselifecycle_status', 'local_admincockpit', (object) [
                'workflows' => $overview->activeworkflows,
                'processes' => $overview->activeprocesses,
            ]),
            [
                'lifecycle_link_activeworkflows' => '/admin/tool/lifecycle/activeworkflows.php',
                'lifecycle_link_activeprocesses' => '/admin/tool/lifecycle/activeprocesses.php',
                'lifecycle_link_delayedcourses' => '/admin/tool/lifecycle/delayedcourses.php',
                'lifecycle_link_errors' => '/admin/tool/lifecycle/errors.php',
                'lifecycle_link_coursedeletions' => '/admin/tool/lifecycle/coursedeletions.php',
                'lifecycle_link_settings' => new \core\url('/admin/settings.php', ['section' => 'lifecycle']),
            ],
            $note,
            $entries,
            // Decided 2026-12-14: no own drill-down page - core's site logs, although they cannot
            // be filtered by component.
            new \core\url('/report/log/index.php', ['id' => SITEID, 'chooselog' => 1]),
            get_string('lifecycle_showall_sitelogs', 'local_admincockpit')
        );
    }

    /**
     * The tool_userautodelete card.
     *
     * @return \stdClass
     */
    private static function user_card(): \stdClass {
        $status = user_lifecycle::status();
        $overview = user_lifecycle::overview(self::ENTRIES);

        $entries = [];
        foreach ($overview->entries as $entry) {
            $entries[] = (object) [
                'time' => userdate($entry->timestamp, get_string('strftimedatetimeshort', 'langconfig')),
                'what' => self::user_action_label($entry->action),
                'subject' => get_string('userlifecycle_affectedusers', 'local_admincockpit', $entry->affectedusers),
                'subjecturl' => '',
                'workflow' => self::workflow_label($entry->workflowtitle, $entry->workflowid),
            ];
        }

        $statusdata = (object) ['workflows' => $status->activeworkflows, 'users' => $overview->usersinprocess];
        $statusline = get_string('userlifecycle_status', 'local_admincockpit', $statusdata);
        if (!$status->unavailable && $status->pluginoff) {
            $statusline = get_string('userlifecycle_status_off', 'local_admincockpit') . ' ' . $statusline;
        }

        return self::card(
            get_string('userlifecycle_enabled', 'local_admincockpit'),
            $statusline,
            [
                'lifecycle_link_workflows' => '/admin/tool/userautodelete/workflows.php',
                'lifecycle_link_log' => '/admin/tool/userautodelete/log.php',
                'lifecycle_link_settings' => new \core\url('/admin/settings.php', ['section' => 'tool_userautodelete_settings']),
            ],
            $overview->unavailable || $status->unavailable ? get_string('lifecycle_panelunavailable', 'local_admincockpit') : '',
            $entries,
            new \core\url('/admin/tool/userautodelete/log.php'),
            get_string('lifecycle_showall', 'local_admincockpit')
        );
    }

    /**
     * Assembles one card.
     *
     * @param string $title
     * @param string $statusline
     * @param array $links lang string key in local_admincockpit => site-relative path or url
     * @param string $note shown instead of the entries if not empty
     * @param array $entries
     * @param \core\url $fullurl
     * @param string $fulllabel
     * @return \stdClass
     */
    private static function card(
        string $title,
        string $statusline,
        array $links,
        string $note,
        array $entries,
        \core\url $fullurl,
        string $fulllabel
    ): \stdClass {
        $linkdata = [];
        foreach ($links as $stringkey => $url) {
            $linkdata[] = (object) [
                'label' => get_string($stringkey, 'local_admincockpit'),
                'url' => ($url instanceof \core\url ? $url : new \core\url($url))->out(false),
            ];
        }

        return (object) [
            'title' => $title,
            'statusline' => $statusline,
            'links' => $linkdata,
            'note' => $note,
            'entries' => $entries,
            'hasentries' => !empty($entries),
            'fullurl' => $fullurl->out(false),
            'fulllabel' => $fulllabel,
        ];
    }

    /**
     * Workflow column: its title, or a placeholder if the entry has none or it was deleted.
     *
     * @param string $title
     * @param int $id
     * @return string
     */
    private static function workflow_label(string $title, int $id): string {
        if ($title !== '') {
            return format_string($title, true, ['context' => \core\context\system::instance()]);
        }
        return $id > 0 ? get_string('lifecycle_deletedworkflow', 'local_admincockpit', $id) : '-';
    }

    /**
     * Label for a tool_userautodelete log action, resolved the way the plugin's own log table
     * does it (classes/output/log_table.php::col_action()): "!name" is one of its own log
     * events (lang string log_event_name), anything else the name of the userdeleteaction
     * subplugin that ran. Looked up via string_exists() instead of the plugin's classes, so a
     * renamed class cannot break the dashboard; unknown actions show their raw name.
     *
     * @param string $action
     * @return string
     */
    private static function user_action_label(string $action): string {
        if (str_starts_with($action, '!')) {
            $key = 'log_event_' . ltrim($action, '!');
            return get_string_manager()->string_exists($key, 'tool_userautodelete')
                ? get_string($key, 'tool_userautodelete')
                : s($action);
        }
        $component = 'userdeleteaction_' . $action;
        return get_string_manager()->string_exists('pluginname', $component)
            ? get_string('pluginname', $component)
            : s($action);
    }
}
