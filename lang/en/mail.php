<?php

declare(strict_types=1);

return [

    'layout' => [
        'tagline' => 'Sent by the :brand team',
        'manage_notifications' => 'Manage notifications',
    ],

    'account_disconnected' => [
        'subject' => 'Your :platform account in :workspace needs to be reconnected',
        'title' => 'Your :platform account needs to be reconnected',
        'preview' => 'Please reconnect your :platform account in :workspace to continue scheduling posts.',
        'heading' => 'Account Disconnected',
        'intro' => 'The following account was disconnected from the :workspace workspace.',
        'reasons_title' => 'This may have happened because:',
        'reason_expired' => 'Your access token expired',
        'reason_revoked' => 'You revoked access to Social HQ',
        'reason_error' => 'There was an authentication error',
        'reconnect_cta' => 'Please reconnect your account to continue scheduling and publishing posts.',
        'button' => 'Reconnect Account',
    ],

    'email_verification' => [
        'subject' => 'Verify your email address',
        'preview' => 'Please verify your email address.',
        'greeting' => 'Hi :name,',
        'body' => 'Please confirm your email address by clicking the button below:',
        'button' => 'Verify Email Address',
        'ignore' => 'If you did not create an account, you can safely ignore this email.',
    ],

    'password_reset' => [
        'subject' => 'Reset your password',
        'preview' => 'Reset your password.',
        'greeting' => 'Hi :name,',
        'body' => 'We received a request to reset your password. Click the button below to create a new password:',
        'button' => 'Reset Password',
        'expiry' => 'This link expires in 60 minutes. If you did not request a password reset, you can safely ignore this email.',
    ],

    'post_at_risk' => [
        'subject' => '{1} :count post is at risk in :workspace|[0,*] :count posts are at risk in :workspace',
        'title' => 'Posts May Fail to Publish',
        'heading' => 'Posts May Fail to Publish',
        'intro' => 'The following social accounts in your :workspace workspace need to be reconnected before these scheduled posts can publish:',
        'posts_label' => '{1} :count post scheduled: :times (:timezone)|[0,*] :count posts scheduled: :times (:timezone)',
        'reconnect_cta' => 'Please reconnect these accounts now to avoid missing your scheduled posts.',
        'button' => 'Reconnect Accounts',
    ],

    'post_note_added' => [
        'subject' => ':author added a note to a post',
        'title' => 'New note from :author',
        'heading' => 'New note on a post',
        'body' => ':author added a note to a post in the :workspace workspace.',
        'post_title' => 'Post',
        'post_without_text' => 'This post has no text yet.',
        'button' => 'View note',
    ],
    'post_approval_requested' => [
        'subject' => ':name asked you to approve a post',
        'title' => 'A post needs your approval',
        'preview' => ':name asked for approval in :workspace.',
        'heading' => 'A post needs your approval',
        'body' => ':name (:email) asked for approval in the :workspace workspace.',
        'channel' => 'Channel',
        'requested_time' => 'Requested time',
        'next_queue_slot' => 'Next queue slot',
        'as_soon_as_approved' => 'As soon as it\'s approved',
        'post_without_text' => 'This post has no text yet.',
        'button' => 'View posts awaiting approval',
    ],

    'post_approved' => [
        'subject' => ':name approved your post',
        'title' => 'Your post was approved',
        'preview' => ':name approved your post in :workspace.',
        'heading' => 'Your post was approved',
        'body' => ':name approved your post in the :workspace workspace.',
        'channel' => 'Channel',
        'goes_out' => 'It will go out',
        'channel_time' => ':channel: :time',
        'publishing_now' => 'Publishing now',
        'button' => 'View in queue',
    ],

    'post_rejected' => [
        'subject' => ':name did not approve your post',
        'title' => 'Your post was not approved',
        'preview' => ':name moved your post back to drafts.',
        'heading' => 'Your post was not approved',
        'body' => ':name moved your post in the :workspace workspace back to drafts.',
        'channel' => 'Channel',
        'reason' => 'Reason',
        'button' => 'View in drafts',
    ],

    'post_preview' => [
        'no_text' => 'Post without text',
        'error' => 'What went wrong',
    ],

    'post_publish_failed' => [
        'subject' => 'Your post failed to publish in :workspace',
        'title' => 'Your post failed to publish',
        'preview' => 'Your post failed to publish',
        'heading' => 'Your post failed to publish',
        'body' => 'We could not publish your post in :workspace.',
        'button' => 'View Post',
    ],

    'post_published' => [
        'subject' => 'Your post was published in :workspace',
        'title' => 'Your post was published',
        'preview' => 'Your post has been published successfully.',
        'heading' => 'Your post was published',
        'body' => 'Your post in the :workspace workspace has been published successfully.',
        'button' => 'View on social network',
        'open_in_app' => 'Open in Social HQ',
    ],

    'webhook_paused' => [
        'subject' => 'Webhook paused: :endpoint',
        'title' => 'Webhook paused after repeated failures',
        'preview' => 'We paused a webhook after 5 consecutive delivery failures.',
        'heading' => 'Webhook paused after repeated failures',
        'body' => 'We paused a webhook after 5 consecutive delivery failures.',
        'next_steps' => 'Review the endpoint and re-enable it from the webhook details page.',
        'button' => 'View webhook',
    ],

    'workspace_connections_disconnected' => [
        'subject' => '{1} :count account needs to be reconnected in :workspace|[0,*] :count accounts need to be reconnected in :workspace',
        'title' => 'Accounts need reconnection',
        'heading' => 'Accounts need reconnection',
        'intro' => 'The following social accounts in your <strong>:workspace</strong> workspace have been disconnected and need to be reconnected:',
        'reasons_title' => 'This may have happened because:',
        'reason_expired' => 'Access tokens expired',
        'reason_revoked' => 'You revoked access to Social HQ on the platform',
        'reason_changed' => 'The platform changed their authentication requirements',
        'reconnect_cta' => 'Please reconnect these accounts to continue scheduling and publishing posts.',
        'button' => 'Reconnect accounts',
    ],

    'workspace_invite' => [
        'subject' => 'You\'ve been invited to join :workspace',
        'title' => 'You\'ve been invited to join :workspace',
        'preview' => 'You\'ve been invited to join :workspace',
        'heading' => 'You\'ve been invited!',
        'intro' => 'You\'ve been invited to collaborate on the <strong>:workspace</strong> workspace.',
        'intro_from' => '<strong>:inviter</strong> invited you to collaborate on the <strong>:workspace</strong> workspace.',
        'role' => 'You\'ve been invited as <strong>:role</strong>.',
        'roles' => ['admin' => 'Admin', 'member' => 'Member', 'needs_approval' => 'Member (posts need approval)'],
        'button' => 'Accept Invite',
        'expiry' => 'This invite expires in 14 days.',
    ],

    'socialhq_access_requested' => [
        'subject' => ':name wants to join :app',
        'title' => 'New access request',
        'preview' => ':name signed up and is waiting for access.',
        'heading' => 'Someone is waiting for access',
        'body' => ':name (:email) signed up with a company email. Let them into a workspace, or decline.',
        'button' => 'Review the request',
        'note' => 'Only the account owner and the people who manage members get this email.',
    ],

    'socialhq_access_approved' => [
        'subject' => "You're in: :app is ready",
        'title' => 'Access approved',
        'preview' => 'You’ve been let into :app.',
        'heading' => "You're in",
        'body' => 'You were added to: :workspaces.',
        'button' => 'Open :app',
    ],

    'socialhq_company_requested' => [
        'subject' => ':company wants to start on :app',
        'title' => 'New company request',
        'preview' => ':company is waiting for a platform admin.',
        'heading' => 'A company is waiting for approval',
        'body' => ':name (:email) asked to start :company and confirmed their email. Approve the company, or decline it with a note.',
        'button' => 'Review the request',
        'note' => 'Only platform admins get this email.',
    ],

    'socialhq_company_approved' => [
        'subject' => ':company is approved on :app',
        'title' => 'Company approved',
        'preview' => 'You can now create workspaces for :company.',
        'heading' => ':company is approved',
        'body' => 'Create a workspace for each brand, then invite your team.',
        'button' => 'Create a workspace',
    ],

    'socialhq_company_declined' => [
        'subject' => ':company wasn\'t approved on :app',
        'title' => 'Company not approved',
        'preview' => 'A platform admin declined :company.',
        'heading' => ':company wasn\'t approved',
        'body' => 'A platform admin declined your request to start :company.',
        'note' => 'Their note: :note',
        'button' => 'See your request',
        'ask_again' => '{1} You can ask again after an hour.|[0,*] You can ask again after :hours hours.',
    ],

    'socialhq_account_exists' => [
        'subject' => 'You already have a :app account',
        'title' => 'You already have an account',
        'preview' => 'Someone tried to create a :app account with your email address.',
        'heading' => 'You already have a :app account',
        'greeting' => 'Hi :name,',
        'body' => 'Someone just tried to create a :app account with this email address (:email). You already have one, so nothing new was created.',
        'forgot' => 'If you forgot your password, set a new one with this link. It works for 60 minutes.',
        'button' => 'Reset your password',
        'log_in' => 'Remember your password?',
        'log_in_link' => 'Log in',
        'not_you' => 'If it wasn\'t you, ignore this email: your account hasn\'t changed.',
    ],

];
