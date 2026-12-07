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
 * Teacher content management: publish, duplicate, unlink, delete, SCORM export.
 *
 * @package   mod_coassemble
 * @copyright 2026 Coassemble
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

$id = required_param('id', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$confirmed = optional_param('confirmed', 0, PARAM_BOOL);
$expectedcourseid = optional_param('remoteid', 0, PARAM_INT);

[$course, $cm] = get_course_and_cm_from_cmid($id, 'coassemble');
$instance = $DB->get_record('coassemble', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/coassemble:manage', $context);

$PAGE->set_url('/mod/coassemble/manage.php', ['id' => $cm->id]);
$PAGE->set_title(get_string('nav_manage', 'mod_coassemble'));
$PAGE->set_heading(format_string($course->fullname));

$client = new \mod_coassemble\api\client();
$identifier = \mod_coassemble\local\identity::for_user($USER);
$clientidentifier = \mod_coassemble\local\identity::client_identifier();

if ($action !== '') {
    \mod_coassemble\local\action::require_post();
    if (empty($instance->coassemblecourseid) && $action !== 'refresh') {
        redirect($PAGE->url, get_string('error_nocourseyet', 'mod_coassemble'), null, \core\output\notification::NOTIFY_ERROR);
    }

    if ((int) $instance->coassemblecourseid !== $expectedcourseid) {
        redirect($PAGE->url, get_string('error_coursechanged', 'mod_coassemble'), null, \core\output\notification::NOTIFY_ERROR);
    }
    $confirmmessage = '';
    if (!$confirmed) {
        if ($action === 'publish') {
            $learners = coassemble_count_learners_with_progress((int) $instance->id);
            if ($learners > 0) {
                $key = $learners === 1 ? 'manage_publish_confirm_singular' : 'manage_publish_confirm';
                $confirmmessage = get_string($key, 'mod_coassemble', $learners);
            }
        } else if (in_array($action, ['delete', 'unlink', 'duplicate'], true)) {
            $confirmmessage = get_string('manage_' . $action . '_confirm', 'mod_coassemble');
        }
    }
    if ($confirmmessage !== '') {
        echo $OUTPUT->header();
        echo $OUTPUT->confirm(
            $confirmmessage,
            new single_button(
                new moodle_url('/mod/coassemble/manage.php', [
                'id' => $id, 'action' => $action, 'confirmed' => 1, 'remoteid' => $expectedcourseid,
                ]),
                $action === 'publish' ? get_string('manage_publish', 'mod_coassemble') : get_string('continue'),
                'post'
            ),
            $PAGE->url
        );
        echo $OUTPUT->footer();
        exit;
    }
    $courseid = (int) $instance->coassemblecourseid;
    \mod_coassemble\local\course_metadata::invalidate($courseid);
    try {
        switch ($action) {
            case 'publish':
                $client->publish_course($courseid);
                redirect($PAGE->url, get_string('manage_publish_ok', 'mod_coassemble'));
                break;
            case 'duplicate':
                $dup = $client->duplicate_course($courseid, [
                    'identifier' => $identifier,
                    'clientIdentifier' => $clientidentifier,
                ]);
                if (empty($dup['id']) || (int) $dup['id'] === $courseid) {
                    throw new moodle_exception('error_apirequest', 'mod_coassemble');
                }
                $instance = \mod_coassemble\local\course_link::unlink($instance);
                $instance = \mod_coassemble\local\course_link::persist($instance, (int) $dup['id'], '', 'copied');
                redirect($PAGE->url, get_string('manage_duplicate_ok', 'mod_coassemble'));
                break;
            case 'delete':
                \mod_coassemble\local\course_link::delete_remote($instance, $client);
                redirect($PAGE->url, get_string('manage_delete_ok', 'mod_coassemble'));
                break;
            case 'unlink':
                \mod_coassemble\local\course_link::unlink($instance);
                redirect($PAGE->url, get_string('manage_unlink_ok', 'mod_coassemble'));
                break;
            case 'scorm':
                $binary = $client->export_scorm($courseid);
                require_once($CFG->libdir . '/filelib.php');
                send_temp_file($binary, 'coassemble-' . $courseid . '.zip', true);
                break;
            case 'refresh':
                // Pull latest title from Headless when linked.
                if (!empty($instance->coassemblecourseid)) {
                    $remote = $client->get_course((int) $instance->coassemblecourseid);
                    if (!empty($remote['title'])) {
                        $instance = \mod_coassemble\local\course_link::persist(
                            $instance,
                            (int) $instance->coassemblecourseid,
                            (string) $remote['title']
                        );
                    }
                }
                redirect($PAGE->url, get_string('manage_refresh_ok', 'mod_coassemble'));
                break;
            default:
                redirect($PAGE->url);
        }
    } catch (Throwable $e) {
        \mod_coassemble\local\diagnostics::log($e, 'manage');
        $message = get_string('error_apirequest', 'mod_coassemble');
        if (
            $e instanceof moodle_exception && in_array(
                $e->errorcode,
                ['manage_delete_linked', 'manage_delete_shared', 'manage_delete_shared_singular', 'error_coursechanged'],
                true
            )
        ) {
            $message = get_string($e->errorcode, 'mod_coassemble', $e->a);
        }
        redirect($PAGE->url, $message, null, \core\output\notification::NOTIFY_ERROR);
    }
}

$remote = null;
$remoteerror = '';
if (!empty($instance->coassemblecourseid) && $client->is_configured()) {
    try {
        $remote = $client->get_course((int) $instance->coassemblecourseid);
    } catch (Throwable $e) {
        \mod_coassemble\local\diagnostics::log($e, 'manage');
        $remoteerror = get_string('error_apirequest', 'mod_coassemble');
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('nav_manage', 'mod_coassemble'));

echo $OUTPUT->render_from_template('mod_coassemble/library_intro', [
    'intro' => get_string('manage_intro', 'mod_coassemble'),
]);
if (!empty($instance->coassemblecourseid) && $instance->linkmode === 'linked') {
    echo $OUTPUT->notification(get_string('library_link_help', 'mod_coassemble'), 'warning');
}

if (!empty($remoteerror)) {
    echo $OUTPUT->notification($remoteerror, 'error');
} else if ($remote) {
    if (empty($remote['published'])) {
        echo $OUTPUT->notification(get_string('status_unpublished', 'mod_coassemble'), 'warning');
    } else if (!empty($remote['revision'])) {
        echo $OUTPUT->notification(get_string('status_unpublishedchanges', 'mod_coassemble'), 'warning');
    } else {
        echo $OUTPUT->notification(get_string('status_published', 'mod_coassemble'), 'success');
    }
}

if (!empty($instance->grademethod) && !empty($instance->coassemblecourseid)) {
    $scoredquiz = \mod_coassemble\local\course_metadata::scored_quiz_status($remote ?? []);
    if ($scoredquiz === false) {
        echo $OUTPUT->notification(get_string('grademethod_noquiz', 'mod_coassemble'), 'warning');
    } else if ($scoredquiz === null) {
        $guidance = get_string('grademethod_quizunknown', 'mod_coassemble') . ' '
            . get_string('grademethod_note', 'mod_coassemble');
        echo $OUTPUT->notification($guidance, 'info');
    }
}

$rows = [['label' => get_string('name'), 'value' => $instance->name]];
$otheruses = \mod_coassemble\local\course_link::other_uses($instance);
if (!empty($instance->coassemblecourseid)) {
    $rows[] = ['label' => get_string('linkmode', 'mod_coassemble'), 'value' => get_string(
        'linkmode_' . $instance->linkmode . ($instance->linkmode === 'linked' && $otheruses === 1 ? '_singular' : ''),
        'mod_coassemble',
        $otheruses
    )];
    if ($instance->linkmode !== 'linked' && $otheruses) {
        $rows[] = ['label' => get_string('manage_shared', 'mod_coassemble'), 'value' => get_string(
            $otheruses === 1 ? 'manage_delete_shared_singular' : 'manage_delete_shared',
            'mod_coassemble',
            $otheruses
        )];
    }
}
$rows[] = [
    'label' => get_string('coassemblecourseid', 'mod_coassemble'),
    'value' => $instance->coassemblecourseid ? (int) $instance->coassemblecourseid : get_string('notyetlinked', 'mod_coassemble'),
];
if ($remote) {
    $rows[] = ['label' => get_string('manage_remote_title', 'mod_coassemble'), 'value' => $remote['title'] ?? ''];
    $published = get_string('manage_notpublished', 'mod_coassemble');
    if (!empty($remote['published'])) {
        $published = get_string(
            !empty($remote['revision']) ? 'manage_unpublishedchanges' : 'library_published',
            'mod_coassemble'
        );
    }
    $rows[] = ['label' => get_string('manage_remote_published', 'mod_coassemble'), 'value' => $published];
}
if (!empty($instance->timeauthored)) {
    $rows[] = ['label' => get_string('timeauthored', 'mod_coassemble'), 'value' => userdate($instance->timeauthored)];
}
if (!empty($instance->collectionid)) {
    $rows[] = [
        'label' => get_string('collectionid', 'mod_coassemble'), 'value' => (int) $instance->collectionid,
        'url' => (new moodle_url('/mod/coassemble/view.php', ['id' => $cm->id, 'mode' => 'collection']))->out(false),
    ];
}
$buttons = [];
$flows = [];
if (!empty($instance->coassemblecourseid)) {
    $actions = ['duplicate', 'unlink', 'refresh', 'scorm'];
    if ($remote && (empty($remote['published']) || !empty($remote['revision']))) {
        array_unshift($actions, 'publish');
    }
    if (in_array($instance->linkmode, ['created', 'copied'], true) && !$otheruses) {
        $actions[] = 'delete';
    }
    foreach ($actions as $act) {
        $buttons[] = [
            'url' => (new moodle_url('/mod/coassemble/manage.php'))->out(false),
            'label' => get_string('manage_' . $act, 'mod_coassemble'),
            'fields' => [
                ['name' => 'id', 'value' => $cm->id], ['name' => 'action', 'value' => $act],
                ['name' => 'remoteid', 'value' => (int) $instance->coassemblecourseid], ['name' => 'sesskey', 'value' => sesskey()],
            ],
        ];
    }
    $buttons[] = [
        'url' => (new moodle_url('/mod/coassemble/refresh_progress.php'))->out(false),
        'label' => get_string('refresh_progress', 'mod_coassemble'),
        'fields' => [['name' => 'id', 'value' => $cm->id], ['name' => 'sesskey', 'value' => sesskey()]],
    ];
} else {
    echo $OUTPUT->notification(get_string('error_nocourseyet', 'mod_coassemble'), 'info');
    foreach (\mod_coassemble\local\builder_options::creation_flows() as $fkey => $flabel) {
        $flows[] = [
            'url' => (new moodle_url('/mod/coassemble/view.php', ['id' => $cm->id, 'mode' => 'edit', 'flow' => $fkey]))->out(false),
            'label' => $flabel, 'post' => $fkey !== 'existing',
            'fields' => [['name' => 'sesskey', 'value' => sesskey()]],
        ];
    }
}
echo $OUTPUT->render_from_template('mod_coassemble/manage', ['rows' => $rows, 'actions' => $buttons, 'flows' => $flows]);
echo $OUTPUT->render_from_template('mod_coassemble/back_link', [
    'url' => (new moodle_url('/mod/coassemble/view.php', ['id' => $cm->id]))->out(false),
    'label' => get_string('backtoactivity', 'mod_coassemble'),
]);

echo $OUTPUT->footer();
