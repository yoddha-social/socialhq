import { trans } from 'laravel-vue-i18n';

import type { WorkspacePermission } from '@/types';

/** One permission of the catalog and the ones it needs (App\SocialHq\Access\Permission::catalog()). */
export interface CatalogPermission {
    key: WorkspacePermission;
    needs: WorkspacePermission[];
}

export interface CatalogGroup {
    key: string;
    permissions: CatalogPermission[];
}

export interface RolePerson {
    id: string;
    name: string;
    photo_url: string | null;
    workspace_id: string;
    workspace: string;
}

/** A company role (App\SocialHq\Access\RoleResource::make()). */
export interface CompanyRole {
    id: string;
    key: string | null;
    name: string;
    description: string | null;
    built_in: boolean;
    fixed: boolean;
    changed: boolean;
    permissions: WorkspacePermission[];
    defaults: WorkspacePermission[] | null;
    /** Roles pages: who has it (the whole company for the owner, else this workspace). */
    people?: RolePerson[];
    pending_invites?: number;
    /** Members page and invite dialog: whether the viewer may give it. */
    assignable?: boolean;
    /** Access requests: the workspaces where the viewer may give it. */
    assignable_in?: string[];
}

/** Shared props of the roles pages (App\SocialHq\Access\RolePage::props()). */
export interface RolesPageProps {
    canManage: boolean;
    scope: 'company' | 'workspace';
    company: string | null;
    workspace: { id: string; name: string };
    owner: { id: string; name: string; photo_url: string | null } | null;
    catalog: CatalogGroup[];
    limits: { custom: number; name: number; description: number };
    roles: CompanyRole[];
}

export const permissionLabelKey = (key: WorkspacePermission): string =>
    `socialhq_roles.permissions.${key}.label`;

export const permissionHintKey = (key: WorkspacePermission): string =>
    `socialhq_roles.permissions.${key}.hint`;

export const catalogKeys = (catalog: CatalogGroup[]): WorkspacePermission[] =>
    catalog.flatMap((group) => group.permissions.map((item) => item.key));

/** Keys in catalog order, so lists and comparisons are stable. */
export const inCatalogOrder = (
    catalog: CatalogGroup[],
    keys: Iterable<WorkspacePermission>,
): WorkspacePermission[] => {
    const wanted = new Set(keys);

    return catalogKeys(catalog).filter((key) => wanted.has(key));
};

export const sameSet = (
    a: WorkspacePermission[],
    b: WorkspacePermission[],
): boolean => a.length === b.length && a.every((key) => b.includes(key));

export interface ToggleResult {
    permissions: WorkspacePermission[];
    /** What else changed with it: the needs switched on, or the dependants switched off. */
    also: WorkspacePermission[];
    on: boolean;
}

/**
 * Switches one permission the way the server's rule wants it
 * (PermissionNeedsMet): turning one on turns on everything it needs,
 * turning one off turns off everything that needs it.
 */
export const togglePermission = (
    catalog: CatalogGroup[],
    current: WorkspacePermission[],
    key: WorkspacePermission,
): ToggleResult => {
    const needs = new Map(
        catalog.flatMap((group) =>
            group.permissions.map((item) => [item.key, item.needs] as const),
        ),
    );
    const held = new Set(current);

    if (held.has(key)) {
        const off = new Set<WorkspacePermission>([key]);
        let grew = true;

        while (grew) {
            grew = false;

            for (const [candidate, required] of needs) {
                if (
                    held.has(candidate) &&
                    !off.has(candidate) &&
                    required.some((need) => off.has(need))
                ) {
                    off.add(candidate);
                    grew = true;
                }
            }
        }

        off.delete(key);

        return {
            permissions: inCatalogOrder(
                catalog,
                current.filter((item) => item !== key && !off.has(item)),
            ),
            also: inCatalogOrder(catalog, off),
            on: false,
        };
    }

    const added = new Set<WorkspacePermission>();
    const walk = (item: WorkspacePermission): void => {
        for (const need of needs.get(item) ?? []) {
            if (!held.has(need) && !added.has(need)) {
                added.add(need);
                walk(need);
            }
        }
    };

    walk(key);

    return {
        permissions: inCatalogOrder(catalog, [...current, key, ...added]),
        also: inCatalogOrder(catalog, added),
        on: true,
    };
};

/** What someone gains and loses moving from one set of permissions to another. */
export const permissionDiff = (
    catalog: CatalogGroup[],
    from: WorkspacePermission[],
    to: WorkspacePermission[],
): { gains: WorkspacePermission[]; losses: WorkspacePermission[] } => ({
    gains: inCatalogOrder(
        catalog,
        to.filter((key) => !from.includes(key)),
    ),
    losses: inCatalogOrder(
        catalog,
        from.filter((key) => !to.includes(key)),
    ),
});

