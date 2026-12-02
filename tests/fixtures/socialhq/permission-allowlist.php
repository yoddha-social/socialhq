<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Routes and MCP tools that need no switch (roles audit 2026-12-01, R-6)
|--------------------------------------------------------------------------
|
| Each with why, starting with who it is for:
|
| - member:   any member of the workspace (seeing it comes with membership);
| - self:     the signed-in person's own things, whatever their role;
| - owner:    the account owner only, never a role (roles, company AI, billing,
|             creating and deleting workspaces);
| - platform: platform admins only (404 for anyone else);
| - company:  signing up and the company's approval pages, before a workspace;
| - guest:    pages for someone with no login (an invite, a connect link);
| - connect:  the steps of connecting a channel, which re-check "Manage
|             channels" when the connection is saved;
| - agent:    an MCP tool no agent is given (HiddenTools), whatever its role.
|
| Everything else is in permission-table.php. PermissionInventoryTest fails
| on a route or tool in neither.
|
*/

return [

    // Signing up, the company's approval, and the waiting pages.
    'socialhq.company.requested' => 'guest: the page after asking for a company on the register form, before any login',
    'socialhq.access.pending' => 'company: the waiting page of someone who signed up and has no workspace yet',
    'socialhq.company.waiting' => 'company: the owner of a company waiting for approval sees its status',
    'socialhq.company.update' => 'company: the owner renames their own waiting company (404 for anyone else)',
    'socialhq.company.ask-again' => 'company: the owner of a declined company asks again (404 without one)',
    'socialhq.company.paused' => 'company: everyone in a paused company sees whom to contact',
    'socialhq.company.start' => 'company: someone with no workspace asks for a company',
    'socialhq.company.store' => 'company: asking for a company (CompanyAccess::mayAskForCompany)',
    'socialhq.access-requests.decline' => 'owner: only the account owner declines a sign-up (AccessRequests::canDecline)',
    'socialhq.platform.companies.index' => 'platform: platform admins decide companies (404 for others)',
    'socialhq.platform.companies.approve' => 'platform: platform admins decide companies (404 for others)',
    'socialhq.platform.companies.decline' => 'platform: platform admins decide companies (404 for others)',
    'socialhq.platform.companies.suspend' => 'platform: platform admins pause companies (404 for others)',
    'socialhq.platform.companies.restore' => 'platform: platform admins restore companies (404 for others)',
    'socialhq.platform.companies.platform-ai' => 'platform: platform admins let a company use Social HQ\'s AI keys (404 for others)',
    'socialhq.platform.ai-usage.index' => 'platform: every company\'s AI usage, for platform admins (404 for others)',
    'socialhq.platform.ai-usage.day' => 'platform: one day of every company\'s AI usage, for platform admins (404 for others)',

    // A connect link, opened by a network account's owner who has no login.
    'socialhq.connect-invite.show' => 'guest: the connect link\'s page, for someone with no login (ActAsConnectInviter checks the link)',
    'socialhq.connect-invite.retry' => 'guest: the connect link\'s "Try again"',
    'socialhq.connect-invite.landing' => 'guest: opening a connect link',
    'socialhq.connect-invite.start' => 'guest: starting a connect link, which runs as its sender, whose "Manage channels" TryPost checks',

    // The workspace's own pages that every member reads.
    'app.home' => 'member: redirects to the calendar',
    'app.posts.index' => 'member: the publish list; opening the composer from it (?compose=1) is the app.posts.index@compose row',
    'app.calendar' => 'member: the calendar; opening the composer from it is the app.calendar@compose row',
    'app.channels.publish' => 'member: a channel\'s posts; opening the composer from it is the @compose row',
    'app.channels.calendar' => 'member: a channel\'s calendar; opening the composer from it is the @compose row',
    'app.channels.grid' => 'member: a channel\'s profile grid, read only',
    'app.channels.insights' => 'member: a channel\'s Insights (seeing insights comes with membership)',
    'app.channels.insights.download' => 'member: a channel\'s Insights as a file',
    'app.insights' => 'member: the workspace\'s Insights',
    'app.insights.download' => 'member: the workspace\'s Insights as a file',
    'app.insights.publications.details' => 'member: one post\'s numbers in Insights',
    'app.posts.edit' => 'member: opens the composer for whoever may change the post, else its details window (PostController::edit)',
    'app.posts.group.show' => 'member: the posts made together with one, read only',
    'app.posts.notes.index' => 'member: reading a post\'s notes; writing one is "Comment"',
    'app.posts.link-preview' => 'member: the link card of a post, which the read-only details window shows too (PreviewTextPost)',
    'app.create.ideas.index' => 'member: every member reads the ideas board (roles audit BE-11, IdeasReadingTest); changing it is "Write posts"',
    'app.create.ideas.show' => 'member: reading an idea (BE-11)',
    'app.create.ideas.create' => 'member: the "new idea" address, which shows the board to someone who can\'t write (BE-11)',
    'app.favicon' => 'member: a domain\'s public favicon, cached, for the feeds page; it holds no workspace data',
    'app.workspaces.index' => 'member: the workspaces the person belongs to',
    'app.workspaces.switch' => 'member: switching to a workspace the person belongs to',
    'socialhq.inbox' => 'member: "Waiting for you" lists what each person\'s own role may act on (WaitingForYou)',
    'socialhq.brand.index' => 'member: brand knowledge is read by every member; changing it is "Edit brand knowledge"',
    'socialhq.brand.documents.show' => 'member: downloading a brand document',
    'socialhq.brand.documents.preview' => 'member: previewing a brand document',
    'socialhq.brand.documents.view' => 'member: a brand PDF in the browser\'s viewer',
    'socialhq.brand.search' => 'member: "Check what the AI reads" searches brand knowledge, read only',
    'socialhq.brand.keywords.for-post' => 'member: the SEO keywords a post would get, read only',
    'socialhq.brand.look.logo.show' => 'member: the brand\'s logo',
    'socialhq.brand.calendars.rows' => 'member: the rows of an imported old calendar, read only (CalendarImportController::rows, edit: false)',
    'socialhq.plan.show' => 'member: every member reads the plan (PlanWork::View)',
    'socialhq.plan.items.show' => 'member: every member reads a plan item',
    'socialhq.plan.items.brief.files.show' => 'member: every member sees a brief\'s files',
    'socialhq.plan.events.index' => 'member: every member reads the events',
    'socialhq.plan.production' => 'member: every member reads the production board',

    // The signed-in person's own things.
    'app.mcp.index' => 'self: the person\'s own assistant connections in this workspace',
    'app.mcp.disconnect' => 'self: disconnecting the person\'s own assistant (RevokeMcpOAuthGrants::forUserClient)',
    'socialhq.ai-graphics.show' => 'self: the status of a graphic the person generated (scoped to them, 404 otherwise)',
    'socialhq.ai-graphics.image' => 'self: a graphic the person generated (scoped to them, 404 otherwise)',
    'socialhq.notices.index' => 'self: the person\'s own notifications',
    'socialhq.notices.read' => 'self: marking the person\'s own notifications read',
    'socialhq.notices.preferences.show' => 'self: the person\'s own notification switches',
    'socialhq.notices.preferences.update' => 'self: the person\'s own notification switches',
    'app.invites.show' => 'guest: the invite\'s page, found by its token',
    'app.invites.accept' => 'self: accepting an invite sent to the person\'s email',
    'app.invites.decline' => 'self: declining an invite sent to the person\'s email',
    'app.subscribe' => 'self: TryPost\'s subscription page (self-hosted: nothing to buy)',
    'app.welcome' => 'self: the person\'s onboarding',
    'app.welcome.persona' => 'self: the person\'s onboarding',
    'app.welcome.persona.store' => 'self: the person\'s onboarding answers',
    'app.welcome.goals' => 'self: the person\'s onboarding',
    'app.welcome.goals.store' => 'self: the person\'s onboarding answers',
    'app.welcome.software' => 'self: the person\'s onboarding',
    'app.welcome.software.store' => 'self: the person\'s onboarding answers',
    'app.welcome.plan' => 'self: the person\'s onboarding',
    'app.welcome.plan.store' => 'self: the person\'s onboarding (TryPost\'s plan pick)',
    'app.welcome.mcp' => 'self: the person\'s onboarding',
    'app.welcome.mcp.connect-click' => 'self: the person\'s onboarding',
    'app.welcome.mcp.skip' => 'self: the person\'s onboarding',
    'app.welcome.subscription-required' => 'self: TryPost\'s page for an account without a subscription',
    'app.referral-source.store' => 'self: where the person heard of the app',
    'app.changelog.views.store' => 'self: the person opened a "What\'s New" entry (off in Social HQ, 404)',
    'app.changelog.reaction.update' => 'self: the person\'s reaction to a "What\'s New" entry (off in Social HQ, 404)',
    'app.billing.processing' => 'self: TryPost\'s page after a checkout',
    'app.profile.edit' => 'self: the person\'s profile',
    'app.profile.update' => 'self: the person\'s profile',
    'app.profile.upload-photo' => 'self: the person\'s photo',
    'app.profile.delete-photo' => 'self: the person\'s photo',
    'app.profile.language' => 'self: the person\'s language',
    'app.profile.destroy' => 'self: deleting the person\'s own login',
    'app.profile.password.update' => 'self: the person\'s password',
    'app.profile.sessions.destroy-others' => 'self: the person\'s other sessions',
    'app.profile.connected-accounts.connect' => 'self: Google or GitHub sign-in for the person',
    'app.profile.connected-accounts.destroy' => 'self: Google or GitHub sign-in for the person',
    'app.settings.preferences' => 'self: the person\'s preferences',
    'app.settings.preferences.update' => 'self: the person\'s preferences',
    'app.notifications.preferences' => 'self: the person\'s email switches',
    'app.notifications.preferences.update' => 'self: the person\'s email switches',

    // The account owner's, never a role's.
    'app.workspaces.create' => 'owner: only an approved company\'s owner creates workspaces (WorkspacePolicy::create)',
    'app.workspaces.store' => 'owner: only an approved company\'s owner creates workspaces',
    'app.workspaces.creation-check.store' => 'owner: only an approved company\'s owner creates workspaces',
    'app.workspaces.destroy' => 'owner: deleting a workspace is the owner\'s (WorkspacePolicy::delete)',
    'app.billing.index' => 'owner: billing is the owner\'s (isAccountOwner)',
    'app.billing.portal' => 'owner: billing is the owner\'s',
    'app.billing.change-plan' => 'owner: billing is the owner\'s (ChangePlanRequest)',
    'app.billing.checkout' => 'owner: billing; a self-hosted install redirects to the calendar',
    'socialhq.members.upgrade-roles.destroy' => 'owner: dismissing the "review roles after the upgrade" banner (UpgradeRoles::dismiss)',
    'socialhq.roles.store' => 'owner: what roles grant is the owner\'s (RoleAccess::mayManage)',
    'socialhq.roles.update' => 'owner: what roles grant is the owner\'s',
    'socialhq.roles.duplicate' => 'owner: what roles grant is the owner\'s',
    'socialhq.roles.destroy' => 'owner: what roles grant is the owner\'s',
    'socialhq.roles.work' => 'owner: who holds a role in every workspace, for the owner deleting it (RoleAccess::mayManage)',
    'socialhq.ai-settings.show' => 'owner: the company\'s AI is the owner\'s (CompanyAiAccess)',
    'socialhq.ai-settings.providers.store' => 'owner: the company\'s AI keys',
    'socialhq.ai-settings.providers.update' => 'owner: the company\'s AI keys',
    'socialhq.ai-settings.providers.settings' => 'owner: the company\'s AI keys',
    'socialhq.ai-settings.providers.destroy' => 'owner: the company\'s AI keys',
    'socialhq.ai-settings.providers.test' => 'owner: the company\'s AI keys',
    'socialhq.ai-settings.providers.move' => 'owner: the company\'s AI keys',
    'socialhq.ai-settings.budget.update' => 'owner: the company\'s AI budget',
    'socialhq.ai-usage.show' => 'owner: the company\'s AI usage log',
    'socialhq.ai-usage.day' => 'owner: one day of the company\'s AI usage log',

    // Connecting a channel: the start routes are "Manage channels" rows; these
    // carry the flow the start stored, and saving re-checks manageAccounts.
    'app.social.connect.show' => 'connect: the accounts the network offered, for the flow this person started',
    'app.social.connect.finish' => 'connect: saving the picked accounts re-checks "Manage channels" (FinishSocialConnectionRequest)',
    'app.social.linkedin.callback' => 'connect: the network\'s redirect back, for the flow this person started',
    'app.social.x.callback' => 'connect: the network\'s redirect back, for the flow this person started',
    'app.social.tiktok.callback' => 'connect: the network\'s redirect back, for the flow this person started',
    'app.social.youtube.callback' => 'connect: the network\'s redirect back, for the flow this person started',
    'app.social.facebook.callback' => 'connect: the network\'s redirect back, for the flow this person started',
    'app.social.instagram.callback' => 'connect: the network\'s redirect back, for the flow this person started',
    'app.social.instagram-facebook.callback' => 'connect: the network\'s redirect back, for the flow this person started',
    'app.social.threads.callback' => 'connect: the network\'s redirect back, for the flow this person started',
    'app.social.pinterest.callback' => 'connect: the network\'s redirect back, for the flow this person started',
    'app.social.mastodon.callback' => 'connect: the network\'s redirect back, for the flow this person started',
    'app.social.discord.callback' => 'connect: the network\'s redirect back, for the flow this person started',
    'app.social.google-business.callback' => 'connect: the network\'s redirect back, for the flow this person started',

    // The REST API's file upload: the signed address api.uploads.create gives out ("Write posts").
    'api.uploads.store' => 'guest: a signed, single-use upload address that api.uploads.create ("Write posts") handed out',

    // The assistant: reading the workspace comes with membership.
    'mcp:list-posts-tool' => 'member: reading posts (a pending request only for its requester or an approver)',
    'mcp:get-post-tool' => 'member: reading a post',
    'mcp:preview-post-tool' => 'member: reading a post as the network would show it',
    'mcp:get-post-metrics-tool' => 'member: a published post\'s numbers',
    'mcp:list-post-notes-tool' => 'member: reading a post\'s notes; writing one is "Comment"',
    'mcp:get-analytics-report-tool' => 'member: the workspace\'s Insights',
    'mcp:get-analytics-publication-tool' => 'member: one post\'s numbers in Insights',
    'mcp:get-channel-insights-tool' => 'member: a channel\'s Insights',
    'mcp:list-channel-publications-tool' => 'member: a channel\'s posts in Insights',
    'mcp:list-ideas-tool' => 'member: every member reads the ideas board (BE-11)',
    'mcp:get-idea-tool' => 'member: reading an idea (BE-11)',
    'mcp:list-idea-stages-tool' => 'member: the ideas board\'s columns (BE-11)',
    'mcp:get-workspace-tool' => 'member: the workspace and whether the caller\'s posts need approval',
    'mcp:get-content-plan-tool' => 'member: every member reads the plan',
    'mcp:list-plan-events-tool' => 'member: every member reads the events',
    'mcp:get-plan-item-tool' => 'member: every member reads a plan item',
    'mcp:get-brand-knowledge-tool' => 'member: every member reads brand knowledge',

    // Never given to an agent: the server leaves them out of its tools
    // (HiddenTools) while agents may not manage API keys and webhooks.
    'mcp:list-webhooks-tool' => 'agent: hidden from every agent (HiddenTools, AdminSettings); McpAgentLimitsTest',
    'mcp:get-webhook-tool' => 'agent: hidden from every agent (HiddenTools, AdminSettings)',
    'mcp:create-webhook-tool' => 'agent: hidden from every agent (HiddenTools, AdminSettings)',
    'mcp:update-webhook-tool' => 'agent: hidden from every agent (HiddenTools, AdminSettings)',
    'mcp:delete-webhook-tool' => 'agent: hidden from every agent (HiddenTools, AdminSettings)',
    'mcp:send-webhook-test-tool' => 'agent: hidden from every agent (HiddenTools, AdminSettings)',
    'mcp:rotate-webhook-secret-tool' => 'agent: hidden from every agent (HiddenTools, AdminSettings)',
    'mcp:list-webhook-logs-tool' => 'agent: hidden from every agent (HiddenTools, AdminSettings)',
    'mcp:replay-webhook-log-tool' => 'agent: hidden from every agent (HiddenTools, AdminSettings)',
    'mcp:list-api-keys-tool' => 'agent: hidden from every agent (HiddenTools, AdminSettings)',
    'mcp:create-api-key-tool' => 'agent: hidden from every agent (HiddenTools, AdminSettings)',
    'mcp:delete-api-key-tool' => 'agent: hidden from every agent (HiddenTools, AdminSettings)',
];
