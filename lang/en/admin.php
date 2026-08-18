<?php

// Group file that shares its name with the lang/en/admin/ directory.
// Reachable as __('admin.*') — the directory is NOT reachable this way.
return [
    'title' => 'Admin area',

    // Same name as lang/en/admin/customer.php, but a nested ARRAY, not the file.
    'customer' => [
        'title' => 'Customer (from admin.php array)',
    ],
];
