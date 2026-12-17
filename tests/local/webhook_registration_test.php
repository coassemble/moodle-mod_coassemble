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

#[\PHPUnit\Framework\Attributes\CoversClass(webhook_registration::class)]
/**
 * Upgrade and recovery of webhook subscriptions.
 *
 * @package mod_coassemble
 * @copyright 2026 Coassemble
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \mod_coassemble\local\webhook_registration
 */
final class webhook_registration_test extends \advanced_testcase {
    /**
     * Upgrade schedules only configured, previously registered sites.
     *
     * @covers \mod_coassemble\task\refresh_webhook
     * @covers ::xmldb_coassemble_upgrade
     */
    public function test_upgrade_registration(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/upgradelib.php');
        require_once($CFG->libdir . '/filelib.php');
        require_once($CFG->dirroot . '/mod/coassemble/db/upgrade.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $task = new \mod_coassemble\task\refresh_webhook();
        $params = ['classname' => '\\' . get_class($task)];
        set_config('apiurl', 'https://example.invalid', 'mod_coassemble');
        foreach ([['', 'old'], ['test', ''], ['test', 'old']] as [$key, $secret]) {
            set_config('apikey', $key, 'mod_coassemble');
            set_config('webhooksecret', $secret, 'mod_coassemble');
            set_config('version', 2026120800, 'mod_coassemble');
            xmldb_coassemble_upgrade(2026120800);
            $this->assertSame((int) ($key && $secret), $DB->count_records('task_adhoc', $params));
        }

        $endpoint = [
            'url' => $CFG->wwwroot . '/mod/coassemble/webhook.php',
            'id' => 3,
            'events' => ['course.commenced', 'course.completed', 'course.created'],
        ];
        // Moodle's mocked curl responses are consumed in reverse order.
        \curl::mock_response('{"secret":"rotated"}');
        \curl::mock_response('{}');
        \curl::mock_response(json_encode(['endpoints' => [$endpoint]]));
        $task->execute();
        $this->assertSame('rotated', get_config('mod_coassemble', 'webhooksecret'));
        $endpoint['events'][] = 'course.generated';
        \curl::mock_response(json_encode(['endpoints' => [$endpoint]]));
        $this->assertSame(webhook_registration::STATUS_OK, webhook_registration::ensure()['status']);
        $this->assertSame('rotated', get_config('mod_coassemble', 'webhooksecret'));
    }

    /**
     * A lost create response leaves a retryable task and no stale secret.
     *
     * @covers \mod_coassemble\task\refresh_webhook
     */
    public function test_retry_after_delete(): void {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');
        $this->resetAfterTest();
        set_config('apiurl', 'https://example.invalid', 'mod_coassemble');
        set_config('apikey', 'test', 'mod_coassemble');
        set_config('webhooksecret', 'old', 'mod_coassemble');
        $endpoint = ['url' => $CFG->wwwroot . '/mod/coassemble/webhook.php', 'id' => 3, 'events' => []];
        $task = new \mod_coassemble\task\refresh_webhook();
        \curl::mock_response('{}');
        \curl::mock_response('{}');
        \curl::mock_response(json_encode(['endpoints' => [$endpoint]]));
        try {
            $task->execute();
            $this->fail('Cron must retry a failed replacement.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_apirequest', $e->errorcode);
        }
        $this->assertFalse(get_config('mod_coassemble', 'webhooksecret'));
        $endpoint['events'][] = 'course.generated';
        \curl::mock_response('{"secret":"recovered"}');
        \curl::mock_response('{}');
        \curl::mock_response(json_encode(['endpoints' => [$endpoint]]));
        $task->execute();
        $this->assertSame('recovered', get_config('mod_coassemble', 'webhooksecret'));
    }
}
