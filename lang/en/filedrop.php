<?php

return [
    'drop' => 'Drop files here, or',
    'browse' => 'browse',
    'upload' => 'Start upload',
    'upload_all' => 'Upload all (:count)',
    'cancel' => 'Abort',
    'retry' => 'Retry',
    'remove' => 'Remove',
    'rename' => 'Rename',
    'rename_hint' => 'Display name',
    'empty' => 'No files selected',
    'queue' => 'Queue: :done / :total',

    'columns' => [
        'name' => 'Name',
        'size' => 'Size',
        'status' => 'Status',
        'actions' => 'Actions',
    ],

    'status' => [
        'idle' => 'Pending',
        'invalid' => 'Rejected',
        'queued' => 'Queued',
        'uploading' => 'Uploading',
        'paused' => 'Paused',
        'finalizing' => 'Finalizing',
        'done' => 'Done',
        'failed' => 'Failed',
        'cancelled' => 'Aborted',
    ],

    'errors' => [
        'too_many' => 'At most :max files',
        'too_large' => 'File exceeds :max',
        'bad_type' => 'Unsupported file type',
        'offset' => 'Offset out of sync, resuming',
        'network' => 'Connection lost',
        'server' => 'Server error (:status)',
        'aborted' => 'Aborted by user',
    ],

    'server_busy' => 'Server is busy, holding…',

    'guard' => [
        'blocked' => 'Uploads are still in progress. Wait for them to finish or remove them before submitting.',
        'blocked_failed' => 'Some uploads failed. Retry or remove them before submitting.',
    ],
];
