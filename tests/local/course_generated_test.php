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

namespace mod_coassemble\local;

#[\PHPUnit\Framework\Attributes\CoversClass(course_generated::class)]
/**
 * Notifications for completed builds.
 *
 * @package mod_coassemble
 * @copyright 2026 Coassemble
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \mod_coassemble\local\course_generated
 */
final class course_generated_test extends \advanced_testcase {
    /**
     * Deliver once per editable activity, even if the same event arrives again.
     */
    public function test_owner_and_activity_links(): void {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('apiurl', 'https://example.invalid', 'mod_coassemble');
        set_config('apikey', 'test', 'mod_coassemble');
        $generator = $this->getDataGenerator();
        $teacher = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($teacher->id, $course->id, 'editingteacher');
        $params = ['course' => $course->id, 'coassemblecourseid' => 751];
        $first = $generator->create_module('coassemble', $params);
        $second = $generator->create_module('coassemble', $params);
        $params['course'] = $generator->create_course()->id;
        $generator->create_module('coassemble', $params);

        $sink = $this->redirectMessages();
        $payload = ['id' => 'build-1', 'type' => 'course.generated', 'data' => ['course' => ['id' => 751]]];
        $response = json_encode(['identifier' => identity::for_user($teacher)]);
        \curl::mock_response($response);
        $this->assertSame(2, course_generated::notify('course.generated', $payload));
        \curl::mock_response($response);
        $this->assertSame(0, course_generated::notify('course.generated', $payload));
        $messages = $sink->get_messages();
        $this->assertCount(2, $messages);
        $urls = [];
        foreach ($messages as $message) {
            $this->assertEquals($teacher->id, $message->useridto);
            $this->assertStringContainsString($message->contexturl, $message->fullmessagehtml);
            $this->assertStringContainsString($message->contexturl, $message->fullmessage);
            $urls[] = $message->contexturl;
        }
        $this->assertEqualsCanonicalizing([
            $CFG->wwwroot . '/mod/coassemble/view.php?id=' . $first->cmid,
            $CFG->wwwroot . '/mod/coassemble/view.php?id=' . $second->cmid,
        ], $urls);
        $payload['id'] = 'build-2';
        \curl::mock_response($response);
        $this->assertSame(2, course_generated::notify('course.generated', $payload));
        $sink->close();
    }

    /**
     * Ignore unrelated or malformed events and unmappable or inactive owners.
     */
    public function test_skips(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/filelib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('apiurl', 'https://example.invalid', 'mod_coassemble');
        set_config('apikey', 'test', 'mod_coassemble');
        $generator = $this->getDataGenerator();
        $teacher = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($teacher->id, $course->id, 'editingteacher');
        $generator->create_module('coassemble', ['course' => $course->id, 'coassemblecourseid' => 751]);
        $sink = $this->redirectMessages();
        $payload = ['id' => 'build', 'type' => 'course.generated', 'data' => ['course' => ['id' => 751]]];
        $this->assertSame(0, course_generated::notify('course.created', $payload));
        $this->assertSame(0, course_generated::notify('course.generated', ['type' => 'course.failed'] + $payload));
        $this->assertSame(0, course_generated::notify('course.generated', ['data' => ['course' => ['id' => '751x']]] + $payload));
        foreach (['moodle:other:' . $teacher->id, 'external', null, identity::for_user((object) ['id' => 999999])] as $id) {
            \curl::mock_response(json_encode(['identifier' => $id]));
            $this->assertSame(0, course_generated::notify('course.generated', $payload));
        }
        foreach (['suspended', 'deleted'] as $field) {
            $DB->set_field('user', $field, 1, ['id' => $teacher->id]);
            \curl::mock_response(json_encode(['identifier' => identity::for_user($teacher)]));
            $this->assertSame(0, course_generated::notify('course.generated', $payload));
            $DB->set_field('user', $field, 0, ['id' => $teacher->id]);
        }
        $this->assertCount(0, $sink->get_messages());
        $sink->close();
    }
}
