<?php

return [
    'label' => 'Role',
    'plural' => 'Roles & permissions',
    'sections' => ['role' => 'Role'],
    'fields' => ['name' => 'Role key', 'permissions' => 'Permissions', 'users' => 'Users'],
    'all_permissions' => 'All',
    'empty' => [
        'heading' => 'No roles yet',
        'description' => 'Roles bundle permissions into named sets — start from a base role and add more as access needs appear.',
    ],
];
