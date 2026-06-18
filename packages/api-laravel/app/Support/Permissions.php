<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Central role → capability map (the single source of truth for RBAC).
 *
 * Roles:
 *   superadmin — platform operator; bypasses every capability.
 *   admin      — workspace owner; manages schema, settings, team, reminder rules.
 *   user       — member; full CRUD over data records.
 */
class Permissions
{
    /** capability => roles allowed (superadmin is always allowed, omitted here). */
    private const MAP = [
        // Create/update/delete data records and pivot links.
        'data.write'       => ['user', 'admin'],
        // Manage workspace structure: entities, settings, reminder rules, team.
        'workspace.manage' => ['admin'],
        // Activate a lead's chat and manage its participant allow-list.
        'chat.manage'      => ['admin'],
    ];

    public static function allows(?string $role, string $capability): bool
    {
        if ($role === 'superadmin') {
            return true;
        }

        return in_array($role, self::MAP[$capability] ?? [], true);
    }
}
