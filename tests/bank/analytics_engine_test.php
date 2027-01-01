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

namespace assignfeedback_quickclip\bank;

#[\PHPUnit\Framework\Attributes\CoversClass(analytics_engine::class)]
/**
 * Tests for class insights.
 *
 * @package    assignfeedback_quickclip
 * @category   test
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \assignfeedback_quickclip\bank\analytics_engine
 */
final class analytics_engine_test extends \advanced_testcase {
    /**
     * Builds an assignment where two graders used snippets on five students.
     *
     * @return array [assignment id, snippets by name, graders by name]
     */
    protected function create_marking_data(): array {
        $this->resetAfterTest();
        $dg = $this->getDataGenerator();
        $course = $dg->create_course();
        $module = $dg->create_module('assign', ['course' => $course->id]);
        $context = \context_module::instance($module->cmid);
        $generator = $dg->get_plugin_generator('assignfeedback_quickclip');

        $graders = [
            'hughes' => $dg->create_and_enrol($course, 'editingteacher', ['firstname' => 'Margaret', 'lastname' => 'Hughes']),
            'becker' => $dg->create_and_enrol($course, 'teacher', ['firstname' => 'Jonas', 'lastname' => 'Becker']),
        ];
        $snippets = [
            'basecase' => $generator->create_snippet(['contextid' => $context->id, 'title' => 'Missing base case',
                'category' => 'critical', 'pointdelta' => -3]),
            'naming' => $generator->create_snippet(['contextid' => $context->id, 'title' => 'Unclear variable names',
                'category' => 'improve', 'pointdelta' => -1]),
            'tests' => $generator->create_snippet(['contextid' => $context->id, 'title' => 'Add edge case tests',
                'category' => 'improve']),
            'praise' => $generator->create_snippet(['contextid' => $context->id, 'title' => 'Clean structure',
                'category' => 'strength', 'pointdelta' => 1]),
        ];

        $plan = [
            ['hughes', ['basecase', 'naming', 'praise']],
            ['hughes', ['basecase', 'naming']],
            ['hughes', ['basecase']],
            ['becker', ['tests', 'praise']],
            ['becker', ['praise']],
        ];
        foreach ($plan as [$grader, $used]) {
            $student = $dg->create_and_enrol($course, 'student');
            foreach ($used as $name) {
                $generator->create_usage([
                    'assignment' => $module->id,
                    'snippetid' => $snippets[$name]->id,
                    'userid' => $student->id,
                    'graderid' => $graders[$grader]->id,
                ]);
            }
        }
        return [(int)$module->id, $snippets, $graders];
    }

    /**
     * Totals count students, insertions, snippets and graders.
     *
     * @return void
     */
    public function test_get_summary(): void {
        [$assignid] = $this->create_marking_data();
        $summary = analytics_engine::get_summary($assignid);
        $this->assertSame(5, $summary->students);
        $this->assertSame(9, $summary->uses);
        $this->assertSame(4, $summary->snippets);
        $this->assertSame(2, $summary->graders);

        $empty = analytics_engine::get_summary($assignid + 1000);
        $this->assertSame(0, $empty->students);
    }

    /**
     * Issues are ranked by the number of students; strengths are left out by default.
     *
     * @return void
     */
    public function test_get_top_issues(): void {
        [$assignid, $snippets] = $this->create_marking_data();

        $issues = analytics_engine::get_top_issues($assignid);
        $this->assertSame(
            [(int)$snippets['basecase']->id, (int)$snippets['naming']->id, (int)$snippets['tests']->id],
            array_column($issues, 'snippetid')
        );
        $this->assertSame('Missing base case', $issues[0]->title);
        $this->assertSame(3, $issues[0]->students);
        $this->assertSame(60, $issues[0]->share);
        $this->assertSame(-3.0, $issues[0]->pointdelta);

        $this->assertCount(1, analytics_engine::get_top_issues($assignid, 1));
        $strengths = analytics_engine::get_top_issues($assignid, 5, ['strength']);
        $this->assertSame([(int)$snippets['praise']->id], array_column($strengths, 'snippetid'));
        $this->assertSame([], analytics_engine::get_top_issues($assignid, 5, ['unknown']));
    }

