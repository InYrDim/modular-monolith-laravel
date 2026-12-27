<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Tenants
    |--------------------------------------------------------------------------
    |
    | False: one organization uses the product, and nobody sees a tenant. This is
    | the only shape that works for now; true is prepared but has no pages yet.
    | The first migration reads this value, so decide before you run it.
    |
    */

    'tenants' => false,

    /*
    |--------------------------------------------------------------------------
    | Roles
    |--------------------------------------------------------------------------
    |
    | Every user has one role, and a role has the permissions listed after it.
    | The superadmin is not a role in this list: a superadmin has every
    | permission below, and is made with "php artisan identity:superadmin".
    |
    */

    'roles' => [
        'member' => [],
        // 'admin' => ['users.view', 'users.manage'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Default Role
    |--------------------------------------------------------------------------
    |
    | The role of people who register themselves.
    |
    */

    'default_role' => 'member',

    /*
    |--------------------------------------------------------------------------
    | Permissions
    |--------------------------------------------------------------------------
    |
    | Each permission can be checked with "can", in a route, a policy, or a page.
    | A permission that is not listed here is refused for everyone.
    |
    */

    'permissions' => [
        'users.view',
        'users.manage',
    ],

];
