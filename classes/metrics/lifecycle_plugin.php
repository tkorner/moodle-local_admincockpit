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
 * Shared plumbing for the optional lifecycle plugin integrations (SPEC section 12).
 *
 * @package   local_admincockpit
 * @copyright 2026 Thomas Korner <thomas.korner@edu.zh.ch>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_admincockpit\metrics;

/**
 * Installed/enabled checks and a cache helper that survives the third-party plugin's schema.
 *
 * A database error (a future plugin version changing its schema) is caught and turned into an
 * "unavailable" result instead of propagating: the dashboard wraps the whole health_signals
 * dispatch in a single try/catch, so an exception here would hide every other signal too.
 */
abstract class lifecycle_plugin {
    /** @var string frankenstyle name of the integrated plugin */
    protected const COMPONENT = '';

    /** @var string local_admincockpit setting that switches the integration on or off */
    protected const SETTING = '';

    /**
     * Whether the integrated plugin is installed on this site.
     *
     * @return bool
     */
    public static function is_installed(): bool {
        return self::plugin_installed(static::COMPONENT);
    }

    /**
     * Whether the integration is in effect: plugin installed and its switch not turned off.
     *
     * An unset switch counts as on, matching the setting's default - a site upgraded from
     * an earlier version has no stored value until the settings page is saved.
     *
     * @return bool
     */
    public static function is_enabled(): bool {
        return get_config('local_admincockpit', static::SETTING) !== '0' && static::is_installed();
    }

    /**
     * Whether $component is installed, i.e. present on disk and with a version in the database.
     *
     * @param string $component
     * @return bool
     */
    protected static function plugin_installed(string $component): bool {
        $info = \core_plugin_manager::instance()->get_plugin_info($component);
        return $info !== null && !empty($info->versiondb);
    }

    /**
     * Cache-or-compute; a database error yields $unavailable instead.
     *
     * The unavailable result is cached as well, so a broken schema costs one failing query
     * per day instead of one per dashboard view.
     *
     * @param string $cachekey
     * @param callable $computer takes no arguments, returns a \stdClass
     * @param \stdClass $unavailable result to use if $computer hits a database error
     * @return \stdClass the result, with computedat set
     */
    protected static function from_cache(string $cachekey, callable $computer, \stdClass $unavailable): \stdClass {
        $cache = \core_cache\cache::make('local_admincockpit', 'dashboarddata');

        $cached = $cache->get($cachekey);
        if ($cached !== false) {
            return $cached;
        }

        try {
            $result = $computer();
        } catch (\dml_exception $e) {
            debugging('local_admincockpit: ' . static::COMPONENT . ' query failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
            $result = $unavailable;
        }
        $result->computedat = time();
        $cache->set($cachekey, $result);
        return $result;
    }
}