    /**
     * Titles of personal snippets are shown to their owner only.
     *
     * @return void
     */
    public function test_personal_snippet_titles(): void {
        [$assignid, , $graders] = $this->create_marking_data();
        $dg = $this->getDataGenerator();
        $generator = $dg->get_plugin_generator('assignfeedback_quickclip');
        $personal = $generator->create_snippet([
            'contextid' => \context_user::instance($graders['becker']->id)->id,
            'title' => 'Copied from the lecture notes again',
            'category' => 'critical',
        ]);
        for ($i = 0; $i < 4; $i++) {
            $generator->create_usage([
                'assignment' => $assignid,
                'snippetid' => $personal->id,
                'userid' => $dg->create_user()->id,
                'graderid' => $graders['becker']->id,
            ]);
        }

        $this->setUser($graders['becker']);
        $this->assertSame('Copied from the lecture notes again', analytics_engine::get_top_issues($assignid)[0]->title);
        $own = analytics_engine::get_top_issues(assignmentid: $assignid, otherspersonal: false);
        $this->assertContains((int)$personal->id, array_column($own, 'snippetid'));

        $this->setUser($graders['hughes']);
        $issue = analytics_engine::get_top_issues($assignid)[0];
        $this->assertSame((int)$personal->id, $issue->snippetid);
        $this->assertSame(get_string('otherspersonal', 'assignfeedback_quickclip'), $issue->title);
        $this->assertSame(4, $issue->students);
        $shared = analytics_engine::get_top_issues(assignmentid: $assignid, otherspersonal: false);
        $this->assertCount(3, $shared);
        $this->assertNotContains((int)$personal->id, array_column($shared, 'snippetid'));
    }

    /**
     * Graders whose point adjustments differ clearly from the team are flagged.
     *
     * @return void
     */
    public function test_get_grader_consistency(): void {
        [$assignid, , $graders] = $this->create_marking_data();

        $result = array_column(analytics_engine::get_grader_consistency($assignid), null, 'graderid');
        $hughes = $result[(int)$graders['hughes']->id];
        $becker = $result[(int)$graders['becker']->id];

        $this->assertSame('Margaret Hughes', $hughes->fullname);
        $this->assertSame(3, $hughes->students);
        $this->assertSame(6, $hughes->uses);
        $this->assertSame(2.0, $hughes->perstudent);
        $this->assertSame(['strength' => 1, 'improve' => 2, 'critical' => 3, 'resource' => 0], $hughes->categories);
        // Hughes: -9 - 2 + 1 = -10 over 3 students. Becker: +2 over 2 students. Team: -8 over 5 students.
        $this->assertSame(-3.33, $hughes->avgdelta);
        $this->assertSame(1.0, $becker->avgdelta);
        $this->assertSame(-1.73, $hughes->deviation);
        $this->assertTrue($hughes->flagged);
        $this->assertTrue($becker->flagged);

        $this->assertSame([], analytics_engine::get_grader_consistency($assignid + 1000));
    }

    /**
     * Class insights follow the site setting.
     *
     * @return void
     */
    public function test_is_enabled(): void {
        $this->resetAfterTest();
        set_config('analytics', 1, 'assignfeedback_quickclip');
        $this->assertTrue(analytics_engine::is_enabled());
        set_config('analytics', 0, 'assignfeedback_quickclip');
        $this->assertFalse(analytics_engine::is_enabled());
    }

    /**
     * Titles with a "<" are shown in full, and tags in titles of older versions are not.
     *
     * @return void
     */
    public function test_titles_with_signs(): void {
        $this->resetAfterTest();
        $dg = $this->getDataGenerator();
        $course = $dg->create_course();
        $module = $dg->create_module('assign', ['course' => $course->id]);
        $generator = $dg->get_plugin_generator('assignfeedback_quickclip');
        $titles = ['p<0.05 is not "true"', 'R & D < 5 %', 'a <= b', 'Use <b>const</b>'];
        foreach ($titles as $title) {
            $snippet = $generator->create_snippet(['contextid' => \context_module::instance($module->cmid)->id, 'title' => $title]);
            $student = $dg->create_and_enrol($course, 'student');
            $generator->create_usage([
                'assignment' => $module->id,
                'snippetid' => $snippet->id,
                'userid' => $student->id,
                'graderid' => $student->id,
            ]);
        }
        $this->assertEqualsCanonicalizing(
            ['p<0.05 is not "true"', 'R & D < 5 %', 'a <= b', 'Use const'],
            array_column(analytics_engine::get_top_issues((int)$module->id), 'title')
        );
    }
}
