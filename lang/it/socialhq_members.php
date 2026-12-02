<?php

declare(strict_types=1);

// Social HQ copy, English only: bin/socialhq-sync-lang copies it to the other locales.
// Settings › Members and the invite page (roles audit 2026-12-01).

return [
    'invite' => [
        'open' => 'Invite member',
        'title' => 'Invite to :workspace',
        'description' => 'They get an email and join :workspace with the role you pick.',
        'submit' => 'Send invite',
        'compare' => 'Compare roles',
        'compare_hint' => 'Opens in a new tab, so what you typed stays here.',
    ],
    'invites' => [
        'expires' => 'Link works until :date',
        'expired' => 'Expired',
        'expired_line' => 'The link expired on :date. Resend it to give them :days more days.',
        'resend' => 'Resend',
        'resend_label' => 'Resend the invite to :email',
        'resent' => 'Invite sent again to :email. The new link works for :days days.',
        'above' => 'It joins with access you don’t have, so only someone with that access can change, resend or cancel it.',
        // The page an invite link opens (auth/AcceptInvite.vue).
        'link' => [
            'expired_title' => 'This invite has expired',
            'expired_description' => 'Invites to :workspace work for :days days. Ask :name to send it again.',
            'expired_description_anonymous' => 'Invites to :workspace work for :days days. Ask the person who invited you to send it again.',
            'unknown_title' => 'This invite link doesn’t work',
            'unknown_description' => 'It was cancelled, or a newer invite replaced it. Open the latest invite email, or ask the person who invited you to send it again.',
            'expired_flash' => 'This invite has expired. Ask the person who invited you to send it again.',
        ],
    ],
    'add' => [
        'open' => 'Add from your team',
        'title' => 'Add to :workspace',
        'description' => 'Pick someone already on your team. They join :workspace at once with the role you pick, and get a notice.',
        'person' => 'Person',
        'role' => 'Role in :workspace',
        'nobody' => 'Everyone on your team is already in :workspace. To bring in someone new, invite them.',
        'submit' => 'Add to workspace',
        'added' => ':name joined with the :role role.',
        'already_here' => ':name is already in this workspace.',
        'not_a_teammate' => 'Pick someone from your team.',
        'pick_person' => 'Pick the person to add.',
    ],
    'work' => [
        'title' => 'Their work in :workspace',
        'items' => '{1} Owns 1 plan item|[0,*] Owns :count plan items',
        'briefs' => '{1} Has 1 brief assigned|[0,*] Has :count briefs assigned',
        'requested' => '{1} Sent 1 post that waits for approval|[0,*] Sent :count posts that wait for approval',
        'approvals' => '{1} Can approve 1 post that waits for approval|[0,*] Can approve :count posts that wait for approval',
        'none' => 'No plan items, briefs or posts waiting on them here.',
        'stays' => 'This work stays assigned to them. Reassign it on the plan or the production board.',
        'more' => '{1} and 1 more|[0,*] and :count more',
        'plan' => 'Open the plan',
        'board' => 'Open the production board',
        'loading' => 'Checking their work…',
        'failed' => 'Couldn’t check their work. You can still go ahead.',
    ],
    'api_keys' => [
        'paused' => '{1} Their API key for :workspace stops working while their role can’t manage API keys. It works again if the role gets that back.|[0,*] Their :count API keys for :workspace stop working while their role can’t manage API keys. They work again if the role gets that back.',
        'resumed' => '{1} Their API key for :workspace works again.|[0,*] Their :count API keys for :workspace work again.',
        'removed' => '{1} Their API key for :workspace stops working for good.|[0,*] Their :count API keys for :workspace stop working for good.',
        'role_paused' => '{1} 1 API key stops working while this role can’t manage API keys. It works again if you switch it back on.|[0,*] :count API keys stop working while this role can’t manage API keys. They work again if you switch it back on.',
    ],
    'remove' => [
        'title' => 'Remove :name from :workspace?',
        'other_workspaces' => 'They can’t open :workspace any more. Their other workspaces stay as they are.',
        'last_workspace' => ':workspace is their only workspace, so their account is deleted too. To bring them back, invite them again.',
        'submit' => 'Remove :name',
        'last_workspace_admin_only' => ':workspace is their only workspace, so removing them deletes their account. Only the account owner or an Admin can do that.',
        'deletes_account_admin_only' => ':workspace is :name’s only workspace, so removing them deletes their account. Only the account owner or an Admin can do that.',
    ],
    'delete_role' => [
        'people' => '{1} 1 person has this role|[0,*] :count people have this role',
        'workspaces' => '{1} in 1 workspace.|[0,*] in :count workspaces.',
        'invites' => '{1} 1 pending invite joins with it.|[0,*] :count pending invites join with it.',
        'choose' => 'Choose the role they get instead. Pending invites with it move too.',
        'move_to' => 'Move them to',
        'their_work' => 'Their work',
    ],
    'upgrade' => [
        'title' => 'Who got which role in the upgrade',
        'description' => 'When roles arrived, each person got the role closest to what they could do before. Members who weren’t admins mostly became Editor. Check that each role fits their work.',
        'invite' => 'invite',
        'in' => ':role in :workspace',
        'more' => '{1} And 1 more.|[0,*] And :count more.',
        'review' => 'Compare roles',
        'dismiss' => 'Got it',
    ],
    'access_requests' => [
        'pick_workspace' => 'Pick at least one workspace.',
        'blocked_in' => 'You can’t give this role in :workspaces.',
    ],
];
