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
 * Library functions for mod_coassemble.
 *
 * @package   mod_coassemble
 * @copyright 2026 Coassemble
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Supported features.
 *
 * @param string $feature
 * @return mixed
 */
function coassemble_supports($feature) {
    switch ($feature) {
        case FEATURE_MOD_INTRO:
            return true;
        case FEATURE_COMPLETION_TRACKS_VIEWS:
            return true;
        case FEATURE_COMPLETION_HAS_RULES:
            return true;
        case FEATURE_GROUPS:
        case FEATURE_GROUPINGS:
            return true;
        case FEATURE_GRADE_HAS_GRADE:
            return true;
        case FEATURE_SHOW_DESCRIPTION:
            return true;
        case FEATURE_BACKUP_MOODLE2:
            return true;
        case FEATURE_MOD_PURPOSE:
            return MOD_PURPOSE_CONTENT;
        default:
            return null;
    }
}

/**
 * Preserve the Coassemble brand colours in Moodle activity icons.
 *
 * @return bool
 */
function coassemble_is_branded(): bool {
    return true;
}

/**
 * Add a new instance.
 *
 * @param stdClass $data
 * @param mod_coassemble_mod_form|null $mform
 * @return int
 */
function coassemble_add_instance(stdClass $data, $mform = null) {
    global $DB;

    $data->timecreated = time();
    $data->timemodified = $data->timecreated;
    if (empty($data->flow)) {
        $data->flow = null;
    }
    if (empty($data->coassemblecourseid)) {
        $data->coassemblecourseid = null;
    }
    if (empty($data->collectionid)) {
        $data->collectionid = null;
    }
    // Unchecked completion rule checkbox is absent from submitted data.
    $data->completioncourse = !empty($data->completioncourse) ? 1 : 0;
    $data->grademethod = !empty($data->grademethod) ? 1 : 0;
    $data->timeauthored = null;

    $data->id = $DB->insert_record('coassemble', $data);
    coassemble_grade_item_update($data);
    return $data->id;
}

/**
 * Update an instance.
 *
 * @param stdClass $data
 * @param mod_coassemble_mod_form|null $mform
 * @return bool
 */
function coassemble_update_instance(stdClass $data, $mform = null) {
    global $DB;

    $data->timemodified = time();
    $data->id = $data->instance;
    if (empty($data->flow)) {
        $data->flow = null;
    }
    // The Coassemble course link (and collection/theme/language) are managed
    // by the builder integration, not the settings form — never touch them
    // here or editing settings would unlink the course.
    unset($data->coassemblecourseid, $data->linkmode, $data->collectionid, $data->themeid, $data->language);
    $data->completioncourse = !empty($data->completioncourse) ? 1 : 0;
    $data->grademethod = !empty($data->grademethod) ? 1 : 0;

    // Let the settings write lock the row before comparing the method it will replace.
    $settings = clone $data;
    unset($settings->grademethod);
    $transaction = $DB->start_delegated_transaction();
    $result = $DB->update_record('coassemble', $settings);
    $oldmethod = $DB->get_field('coassemble', 'grademethod', ['id' => $data->id], MUST_EXIST);
    $methodchanged = (int) $oldmethod !== $data->grademethod;
    if ($methodchanged) {
        $DB->set_field('coassemble', 'grademethod', $data->grademethod, ['id' => $data->id]);
    }
    $transaction->allow_commit();

    coassemble_grade_item_update($data);
    if ($methodchanged) {
        try {
            coassemble_regrade_activity($data->id);
        } catch (moodle_exception $e) {
            if ($e->errorcode !== 'locktimeout') {
                throw $e;
            }
            // Core and activity settings are already saved. Retry the regrade through cron.
            coassemble_queue_regrade($data->id);
        }
    }
    return $result;
}

/**
 * Retry a regrade from current settings through cron.
 *
 * @param int $id Activity instance id
 */
function coassemble_queue_regrade(int $id): void {
    $task = new \mod_coassemble\task\regrade_activity();
    $task->set_custom_data(['id' => $id]);
    \core\task\manager::queue_adhoc_task($task);
}

/**
 * Apply the latest saved grading settings to all tracked learners.
 *
 * @param int $id Activity instance id
 */
