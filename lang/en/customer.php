<?php

return [
    // Menu labels used to live in lang/*.json; once a customer group exists,
    // __('customer.index') resolves from this file, so these keys must stay.
    'index' => 'Customer',
    'create' => 'Create Customer',

    'list' => 'Customers (:count)',
    'empty' => 'No customers yet.',
    'view' => 'View',
    'noscript' => 'This page needs JavaScript to load the details.',
    'back' => 'Back to list',
    'created_at' => 'Created :date',
    'edit' => 'Edit',
    'delete' => 'Delete',
    'cancel' => 'Cancel edit',
    'save' => 'Save changes',
    'confirm_delete' => 'Delete ":name"? This cannot be undone.',
    'created' => 'Customer ":name" created.',
    'updated' => 'Customer ":name" updated.',
    'deleted' => 'Customer ":name" deleted.',
    'mode' => [
        'create' => 'New customer',
        'edit' => 'Editing ":name"',
    ],
    'search' => 'Search',
    'search_hint' => 'Name or email',
    'search_result' => 'Matches: :count',
    'missing' => 'Customer not found.',
    'validation' => [
        'email_taken' => 'That email is already in use',
        'name' => 'Enter the customer name.',
        'email' => 'Enter the email address.',
    ],
];
