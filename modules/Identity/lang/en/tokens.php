<?php

return [
    'plural' => 'API tokens',
    'fields' => ['name' => 'Name', 'abilities' => 'Abilities', 'last_used_at' => 'Last used', 'expires_at' => 'Expires'],
    'actions' => ['issue' => 'Issue token', 'revoke' => 'Revoke'],
    'notifications' => ['issued' => 'Token issued', 'copy_now' => 'Copy the token now, it will not be shown again: :token'],
];