function coassemble_regrade_activity(int $id): void {
    global $DB;

    $lock = \mod_coassemble\local\course_link::lock_results($id);
    try {
        $instance = $DB->get_record('coassemble', ['id' => $id]);
        if ($instance) {
            coassemble_update_grades($instance);
        }
    } finally {
        $lock->release();
    }
}

/**
 * Launch the saved creation flow after an author selects Save and display.
 *
 * @param stdClass $moduleinfo Saved module information
 * @param stdClass $course Moodle course
 * @return stdClass
 */
function coassemble_coursemodule_edit_post_actions(stdClass $moduleinfo, stdClass $course): stdClass {
    global $DB, $SESSION;

    // Moodle 4.1 does not set frontend, so only an explicit false value rules out a form submission.
    if (
        $moduleinfo->modulename !== 'coassemble'
        || (isset($moduleinfo->frontend) && !$moduleinfo->frontend)
        || !isset($moduleinfo->submitbutton)
    ) {
        return $moduleinfo;
    }
    $instance = $DB->get_record('coassemble', ['id' => $moduleinfo->instance], '*', MUST_EXIST);
    if (empty($instance->coassemblecourseid) && empty($instance->collectionid) && $instance->flow !== 'existing') {
        $SESSION->coassemblelaunch[$moduleinfo->coursemodule] = true;
    }
    return $moduleinfo;
}

/**
 * Admin-setting callback: auto-register the webhook receiver when API
 * credentials change.
 *
 * Failures are reported as notifications but never block saving settings —
 * progress still syncs via the player without webhooks.
 *
 * @param string $name Full setting name (passed by the admin settings API)
 * @param bool $connected Whether Connect Coassemble just set the key
 * @return void
 */
function mod_coassemble_credentials_updated($name = '', bool $connected = false) {
    if (!$connected) {
        // A key pasted over a Connect key is no longer "set by Connect".
        \mod_coassemble\local\connect::forget_if_key_replaced();
    }

    $result = \mod_coassemble\local\webhook_registration::ensure(true);
    if ($connected) {
        $registered = $result['status'] === \mod_coassemble\local\webhook_registration::STATUS_REGISTERED;
        \core\notification::success(get_string($registered ? 'connect_success' : 'connect_success_nowebhooks', 'mod_coassemble'));
        if ($registered) {
            return;
        }
    }
    switch ($result['status']) {
        case \mod_coassemble\local\webhook_registration::STATUS_REGISTERED:
            \core\notification::success(get_string('webhook_auto_ok', 'mod_coassemble'));
            break;
        case \mod_coassemble\local\webhook_registration::STATUS_NEEDSHTTPS:
            \core\notification::info(get_string('webhook_auto_needshttps', 'mod_coassemble'));
            break;
        case \mod_coassemble\local\webhook_registration::STATUS_FAILED:
            \core\notification::warning(get_string('webhook_auto_failed', 'mod_coassemble', $result['message']));
            break;
        default:
            // Not configured / already registered — nothing to report.
            break;
    }
}

/**
 * Course module info: announce custom completion rules (and description).
 *
 * Without this, completion machinery treats the completioncourse rule as
 * unused and never evaluates it.
 *
 * @param stdClass $coursemodule
 * @return cached_cm_info|false
 */
function coassemble_get_coursemodule_info($coursemodule) {
    global $DB;

    $instance = $DB->get_record(
        'coassemble',
        ['id' => $coursemodule->instance],
        'id, name, intro, introformat, completioncourse'
    );
    if (!$instance) {
        return false;
    }

    $info = new cached_cm_info();
    $info->name = $instance->name;

    if ($coursemodule->showdescription) {
        $info->content = format_module_intro('coassemble', $instance, $coursemodule->id, false);
    }

    if ($coursemodule->completion == COMPLETION_TRACKING_AUTOMATIC) {
        $info->customdata['customcompletionrules']['completioncourse'] = (int) $instance->completioncourse;
    }

    return $info;
}

/**
 * Human-readable descriptions of active completion rules for the module info.
 *
 * @param cm_info|stdClass $cm
 * @return string[]
 */
function mod_coassemble_get_completion_active_rule_descriptions($cm) {
    if (empty($cm->customdata['customcompletionrules'])) {
        return [];
    }
    $descriptions = [];
    foreach ($cm->customdata['customcompletionrules'] as $rule => $enabled) {
        if ($rule === 'completioncourse' && $enabled) {
            $descriptions[] = get_string('completiondetail:course', 'mod_coassemble');
        }
    }
    return $descriptions;
}

