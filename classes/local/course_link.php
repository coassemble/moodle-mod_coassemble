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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Helpers for linking / resolving Coassemble courses on activity instances.
 *
 * @package   mod_coassemble
 * @copyright 2026 Coassemble
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_coassemble\local;

/**
 * Persist and recover Coassemble course links for Moodle activities.
 */
class course_link {
    /**
     * Serialise local link and progress writes after any library or remote course locks.
     *
     * @param int $id Activity instance id
     * @return \core\lock\lock
     */
    public static function lock_results(int $id): \core\lock\lock {
        $factory = \core\lock\lock_config::get_lock_factory('mod_coassemble');
        $lock = $factory->get_lock('results:' . $id, 10);
        if (!$lock) {
            throw new \moodle_exception('locktimeout');
        }
        return $lock;
    }

    /**
     * Reload a locked activity and reject changes based on an obsolete link.
     *
     * @param \stdClass $instance Activity before acquiring the lock
     * @return \stdClass
     */
    private static function reload_for_change(\stdClass $instance): \stdClass {
        global $DB;
        $current = $DB->get_record('coassemble', ['id' => $instance->id], '*', MUST_EXIST);
        if ((int) $current->coassemblecourseid !== (int) $instance->coassemblecourseid) {
            throw new \moodle_exception('error_coursechanged', 'mod_coassemble');
        }
        return (object) ((array) $current + (array) $instance);
    }

    /**
     * Store a Coassemble course id (and optional title) on the activity.
     *
     * @param \stdClass $instance
     * @param int $courseid
     * @param string $title
     * @param string|null $linkmode Explicit origin, or preserve the existing origin for the same course
     * @return \stdClass Updated instance
     */
    public static function persist(\stdClass $instance, $courseid, $title = '', ?string $linkmode = null) {
        global $DB;

        $courseid = (int) $courseid;
        if ($courseid <= 0) {
            return $instance;
        }

        $lock = self::lock_results($instance->id);
        try {
            $instance = self::reload_for_change($instance);
            $changed = empty($instance->coassemblecourseid) || (int) $instance->coassemblecourseid !== $courseid;
            if ($linkmode !== null && !in_array($linkmode, ['created', 'linked', 'copied'], true)) {
                throw new \coding_exception('Invalid Coassemble link mode');
            }
            // A browser event or recovery cannot establish ownership of an arbitrary course.
            $instance->linkmode = $linkmode ?? ($changed ? 'linked' : ($instance->linkmode ?? 'linked'));
            $instance->coassemblecourseid = $courseid;
            $instance->timemodified = time();
            if (empty($instance->timeauthored)) {
                $instance->timeauthored = $instance->timemodified;
            }
            $title = \core_text::substr(clean_param($title, PARAM_TEXT), 0, 255);
            if ($title !== '') {
                $instance->name = $title;
            }
            $DB->update_record('coassemble', $instance);
        } finally {
            $lock->release();
        }
        course_metadata::invalidate($courseid);

        if ($changed || $title !== '') {
            rebuild_course_cache((int) $instance->course, true);
        }

        return $instance;
    }

    /**
     * Count other activities using this remote course, across the Moodle site.
     *
     * @param \stdClass $instance Activity
     * @return int
     */
    public static function other_uses(\stdClass $instance): int {
        global $DB;
        if (empty($instance->coassemblecourseid)) {
            return 0;
        }
        return $DB->count_records_select(
            'coassemble',
            'coassemblecourseid = ? AND id <> ?',
            [(int) $instance->coassemblecourseid, (int) $instance->id]
        );
    }

    /**
     * Detach content and clear local results belonging to that content.
     *
     * @param \stdClass $instance Activity
     * @return \stdClass
     */
    public static function unlink(\stdClass $instance): \stdClass {
        $lock = self::lock_results($instance->id);
        try {
            return self::unlink_locked(self::reload_for_change($instance));
        } finally {
            $lock->release();
        }
    }

    /**
     * Clear the current link and learner results while holding the results lock.
     *
     * @param \stdClass $instance Reloaded activity
     * @return \stdClass
     */
    private static function unlink_locked(\stdClass $instance): \stdClass {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/coassemble/lib.php');
        $transaction = $DB->start_delegated_transaction();
        $instance->coassemblecourseid = null;
        $instance->timeauthored = null;
        $instance->linkmode = 'created';
        // Revisiting the empty activity should offer a choice, not create a stub.
        $instance->flow = 'existing';
        $instance->timemodified = time();
        $DB->update_record('coassemble', $instance);
        $DB->delete_records('coassemble_track', ['coassembleid' => $instance->id]);
        coassemble_grade_item_update($instance, 'reset');
        $cm = get_coursemodule_from_instance('coassemble', $instance->id);
        if ($cm) {
            $completion = new \completion_info(get_course($instance->course));
            $completion->delete_all_state($cm);
        }
        $transaction->allow_commit();
        rebuild_course_cache((int) $instance->course, true);
        return $instance;
    }

    /**
     * Delete only an owned course which no other activity currently uses.
     *
     * @param \stdClass $instance Activity
     * @param \mod_coassemble\api\client $client API client
     * @return \stdClass
     */
    public static function delete_remote(\stdClass $instance, \mod_coassemble\api\client $client): \stdClass {
        $courseid = (int) $instance->coassemblecourseid;
        $factory = \core\lock\lock_config::get_lock_factory('mod_coassemble');
        $lock = $factory->get_lock('course:' . $courseid, 10);
        if (!$lock) {
            throw new \moodle_exception('locktimeout');
        }
        $resultslock = null;
        try {
            $resultslock = self::lock_results($instance->id);
            $instance = self::reload_for_change($instance);
            if (empty($courseid)) {
                throw new \moodle_exception('error_coursechanged', 'mod_coassemble');
            }
            if (!in_array($instance->linkmode, ['created', 'copied'], true)) {
                throw new \moodle_exception('manage_delete_linked', 'mod_coassemble');
            }
            $others = self::other_uses($instance);
            if ($others) {
                throw new \moodle_exception(
                    $others === 1 ? 'manage_delete_shared_singular' : 'manage_delete_shared',
                    'mod_coassemble',
                    '',
                    $others
                );
            }
            $client->delete_course($courseid);
            return self::unlink_locked($instance);
        } finally {
            if ($resultslock) {
                $resultslock->release();
            }
            $lock->release();
        }
    }
}
