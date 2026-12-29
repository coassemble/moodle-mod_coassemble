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

namespace mod_coassemble;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/coassemble/lib.php');
require_once($CFG->libdir . '/gradelib.php');

#[\PHPUnit\Framework\Attributes\CoversFunction('coassemble_count_learners_with_progress')]
#[\PHPUnit\Framework\Attributes\CoversFunction('coassemble_record_progress')]
#[\PHPUnit\Framework\Attributes\CoversFunction('coassemble_update_grades')]
#[\PHPUnit\Framework\Attributes\CoversFunction('coassemble_reset_userdata')]
#[\PHPUnit\Framework\Attributes\CoversFunction('coassemble_coursemodule_edit_post_actions')]
/**
 * Tests for progress recording, grading and course reset.
 *
 * @package   mod_coassemble
 * @copyright 2026 Coassemble
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers ::coassemble_count_learners_with_progress
 * @covers ::coassemble_record_progress
 * @covers ::coassemble_update_grades
 * @covers ::coassemble_reset_userdata
 * @covers ::coassemble_coursemodule_edit_post_actions
 */
final class lib_test extends \advanced_testcase {
    /**
     * Count each learner once, including commencement or completion with zero progress.
     */
    public function test_count_learners_with_progress(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $activity = $generator->create_module('coassemble', ['course' => $course->id]);
        $other = $generator->create_module('coassemble', ['course' => $course->id]);
        $this->assertSame(0, coassemble_count_learners_with_progress($activity->id));
        $rows = [
            [$activity->id, 40, null, null],
            [$activity->id, 0, time(), null],
            [$activity->id, 0, null, time()],
            [$activity->id, 100, time(), time()],
            [$activity->id, 0, 0, 0],
            [$activity->id, 0, null, null],
            [$other->id, 100, time(), time()],
        ];
        foreach ($rows as [$instanceid, $progress, $commenced, $completed]) {
            $DB->insert_record('coassemble_track', (object) [
                'coassembleid' => $instanceid,
                'userid' => $generator->create_user()->id,
                'progress' => $progress,
                'commenced' => $commenced,
                'completed' => $completed,
            ]);
        }
        $this->assertSame(4, coassemble_count_learners_with_progress($activity->id));
    }

    /**
     * Only Save and display from the activity form arms automatic creation.
     */
    public function test_saved_creation_flow_launch_is_limited_to_explicit_display(): void {
        global $SESSION;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $instance = $this->getDataGenerator()->create_module('coassemble', ['course' => $course->id, 'flow' => 'ai']);
        $info = (object) [
            'modulename' => 'coassemble', 'instance' => $instance->id, 'coursemodule' => $instance->cmid,
        ];
        coassemble_coursemodule_edit_post_actions($info, $course);
        $this->assertFalse(isset($SESSION->coassemblelaunch[$instance->cmid]));
        $info->frontend = true;
        coassemble_coursemodule_edit_post_actions($info, $course);
        $this->assertFalse(isset($SESSION->coassemblelaunch[$instance->cmid]));
        $info->submitbutton = 'Save and display';
        coassemble_coursemodule_edit_post_actions($info, $course);
        $this->assertTrue($SESSION->coassemblelaunch[$instance->cmid]);
        unset($SESSION->coassemblelaunch[$instance->cmid]);

        $info->frontend = false;
        coassemble_coursemodule_edit_post_actions($info, $course);
        $this->assertFalse(isset($SESSION->coassemblelaunch[$instance->cmid]));

        unset($info->frontend);
        coassemble_coursemodule_edit_post_actions($info, $course);
        $this->assertTrue($SESSION->coassemblelaunch[$instance->cmid]);
        unset($SESSION->coassemblelaunch[$instance->cmid]);

        $instance = \mod_coassemble\local\course_link::persist($instance, 123);
        coassemble_coursemodule_edit_post_actions($info, $course);
        $this->assertFalse(isset($SESSION->coassemblelaunch[$instance->cmid]));
    }

