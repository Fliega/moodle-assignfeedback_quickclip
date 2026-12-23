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

/**
 * Maps snippet ids of restored feedback and usage records to snippets of this site.
 *
 * @package    assignfeedback_quickclip
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class snippet_resolver {
    /** @var array<int, int> Old snippet id => new snippet id. */
    protected $map;

    /** @var bool|null Whether the backup comes from this site, null when unknown. */
    protected $samesite;

    /** @var int[] Contexts whose snippets the assignment can use. */
    protected $contextids;

    /** @var array<int, bool> Whether a snippet can be kept, for ids already looked up. */
    protected $usable = [];

    /**
     * Constructor.
     *
     * @param int[] $map Old snippet id => new snippet id.
     * @param bool|null $samesite True keeps existing references to other snippets, false detaches them, null keeps them.
     * @param int[] $contextids Contexts whose shared snippets are kept on the same site: the assignment and its parents.
     */
    public function __construct(array $map, ?bool $samesite, array $contextids = []) {
        $this->map = $map;
        $this->samesite = $samesite;
        $this->contextids = array_map('intval', $contextids);
    }

    /**
     * New id of a referenced snippet.
     *
     * @param int $id Snippet id in the backup.
     * @return int New id, the same id when it is kept, or 0 when the reference is detached.
     */
    public function __invoke(int $id): int {
        global $DB;

        if (isset($this->map[$id])) {
            return $this->map[$id];
        }
        if ($this->samesite === null) {
            return $id;
        }
        if (!$this->samesite || $id <= 0) {
            return 0;
        }
        if (!isset($this->usable[$id])) {
            $snippet = $DB->get_record(snippet_manager::TABLE, ['id' => $id], 'id, scope, contextid');
            // Personal snippets move with their owner; class insights show their titles to nobody else.
            $this->usable[$id] = $snippet && ($snippet->scope === snippet_manager::SCOPE_USER
                || in_array((int)$snippet->contextid, $this->contextids, true));
        }
        return $this->usable[$id] ? $id : 0;
    }
}
