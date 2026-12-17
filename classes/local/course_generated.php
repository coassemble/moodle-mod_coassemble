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
 * Course generation notifications.
 *
 * @package   mod_coassemble
 * @copyright 2026 Coassemble
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_coassemble\local;

use mod_coassemble\api\client;

/**
 * Notify the course owner when a build completes.
 */
class course_generated {
    /**
     * Handle a verified delivery. Leave API failures to the receiver for retry.
     *
     * @param string $eventname Event header
     * @param array $payload Decoded signed body
     * @return int Number of notifications sent
     */
    public static function notify(string $eventname, array $payload): int {
        global $DB;

        $courseid = $payload['data']['course']['id'] ?? null;
        $eventid = $payload['id'] ?? null;
        if (
            $eventname !== 'course.generated' || ($payload['type'] ?? null) !== $eventname
            || !is_int($courseid) || $courseid < 1
            || (!is_string($eventid) && !is_int($eventid)) || trim((string) $eventid) === ''
        ) {
            return 0;
        }

        $instances = $DB->get_records('coassemble', ['coassemblecourseid' => $courseid]);
        if (!$instances) {
            return 0;
        }
        $course = (new client())->get_course($courseid);
        $identifier = $course['identifier'] ?? null;
        $userid = is_string($identifier) ? identity::moodle_user_id_from_identifier($identifier) : null;
        if (!$userid || !($owner = \core_user::get_user($userid)) || $owner->deleted || $owner->suspended) {
            return 0;
        }

        $sent = 0;
        foreach ($instances as $instance) {
            $cm = get_coursemodule_from_instance('coassemble', $instance->id, $instance->course);
            if (!$cm || $cm->deletioninprogress) {
                continue;
            }
            if (!has_capability('mod/coassemble:author', \context_module::instance($cm->id), $owner)) {
                continue;
            }

            // A replay can have a new delivery id. Commit each receipt with its Moodle notification.
            $key = hash('sha256', "course.generated:$eventid:$cm->id");
            if ($DB->record_exists('coassemble_webhook', ['deliveryid' => $key])) {
                continue;
            }
            $transaction = $DB->start_delegated_transaction();
            try {
                $DB->insert_record('coassemble_webhook', (object) [
                    'deliveryid' => $key,
                    'eventname' => $eventname,
                    'timecreated' => time(),
                ]);
                if (self::send($owner, $cm)) {
                    $sent++;
                }
                $transaction->allow_commit();
            } catch (\Throwable $e) {
                $transaction->rollback($e);
            }
        }
        return $sent;
    }

    /**
     * Send a system notification in the owner's language.
     *
     * @param \stdClass $owner Course owner
     * @param \stdClass $cm Linked course module
     * @return bool Whether Moodle accepted the notification
     */
    private static function send(\stdClass $owner, \stdClass $cm): bool {
        $url = new \moodle_url('/mod/coassemble/view.php', ['id' => $cm->id]);
        $strings = get_string_manager();
        $text = $strings->get_string('coursegenerated', 'mod_coassemble', $cm->name, $owner->lang);
        $open = $strings->get_string('coursegenerated_open', 'mod_coassemble', null, $owner->lang);

        $message = new \core\message\message();
        $message->component = 'mod_coassemble';
        $message->name = 'coursegenerated';
        $message->notification = 1;
        $message->courseid = $cm->course;
        $message->userfrom = \core_user::get_noreply_user();
        $message->userto = $owner;
        $message->subject = $text;
        $message->smallmessage = $text;
        $message->fullmessage = $text . "\n" . $url->out(false);
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = \html_writer::tag('p', s($text)) . \html_writer::link($url, s($open));
        $message->contexturl = $url->out(false);
        $message->contexturlname = $open;
        return (bool) message_send($message);
    }
}
