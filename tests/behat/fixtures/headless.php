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
 * Loopback Headless API fixture for Behat.
 *
 * @package   mod_coassemble
 * @copyright 2026 Coassemble
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// phpcs:ignore moodle.Files.MoodleInternal.MoodleInternalGlobalState -- The loopback fixture runs outside Moodle.
$statefile = getenv('COASSEMBLE_BEHAT_STATE');
if (PHP_SAPI !== 'cli-server' || !$statefile || !is_file($statefile)) {
    http_response_code(404);
    exit;
}

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$route = $_SERVER['REQUEST_METHOD'] . ' ' . $path;
header('Content-Type: application/json');

switch ($route) {
    case 'GET /api/v1/headless/courses/123':
        echo json_encode([
            'id' => 123,
            'title' => 'Safety lesson',
            'type' => 'standard',
            'legacy' => false,
            'published' => file_get_contents($statefile) ?: null,
            'screens' => [['id' => 1, 'scored' => false]],
        ]);
        break;
    case 'POST /api/v1/headless/course/123/publish':
        file_put_contents($statefile, '2026-12-07T00:00:00Z', LOCK_EX);
        echo json_encode(['id' => 123]);
        break;
    case 'POST /api/v1/headless/embed/course':
        echo json_encode('http://127.0.0.1:8143/embed');
        break;
    case 'GET /embed':
        header('Content-Type: text/html');
        echo '<!doctype html><title>Safety lesson</title><h1>Safety lesson</h1>';
        break;
    default:
        http_response_code(404);
        echo json_encode(['error' => 'Unknown fixture route']);
}