/**
 * The role in plain words ("In short"): lang keys of what it can and can't do.
 */
export const roleSummary = (
    permissions: WorkspacePermission[],
): { can: string[]; cannot: string[] } => {
    const has = (key: WorkspacePermission): boolean =>
        permissions.includes(key);
    const prefix = 'socialhq_roles.editor.summary.';
    const can: string[] = [`${prefix}see`];
    const cannot: string[] = [];
    const add = (allowed: boolean, key: string): void => {
        (allowed ? can : cannot).push(`${prefix}${key}`);
    };

    if (has('posts.publish')) {
        add(true, 'publish');
    } else {
        add(
            has('posts.create'),
            has('posts.create') ? 'write_reviewed' : 'write',
        );
    }

    add(has('posts.approve'), 'approve_posts');
    // "Manage the plan" widens copy and creative work to every item, but doesn't grant it (roles audit RM-5).
    add(has('plan.manage'), 'plan_manage');
    add(
        has('plan.copy'),
        has('plan.copy') && has('plan.manage') ? 'plan_copy_all' : 'plan_copy',
    );
    add(
        has('plan.creative'),
        has('plan.creative') && has('plan.manage')
            ? 'plan_creative_all'
            : 'plan_creative',
    );

    add(has('plan.approve'), 'plan_approve');
    add(has('comment'), 'comment');
    add(has('ai.use'), 'ai');
    add(has('channels.manage'), 'channels');

    // Disconnecting builds on "Manage channels" (roles audit R-9): said only where managing is.
    if (has('channels.manage')) {
        add(has('channels.disconnect'), 'channels_disconnect');
    }

    add(has('team.manage'), 'members');

    return { can, cannot };
};

/** How many people have a role: a person with it in several workspaces counts once. */
export const peopleCount = (people: RolePerson[] = []): number =>
    new Set(people.map((person) => person.id)).size;

/** Each person once, with the workspaces where they have the role (roles audit UX-15). */
export const peopleOnce = (
    people: RolePerson[] = [],
): (RolePerson & { workspaces: string[] })[] => {
    const byId = new Map<string, RolePerson & { workspaces: string[] }>();

    people.forEach((person) => {
        const seen = byId.get(person.id);

        if (seen) {
            seen.workspaces.push(person.workspace);
        } else {
            byId.set(person.id, { ...person, workspaces: [person.workspace] });
        }
    });

    return [...byId.values()];
};

/**
 * What a role does, as lang keys of short phrases for one sentence, when its
 * own sentence isn't true or there is none (roles audit UX-2): "Writes posts
 * that wait for approval and comments." An empty list means it changes
 * nothing.
 */
export const roleLineKeys = (permissions: WorkspacePermission[]): string[] => {
    const has = (key: WorkspacePermission): boolean =>
        permissions.includes(key);
    const keys: string[] = [];
    const add = (when: boolean, key: string): void => {
        if (when) {
            keys.push(`socialhq_roles.line.${key}`);
        }
    };

    add(has('posts.publish'), 'publish');
    add(has('posts.create') && !has('posts.publish'), 'write_reviewed');
    add(has('posts.approve'), 'approve_posts');
    add(has('plan.manage'), 'plan_manage');
    add(has('plan.copy'), has('plan.manage') ? 'copy_all' : 'copy_own');
    add(
        has('plan.creative'),
        has('plan.manage') ? 'creative_all' : 'creative_own',
    );
    add(has('plan.approve'), 'plan_approve');
    add(
        has('channels.manage'),
        has('channels.disconnect') ? 'channels_disconnect' : 'channels',
    );
    add(has('team.manage'), 'members');
    add(has('comment'), 'comment');
    add(has('ai.use'), 'ai');

    return keys;
};

/** Translated phrases joined as one sentence in the page's language: "A, b and c." */
export const asSentence = (phrases: string[], locale?: string): string => {
    let joined = phrases.join(', ');

    try {
        joined = new Intl.ListFormat(locale, {
            style: 'long',
            type: 'conjunction',
        }).format(phrases);
    } catch {
        // An unknown locale keeps the comma list.
    }

    return joined === ''
        ? ''
        : `${joined.charAt(0).toLocaleUpperCase(locale)}${joined.slice(1)}.`;
};

/**
 * The sentence a refusal ends with, resolved when the refusal shows: who
 * changes roles, the account owner by name (roles audit UX-10, UX-23).
 */
export const whoChangesRoles = (ownerName: string | null): string =>
    ownerName
        ? trans('socialhq_roles.denied.who', { owner: ownerName })
        : trans('socialhq_roles.denied.who_unnamed');
