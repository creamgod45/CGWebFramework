<?php

return [
    'index' => 'Issues',

    'view' => 'View',
    'edit' => 'Edit',
    'save' => 'Save changes',
    'submit' => 'Submit issue',
    'cancel' => 'Cancel',
    'back' => 'Back to list',
    'empty' => 'No matching issues.',
    'unassigned' => 'Unassigned',
    'no_customer' => 'No customer',
    'no_revisions' => 'No edit history yet.',
    'existing_files' => 'Attached files',
    'conversation' => 'Conversation',
    'no_comments' => 'No messages yet.',
    'reply_placeholder' => 'Write a reply…',
    'reply' => 'Send reply',
    'replied' => 'Reply sent.',
    'internal_note' => 'Internal note (hidden from reporter)',
    'internal_badge' => 'Internal',
    'closed_no_comment' => 'This issue is closed; replies are disabled.',
    'revisions' => 'Edit history',
    'updated_at' => 'Updated :date',
    'files_count' => ':count file(s)',
    'revisions_count' => ':count change(s)',
    'missing' => 'Issue not found.',

    'mode' => [
        'create' => 'New issue',
        'edit' => 'Editing :code',
    ],

    'field' => [
        'code' => 'Code',
        'subject' => 'Subject',
        'description' => 'Description',
        'product' => 'Product',
        'category' => 'Category',
        'customer' => 'Customer',
        'files' => 'Attachments',
        'status' => 'Status',
        'handler' => 'Handler',
        'assignees' => 'Participants',
        'reporter' => 'Reporter',
        'updated_at' => 'Updated',
    ],

    'product' => [
        'core' => 'Core',
        'portal' => 'Portal',
        'mobile' => 'Mobile',
        'integration' => 'Integration',
    ],

    'category' => [
        'bug' => 'Bug',
        'question' => 'Question',
        'feature' => 'Feature request',
        'billing' => 'Billing',
        'other' => 'Other',
    ],

    'status' => [
        'open' => 'Open',
        'progress' => 'In progress',
        'pending' => 'Waiting on reporter',
        'resolved' => 'Resolved',
        'closed' => 'Closed',
    ],

    'filter' => [
        'keyword' => 'Search',
        'keyword_hint' => 'Code, subject or body',
        'any' => 'Any',
        'matched' => 'Matches: ',
    ],

    'created' => 'Issue :code created.',
    'updated' => 'Issue :code updated.',
    'assigned' => 'Handler for :code is now :name.',
    'status_changed' => 'Status changed to :status.',
    'transition_denied' => 'Cannot go from ":from" straight to ":to".',
    'confirm_status' => 'Change the status to ":status"?',

    'validation' => [
        'product' => 'Pick a valid product',
        'category' => 'Pick a valid category',
        'customer' => 'That customer is not yours',
        'status' => 'Unsupported status',
        'handler' => 'Handler not found',
    ],

    'revision' => [
        'by_comment' => 'Changed by reply',
        'created' => 'Issue created',
    ],

    'admin' => [
        'title' => 'Issue administration',
        'actions' => 'Actions',
        'selected' => 'Selected: ',
        'bulk_status' => 'Bulk status',
        'bulk_assign' => 'Bulk assign',
        'bulk_delete' => 'Bulk delete',
        'apply' => 'Apply',
        'confirm_delete' => 'Delete the selected issues? This cannot be undone.',
    ],

    'bulk_result' => ':done done, :skipped skipped.',
];