/**
 * Build a browser origin (scheme://host[:port]) for postMessage checks.
 *
 * @param string $url Embed URL
 * @return string
 */
function coassemble_embed_origin(string $url): string {
    $scheme = (string) parse_url($url, PHP_URL_SCHEME);
    $host = (string) parse_url($url, PHP_URL_HOST);
    $port = parse_url($url, PHP_URL_PORT);
    $origin = $scheme . '://' . $host;
    if (!empty($port)) {
        $origin .= ':' . $port;
    }
    return $origin;
}

/**
 * Delete an instance.
 *
 * @param int $id
 * @return bool
 */
function coassemble_delete_instance($id) {
    global $DB;

    if (!$instance = $DB->get_record('coassemble', ['id' => $id])) {
        return false;
    }

    $DB->delete_records('coassemble_track', ['coassembleid' => $id]);
    $DB->delete_records('coassemble', ['id' => $id]);
    coassemble_grade_item_delete($instance);
    return true;
}

/**
 * Create / update grade item.
 *
 * @param stdClass $instance
 * @param array|null $grades
 * @return int
 */
function coassemble_grade_item_update(stdClass $instance, $grades = null) {
    global $CFG;
    require_once($CFG->libdir . '/gradelib.php');

    $params = ['itemname' => $instance->name];
    if (isset($instance->cmidnumber)) {
        $params['idnumber'] = $instance->cmidnumber;
    }

    if (isset($instance->grade) && $instance->grade > 0) {
        $params['gradetype'] = GRADE_TYPE_VALUE;
        $params['grademax'] = (float) $instance->grade;
        $params['grademin'] = 0;
    } else {
        $params['gradetype'] = GRADE_TYPE_NONE;
    }

    if ($grades === 'reset') {
        $params['reset'] = true;
        $grades = null;
    }

    return grade_update(
        'mod/coassemble',
        $instance->course,
        'mod',
        'coassemble',
        $instance->id,
        0,
        $grades,
        $params
    );
}

/**
 * Delete grade item.
 *
 * @param stdClass $instance
 * @return int
 */
function coassemble_grade_item_delete(stdClass $instance) {
    global $CFG;
    require_once($CFG->libdir . '/gradelib.php');

    return grade_update(
        'mod/coassemble',
        $instance->course,
        'mod',
        'coassemble',
        $instance->id,
        0,
        null,
        ['deleted' => 1]
    );
}

/**
 * Standard gradebook callback: (re)push grades from mirrored tracking.
 *
 * Called by core during regrades and by coassemble_record_progress.
 *
 * @param stdClass $instance
 * @param int $userid 0 means all users
 * @param bool $nullifnone Push a null grade when a user has no tracking
 * @return void
 */
function coassemble_update_grades(stdClass $instance, $userid = 0, $nullifnone = true) {
    global $CFG, $DB;
    require_once($CFG->libdir . '/gradelib.php');

    if (empty($instance->grade) || $instance->grade <= 0) {
        return;
    }

    $params = ['coassembleid' => $instance->id];
    if ($userid) {
        $params['userid'] = (int) $userid;
    }

    $tracks = $DB->get_records('coassemble_track', $params);
    // Settings may have changed while the tracking query was waiting.
    $instance = $DB->get_record('coassemble', ['id' => $instance->id]);
    for ($attempt = 0; $attempt < 2; $attempt++) {
        if (!$instance || $instance->grade <= 0) {
            return;
        }
        coassemble_push_grades($instance, $tracks, $userid, $nullifnone);

        // A settings save can resize the grade item while Moodle is receiving the marks.
        $latest = $DB->get_record('coassemble', ['id' => $instance->id]);
        if (!$latest || ($latest->grade == $instance->grade && $latest->grademethod == $instance->grademethod)) {
            return;
        }
        $instance = $latest;
    }

    // Repeated changes should not keep the results lock indefinitely.
    coassemble_queue_regrade($instance->id);
}

/**
 * Calculate and submit marks for one snapshot of the activity settings.
 *
 * @param stdClass $instance Activity settings
 * @param array $tracks Tracking rows
 * @param int $userid Zero for all learners
 * @param bool $nullifnone Clear a missing mark
 */
