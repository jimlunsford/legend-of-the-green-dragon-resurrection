<?php
// The Crier's Board (maintenance task 39), once a bundled module with six tables of its own. This step installed it, inactive, through the module's own file, modules/criersboard.php.
// That file is gone since maintenance task 101: the feed is The Crier's Board now, and 0024-the-old-board-goes moves what players said and did on the old one into it.
//
// So this step does nothing any more, and a database that has not run it yet never gets the module. Changed in maintenance task 101 (2027-01-02), before any release had it, by one exception
// of Jim's to the rule that a step on main is never edited (upgrades/README.md), as in maintenance task 40 (2026-12-21) and for the same reason: no release has it. A test build had it
// (1.2.0-rc.1), and a database that ran it there keeps its ledger row; the step as it ran can be read in the tag v1.2.0-rc.1.
return [
    'description' => "Nothing any more: it installed The Crier's Board's module (criersboard), which is gone since step 0024",
    'apply' => static function (): void {},
];
