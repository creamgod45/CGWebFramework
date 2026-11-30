<?php

return [
    // Menu labels used to live in lang/*.json; once a file group exists,
    // __('file.index') resolves from this file, so these keys must stay.
    'index' => 'File',
    'create' => 'Upload file',

    'list' => 'Files (:count)',
    'empty' => 'No files yet.',
    'upload' => 'Upload',
    'view' => 'View',
    'edit' => 'Rename',
    'delete' => 'Delete',
    'download' => 'Download',
    'save' => 'Save',
    'cancel' => 'Cancel',
    'back' => 'Back to list',
    'uploaded_at' => 'Uploaded :date',
    'no_preview' => 'No built-in preview for this format. Download to open it.',
    'missing' => 'The record exists but the file is missing on disk. It may have been deleted manually.',
    'noscript' => 'This page needs JavaScript to load the details.',
    'confirm_delete' => 'Delete ":name"? The file is removed from disk and cannot be recovered.',
    'updated' => '":name" updated.',
    'deleted' => '":name" deleted.',

    'mode' => [
        'create' => 'Upload new files',
        'edit' => 'Renaming ":name"',
    ],

    'fields' => [
        'name' => 'Display name',
        'stored' => 'Stored filename',
        'type' => 'Type',
        'mime' => 'MIME',
        'size' => 'Size',
        'disk' => 'Disk',
    ],

    'validation' => [
        'name' => 'Enter a display name.',
    ],
];