function coassemble_push_grades(stdClass $instance, array $tracks, int $userid, bool $nullifnone): void {
    global $DB;

    $grademax = (float) $instance->grade;
    $usescore = !empty($instance->grademethod);
    $grades = [];
    foreach ($tracks as $track) {
        if ($usescore) {
            // A null score clears any grade previously earned for progress.
            if ($track->score === null && !$nullifnone) {
                continue;
            }
            $rawgrade = $track->score === null ? null : max(0.0, min(100.0, (float) $track->score)) / 100 * $grademax;
        } else {
            $progress = max(0.0, min(100.0, (float) $track->progress));
            $rawgrade = !empty($track->completed) ? $grademax : ($progress / 100.0) * $grademax;
        }
        $grades[$track->userid] = (object) [
            'userid' => (int) $track->userid,
            'rawgrade' => $rawgrade,
            'dategraded' => (int) $track->timemodified,
        ];
    }

    if (!$grades && $userid && $nullifnone) {
        $grades[$userid] = (object) ['userid' => (int) $userid, 'rawgrade' => null];
    }

    // A gradebook rebuild can require creating the item. Otherwise push marks only.
    $item = ['itemtype' => 'mod', 'itemmodule' => 'coassemble', 'iteminstance' => $instance->id, 'itemnumber' => 0];
    if (!$DB->record_exists('grade_items', $item)) {
        coassemble_grade_item_update($instance, $grades ?: null);
    } else if ($grades) {
        grade_update('mod/coassemble', $instance->course, 'mod', 'coassemble', $instance->id, 0, $grades);
    }
}

/**
 * Count learners who have started or completed this activity.
 *
 * @param int $instanceid Coassemble activity instance id
 * @return int
 */
function coassemble_count_learners_with_progress(int $instanceid): int {
    global $DB;

    return $DB->count_records_select(
        'coassemble_track',
        'coassembleid = :instanceid AND (progress > 0 OR commenced > 0 OR completed > 0)',
        ['instanceid' => $instanceid]
    );
}

/**
 * Persist mirrored tracking and push grade/completion.
 *
 * @param stdClass $instance
 * @param int $userid
 * @param float $progress
 * @param bool $completed
 * @param bool $commenced
 * @param float|null $score Best-attempt quiz score 0-100, null when unknown
 * @param bool|null $passed Whether the latest attempt passed, null when unknown
 * @return bool Whether the result still belonged to the linked course and was recorded
 */
function coassemble_record_progress(
    stdClass $instance,
    $userid,
    $progress,
    $completed = false,
    $commenced = false,
    $score = null,
    $passed = null
) {
    global $DB;

    $userid = (int) $userid;
    $progress = max(0, min(100, (float) $progress));
    if ($score !== null) {
        $score = max(0, min(100, (float) $score));
    }
    $lock = \mod_coassemble\local\course_link::lock_results($instance->id);
    try {
        $current = $DB->get_record('coassemble', ['id' => $instance->id]);
        if (empty($current->coassemblecourseid) || (int) $current->coassemblecourseid !== (int) $instance->coassemblecourseid) {
            return false;
        }
        $now = time();
        $key = ['coassembleid' => $instance->id, 'userid' => $userid];
        $track = $DB->get_record('coassemble_track', $key);
        if (!$track) {
            $track = (object) $key;
            $commenced = $commenced || $completed || $progress > 0;
        }
        $track->progress = max((float) ($track->progress ?? 0), $progress);
        if ($score !== null && (!isset($track->score) || $score > (float) $track->score)) {
            $track->score = $score;
        }
        if ($passed !== null && empty($track->passed)) {
            $track->passed = $passed ? 1 : 0;
        }
        if ($commenced && empty($track->commenced)) {
            $track->commenced = $now;
        }
        if ($completed && empty($track->completed)) {
            $track->completed = $now;
        }
        $track->timemodified = $now;
        if (isset($track->id)) {
            $DB->update_record('coassemble_track', $track);
        } else {
            $DB->insert_record('coassemble_track', $track);
        }

        // A teacher can save new grading settings while the tracking write waits.
        $instance = $DB->get_record('coassemble', ['id' => $instance->id], '*', MUST_EXIST);
        coassemble_update_grades($instance, $userid);

        if (!empty($track->completed) && !empty($instance->completioncourse)) {
            $cm = get_coursemodule_from_instance('coassemble', $instance->id, $instance->course);
            if ($cm) {
                $completion = new completion_info(get_course($instance->course));
                if ($completion->is_enabled($cm) != COMPLETION_TRACKING_NONE) {
                    $completion->update_state($cm, COMPLETION_COMPLETE, $userid);
                }
            }
        }
        return true;
    } finally {
        $lock->release();
    }
}