    /**
     * Create course, activity and enrolled user.
     *
     * @param array $instancerecord Extra fields for the activity
     * @return array [$course, $instance, $user]
     */
    private function setup_activity(array $instancerecord = []): array {
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $instance = $this->getDataGenerator()->create_module('coassemble', array_merge([
            'course' => $course->id,
            'coassemblecourseid' => 123,
        ], $instancerecord));
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
        return [$course, $instance, $user];
    }

    /**
     * Fetch the single grade for a user on an instance.
     *
     * @param \stdClass $instance
     * @param int $userid
     * @return float|null
     */
    private function get_grade(\stdClass $instance, int $userid): ?float {
        $grades = grade_get_grades($instance->course, 'mod', 'coassemble', $instance->id, $userid);
        $item = reset($grades->items);
        if (!$item || !isset($item->grades[$userid]) || $item->grades[$userid]->grade === null) {
            return null;
        }
        return (float) $item->grades[$userid]->grade;
    }

    /**
     * Progress is monotonic and completion timestamps are set once.
     */
    public function test_record_progress_monotonic(): void {
        global $DB;
        $this->resetAfterTest();
        [, $instance, $user] = $this->setup_activity();

        coassemble_record_progress($instance, $user->id, 40, false, true);
        $track = $DB->get_record('coassemble_track', ['coassembleid' => $instance->id, 'userid' => $user->id]);
        $this->assertEquals(40.0, (float) $track->progress);
        $this->assertNotEmpty($track->commenced);
        $this->assertEmpty($track->completed);

        // Lower progress must not regress the mirror.
        coassemble_record_progress($instance, $user->id, 10);
        $track = $DB->get_record('coassemble_track', ['coassembleid' => $instance->id, 'userid' => $user->id]);
        $this->assertEquals(40.0, (float) $track->progress);

        coassemble_record_progress($instance, $user->id, 100, true);
        $track = $DB->get_record('coassemble_track', ['coassembleid' => $instance->id, 'userid' => $user->id]);
        $this->assertEquals(100.0, (float) $track->progress);
        $this->assertNotEmpty($track->completed);

        $firstcompleted = $track->completed;
        coassemble_record_progress($instance, $user->id, 100, true);
        $track = $DB->get_record('coassemble_track', ['coassembleid' => $instance->id, 'userid' => $user->id]);
        $this->assertEquals($firstcompleted, $track->completed);
    }

    /**
     * Score mirrors the best attempt and passed is sticky-improving.
     */
    public function test_record_progress_score(): void {
        global $DB;
        $this->resetAfterTest();
        [, $instance, $user] = $this->setup_activity();

        coassemble_record_progress($instance, $user->id, 50, false, true, 60.0, false);
        $track = $DB->get_record('coassemble_track', ['coassembleid' => $instance->id, 'userid' => $user->id]);
        $this->assertEquals(60.0, (float) $track->score);
        $this->assertEquals(0, (int) $track->passed);

        // Better attempt improves score and passes.
        coassemble_record_progress($instance, $user->id, 80, false, false, 85.0, true);
        $track = $DB->get_record('coassemble_track', ['coassembleid' => $instance->id, 'userid' => $user->id]);
        $this->assertEquals(85.0, (float) $track->score);
        $this->assertEquals(1, (int) $track->passed);

        // Worse attempt never downgrades.
        coassemble_record_progress($instance, $user->id, 80, false, false, 30.0, false);
        $track = $DB->get_record('coassemble_track', ['coassembleid' => $instance->id, 'userid' => $user->id]);
        $this->assertEquals(85.0, (float) $track->score);
        $this->assertEquals(1, (int) $track->passed);
    }

    /**
     * Progress-based grading pushes progress percent of grademax.
     */
    public function test_update_grades_progress_method(): void {
        $this->resetAfterTest();
        [, $instance, $user] = $this->setup_activity(['grade' => 80, 'grademethod' => 0]);

        coassemble_record_progress($instance, $user->id, 50);
        $this->assertEqualsWithDelta(40.0, $this->get_grade($instance, (int) $user->id), 0.001);

        // Completion pushes full marks regardless of mirrored percent.
        coassemble_record_progress($instance, $user->id, 50, true);
        $this->assertEqualsWithDelta(80.0, $this->get_grade($instance, (int) $user->id), 0.001);
    }

