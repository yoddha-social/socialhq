<?php

declare(strict_types=1);

namespace App\SocialHq\Access;

/**
 * How pages see a role.
 */
final class RoleResource
{
    /**
     * A role as the members and roles pages show it. A built-in role's
     * description is Social HQ's copy, in the reader's language, while its
     * switches are as Social HQ sets them; `defaults` is what "Reset to
     * default" brings back (null for Admin and custom roles).
     *
     * @return array{id: string, key: string|null, name: string, description: string|null, built_in: bool, fixed: bool, changed: bool, permissions: list<string>, defaults: list<string>|null}
     */
    public static function make(Role $role): array
    {
        $resettable = $role->key !== null && ! $role->isFixed();

        return [
            'id' => $role->id,
            'key' => $role->key?->value,
            'name' => $role->name,
            'description' => self::description($role),
            'built_in' => $role->isBuiltIn(),
            'fixed' => $role->isFixed(),
            'changed' => $role->isChangedFromDefault(),
            'permissions' => $role->grantedPermissions(),
            'defaults' => $resettable ? Permission::normalize($role->key->defaultPermissions()) : null,
        ];
    }

    /**
     * The sentence that says what the role does, or null when there is none
     * that is true: a custom role without a description, and a built-in role
     * the owner changed, whose fixed sentence no longer matches its switches
     * (roles audit UX-2). Pages then say it in generated words
     * (components/socialhq/roles/RoleLine.vue).
     */
    public static function description(Role $role): ?string
    {
        if ($role->key === null) {
            return $role->description;
        }

        return $role->isChangedFromDefault() ? null : __("socialhq_roles.built_in.{$role->key->value}");
    }

    /**
     * A role as someone holding it, or invited with it, reads it: its name,
     * what it does in a sentence (or null, see description()) and its
     * permissions, from which "In short" is written.
     *
     * @return array{id: string, key: string|null, name: string, description: string|null, built_in: bool, changed: bool, permissions: list<string>}|null
     */
    public static function described(?Role $role): ?array
    {
        if ($role === null) {
            return null;
        }

        return [
            ...self::summary($role),
            'description' => self::description($role),
            'built_in' => $role->isBuiltIn(),
            'changed' => $role->isChangedFromDefault(),
            'permissions' => $role->grantedPermissions(),
        ];
    }

    /**
     * @return array{id: string, key: string|null, name: string}|null
     */
    public static function summary(?Role $role): ?array
    {
        if ($role === null) {
            return null;
        }

        return [
            'id' => $role->id,
            'key' => $role->key?->value,
            'name' => $role->name,
        ];
    }
}
