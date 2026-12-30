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

use mod_coassemble\api\client;
use mod_coassemble\local\connect;

#[\PHPUnit\Framework\Attributes\CoversClass(client::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_coassemble\local\builder_options::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(connect::class)]
/**
 * Check Moodle's embed requests and responses against the shared examples.
 *
 * @package   mod_coassemble
 * @copyright 2026 Coassemble
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \mod_coassemble\api\client
 * @covers \mod_coassemble\local\builder_options
 * @covers \mod_coassemble\local\connect
 */
final class embed_contract_test extends \advanced_testcase {
    /**
     * Read the valid examples for a contract definition.
     *
     * @param string $name Definition name
     * @return array
     */
    private function examples(string $name): array {
        $json = file_get_contents(__DIR__ . '/contract/fixtures.json');
        $examples = json_decode($json, true, 512, JSON_THROW_ON_ERROR)[$name]['valid'];
        $this->assertNotEmpty($examples);
        foreach ($examples as &$example) {
            ksort($example);
        }
        return $examples;
    }

    /**
     * Exercise the AMD listener and check both sets of examples against the schema.
     */
    public function test_messages_and_schema(): void {
        exec('node ' . escapeshellarg(__DIR__ . '/contract/messages.cjs') . ' 2>&1', $output, $status);
        $this->assertSame(0, $status, implode("\n", $output));
    }

    /**
     * Run a page under PHPUnit with its existing Moodle bootstrap and intercepted external effects.
     *
     * @param string $page Relative plugin path
     * @param array $replacements Test substitutions for the HTTP client or final redirect
     * @return string Path to the isolated page
     */
    private function page(string $page, array $replacements): string {
        $root = make_request_directory();
        $plugin = $root . '/mod/coassemble';
        make_writable_directory($plugin . '/connect');
        touch($root . '/config.php');
        touch($plugin . '/lib.php');
        $source = file_get_contents(__DIR__ . '/../' . $page);
        foreach ($replacements as $original => $replacement) {
            $this->assertStringContainsString($original, $source);
        }
        file_put_contents($plugin . '/' . $page, strtr($source, $replacements));
        return $plugin . '/' . $page;
    }

    /**
     * Capture the JSON sent by each view and by the settings connection probe.
     */
    public function test_embed_requests(): void {
        global $CFG, $DB, $PAGE, $SESSION, $USER;
        require_once($CFG->libdir . '/filelib.php');
        require_once(__DIR__ . '/../lib.php');
        $this->resetAfterTest();
        $this->redirectEvents();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $user = $generator->create_user();
        $generator->enrol_user($user->id, $course->id, 'student');
        $activity = $generator->create_module('coassemble', [
            'course' => $course->id,
            'coassemblecourseid' => 42,
            'collectionid' => 7,
        ]);
        $context = \context_module::instance($activity->cmid);
        $this->setUser($user);

        $curl = $this->getMockBuilder(\curl::class)->disableOriginalConstructor()
            ->onlyMethods(['get', 'post', 'get_info', 'get_errno', 'setHeader', 'setopt'])->getMock();
        $curl->method('get')->willReturn('[]');
        $curl->method('get_info')->willReturn(['http_code' => 200]);
        $curl->method('get_errno')->willReturn(0);
        $requests = [];
        $curl->method('post')->willReturnCallback(function ($url, $body) use (&$requests) {
            $options = json_decode($body, true, 512, JSON_THROW_ON_ERROR)['options'];
            ksort($options);
            $requests[] = [$url, $options];
            return 'https://embed.example/player';
        });
        $api = $this->getMockBuilder(client::class)->setConstructorArgs(['https://api.example', 'test-key'])
            ->onlyMethods(['create_curl'])->getMock();
        $api->method('create_curl')->willReturn($curl);
        $view = $this->page('view.php', [
            'new \mod_coassemble\api\client()' => '$api',
            'echo $OUTPUT->header();' => 'return;',
        ]);
        $courseurl = 'https://api.example/api/v1/headless/embed/course';
        $collectionurl = 'https://api.example/api/v1/headless/embed/collection';
        [$builder, $learner, $preview, $probe] = $this->examples('embedCourse');

        $_GET = ['id' => $activity->cmid, 'mode' => 'view'];
        require($view);
        $this->assertSame([[$courseurl, $learner]], $requests);
        $_GET['mode'] = 'collection';
        require($view);
        $this->assertSame([$collectionurl, $this->examples('learner')[0]], $requests[1]);

        $role = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('mod/coassemble:author', CAP_ALLOW, $role, $context->id);
        $this->setUser($user);
        $_GET['mode'] = 'view';
        require($view);
        $this->assertSame([$courseurl, $preview], $requests[2]);

        $DB->set_field('coassemble', 'coassemblecourseid', null, ['id' => $activity->id]);
        $_GET['mode'] = 'edit';
        $_POST = ['flow' => 'ai', 'sesskey' => sesskey()];
        require($view);
        $this->assertSame([$courseurl, $builder], $requests[3]);
        $this->assertTrue($api->test_connection()['ok']);
        $this->assertSame([$courseurl, $probe], $requests[4]);
        $api->issue_course_embed(['options' => ['legacy' => true]]);
        $this->assertSame([$courseurl, $learner], $requests[5]);
    }

    /**
     * Validate state before distinguishing cancellation from other authorization errors.
     */
    public function test_authorization_errors(): void {
        global $CFG, $PAGE, $SESSION, $USER;
        $this->resetAfterTest();
        $this->setAdminUser();
        $callback = $this->page('connect/return.php', ['redirect(' => 'return array(']);
        foreach ($this->examples('authorizeRedirect') as $example) {
            $SESSION->{connect::SESSION_KEY} = ['state' => 'opaque', 'userid' => $USER->id, 'time' => time()];
            $_GET = $example;
            $result = require($callback);
            $expected = isset($example['state']) ? 'connect_error_failed' : 'connect_error_state';
            $this->assertSame(get_string($expected, 'mod_coassemble'), $result[1]);
            if (!isset($example['state'])) {
                $_GET['state'] = 'opaque';
                $result = require($callback);
                $expected = $example['error'] === 'access_denied' ? 'connect_cancelled' : 'connect_error_failed';
                $this->assertSame(get_string($expected, 'mod_coassemble'), $result[1]);
            }
        }
    }
}