    /**
     * Score-based grading only grades once a score exists.
     */
    public function test_update_grades_score_method(): void {
        $this->resetAfterTest();
        [, $instance, $user] = $this->setup_activity(['grade' => 100, 'grademethod' => 1]);

        // Progress alone yields no grade in score mode.
        coassemble_record_progress($instance, $user->id, 90, true);
        $this->assertNull($this->get_grade($instance, (int) $user->id));

        coassemble_record_progress($instance, $user->id, 100, true, false, 72.5, true);
        $this->assertEqualsWithDelta(72.5, $this->get_grade($instance, (int) $user->id), 0.001);
    }

    /**
     * The gradebook regrade callback signature works with a single user and all users.
     */
    public function test_update_grades_core_callback(): void {
        $this->resetAfterTest();
        [$course, $instance, $user] = $this->setup_activity();
        $user2 = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user2->id, $course->id, 'student');

        coassemble_record_progress($instance, $user->id, 25);
        coassemble_record_progress($instance, $user2->id, 75);

        // Core regrade path: all users, then one user.
        coassemble_update_grades($instance);
        coassemble_update_grades($instance, (int) $user->id);

        $this->assertEqualsWithDelta(25.0, $this->get_grade($instance, (int) $user->id), 0.001);
        $this->assertEqualsWithDelta(75.0, $this->get_grade($instance, (int) $user2->id), 0.001);
    }

    /**
     * Course reset removes mirrored tracking.
     */
    public function test_reset_userdata(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $instance, $user] = $this->setup_activity();

        coassemble_record_progress($instance, $user->id, 50);
        $this->assertEquals(1, $DB->count_records('coassemble_track', ['coassembleid' => $instance->id]));

        $status = coassemble_reset_userdata((object) [
            'courseid' => $course->id,
            'reset_coassemble_track' => 1,
        ]);

        $this->assertEquals(0, $DB->count_records('coassemble_track', ['coassembleid' => $instance->id]));
        $this->assertFalse($status[0]['error']);
    }

    /**
     * Changing the method regrades scored and unscored learners in both directions.
     */
    public function test_change_grade_method(): void {
        $this->resetAfterTest();
        [$course, $instance, $user] = $this->setup_activity();
        $other = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($other->id, $course->id, 'student');
        coassemble_record_progress($instance, $user->id, 100, true, true, 20);
        coassemble_record_progress($instance, $other->id, 75);

        $instance->instance = $instance->id;
        $instance->grademethod = 1;
        coassemble_update_instance($instance);
        $this->assertSame(20.0, $this->get_grade($instance, $user->id));
        $this->assertNull($this->get_grade($instance, $other->id));

        $instance->grademethod = 0;
        coassemble_update_instance($instance);
        $this->assertSame(100.0, $this->get_grade($instance, $user->id));
        $this->assertSame(75.0, $this->get_grade($instance, $other->id));
    }

    /**
     * Restoring progress grading must replace a score save that finished just before the write.
     */
    public function test_overlapping_grade_method_saves(): void {
        global $DB;
        $this->resetAfterTest();
        [, $instance, $user] = $this->setup_activity();
        coassemble_record_progress($instance, $user->id, 100, true);
        $instance->instance = $instance->id;
        $score = clone $instance;
        $score->grademethod = 1;

        // Finish the competing save at the first activity update, using the real database for both writes.
        $db = $DB;
        $pending = $this->createStub(\moodle_database::class);
        $pending->method('get_field')->willReturnCallback([$db, 'get_field']);
        $pending->method('start_delegated_transaction')->willReturnCallback([$db, 'start_delegated_transaction']);
        $pending->method('update_record')->willReturnCallback(function ($table, $record) use ($db, $score) {
            global $DB;
            $DB = $db;
            coassemble_update_instance($score);
            return $db->update_record($table, $record);
        });
        $DB = $pending;
        try {
            coassemble_update_instance($instance);
        } finally {
            $DB = $db;
        }

        $this->assertEquals(0, $DB->get_field('coassemble', 'grademethod', ['id' => $instance->id]));
        $this->assertSame(100.0, $this->get_grade($instance, $user->id));
    }

    /**
     * A pending grade push must use the latest maximum and preserve the saved item name.
     */
    public function test_regrade_after_settings_change(): void {
        global $DB;
        $this->resetAfterTest();
        [, $instance, $user] = $this->setup_activity(['grademethod' => 1]);
        coassemble_record_progress($instance, $user->id, 100, true, true, 50);
        $settings = clone $instance;
        $settings->instance = $instance->id;
        $settings->name = 'Latest';
        $settings->grade = 80;
        coassemble_update_instance($settings);

        coassemble_update_grades($instance);
        $item = $DB->get_record('grade_items', ['itemmodule' => 'coassemble', 'iteminstance' => $instance->id]);
        $this->assertSame('Latest', $item->itemname);
        $this->assertEquals(80, $item->grademax);
        $this->assertSame(40.0, $this->get_grade($instance, $user->id));
    }

    /**
     * Resizing the item after calculating points must not turn a failing score into a pass.
     */
    public function test_resize_during_grade_push(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $instance, $user] = $this->setup_activity([
            'grademethod' => 1,
            'gradepass' => 60,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completiongradeitemnumber' => 0,
            'completionpassgrade' => 1,
        ]);
        coassemble_record_progress($instance, $user->id, 100, true, true, 65);
        $cm = get_coursemodule_from_instance('coassemble', $instance->id);
        $settings = get_moduleinfo_data($cm, $course)[3];
        $settings->grade = 80;

        // Save the new maximum between calculating the mark and submitting it to Moodle.
        $db = $DB;
        $pending = $this->createStub(\moodle_database::class);
        $pending->method('get_records')->willReturnCallback([$db, 'get_records']);
        $pending->method('get_record')->willReturnCallback([$db, 'get_record']);
        $pending->method('record_exists')->willReturnCallback(function ($table, $params) use ($db, $settings) {
            global $DB;
            $DB = $db;
            update_module($settings);
            return $db->record_exists($table, $params);
        });
        $DB = $pending;
        try {
            coassemble_update_grades($instance);
        } finally {
            $DB = $db;
        }

        $this->assertSame(52.0, $this->get_grade($instance, $user->id));
        $state = $DB->get_field('course_modules_completion', 'completionstate', [
            'coursemoduleid' => $cm->id,
            'userid' => $user->id,
        ]);
        $this->assertEquals(COMPLETION_COMPLETE_FAIL, $state);
    }

    /**
     * Teachers can replace an unsupported scale with points.
     */
    public function test_scale_validation(): void {
        global $CFG, $PAGE;
        require_once($CFG->dirroot . '/mod/coassemble/mod_form.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $scale = $this->getDataGenerator()->create_scale();
        [$course, $instance] = $this->setup_activity(['grade' => -$scale->id]);
        $PAGE->set_url('/course/modedit.php');
        $PAGE->set_course($course);
        $cm = get_coursemodule_from_instance('coassemble', $instance->id);
        [$cm, , , $data, $section] = get_moduleinfo_data($cm, $course);
        $data->availabilityconditionsjson = '';
        $form = new \mod_coassemble_mod_form($data, $section->section, $cm, $course);
        $form->set_data($data);
        $errors = $form->validation((array) $data, []);
        $this->assertArrayHasKey('grade', $errors);
        $data->grade = 100;
        $this->assertArrayNotHasKey('grade', $form->validation((array) $data, []));
    }

    /**
     * Allow course locks but simulate contention on activity results.
     */
    private function block_results_lock(): void {
        global $CFG;
        $factory = new class ('test') extends \core\lock\file_lock_factory {
            /**
             * Simulate contention.
             *
             * @param string $resource Lock key
             * @param int $timeout Wait time
             * @param int $maxlifetime Lock lifetime
             * @return \core\lock\lock|false
             */
            public function get_lock($resource, $timeout, $maxlifetime = 86400) {
                if (strpos($resource, 'results:') === 0) {
                    return false;
                }
                return parent::get_lock($resource, $timeout, $maxlifetime);
            }
        };
        $CFG->lock_factory = get_class($factory);
    }

    /**
     * A busy results lock must not split a module save across the two tables.
     */
    public function test_grade_method_lock_timeout(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $instance, $user] = $this->setup_activity();
        coassemble_record_progress($instance, $user->id, 100, true, true, 25);
        $cm = get_coursemodule_from_instance('coassemble', $instance->id);
        $data = get_moduleinfo_data($cm, $course)[3];
        $data->showdescription = 1;
        $data->name = 'Renamed';
        $data->grademethod = 1;
        $factory = $CFG->lock_factory ?? 'auto';
        $this->block_results_lock();
        try {
            update_module($data);
        } finally {
            $CFG->lock_factory = $factory;
        }

        $this->assertEquals(1, $DB->get_field('course_modules', 'showdescription', ['id' => $cm->id]));
        $saved = $DB->get_record('coassemble', ['id' => $instance->id]);
        $this->assertSame('Renamed', $saved->name);
        $this->assertEquals(1, $saved->grademethod);
        $tasks = \core\task\manager::get_adhoc_tasks(\mod_coassemble\task\regrade_activity::class);
        $this->assertCount(1, $tasks);
        reset($tasks)->execute();
        $this->assertSame(25.0, $this->get_grade($saved, $user->id));
    }

    /**
     * A busy activity must stop deletion before the remote request.
     */
    public function test_remote_delete_lock_timeout(): void {
        global $DB;
        $this->resetAfterTest();
        [, $instance, $user] = $this->setup_activity(['linkmode' => 'created']);
        coassemble_record_progress($instance, $user->id, 50);
        $client = $this->createMock(\mod_coassemble\api\client::class);
        $client->expects($this->never())->method('delete_course');
        $this->block_results_lock();
        try {
            \mod_coassemble\local\course_link::delete_remote($instance, $client);
            $this->fail('The course was deleted during a progress write.');
        } catch (\moodle_exception $e) {
            $this->assertSame('locktimeout', $e->errorcode);
        }
        $this->assertEquals(123, $DB->get_field('coassemble', 'coassemblecourseid', ['id' => $instance->id]));
        $this->assertTrue($DB->record_exists('coassemble_track', ['coassembleid' => $instance->id]));
    }

    /**
     * A busy activity must never accept an unlocked write.
     */
    public function test_progress_lock_timeout(): void {
        global $DB;
        $this->resetAfterTest();
        [, $instance, $user] = $this->setup_activity();
        $this->block_results_lock();
        try {
            coassemble_record_progress($instance, $user->id, 50);
            $this->fail('Progress must wait for the lock.');
        } catch (\moodle_exception $e) {
            $this->assertSame('locktimeout', $e->errorcode);
        }
        $this->assertFalse($DB->record_exists('coassemble_track', ['coassembleid' => $instance->id]));
    }

    /**
     * A delayed response cannot credit replacement content.
     */
    public function test_progress_after_relink(): void {
        global $DB;
        $this->resetAfterTest();
        [, $instance, $user] = $this->setup_activity();
        $empty = \mod_coassemble\local\course_link::unlink(clone $instance);
        \mod_coassemble\local\course_link::persist($empty, 456);
        $this->assertFalse(coassemble_record_progress($instance, $user->id, 100, true));
        $this->assertFalse($DB->record_exists('coassemble_track', ['coassembleid' => $instance->id]));
        $this->assertNull($this->get_grade($instance, $user->id));
    }

    /**
     * Grade updates preserve the formula reference until a teacher clears it.
     */
    public function test_grade_idnumber(): void {
        global $DB;
        $this->resetAfterTest();
        [, $instance, $user] = $this->setup_activity(['idnumber' => 'method']);
        $params = ['itemmodule' => 'coassemble', 'iteminstance' => $instance->id];
        coassemble_record_progress($instance, $user->id, 50);
        $this->assertSame('method', $DB->get_field('grade_items', 'idnumber', $params));
        $instance->instance = $instance->id;
        $instance->cmidnumber = '';
        coassemble_update_instance($instance);
        $this->assertEmpty($DB->get_field('grade_items', 'idnumber', $params));
    }
}