/**
 * Course reset form definition.
 *
 * @param MoodleQuickForm $mform
 * @return void
 */
function coassemble_reset_course_form_definition($mform) {
    $mform->addElement('header', 'coassembleheader', get_string('modulenameplural', 'mod_coassemble'));
    $mform->addElement('advcheckbox', 'reset_coassemble_track', get_string('reset_tracks', 'mod_coassemble'));
}

/**
 * Course reset form defaults.
 *
 * @param stdClass $course
 * @return array
 */
function coassemble_reset_course_form_defaults($course) {
    return ['reset_coassemble_track' => 1];
}

/**
 * Reset user data (mirrored tracking and grades) for all instances in a course.
 *
 * @param stdClass $data Reset settings
 * @return array Status entries
 */
function coassemble_reset_userdata($data) {
    global $DB;

    $status = [];
    $componentstr = get_string('modulenameplural', 'mod_coassemble');

    if (!empty($data->reset_coassemble_track)) {
        $instances = $DB->get_records('coassemble', ['course' => $data->courseid]);
        foreach ($instances as $instance) {
            $DB->delete_records('coassemble_track', ['coassembleid' => $instance->id]);
            if (empty($data->reset_gradebook_grades)) {
                coassemble_grade_item_update($instance, 'reset');
            }
        }
        $status[] = [
            'component' => $componentstr,
            'item' => get_string('reset_tracks', 'mod_coassemble'),
            'error' => false,
        ];
    }

    return $status;
}

/**
 * Extend settings navigation with authoring and progress-report links.
 *
 * @param settings_navigation $settings
 * @param navigation_node $nodenavigation
 * @return void
 */
function coassemble_extend_settings_navigation(settings_navigation $settings, navigation_node $nodenavigation) {
    global $PAGE;

    if (!$cm = $PAGE->cm) {
        return;
    }
    $context = context_module::instance($cm->id);

    if (has_capability('mod/coassemble:author', $context)) {
        $url = new moodle_url('/mod/coassemble/view.php', ['id' => $cm->id, 'mode' => 'edit']);
        $nodenavigation->add(
            get_string('nav_editcontent', 'mod_coassemble'),
            $url,
            navigation_node::TYPE_SETTING
        );
    }

    if (has_capability('mod/coassemble:manage', $context)) {
        $manageurl = new moodle_url('/mod/coassemble/manage.php', ['id' => $cm->id]);
        $nodenavigation->add(
            get_string('nav_manage', 'mod_coassemble'),
            $manageurl,
            navigation_node::TYPE_SETTING
        );
    }

    if (has_capability('mod/coassemble:manage', $context)) {
        $nodenavigation->add(
            get_string('nav_report', 'mod_coassemble'),
            new moodle_url('/mod/coassemble/report.php', ['id' => $cm->id]),
            navigation_node::TYPE_SETTING
        );
    }
}

/**
 * List activity instances for a course.
 *
 * @param int $courseid
 * @return array
 */
function coassemble_get_instances($courseid) {
    global $DB;
    return $DB->get_records('coassemble', ['course' => $courseid], 'name ASC');
}

/**
 * Offer workspace browsing even before a Coassemble activity has been added.
 *
 * @param navigation_node $navigation Course settings node
 * @param stdClass $course Moodle course
 * @param context_course $context Course context
 */
function mod_coassemble_extend_navigation_course($navigation, $course, $context) {
    if (has_capability('mod/coassemble:addinstance', $context) && has_capability('mod/coassemble:author', $context)) {
        $navigation->add(
            get_string('library', 'mod_coassemble'),
            new moodle_url('/mod/coassemble/library.php', ['courseid' => $course->id]),
            navigation_node::TYPE_SETTING,
            null,
            'coassemblelibrary'
        );
    }
}
