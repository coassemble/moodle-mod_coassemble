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
 * Deferred activity regrading.
 *
 * @package   mod_coassemble
 * @copyright 2026 Coassemble
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_coassemble\task;

/**
 * Retry a grading method change when a progress writer held the results lock.
 */
class regrade_activity extends \core\task\adhoc_task {
    /**
     * Recalculate from current tracking and settings, allowing cron to retry contention.
     */
    public function execute(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/coassemble/lib.php');
        coassemble_regrade_activity($this->get_custom_data()->id);
    }
}
