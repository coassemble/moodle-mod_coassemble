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

namespace mod_coassemble\api;

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_coassemble\api\client::class)]
/**
 * Tests for API key handling.
 *
 * @package   mod_coassemble
 * @copyright 2026 Coassemble
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \mod_coassemble\api\client
 */
final class client_test extends \basic_testcase {
    /**
     * An open agent can hand off until its renewal limit, even after the original token expires.
     */
    public function test_agent_embed_lifetime_accounts_for_renewals(): void {
        $firstissued = 1700000000;
        $expiry = $firstissued + 3 * HOURSECS;
        $claims = base64_encode(json_encode(['firstIat' => $firstissued, 'exp' => $expiry]));
        $payload = rtrim(strtr($claims, '+/', '-_'), '=');
        $url = "https://example.test/embed/header.$payload.signature";

        $this->assertFalse(client::agent_embed_lifetime_elapsed($url, $expiry + 1));
        $this->assertFalse(client::agent_embed_lifetime_elapsed($url, $firstissued + DAYSECS - 1));
        $this->assertTrue(client::agent_embed_lifetime_elapsed($url, $firstissued + DAYSECS));
    }

    /**
     * A standalone handoff looks up the builder session on the issued embed origin.
     */
    public function test_agent_handoff_verifies_created_course_on_embed_origin(): void {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');

        $url = static function (array $claims): string {
            $payload = rtrim(strtr(base64_encode(json_encode($claims)), '+/', '-_'), '=');
            return "https://embed.example.test:8443/embed/header.$payload.signature";
        };
        $launch = ['firstIat' => 1700000000];
        $builder = $launch + [
            'embeddable' => 'course',
            'action' => 'edit',
            'course' => 456,
            'query' => ['agentSession' => 'builder-session'],
        ];

        $curl = $this->getMockBuilder(\curl::class)->disableOriginalConstructor()
            ->onlyMethods(['setHeader', 'get', 'get_info'])->getMock();
        $curl->expects($this->once())->method('get')
            ->with('https://embed.example.test:8443/api/agent/sessions/builder-session')
            ->willReturn(json_encode([
                'sessionId' => 'builder-session',
                'courseId' => 456,
                'metadata' => ['createdCourseId' => 456],
            ]));
        $curl->method('get_info')->willReturn(['http_code' => 200]);
        $client = $this->getMockBuilder(client::class)->setConstructorArgs(['https://api.example.test', 'fixture'])
            ->onlyMethods(['create_curl'])->getMock();
        $client->method('create_curl')->willReturn($curl);

        $client->verify_agent_handoff($url($launch), $url($builder), 456);

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('agent_error', 'mod_coassemble'));
        $client->verify_agent_handoff($url($launch), str_replace('embed.example.test', 'other.example.test', $url($builder)), 456);
    }

    /**
     * The environment is the URL host, when available.
     */
    public function test_connection_details_environment(): void {
        $cases = [
            'https://api.example.test' => ['environment' => 'api.example.test'],
            'HTTPS://API.EXAMPLE.TEST:8443/nested/path/' => ['environment' => 'api.example.test'],
            'http://[::1]:8080/' => ['environment' => '[::1]'],
            'api.example.test' => ['environment' => 'api.example.test'],
            '  API.EXAMPLE.TEST:8443/path  ' => ['environment' => 'api.example.test'],
            '/relative/path' => [],
            'https://api.example.test:99999' => [],
            'api.example.test:99999/path' => [],
            'not a URL' => [],
            '' => [],
        ];
        foreach ($cases as $apiurl => $expected) {
            $this->assertSame($expected, client::connection_details($apiurl, []));
        }
    }

    /**
     * Workspace and client appear only when the response supplies a value.
     */
    public function test_connection_details_response(): void {
        $apiurl = 'https://api.example.test';
        $environment = ['environment' => 'api.example.test'];
        $workspace = ['workspace' => ['name' => 'Example workspace']];
        $expected = $environment + ['workspace' => 'Example workspace'];

        $this->assertSame(
            $expected + ['client' => 'example-client'],
            client::connection_details($apiurl, $workspace + ['client' => ['identifier' => 'example-client']])
        );
        foreach ([[], ['client' => null], ['client' => []], ['client' => ['identifier' => '']]] as $response) {
            $this->assertSame($expected, client::connection_details($apiurl, $workspace + $response));
        }
        $this->assertSame($environment, client::connection_details($apiurl, ['workspace' => ['id' => 1]]));
    }

    /**
     * Pasted keys are normalised to the full COASSEMBLE:{workspace}:{secret} form.
     */
    public function test_normalise_apikey(): void {
        $hex = str_repeat('a', 64);

        // Full key is kept as-is.
        $this->assertSame("COASSEMBLE:123:$hex", client::normalise_apikey("COASSEMBLE:123:$hex"));

        // Key pasted without the scheme prefix gains it.
        $this->assertSame("COASSEMBLE:123:$hex", client::normalise_apikey("123:$hex"));

        // Whitespace is trimmed.
        $this->assertSame("COASSEMBLE:123:$hex", client::normalise_apikey("  COASSEMBLE:123:$hex\n"));

        // Anything else is left untouched (and will fail auth server-side).
        $this->assertSame('not-a-key', client::normalise_apikey('not-a-key'));
        $this->assertSame('', client::normalise_apikey(''));
    }

    /**
     * Empty options must be omitted: PHP encodes [] as a JSON array, but the
     * embed API requires options to be an object.
     */
    public function test_strip_empty_options(): void {
        $this->assertSame(
            ['action' => 'view', 'courseId' => 1],
            client::strip_empty_options(['action' => 'view', 'courseId' => 1, 'options' => []])
        );

        // Non-empty options are preserved.
        $body = ['action' => 'edit', 'options' => ['back' => 'event']];
        $this->assertSame($body, client::strip_empty_options($body));

        // Absent options are untouched.
        $this->assertSame(['action' => 'view'], client::strip_empty_options(['action' => 'view']));
    }

    /**
     * Course embeds use Builder 2 while preserving other embed options.
     */
    public function test_force_builder2_options(): void {
        $this->assertSame(
            ['action' => 'view', 'options' => ['legacy' => false]],
            client::force_builder2_options(['action' => 'view'])
        );
        $this->assertSame(
            ['action' => 'view', 'options' => ['legacy' => false]],
            client::force_builder2_options(['action' => 'view', 'options' => []])
        );
        $this->assertSame(
            ['action' => 'view', 'options' => ['legacy' => false]],
            client::force_builder2_options(['action' => 'view', 'options' => 'invalid'])
        );

        $body = [
            'action' => 'edit',
            'options' => [
                'back' => 'event',
                'flow' => 'ai',
                'ai' => true,
                'googleDrive' => true,
                'oneDrive' => true,
                'feedback' => true,
            ],
        ];
        $expected = $body;
        $expected['options']['legacy'] = false;
        $this->assertSame($expected, client::force_builder2_options($body));

        $this->assertSame(
            ['action' => 'edit', 'options' => ['legacy' => false, 'back' => 'hidden']],
            client::force_builder2_options([
                'action' => 'edit',
                'options' => ['legacy' => true, 'back' => 'hidden'],
            ])
        );
    }
}
