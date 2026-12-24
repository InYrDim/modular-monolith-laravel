<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Agent Guideline Paths
    |--------------------------------------------------------------------------
    |
    | CLAUDE.md is hand-written and imports AGENTS.md, so Boost must write the
    | generated guidelines to AGENTS.md only. Without this, Boost appends a
    | duplicate copy to CLAUDE.md whenever that file exists.
    |
    */

    'agents' => [
        'claude_code' => [
            'guidelines_path' => 'AGENTS.md',
        ],
    ],

];
