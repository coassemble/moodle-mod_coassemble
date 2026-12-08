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
 * External function: persist the Coassemble course link from builder events.
 *
 * @package   mod_coassemble
 * @copyright 2026 Coassemble
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_coassemble\external;

defined('MOODLE_INTERNAL') || die();

global $CFG;

// Moodle 4.1 compatibility: the external API classes moved to the
// core_external namespace in 4.2 and the legacy names were removed in 5.0.
if (!class_exists('\core_external\external_api')) {
    require_once($CFG->libdir . '/externallib.php');
    class_alias('external_api', 'core_external\external_api');
    class_alias('external_function_parameters', 'core_external\external_function_parameters');
    class_alias('external_single_structure', 'core_external\external_single_structure');
    class_alias('external_value', 'core_external\external_value');
}

/**
 * Persist Coassemble course id / title reported by builder postMessage events.
 */
class update_course extends \core_external\external_api {
    /**
     * Parameter definition.
     *
     * @return \core_external\external_function_parameters
     */
    public static function execute_parameters(): \core_external\external_function_parameters {
        return new \core_external\external_function_parameters([
            'cmid' => new \core_external\external_value(PARAM_INT, 'Course module id'),
            'courseid' => new \core_external\external_value(PARAM_INT, 'Coassemble course id reported by the builder'),
            'title' => new \core_external\external_value(PARAM_TEXT, 'Coassemble course title', VALUE_DEFAULT, ''),
            'builderurl' => new \core_external\external_value(PARAM_URL, 'Agent handoff builder URL', VALUE_DEFAULT, ''),
            'agentlaunch' => new \core_external\external_value(PARAM_ALPHANUM, 'Moodle agent launch key', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Store the Coassemble course id (and optional title) on the activity.
     *
     * @param int $cmid Course module id
     * @param int $courseid Coassemble course id
     * @param string $title Coassemble course title
     * @param string $builderurl Signed builder URL for an agent handoff
     * @param string $agentlaunch Key for the agent page reporting the handoff
     * @return array {courseid: int}
     */
    public static function execute(
        int $cmid,
        int $courseid,
        string $title = '',
        string $builderurl = '',
        string $agentlaunch = ''
    ): array {
        global $DB, $SESSION;

        [
            'cmid' => $cmid,
            'courseid' => $courseid,
            'title' => $title,
            'builderurl' => $builderurl,
            'agentlaunch' => $agentlaunch,
        ] = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'courseid' => $courseid,
            'title' => $title,
            'builderurl' => $builderurl,
            'agentlaunch' => $agentlaunch,
        ]);

        $cm = get_coursemodule_from_id('coassemble', $cmid, 0, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('mod/coassemble:author', $context);

        $factory = \core\lock\lock_config::get_lock_factory('mod_coassemble');
        $lock = $factory->get_lock('activity:' . $cm->instance, 10);
        if (!$lock) {
            throw new \moodle_exception('locktimeout');
        }
        $courselock = null;
        try {
            $instance = $DB->get_record('coassemble', ['id' => $cm->instance], '*', MUST_EXIST);
            $linked = (int) $instance->coassemblecourseid;
            if ($linked ? $linked !== $courseid : ($instance->flow === 'existing' && $builderurl === '')) {
                throw new \moodle_exception('error_coursechanged', 'mod_coassemble');
            }
            $linkmode = null;
            if (!$linked && $builderurl !== '') {
                $agenturl = $SESSION->coassembleagent[$cm->id][$agentlaunch] ?? '';
                if ($agenturl === '' || \coassemble_embed_origin($builderurl) !== \coassemble_embed_origin($agenturl)) {
                    throw new \moodle_exception('agent_error', 'mod_coassemble');
                }
                $client = new \mod_coassemble\api\client();
                $client->verify_agent_handoff($agenturl, $builderurl, $courseid);
                $courselock = $factory->get_lock('course:' . $courseid, 10);
                if (!$courselock) {
                    throw new \moodle_exception('locktimeout');
                }
                if ($DB->record_exists('coassemble', ['coassemblecourseid' => $courseid])) {
                    throw new \moodle_exception('error_coursechanged', 'mod_coassemble');
                }
                $linkmode = 'created';
            }
            $instance = \mod_coassemble\local\course_link::persist($instance, $courseid, $title, $linkmode);
            if ($builderurl !== '') {
                unset($SESSION->coassembleagent[$cm->id]);
            }
        } finally {
            if ($courselock) {
                $courselock->release();
            }
            $lock->release();
        }

        return ['courseid' => (int) $instance->coassemblecourseid];
    }

    /**
     * Return definition.
     *
     * @return \core_external\external_single_structure
     */
    public static function execute_returns(): \core_external\external_single_structure {
        return new \core_external\external_single_structure([
            'courseid' => new \core_external\external_value(PARAM_INT, 'Linked Coassemble course id'),
        ]);
    }
}
