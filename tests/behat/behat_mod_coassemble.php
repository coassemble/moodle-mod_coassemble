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
 * Steps for Coassemble activity acceptance checks.
 *
 * @package   mod_coassemble
 * @copyright 2026 Coassemble
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');

/**
 * Supplies local Headless responses and learner tracking to Behat.
 */
class behat_mod_coassemble extends behat_base {
    /** @var resource|null The local fixture process. */
    private $fixture = null;
    /** @var resource[] The fixture's pipes. */
    private $pipes = [];
    /** @var string|null The fixture's published state file. */
    private $statefile = null;

    /**
     * Start a loopback API for the scenario.
     *
     * @Given /^the Coassemble Headless fixture is running$/
     */
    public function start_headless_fixture(): void {
        $address = '127.0.0.1:8143';
        $this->statefile = tempnam(sys_get_temp_dir(), 'coassemble-behat-');
        $this->fixture = proc_open(
            [PHP_BINARY, '-S', $address, __DIR__ . '/fixtures/headless.php'],
            [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']],
            $this->pipes,
            null,
            ['COASSEMBLE_BEHAT_STATE' => $this->statefile] + getenv()
        );
        if (!is_resource($this->fixture)) {
            throw new RuntimeException('Could not start the Coassemble Headless fixture.');
        }
        stream_set_timeout($this->pipes[2], 5);
        if (!str_contains((string) fgets($this->pipes[2]), 'started')) {
            throw new RuntimeException('The Coassemble Headless fixture did not bind its loopback port.');
        }
        set_config('apiurl', 'http://' . $address, 'mod_coassemble');
        set_config('apikey', 'behat-local-fixture', 'mod_coassemble');
        set_config('curlsecurityblockedhosts', '');
        set_config('curlsecurityallowedport', "80\n443\n8143");
    }

    /**
     * Record progress for a learner enrolled in the test activity.
     *
     * @param string $username Learner username
     * @param string $idnumber Moodle course module idnumber
     * @Given /^"(.*)" has started the Coassemble activity "(.*)"$/
     */
    public function record_learner_progress(string $username, string $idnumber): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/coassemble/lib.php');

        $cm = $DB->get_record('course_modules', ['idnumber' => $idnumber], '*', MUST_EXIST);
        $instance = $DB->get_record('coassemble', ['id' => $cm->instance], '*', MUST_EXIST);
        $userid = $DB->get_field('user', 'id', ['username' => $username], MUST_EXIST);
        coassemble_record_progress($instance, $userid, 25, false, true);
    }

    /**
     * Verify the rendered toolbar fits its context and exit control on one row.
     *
     * @Then /^the Coassemble player toolbar fits on one row$/
     */
    public function player_toolbar_fits_one_row(): void {
        $fits = $this->getSession()->evaluateScript(<<<'JS'
            (() => {
                const toolbar = document.querySelector('.coassemble-player-chrome');
                const context = toolbar?.querySelector('.coassemble-course-context');
                const exit = toolbar?.querySelector('.coassemble-exit-authoring');
                if (!context || !exit) {
                    return false;
                }
                const bounds = toolbar.getBoundingClientRect();
                const names = context.getBoundingClientRect();
                const back = exit.getBoundingClientRect();
                return names.width > 0 && back.width > 0 && names.right <= back.left
                    && back.right <= bounds.right + 1
                    && Math.abs((names.top + names.height / 2) - (back.top + back.height / 2)) <= 2;
            })()
            JS);
        if (!$fits) {
            throw new RuntimeException('The Coassemble context and exit control do not fit on one toolbar row.');
        }
    }

    /**
     * Verify that the rendered iframe bottom is visible from the top of the page.
     *
     * @Then /^the Coassemble iframe fits within the viewport without scrolling$/
     */
    public function iframe_fits_viewport(): void {
        $fits = $this->getSession()->wait(5000, <<<'JS'
            (() => {
                const iframe = document.querySelector('#coassemble-embed-frame');
                if (!iframe) {
                    return false;
                }
                const bounds = iframe.getBoundingClientRect();
                // Include scroll offsets so a scrolled page cannot hide overflow.
                let bottomAtTop = bounds.bottom;
                for (let parent = iframe.parentElement; parent; parent = parent.parentElement) {
                    bottomAtTop += parent.scrollTop;
                }
                return bounds.width > 0 && bounds.height > 0
                    && bounds.bottom <= window.innerHeight && bottomAtTop <= window.innerHeight;
            })()
            JS);
        if (!$fits) {
            throw new RuntimeException('The Coassemble iframe bottom is outside the viewport at the top of the page.');
        }
    }

    /**
     * Verify that the toolbar offers only its expected return link.
     *
     * @param string $label Expected return link text
     * @Then /^the only Coassemble toolbar control is the "(.*)" link$/
     */
    public function toolbar_has_only_return_link(string $label): void {
        $controls = $this->getSession()->getPage()->findAll(
            'css',
            '.coassemble-player-chrome a[href], '
                . '.coassemble-player-chrome button, '
                . '.coassemble-player-chrome input, '
                . '.coassemble-player-chrome select, '
                . '.coassemble-player-chrome textarea, '
                . '.coassemble-player-chrome [role=button], '
                . '.coassemble-player-chrome [role=link]'
        );
        $controls = array_values(array_filter($controls, static function ($control): bool {
            return $control->getTagName() !== 'input'
                || $control->getAttribute('type') !== 'hidden'
                || in_array($control->getAttribute('role'), ['button', 'link'], true);
        }));
        if (count($controls) !== 1 || $controls[0]->getTagName() !== 'a' || trim($controls[0]->getText()) !== $label) {
            throw new RuntimeException('The Coassemble toolbar must contain only the "' . $label . '" link.');
        }
    }

    /**
     * Stop and remove the fixture after the scenario.
     *
     * @AfterScenario
     */
    public function stop_headless_fixture(): void {
        if (is_resource($this->fixture)) {
            proc_terminate($this->fixture);
            foreach ($this->pipes as $pipe) {
                fclose($pipe);
            }
            proc_close($this->fixture);
        }
        if ($this->statefile !== null && is_file($this->statefile)) {
            unlink($this->statefile);
        }
        $this->fixture = null;
        $this->pipes = [];
        $this->statefile = null;
    }
}
