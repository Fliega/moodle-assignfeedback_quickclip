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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Steps for the QuickClip assignment feedback plugin.
 *
 * @package    assignfeedback_quickclip
 * @category   test
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../../../lib/behat/behat_base.php');

use Behat\Mink\Exception\ExpectationException;

/**
 * Steps for the QuickClip grading drawer and feedback card.
 *
 * @package    assignfeedback_quickclip
 * @category   test
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_assignfeedback_quickclip extends behat_base {
    /**
     * Named selectors for the drawer and its snippets.
     *
     * @return behat_component_named_selector[]
     */
    public static function get_partial_named_selectors(): array {
        return [
            new behat_component_named_selector('drawer', [
                "//section[@data-region='qclip-drawer'][.//h3[normalize-space(.)=%locator%]]",
            ]),
            new behat_component_named_selector('snippet', [
                "//section[@data-region='qclip-drawer']//div[@data-snippetid]" .
                    "[contains(concat(' ', normalize-space(@class), ' '), ' qclip-snippet ')]" .
                    "[.//span[contains(concat(' ', normalize-space(@class), ' '), ' fw-semibold ')][normalize-space(.)=%locator%]]",
            ]),
        ];
    }

    /**
     * Expands the QuickClip feedback summary on the assignment page.
     *
     * @When I expand the QuickClip feedback
     */
    public function i_expand_the_quickclip_feedback(): void {
        $this->execute('behat_general::i_click_on', [
            "a.expandsummaryicon[class*='expand_assignfeedback_quickclip']",
            'css_element',
        ]);
    }

    /**
     * Chooses a file in the "Export or import snippets" dialogue.
     *
     * @When I choose the QuickClip library file :filepath
     * @param string $filepath Path of the file, relative to the Moodle directory.
     * @return void
     * @throws ExpectationException When the file or the file field does not exist.
     */
    public function i_choose_the_quickclip_library_file(string $filepath): void {
        global $CFG;

        $path = $CFG->dirroot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $filepath);
        if (!is_readable($path)) {
            throw new ExpectationException("The file '{$filepath}' does not exist.", $this->getSession());
        }
        $field = $this->find('css', '.modal [data-region="import-file"]');
        $field->attachFile($path);
    }

    /**
     * Gives the browser a microphone with a steady tone, or one that the user has blocked.
     *
     * @Given /^the browser has a (?P<state_string>working|blocked) microphone for QuickClip$/
     * @param string $state Either working or blocked.
     */
    public function the_browser_has_a_microphone(string $state): void {
        $answer = $state === 'blocked' ? "throw new DOMException('Permission denied', 'NotAllowedError');" : "
            const context = new AudioContext();
            const tone = context.createOscillator();
            const target = context.createMediaStreamDestination();
            tone.connect(target);
            tone.start();
            return target.stream;";
        $this->execute_script("Object.defineProperty(navigator, 'mediaDevices', {configurable: true, value: {
            getUserMedia: async() => {" . $answer . "}
        }});");
    }

    /**
     * Lets one upload of the drawer fail, as with a lost connection.
     *
     * @Given the connection is lost during the next QuickClip upload
     */
    public function the_next_upload_fails(): void {
        $this->execute_script("const original = window.fetch;
            window.fetch = (url, ...rest) => {
                if (!String(url).includes('action=upload')) {
                    return original(url, ...rest);
                }
                window.fetch = original;
                return Promise.reject(new TypeError('Failed to fetch'));
            };");
    }

    /**
     * Starts a recording and goes to the next student while the browser still asks for the permission.
     *
     * One step, because the browser tests wait after each step until the page has nothing left to do.
     *
     * @When I start a QuickClip recording and go to the next student before the microphone is allowed
     */
    public function i_record_and_go_on(): void {
        $this->execute_script("document.querySelector('[data-region=\"recorder\"] [data-action=\"record\"]').click();
            document.querySelector('[data-action=\"next-user\"]').click();");
    }

    /**
     * Gives the browser a microphone whose permission is only given after some seconds.
     *
     * @Given the permission for the QuickClip microphone takes :seconds seconds
     * @param int $seconds Seconds until the person allows the microphone.
     */
    public function the_permission_takes(int $seconds): void {
        $this->execute_script("const media = navigator.mediaDevices.getUserMedia;
            navigator.mediaDevices.getUserMedia = async() => {
                await new Promise((resolve) => setTimeout(resolve, {$seconds}000));
                window.quickclipStream = await media();
                return window.quickclipStream;
            };");
    }

    /**
     * Waits for the permission and checks that the microphone is not in use.
     *
     * @Then the QuickClip microphone should be off
     */
    public function the_microphone_should_be_off(): void {
        $this->spin(
            fn($context) => $context->evaluate_script(
                "!!window.quickclipStream && window.quickclipStream.getTracks().every((track) => track.readyState === 'ended')"
            ),
            [],
            10,
            new ExpectationException('The microphone is still in use, or was never asked for.', $this->getSession())
        );
    }

    /**
     * Lets the browser fail once to start a recording although the microphone is there.
     *
     * @Given the browser cannot start the next QuickClip recording
     */
    public function the_next_recording_fails(): void {
        $this->execute_script("const start = MediaRecorder.prototype.start;
            MediaRecorder.prototype.start = function() {
                MediaRecorder.prototype.start = start;
                throw new DOMException('Not started', 'NotSupportedError');
            };");
    }

    /**
     * Lets every further request of the page fail.
     *
     * The automatic saving of the text editor goes on, because Moodle never notices when it fails, and the step after it would
     * wait for its end.
     *
     * @Given the connection is lost beside the QuickClip drawer
     */
    public function the_connection_is_lost(): void {
        // Moodle 5.3 asks with fetch(), earlier versions with XMLHttpRequest.
        $this->execute_script("const autosave = (...parts) => parts.some((part) => String(part).includes('tiny_autosave'));
            const {fetch} = window;
            window.fetch = (url, options) => autosave(url, options?.body)
                ? fetch.call(window, url, options) : Promise.reject(new TypeError('Failed to fetch'));
            const {send} = XMLHttpRequest.prototype;
            XMLHttpRequest.prototype.send = function(body) {
                if (autosave(body)) {
                    send.call(this, body);
                } else {
                    setTimeout(() => this.dispatchEvent(new ProgressEvent('error')));
                }
            };");
    }

    /**
     * Ends the session of a person while a page is open in the browser.
     *
     * @Given the session of :username ends beside the QuickClip drawer
     * @param string $username User name.
     */
    public function the_session_ends(string $username): void {
        \core\session\manager::destroy_user_sessions($this->get_user_id_by_identifier($username));
    }

    /**
     * Checks the text of the QuickClip note editor.
     *
     * @Then the QuickClip note should contain :text
     * @param string $text Expected text.
     */
    public function the_quickclip_note_should_contain(string $text): void {
        $this->ensure_editor_text('id_assignfeedbackquickclip_editor', $text, true);
    }

    /**
     * Checks the text of the feedback comments editor.
     *
     * @Then the feedback comments should contain :text
     * @param string $text Expected text.
     */
    public function the_feedback_comments_should_contain(string $text): void {
        $this->ensure_editor_text('id_assignfeedbackcomments_editor', $text, true);
    }

    /**
     * Checks that the QuickClip note does not contain a text.
     *
     * @Then the QuickClip note should not contain :text
     * @param string $text Unexpected text.
     */
    public function the_quickclip_note_should_not_contain(string $text): void {
        $this->ensure_editor_text('id_assignfeedbackquickclip_editor', $text, false);
    }

    /**
     * Waits until an editor of the grading form contains, or no longer contains, a text.
     *
     * Reads TinyMCE when it is loaded and the text area otherwise.
     *
     * @param string $id Id of the text area.
     * @param string $text Text to look for.
     * @param bool $expected Whether the text should be there.
     * @return void
     * @throws ExpectationException
     */
    protected function ensure_editor_text(string $id, string $text, bool $expected): void {
        $script = 'return (function(id) {
            var editor = window.tinymce && window.tinymce.get(id);
            if (editor) {
                return editor.getContent({format: "text"});
            }
            var area = document.getElementById(id);
            return area ? area.value : null;
        })(' . json_encode($id) . ');';

        $session = $this->getSession();
        $this->spin(function () use ($session, $script, $id, $text, $expected) {
            $content = preg_replace('/\s+/u', ' ', (string)$session->evaluateScript($script));
            if ((strpos($content, $text) !== false) !== $expected) {
                $message = $expected ? "The editor '{$id}' does not contain '{$text}'." : "The editor '{$id}' contains '{$text}'.";
                throw new ExpectationException($message, $session);
            }
            return true;
        }, [], self::get_reduced_timeout());
    }

    /**
     * Presses a button twice, as fast as somebody who is used to double clicks.
     *
     * @When /^I double click the "(?P<name_string>(?:[^"]|\\")*)" button of the QuickClip (?P<place_string>drawer|dialogue)$/
     * @param string $name Text or title of the button.
     * @param string $place drawer or dialogue.
     * @return void
     */
    public function i_double_click_the_button_of_quickclip(string $name, string $place): void {
        $area = $place === 'drawer' ? '[data-region="qclip-drawer"]' : '.modal.show';
        $button = $this->get_selected_node('button', $name);
        $xpath = json_encode($button->getXpath());
        $this->execute_script(
            "const button = document.evaluate($xpath, document, null, XPathResult.FIRST_ORDERED_NODE_TYPE, null).singleNodeValue;"
            . "if (button.closest('$area')) {"
            . "[1, 2].forEach((detail) => button.dispatchEvent("
            . "new MouseEvent('click', {bubbles: true, cancelable: true, detail})));"
            . "}"
        );
        $this->wait_for_pending_js();
    }

    /**
     * Counts the snippets that the drawer shows at the moment.
     *
     * @Then the QuickClip library should show :count snippet(s)
     * @param int $count Number of snippets.
     * @return void
     */
    public function the_quickclip_library_should_show(int $count): void {
        $shown = (int)$this->evaluate_script(
            "return document.querySelectorAll('[data-region=\"snippet-list\"] .qclip-snippet:not([hidden])').length"
        );
        if ($shown !== $count) {
            throw new ExpectationException("The library shows $shown snippets instead of $count.", $this->getSession());
        }
    }
}
