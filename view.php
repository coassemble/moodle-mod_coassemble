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
 * View / launch page for a Coassemble activity.
 *
 * Teachers with author capability land in the builder when creating/editing.
 * Learners only get the player once a Coassemble course id is linked.
 *
 * @package   mod_coassemble
 * @copyright 2026 Coassemble
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

$id = required_param('id', PARAM_INT);
$mode = optional_param('mode', '', PARAM_ALPHA);
$flow = optional_param('flow', null, PARAM_ALPHANUMEXT);
$resolve = optional_param('resolve', 0, PARAM_BOOL);

[$course, $cm] = get_course_and_cm_from_cmid($id, 'coassemble');
$instance = $DB->get_record('coassemble', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/coassemble:view', $context);

$canauthor = has_capability('mod/coassemble:author', $context);
$hascourse = !empty($instance->coassemblecourseid);
$hascollection = !empty($instance->collectionid);

if ($resolve) {
    require_capability('mod/coassemble:author', $context);
    \mod_coassemble\local\action::require_post();
}

if ($mode === '') {
    if ($canauthor && !$hascourse && !$hascollection) {
        $mode = !empty($SESSION->coassemblelaunch[$cm->id]) ? 'launch' : 'choose';
    } else if ($canauthor && optional_param('edit', 0, PARAM_BOOL)) {
        $mode = 'edit';
    } else if ($hascollection && !$hascourse) {
        $mode = 'collection';
    } else {
        $mode = 'view';
    }
}

if ($mode === 'create') {
    $mode = 'edit';
}
if ($mode === 'choose' && $hascourse) {
    $mode = 'view';
}

$selectedflow = $flow ?? (string) $instance->flow;
if ($canauthor && !$hascourse && ($resolve || $selectedflow === 'existing')) {
    redirect(new moodle_url('/mod/coassemble/library.php', ['id' => $cm->id]));
}

if ($mode === 'edit' && !$hascourse) {
    require_capability('mod/coassemble:author', $context);
    if (data_submitted()) {
        \mod_coassemble\local\action::require_post();
    } else {
        $mode = 'choose';
    }
}

$isedit = ($mode === 'edit');
$PAGE->set_url('/mod/coassemble/view.php', ['id' => $cm->id, 'mode' => $mode]);
$PAGE->set_title(format_string($instance->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_pagelayout('incourse');

if (!$isedit) {
    $event = \mod_coassemble\event\course_module_viewed::create([
        'objectid' => $instance->id,
        'context' => $context,
    ]);
    $event->add_record_snapshot('course', $course);
    $event->add_record_snapshot('coassemble', $instance);
    $event->trigger();
}

$completion = new completion_info($course);
if ($completion->is_enabled($cm) && !$isedit) {
    $completion->set_module_viewed($cm);
}

$client = new \mod_coassemble\api\client();
if (!$client->is_configured()) {
    echo $OUTPUT->header();
    echo $OUTPUT->notification(get_string('error_notconfigured', 'mod_coassemble'), 'error');
    if (has_capability('moodle/site:config', context_system::instance())) {
        echo $OUTPUT->single_button(
            new moodle_url('/admin/settings.php', ['section' => 'modsettingcoassemble']),
            get_string('settings_testconnection_link', 'mod_coassemble'),
            'get'
        );
    }
    echo $OUTPUT->footer();
    exit;
}

if ($mode === 'launch') {
    if (empty($SESSION->coassemblelaunch[$cm->id]) || $hascourse || $hascollection) {
        throw new invalid_parameter_exception('No saved creation flow to launch');
    }
    require_capability('mod/coassemble:author', $context);
    \mod_coassemble\local\builder_options::require_creation_flow((string) $instance->flow);
    unset($SESSION->coassemblelaunch[$cm->id]);
    $PAGE->requires->js_call_amd('mod_coassemble/launch', 'init');
    echo $OUTPUT->header();
    echo $OUTPUT->render_from_template('mod_coassemble/launch', [
        'url' => (new moodle_url('/mod/coassemble/view.php'))->out(false),
        'cmid' => (int) $cm->id,
        'flow' => (string) $instance->flow,
        'sesskey' => sesskey(),
    ]);
    echo $OUTPUT->footer();
    exit;
}

if ($mode === 'choose') {
    require_capability('mod/coassemble:author', $context);
    echo $OUTPUT->header();
    echo $OUTPUT->heading(format_string($instance->name));
    $flowlinks = [];
    foreach (\mod_coassemble\local\builder_options::creation_flows() as $key => $label) {
        $url = new moodle_url('/mod/coassemble/view.php', ['id' => $id, 'mode' => 'edit', 'flow' => $key]);
        $flowlinks[] = ['url' => $url->out(false), 'label' => $label,
            'post' => $key !== 'existing', 'sesskey' => sesskey()];
    }
    echo $OUTPUT->render_from_template('mod_coassemble/toolbar', [
        'label' => get_string('flow', 'mod_coassemble'), 'links' => $flowlinks,
    ]);
    echo $OUTPUT->footer();
    exit;
}

$identifier = \mod_coassemble\local\identity::for_user($USER);
$clientidentifier = \mod_coassemble\local\identity::client_identifier();

// In singleactivity format the course page is this activity itself, so
// "back" must leave the course entirely.
if ($course->format === 'singleactivity') {
    $exiturl = new moodle_url('/my/');
    $exitlabel = get_string('myhome');
} else {
    $exiturl = new moodle_url('/course/view.php', ['id' => $course->id]);
    $exitlabel = get_string('backtocourse', 'mod_coassemble');
}

// Collection player path (optional activity-level collection).
if ($mode === 'collection') {
    if (!$hascollection) {
        echo $OUTPUT->header();
        echo $OUTPUT->notification(get_string('error_nocollection', 'mod_coassemble'), 'info');
        echo $OUTPUT->footer();
        exit;
    }
    $action = ($canauthor && optional_param('edit', 0, PARAM_BOOL)) ? 'edit' : 'view';
    if ($action === 'edit') {
        require_capability('mod/coassemble:author', $context);
    }
    try {
        $url = $client->issue_collection_embed([
            'action' => $action,
            'collectionId' => (int) $instance->collectionid,
            'identifier' => $identifier,
            'clientIdentifier' => $clientidentifier,
            'options' => ['back' => 'event'],
        ] + \mod_coassemble\local\identity::profile_for_action($USER, $action));
    } catch (Throwable $e) {
        \mod_coassemble\local\diagnostics::log($e, 'view');
        echo $OUTPUT->header();
        echo $OUTPUT->notification(get_string('error_apirequest', 'mod_coassemble'), 'error');
        echo $OUTPUT->footer();
        exit;
    }
    $PAGE->requires->js_call_amd('mod_coassemble/embed', 'init', [[
        'iframeId' => 'coassemble-embed-frame',
        'expectedOrigin' => coassemble_embed_origin($url),
        'mode' => $action === 'edit' ? 'edit' : 'view',
        'cmid' => (int) $cm->id,
        'backUrl' => $exiturl->out(false),
        'statusElId' => 'coassemble-session-status',
    ]]);
    echo $OUTPUT->header();
    echo html_writer::start_div('coassemble-player-layout');
    echo $OUTPUT->render_from_template('mod_coassemble/toolbar', [
        'label' => get_string('modulename', 'mod_coassemble'),
        'class' => 'coassemble-player-chrome',
        'coursename' => format_string($course->fullname),
        'activityname' => format_string($instance->name),
        'links' => [['url' => $exiturl->out(false), 'label' => $exitlabel, 'exit' => true]],
    ]);
    echo $OUTPUT->render_from_template('mod_coassemble/embed', [
        'url' => $url,
        'title' => get_string('collection_iframe_title', 'mod_coassemble'),
        'allow' => 'clipboard-write; fullscreen; microphone; camera',
        'shellclass' => 'coassemble-embed-shell--view',
    ]);
    echo html_writer::end_div();
    echo $OUTPUT->footer();
    exit;
}

if ($mode === 'edit') {
    require_capability('mod/coassemble:author', $context);

    if (!$hascourse) {
        \mod_coassemble\local\builder_options::require_creation_flow($selectedflow);
    }
    $options = \mod_coassemble\local\builder_options::for_context($context);
    $isagent = !$hascourse && $selectedflow === 'ai';

    if ($selectedflow !== '' && empty($instance->coassemblecourseid)) {
        $options['flow'] = $selectedflow;
    }

    $body = [
        'identifier' => $identifier,
        'clientIdentifier' => $clientidentifier,
        'options' => $options,
    ] + \mod_coassemble\local\identity::profile_for_action($USER, 'edit');
    if (!empty($instance->coassemblecourseid)) {
        $body['courseId'] = (int) $instance->coassemblecourseid;
    }
    if (!empty($instance->themeid)) {
        $body['themeId'] = (int) $instance->themeid;
    }
    if (!empty($instance->language)) {
        $body['options']['language'] = $instance->language;
    }

    $agentlaunch = '';
    try {
        if ($isagent) {
            $embed = ['url' => $client->issue_agent_embed($body)];
            $agentlaunch = bin2hex(random_bytes(16));
            $launches = $SESSION->coassembleagent[$cm->id] ?? [];
            $now = time();
            $launches = array_filter(
                is_array($launches) ? $launches : [],
                static fn(string $url): bool => !\mod_coassemble\api\client::agent_embed_lifetime_elapsed($url, $now)
            );
            $launches[$agentlaunch] = $embed['url'];
            $SESSION->coassembleagent[$cm->id] = $launches;
        } else if (!$hascourse) {
            $factory = \core\lock\lock_config::get_lock_factory('mod_coassemble');
            $lock = $factory->get_lock('activity:' . $instance->id, 10);
            if (!$lock) {
                throw new moodle_exception('locktimeout');
            }
            try {
                $instance = $DB->get_record('coassemble', ['id' => $instance->id], '*', MUST_EXIST);
                if (!empty($instance->coassemblecourseid)) {
                    $body['courseId'] = (int) $instance->coassemblecourseid;
                    $hascourse = true;
                }
                $embed = $client->issue_course_embed(['action' => 'edit'] + $body);
                if (!$hascourse && !empty($embed['courseid'])) {
                    $instance = \mod_coassemble\local\course_link::persist($instance, (int) $embed['courseid'], '', 'created');
                    $hascourse = true;
                }
            } finally {
                $lock->release();
            }
        } else {
            $embed = $client->issue_course_embed(['action' => 'edit'] + $body);
        }
    } catch (Throwable $e) {
        \mod_coassemble\local\diagnostics::log($e, 'view');
        echo $OUTPUT->header();
        echo $OUTPUT->notification(get_string('error_apirequest', 'mod_coassemble'), 'error');
        echo $OUTPUT->footer();
        exit;
    }

    $backurl = new moodle_url('/mod/coassemble/view.php', ['id' => $cm->id, 'mode' => $isagent ? 'choose' : 'view']);
    if ($isagent) {
        $backurl->param('flow', '');
    }
    $resolveform = !$hascourse && !$isagent;
    $PAGE->requires->js_call_amd('mod_coassemble/embed', 'init', [[
        'iframeId' => 'coassemble-embed-frame',
        'expectedOrigin' => coassemble_embed_origin($embed['url']),
        'mode' => $isagent ? 'agent' : 'edit',
        'agentLaunch' => $agentlaunch,
        'cmid' => (int) $cm->id,
        'backUrl' => $backurl->out(false),
        'resolveFormId' => $resolveform ? 'coassemble-resolve-form' : '',
        'persistCourse' => true,
        'statusElId' => 'coassemble-session-status',
    ]]);

    echo $OUTPUT->header();
    echo html_writer::start_div('coassemble-player-layout');
    echo $OUTPUT->render_from_template('mod_coassemble/toolbar', [
        'label' => get_string('modulename', 'mod_coassemble'),
        'class' => 'coassemble-player-chrome',
        'coursename' => format_string($course->fullname),
        'activityname' => format_string($instance->name),
        'links' => [[
            'url' => $hascourse || $isagent ? $backurl->out(false) : $exiturl->out(false),
            'label' => $hascourse ? get_string('backtopreview', 'mod_coassemble')
                : ($isagent ? get_string('backtoactivity', 'mod_coassemble') : $exitlabel),
            'exit' => true,
        ]],
    ]);

    echo $OUTPUT->render_from_template('mod_coassemble/embed', [
        'url' => $embed['url'],
        'title' => get_string($isagent ? 'agent_iframe_title' : 'builder_iframe_title', 'mod_coassemble'),
        'allow' => 'clipboard-write; fullscreen; microphone; camera',
        'shellclass' => 'coassemble-embed-shell--edit',
        'defer' => $isagent,
        'resolve' => $resolveform,
        'resolveurl' => (new moodle_url('/mod/coassemble/view.php'))->out(false),
        'cmid' => (int) $cm->id,
        'sesskey' => sesskey(),
    ]);
    echo html_writer::end_div();
    echo $OUTPUT->footer();
    exit;
}

// Learner / view mode.
if (!$hascourse) {
    echo $OUTPUT->header();
    echo $OUTPUT->notification(get_string('error_nocourseyet', 'mod_coassemble'), 'info');
    if ($canauthor) {
        echo $OUTPUT->single_button(
            new moodle_url('/mod/coassemble/view.php', ['id' => $cm->id, 'mode' => 'edit']),
            get_string('nav_editcontent', 'mod_coassemble'),
            'get'
        );
        echo $OUTPUT->single_button(
            new moodle_url('/mod/coassemble/library.php', ['id' => $cm->id]),
            get_string('flow_existing', 'mod_coassemble'),
            'get'
        );
    }
    echo $OUTPUT->footer();
    exit;
}

$body = [
    'action' => 'view',
    'courseId' => (int) $instance->coassemblecourseid,
    'identifier' => $identifier,
    'clientIdentifier' => $clientidentifier,
    'options' => ['legacy' => false],
];
if ($canauthor) {
    // Authors get a builder preview instead of the learner player, so
    // opening the activity never creates a learner tracking for them.
    $body['action'] = 'edit';
    $body['options']['flow'] = 'preview';
    // The Moodle chrome bar owns navigation; the embed's own back arrow
    // would otherwise dead-end in place.
    $body['options']['back'] = 'hidden';
}
$body += \mod_coassemble\local\identity::profile_for_action($USER, $body['action']);
if (!empty($instance->themeid)) {
    $body['themeId'] = (int) $instance->themeid;
}
if (!empty($instance->language)) {
    $body['options']['language'] = $instance->language;
}

try {
    $embed = $client->issue_course_embed($body);
} catch (Throwable $e) {
    \mod_coassemble\local\diagnostics::log($e, 'view');
    echo $OUTPUT->header();
    echo $OUTPUT->notification(get_string('error_apirequest', 'mod_coassemble'), 'error');
    echo $OUTPUT->footer();
    exit;
}

$jsconfig = [
    'iframeId' => 'coassemble-embed-frame',
    'expectedOrigin' => coassemble_embed_origin($embed['url']),
    'mode' => $canauthor ? 'edit' : 'view',
    'cmid' => (int) $cm->id,
    'statusElId' => 'coassemble-session-status',
];
if ($canauthor) {
    $jsconfig['persistCourse'] = true;
} else {
    $jsconfig['syncProgress'] = true;
}
$PAGE->requires->js_call_amd('mod_coassemble/embed', 'init', [$jsconfig]);

echo $OUTPUT->header();
echo html_writer::start_div('coassemble-player-layout');

if ($canauthor) {
    $remote = null;
    try {
        $remote = $client->get_course((int) $instance->coassemblecourseid);
    } catch (Throwable $e) {
        \mod_coassemble\local\diagnostics::log($e, 'view');
        // Non-fatal for the player chrome.
        $remote = null;
    }
}
echo $OUTPUT->render_from_template('mod_coassemble/toolbar', [
    'label' => get_string($canauthor ? 'teacherpreview' : 'modulename', 'mod_coassemble'),
    'class' => 'coassemble-player-chrome',
    'coursename' => format_string($course->fullname),
    'activityname' => format_string($instance->name),
    'previewlabel' => $canauthor ? get_string('teacherpreview', 'mod_coassemble') : '',
    'previewdescription' => $canauthor ? get_string('teacherpreview_description', 'mod_coassemble') : '',
    'links' => [['url' => $exiturl->out(false), 'label' => $exitlabel, 'exit' => true]],
]);
if ($canauthor && !empty($remote) && empty($remote['published'])) {
    echo $OUTPUT->notification(get_string('status_unpublished', 'mod_coassemble'), 'warning');
}
echo $OUTPUT->render_from_template('mod_coassemble/embed', [
    'url' => $embed['url'],
    'title' => get_string($canauthor ? 'teacherpreview_iframe_title' : 'player_iframe_title', 'mod_coassemble'),
    'allow' => 'clipboard-write; fullscreen; microphone; camera',
    'shellclass' => 'coassemble-embed-shell--view',
]);
echo html_writer::end_div();
echo $OUTPUT->footer();
