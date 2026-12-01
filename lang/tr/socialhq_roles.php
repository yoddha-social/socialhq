<?php

declare(strict_types=1);

// Social HQ copy, English only: bin/socialhq-sync-lang copies it to the other locales.

return [
    'groups' => [
        'posts' => 'Posts and calendar',
        'plan' => 'Planning',
        'comments' => 'Comments',
        'content' => 'Brand and AI',
        'workspace' => 'Workspace',
        'integrations' => 'Integrations',
    ],
    // Keyed like the permissions (posts.create => permissions.posts.create).
    'permissions' => [
        'posts' => [
            'create' => [
                'label' => 'Write posts',
                'hint' => 'Create, edit and duplicate posts, and delete their own posts. Also ideas, templates, labels and signatures.',
            ],
            'publish' => [
                'label' => 'Publish without approval',
                'hint' => 'Schedule and publish directly, and delete anyone’s post. Without it, their posts wait for approval.',
            ],
            'approve' => [
                'label' => 'Approve posts',
                'hint' => 'Approve posts others send for approval, at their time or another, or send them back with a note. Changing a post’s text needs “Write posts”.',
            ],
        ],
        'repurpose' => [
            'manage' => [
                'label' => 'Manage repurposes',
                'hint' => 'Set up repurposes, which post again later without review.',
            ],
        ],
        'plan' => [
            'manage' => [
                'label' => 'Manage the plan',
                'hint' => 'Add, move and delete plan items, draft the month with AI, set goals, send the plan for review, and assign items and briefs. With “Write copy” or “Work on creatives” too, that work reaches every item.',
            ],
            'copy' => [
                'label' => 'Write copy',
                'hint' => 'Write and send for review the copy of the items they own, and flag event dates. On every item with “Manage the plan”.',
            ],
            'creative' => [
                'label' => 'Work on creatives',
                'hint' => 'Fill in the briefs assigned to them, upload the finished files, send them for review and move their cards on the production board. On every brief with “Manage the plan”.',
            ],
            'approve' => [
                'label' => 'Approve plan work',
                'hint' => 'Approve a plan, copy, a final creative or an event date.',
            ],
        ],
        'comment' => [
            'label' => 'Comment',
            'hint' => 'Write notes on posts and comments on plan items. Everyone in the workspace reads them.',
        ],
        'brand' => [
            'edit' => [
                'label' => 'Edit brand knowledge',
                'hint' => 'The brand profile, knowledge entries, documents, website sources and planning settings the AI writes from.',
            ],
        ],
        'ai' => [
            'use' => [
                'label' => 'Use AI',
                'hint' => 'Write captions, copy and briefs with AI. Uses the company’s AI budget.',
            ],
        ],
        'channels' => [
            'manage' => [
                'label' => 'Manage channels',
                'hint' => 'Connect and reconnect channels, rename them and change their posting times.',
            ],
            'disconnect' => [
                'label' => 'Disconnect channels',
                'hint' => 'Disconnect a channel. This deletes all its posts, sent ones too, and its Insights history.',
            ],
        ],
        'team' => [
            'manage' => [
                'label' => 'Manage members',
                'hint' => 'Invite and remove members and change their role, up to their own access.',
            ],
        ],
        'workspace' => [
            'settings' => [
                'label' => 'Workspace settings',
                'hint' => 'The workspace’s name and logo.',
            ],
        ],
        'api_keys' => [
            'manage' => [
                'label' => 'Manage API keys',
                'hint' => 'Create, use and revoke the workspace’s API keys.',
            ],
        ],
        'webhooks' => [
            'manage' => [
                'label' => 'Manage webhooks',
                'hint' => 'Send post events to other apps.',
            ],
        ],
    ],
    'built_in' => [
        'admin' => 'Runs the workspace: members, channels, settings and every post.',
        'manager' => 'Leads the content: plans and assigns the month, publishes directly, approves posts and plan work, and manages channels.',
        'editor' => 'Writes the copy of the items they own, and posts that wait for approval.',
        'designer' => 'Works on the briefs assigned to them: fills them in, uploads the finished files, moves their cards. No posts.',
        'approver' => 'Approves posts and plan work, or sends them back with a note, and comments. Writes and publishes nothing.',
        'viewer' => 'Sees everything in the workspace, the plan included, and comments. Changes nothing.',
    ],
    'denied' => [
        'ai' => 'Your role in this workspace can’t use AI. :who',
        // What a refused planning action says (PlanAccess::refusal()).
        // :who is denied.who (or who_unnamed): who changes roles.
        'plan' => [
            'view' => 'You’re not a member of this workspace.',
            'manage' => 'Your role can’t change the plan. Someone who manages the plan can. :who',
            'copy' => 'Your role can’t write copy. :who',
            'copy_not_assigned' => 'This item isn’t assigned to you, so you can’t write its copy. Someone who manages the plan can assign it to you.',
            'creative' => 'Your role can’t work on creatives. :who',
            'creative_not_assigned' => 'This brief isn’t assigned to you, so you can’t work on it. Someone who manages the plan can assign it to you.',
            'approve' => 'Your role can’t approve plan work. Someone who approves plan work can.',
            'approve_own' => 'This is your own work, so someone else approves it.',
            'comment' => 'Your role can’t comment. :who',
        ],
        'channels_disconnect' => 'Your role can’t disconnect channels: a disconnect deletes the channel’s posts and its Insights history. The account owner or an Admin can.',
        'approve_own' => 'You wrote this post or sent it for approval, so someone else approves it.',
        // A refused action that has no message of its own (ErrorPages).
        'action' => 'Your role in this workspace doesn’t allow this. :who',
        // Who changes roles: the account owner, by name when known (WhoChangesRoles).
        'who' => ':owner, the account owner, can change your role.',
        'who_unnamed' => 'The account owner can change your role.',
    ],
    // Your own role, in the workspace menu and on Settings › Profile (roles audit UX-1).
    'yours' => [
        'label' => 'Your role',
        'title' => 'Your role in :workspace',
        'ask' => 'Ask :owner, the account owner, to change it.',
        'ask_unnamed' => 'Ask the account owner to change it.',
        'owner' => 'Account owner',
        'owner_line' => 'You can do everything in every workspace, and you decide everyone’s role.',
        'owner_hint' => 'Roles are in Settings › Members › Roles.',
    ],
    // A role in one line when its own sentence isn’t true (a changed built-in role) or there is none: "Writes posts that wait for approval and comments."
    'line' => [
        'nothing' => 'Sees everything in the workspace and changes nothing.',
        'publish' => 'publishes posts directly',
        'write_reviewed' => 'writes posts that wait for approval',
        'approve_posts' => 'approves posts',
        'plan_manage' => 'manages the plan',
        'copy_own' => 'writes the copy of their own items',
        'copy_all' => 'writes the copy of every item',
        'creative_own' => 'works on the briefs assigned to them',
        'creative_all' => 'works on every brief',
        'plan_approve' => 'approves plan work',
        'channels' => 'manages channels',
        'channels_disconnect' => 'manages and disconnects channels',
        'members' => 'manages members',
        'comment' => 'comments',
        'ai' => 'uses AI',
    ],
    'errors' => [
        'owner_only' => 'Only the account owner changes roles.',
        'owner_only_named' => 'Only :owner, the account owner, changes roles.',
        'role_missing' => 'Pick one of your company’s roles.',
        'above_your_access' => 'You can only give a role whose permissions you have yourself.',
        'member_above_your_access' => 'This person has access you don’t have. Ask the owner, or someone with at least their access, to change or remove them.',
        'name_taken' => 'Another role already has this name.',
        'name_reserved' => '“:name” is the name of a built-in role. Pick another name.',
        'needs' => '“:permission” needs “:needs”. Turn on both, or neither.',
        'unknown_permission' => 'One of the permissions doesn’t exist. Reload the page and try again.',
        'too_many' => 'A company can have up to :max custom roles. Delete one you don’t use first.',
        'built_in_name' => 'Built-in roles keep their name and description. Duplicate the role to rename it.',
        'fixed' => 'Admin always has every permission, so a workspace always has someone who can fix access.',
        'built_in_delete' => 'Built-in roles can’t be deleted. Change their switches instead.',
        'move_to_required' => 'People or pending invites have this role. Choose the role they get instead.',
        'move_to_invalid' => 'Choose another of your company’s roles.',
    ],
    'flash' => [
        'created' => '“:name” created. Nobody has it yet.',
        'duplicated' => 'Copied as “:name”. Rename it and change what you need.',
        'updated' => '{0} Role saved.|{1} Role saved. 1 person has the new access now.|[0,*] Role saved. :count people have the new access now.',
        'deleted' => '{0} Role deleted.|{1} Role deleted. 1 person moved to :role.|[0,*] Role deleted. :count people moved to :role.',
        'member_changed' => ':name now has the :role role.',
    ],
    // Added to a copied role's name: "Manager (copy)", "Manager (copy 2)".
    'copy_suffix' => ' (copy)',
    'copy_suffix_numbered' => ' (copy :number)',
    'nav' => 'Roles',
    'badges' => [
        'owner' => 'Owner',
        'fixed' => 'Fixed',
        'built_in' => 'Built-in',
        'custom' => 'Custom',
        'changed' => 'Changed',
    ],
    'members' => [
        'description' => 'People in :workspace and the role each one has here.',
        'count' => '{1} 1 member|[0,*] :count members',
        'breakdown' => ':role :count',
        'what_roles_do' => 'What can each role do?',
        'you' => '(you)',
        'no_role' => 'No role',
        'locked' => [
            'owner' => 'The account owner can do everything.',
            'self' => 'You can’t change your own role.',
            'above' => 'They have access you don’t, so you can’t change or remove them.',
        ],
        'remove' => 'Remove from workspace',
        'invite_pending' => 'Invite pending · joins as :role',
        'menu' => [
            'label' => 'Role of :name',
            'above' => 'Above your access: it has permissions you don’t.',
            'above_short' => 'Above your access',
            'compare' => 'Compare roles',
        ],
        'why_locked' => 'Why you can’t change this',
    ],
    'change' => [
        'title' => 'Change :name’s role to :role?',
        'description' => ':from → :to, in :workspace only. Other workspaces keep their own role.',
        'can_now' => 'Can now',
        'can_no_longer' => 'Can no longer',
        'nothing' => 'Nothing',
        'approval_warning' => 'From now on their posts wait for approval. Posts already scheduled stay scheduled.',
        'api_keys' => 'Their API keys for this workspace stop working.',
        'submit' => 'Change role',
    ],
    'invite' => [
        'role' => 'Role',
        'compare' => 'Compare roles',
        'load_failed' => 'Couldn’t load the roles. Close this and try again.',
    ],
    'list' => [
        'title' => 'Roles',
        'description' => 'The roles of :company and what each can do, in every workspace.',
        'description_no_company' => 'What each role can do, in every workspace.',
        'compare' => 'Compare roles',
        'create' => 'Create role',
        'owner_note' => 'Only :owner, the account owner, changes roles. You can give members any role whose permissions you have.',
        'owner_description' => 'Everything, plus roles, company AI and workspaces. One per company.',
        'permission_count' => ':count of :total',
        'no_one' => 'No one',
        'more_people' => '+:count',
        'more_people_label' => '{1} and 1 more person|[0,*] and :count more people',
        'edit' => 'Edit',
        'view' => 'View',
        'agents_note' => 'Agents (API keys and MCP) act with their person’s role, and their posts always wait for approval.',
        'workspace_scope' => 'People shown are in :workspace only.',
    ],
    'editor' => [
        'duplicate' => 'Duplicate',
        'delete' => 'Delete',
        'name' => 'Name',
        'description' => 'Description',
        'group_count' => ':count of :total',
        'needs' => 'Needs “:permissions”',
        'also_on' => 'Also turned on: :permissions. “:permission” needs it.|Also turned on: :permissions. “:permission” needs them.',
        'also_off' => 'Also turned off: :permissions. It needs “:permission”.|Also turned off: :permissions. They need “:permission”.',
        'owner_only' => [
            'title' => 'Owner only',
            'hint' => 'No role can have these',
            'roles' => ['label' => 'Roles', 'hint' => 'Create, change and delete roles.'],
            'company_ai' => ['label' => 'Company AI', 'hint' => 'AI providers, keys and the budget, and the usage log.'],
            'workspaces' => ['label' => 'Workspaces', 'hint' => 'Create and delete workspaces.'],
        ],
        'summary' => [
            'title' => 'In short',
            'can_label' => 'Can',
            'cannot_label' => 'Can’t',
            'see' => 'See everything in the workspace, the plan included',
            'publish' => 'Publish posts directly',
            'write_reviewed' => 'Write posts, which wait for approval',
            'write' => 'Write posts',
            'approve_posts' => 'Approve posts',
            'plan_manage' => 'Manage the plan: add, move and assign items',
            'plan_copy' => 'Write the copy of their own items',
            'plan_copy_all' => 'Write the copy of every item',
            'plan_creative' => 'Work on the briefs assigned to them',
            'plan_creative_all' => 'Work on every brief',
            'plan_approve' => 'Approve plan work',
            'comment' => 'Comment on posts and plan items',
            'ai' => 'Use AI',
            'channels' => 'Manage channels',
            'channels_disconnect' => 'Disconnect channels',
            'members' => 'Manage members',
        ],
        'people' => [
            'title' => 'Who has it',
            'empty' => 'No one yet. Give it to someone on the Members page.',
            'empty_read_only' => 'No one yet.',
            'count' => '{0} No one|{1} 1 person|[0,*] :count people',
        ],
        'reset' => [
            'title' => 'Built-in role',
            'changed' => 'You changed this role. Its name stays; its switches can go back to how Social HQ sets them.',
            'default' => 'As Social HQ sets it. Change any switch; you can always go back.',
            'changed_read_only' => ':owner, the account owner, changed this role from how Social HQ sets it.',
            'default_read_only' => 'As Social HQ sets it.',
            'action' => 'Reset to default',
        ],
        'unsaved' => '{0} Unsaved changes|{1} Unsaved changes · applies to 1 person at once|[0,*] Unsaved changes · applies to :count people at once',
        'discard' => 'Discard',
        'save' => 'Save role',
        'leave' => 'Your changes to :role aren’t saved. If you leave now, they’re lost.',
        'hint_about' => 'What “:permission” does',
    ],
    'create' => [
        'title' => 'Create role',
        'description' => 'Start from a role close to what you need, then change its switches.',
        'name_placeholder' => 'e.g. Video producer',
        'name_hint' => 'Up to :max characters, and not the name of another role.',
        'start_from' => 'Start from',
        'nothing' => 'Nothing',
        'permission_count' => ':count of :total permissions',
        'submit' => 'Create and edit',
    ],
    'delete' => [
        'title' => 'Delete “:name”?',
        'people' => '{1} 1 person has this role. Choose the role they get instead. Pending invites with it move too.|[0,*] :count people have this role. Choose the role they get instead. Pending invites with it move too.',
        'invites' => '{1} 1 pending invite joins with this role. Choose the role it gets instead.|[0,*] :count pending invites join with this role. Choose the role they get instead.',
        'nobody' => 'No one has this role. It goes at once.',
        'move_to' => 'Move them to',
        'submit' => 'Delete role',
    ],
    'compare' => [
        'title' => 'Compare roles',
        'description' => 'Every permission, every role. Pick a role’s name to open it.',
        'permission' => 'Permission',
        'people' => '{0} No one|{1} 1 person|[0,*] :count people',
        'yes' => 'Yes',
        'no' => 'No',
        'owner_only' => 'Owner only',
    ],
    'access_requests' => [
        'role' => 'Role',
        'role_hint' => 'What they can do in the workspaces you pick.',
        'not_everywhere' => 'You can’t give this role in every workspace you picked.',
    ],
];
