<?php

return [
    'label' => 'User',
    'plural' => 'Users',
    'sections' => ['profile' => 'Profile', 'security' => 'Security', 'access' => 'Access'],
    'fields' => [
        'name' => 'Name', 'email' => 'Email', 'locale' => 'Interface language', 'timezone' => 'Timezone',
        'password' => 'Password', 'password_confirmation' => 'Confirm password', 'is_active' => 'Active',
        'roles' => 'Roles', 'last_login_at' => 'Last login', 'created_at' => 'Created', 'updated_at' => 'Updated',
    ],
    'hints' => [
        'roles' => 'Only roles whose permissions you hold yourself are available.',
        'password' => 'At least 12 characters. Leave empty to keep the current one.',
        'is_active' => 'Inactive users cannot sign in to the panel or use the API.',
    ],
    'errors' => ['role_not_assignable' => 'You cannot assign a role with permissions you do not hold.'],
    'placeholders' => ['default' => 'Default', 'never' => 'Never'],
    'actions' => ['deactivate' => 'Deactivate'],
    'notifications' => ['deactivated' => 'Users deactivated: :count'],
    'empty' => [
        'heading' => 'No users yet',
        'description' => 'Invite colleagues and give them roles to grant panel and API access.',
    ],
];
