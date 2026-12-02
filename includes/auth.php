<?php

/**
 * Authorization helpers shared by routes, views and actions.
 * SuperAdmin deliberately inherits every Admin permission.
 */
function isAdmin(): bool
{
    $role = strtolower((string) ($_SESSION['role'] ?? ''));

    return in_array($role, ['admin', 'superadmin'], true);
}

/**
 * Permissions reserved for the highest-level administrator.
 */
function isSuperAdmin(): bool
{
    return strtolower((string) ($_SESSION['role'] ?? '')) === 'superadmin';
}
