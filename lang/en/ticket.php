<?php

return [
    'index' => 'Tickets',

    'create' => 'New ticket',
    'create_quick' => 'Quick ticket',
    'view' => 'View',
    'preview' => 'Quick preview',
    'preview_hint' => 'Pick a ticket on the left and its detail shows up here.',
    'back' => 'Back to list',
    'empty' => 'No matching tickets.',
    'unassigned' => 'Unassigned',
    'disabled' => 'Disabled',
    'updated_at' => 'Updated :date',
    'created' => 'Ticket :code created.',
    'yes' => 'Yes',
    'no' => 'No',

    'field' => [
        'code' => 'Code',
        'title' => 'Subject',
        'description' => 'Description',
        'product' => 'Product',
        'category' => 'Category',
        'status' => 'Status',
        'enable' => 'Active immediately',
        'reporter' => 'Reporter',
        'assignee' => 'Assignee',
        'updated_at' => 'Updated at',
    ],

    'filter' => [
        'keyword' => 'Keyword',
        'keyword_hint' => 'Code, subject or description',
        'any' => 'Any',
        'matched' => 'Matched ',
    ],

    'wizard' => [
        'title' => 'New ticket',
        'step1' => 'Product & category',
        'step1_hint' => 'Scope it first',
        'step2' => 'Subject & description',
        'step2_hint' => 'Spell out the problem',
        'step3' => 'Review & submit',
        'step3_hint' => 'One last look',
        'next' => 'Next',
        'back' => 'Back',
        'submit' => 'Submit ticket',
        'restart' => 'Start over',
        'restart_confirm' => 'Everything you filled in will be cleared. Continue?',
        'local_title' => 'Quick ticket (local)',
        'local_note' => 'This version stays offline until you submit. Everything is validated in one go, and you are sent back to whichever step failed.',
        'mode' => [
            'server' => 'Server: every step is validated before you move on, so steps cannot be skipped',
            'local' => 'Local: no requests until submit; the draft lives only in this tab',
        ],
    ],

    'guide' => [
        'open' => 'How it works',
        'title' => 'Opening a ticket',
        'step1' => 'Pick the product and category — that decides who gets it.',
        'step2' => 'One sentence for the subject; steps and expected result in the description.',
        'step3' => 'The review step lists everything back before you submit.',
        'note' => 'Every step is validated on the server; skipping steps in the browser does nothing.',
    ],

    'validation' => [
        'product' => 'Pick a product.',
        'category' => 'Pick a category.',
        'title' => 'Subject is required and must be 160 characters or fewer.',
        'description' => 'Description must be 255 characters or fewer.',
    ],
];
