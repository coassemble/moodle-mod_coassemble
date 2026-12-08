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

namespace mod_coassemble\external;

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_coassemble\external\update_course::class)]
/**
 * Tests for the update_course external function.
 *
 * @package   mod_coassemble
 * @copyright 2026 Coassemble
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \mod_coassemble\external\update_course
 */
final class update_course_test extends \advanced_testcase {
    /**
     * Create a course, an unlinked activity and return the cm record.
     *
     * @return array [$course, $instance, $cm]
     */
    private function setup_activity(): array {
        $course = $this->getDataGenerator()->create_course();
        $instance = $this->getDataGenerator()->create_module('coassemble', [
            'course' => $course->id,
            'coassemblecourseid' => null,
        ]);
        $cm = get_coursemodule_from_instance('coassemble', $instance->id, $course->id, false, MUST_EXIST);
        return [$course, $instance, $cm];
    }

    /**
     * Authors can persist the Coassemble course link and title.
     */
    public function test_author_can_persist_course_link(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $instance, $cm] = $this->setup_activity();

        $teacher = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($teacher->id, $course->id, 'editingteacher');
        $this->setUser($teacher);

        $result = update_course::execute((int) $cm->id, 456, 'Linked title');
        $result = update_course::clean_returnvalue(update_course::execute_returns(), $result);

        $this->assertSame(456, $result['courseid']);
        $record = $DB->get_record('coassemble', ['id' => $instance->id], '*', MUST_EXIST);
        $this->assertEquals(456, (int) $record->coassemblecourseid);
        $this->assertSame('linked', $record->linkmode);
        $this->assertSame('Linked title', $record->name);
        $this->assertNotEmpty($record->timeauthored);
    }

    /**
     * An author cannot claim a course as created using a launch key from another page.
     */
    public function test_agent_handoff_requires_a_launch(): void {
        global $SESSION;
        $this->resetAfterTest();
        $this->setAdminUser();
        [, $instance, $cm] = $this->setup_activity();
        \mod_coassemble\local\course_link::unlink($instance);
        $SESSION->coassembleagent[$cm->id] = ['otherpage' => 'https://example.com/embed/agent'];

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('agent_error', 'mod_coassemble'));
        update_course::execute((int) $cm->id, 456, '', 'https://example.com/embed/builder', 'unknownpage');
    }

    /**

     * Builder events cannot replace a course chosen in another tab.

     */
    public function test_builder_cannot_replace_a_linked_course(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [, $instance, $cm] = $this->setup_activity();
        \mod_coassemble\local\course_link::persist($instance, 123, '', 'linked');
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('error_coursechanged', 'mod_coassemble'));
        update_course::execute((int) $cm->id, 456, 'Stale tab');
    }

    /**
     * A builder left open before unlinking must not silently restore that link.
     */
    public function test_stale_builder_cannot_undo_unlink(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [, $instance, $cm] = $this->setup_activity();
        $instance = \mod_coassemble\local\course_link::persist($instance, 123, '', 'created');
        \mod_coassemble\local\course_link::unlink($instance);
        $this->expectException(\moodle_exception::class);
        update_course::execute((int) $cm->id, 123, 'Stale tab');
    }

    /**
     * Users without the author capability are rejected.
     */
    public function test_student_cannot_persist_course_link(): void {
        $this->resetAfterTest();
        [$course, , $cm] = $this->setup_activity();

        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->setUser($student);

        $this->expectException(\required_capability_exception::class);
        update_course::execute((int) $cm->id, 456, 'Nope');
    }
}
