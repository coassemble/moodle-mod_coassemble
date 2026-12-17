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
 * Upgrade existing webhook subscriptions.
 *
 * @package   mod_coassemble
 * @copyright 2026 Coassemble
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_coassemble\task;

use mod_coassemble\local\webhook_registration;

/**
 * Refresh subscriptions outside the upgrade request.
 */
class refresh_webhook extends \core\task\adhoc_task {
    /**
     * Let cron retry API failures, including a failed replacement after deletion.
     */
    public function execute(): void {
        $result = webhook_registration::ensure();
        if ($result['status'] === webhook_registration::STATUS_FAILED) {
            throw new \moodle_exception('error_apirequest', 'mod_coassemble');
        }
    }
}
