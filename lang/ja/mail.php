<?php

declare(strict_types=1);

return [

    'layout' => [
        'tagline' => ':brandチームより送信',
        'manage_notifications' => '通知設定',
    ],

    'account_disconnected' => [
        'subject' => ':workspace の :platform アカウントの再接続が必要です',
        'title' => ':platform アカウントの再接続が必要です',
        'preview' => ':workspace の :platform アカウントを再接続すると、投稿の予約を続けられます。',
        'heading' => 'アカウントが切断されました',
        'intro' => '以下のアカウントがワークスペース :workspace から切断されました。',
        'reasons_title' => '考えられる原因:',
        'reason_expired' => 'アクセストークンの有効期限が切れた',
        'reason_revoked' => 'Social HQ のアクセス権を取り消した',
        'reason_error' => '認証エラーが発生した',
        'reconnect_cta' => 'アカウントを再接続すると、投稿の予約と公開を続けられます。',
        'button' => 'アカウントを再接続',
    ],

    'email_verification' => [
        'subject' => 'メールアドレスを確認してください',
        'preview' => 'メールアドレスをご確認ください。',
        'greeting' => ':name さん、こんにちは。',
        'body' => '下のボタンからメールアドレスを確認してください。',
        'button' => 'メールアドレスを確認',
        'ignore' => 'アカウントを作成していない場合は、このメールを無視してください。',
    ],

    'password_reset' => [
        'subject' => 'パスワードを再設定してください',
        'preview' => 'パスワードを再設定してください。',
        'greeting' => ':name さん、こんにちは。',
        'body' => 'パスワード再設定のリクエストを受け取りました。下のボタンから新しいパスワードを設定してください。',
        'button' => 'パスワードを再設定',
        'expiry' => 'このリンクは 60 分で無効になります。心当たりがない場合は、このメールを無視してください。',
    ],

    'post_at_risk' => [
        'subject' => '{1} :workspace で :count 件の投稿が公開できない可能性があります|[0,*] :workspace で :count 件の投稿が公開できない可能性があります',
        'title' => '投稿が公開できない可能性があります',
        'heading' => '投稿が公開できない可能性があります',
        'intro' => '予約済みの投稿を公開するには、ワークスペース :workspace の次のアカウントを再接続する必要があります。',
        'posts_label' => '{1} :count 件の予約投稿: :times (:timezone)|[0,*] :count 件の予約投稿: :times (:timezone)',
        'reconnect_cta' => '予約投稿を逃さないよう、今すぐこれらのアカウントを再接続してください。',
        'button' => 'アカウントを再接続',
    ],

    'post_note_added' => [
        'subject' => ':author さんが投稿にメモを追加しました',
        'title' => ':author さんからの新しいメモ',
        'heading' => '投稿への新しいメモ',
        'body' => ':author さんがワークスペース :workspace の投稿にメモを追加しました。',
        'post_title' => '投稿',
        'post_without_text' => 'この投稿にはまだテキストがありません。',
        'button' => 'メモを見る',
    ],
    'post_approval_requested' => [
        'subject' => ':nameさんが投稿の承認を依頼しました',
        'title' => '承認が必要な投稿があります',
        'preview' => ':nameさんが:workspaceで承認を依頼しました。',
        'heading' => '承認が必要な投稿があります',
        'body' => ':nameさん（:email）がワークスペース「:workspace」で承認を依頼しました。',
        'channel' => 'チャンネル',
        'requested_time' => '希望時刻',
        'next_queue_slot' => 'キューの次の枠',
        'as_soon_as_approved' => '承認されしだい',
        'post_without_text' => 'この投稿にはまだテキストがありません。',
        'button' => '承認待ちの投稿を見る',
    ],

    'post_approved' => [
        'subject' => ':nameさんがあなたの投稿を承認しました',
        'title' => '投稿が承認されました',
        'preview' => ':nameさんが:workspaceであなたの投稿を承認しました。',
        'heading' => '投稿が承認されました',
        'body' => ':nameさんがワークスペース「:workspace」であなたの投稿を承認しました。',
        'channel' => 'チャンネル',
        'goes_out' => '公開予定',
        'channel_time' => ':channel：:time',
        'publishing_now' => '今すぐ公開中',
        'button' => 'キューで見る',
    ],

    'post_rejected' => [
        'subject' => ':nameさんがあなたの投稿を承認しませんでした',
        'title' => '投稿は承認されませんでした',
        'preview' => ':nameさんがあなたの投稿を下書きに戻しました。',
        'heading' => '投稿は承認されませんでした',
        'body' => ':nameさんがワークスペース「:workspace」のあなたの投稿を下書きに戻しました。',
        'channel' => 'チャンネル',
        'reason' => '理由',
        'button' => '下書きで見る',
    ],

    'post_preview' => [
        'no_text' => 'テキストのない投稿',
        'error' => 'エラーの詳細',
    ],

    'post_publish_failed' => [
        'subject' => ':workspace で投稿の公開に失敗しました',
        'title' => '投稿の公開に失敗しました',
        'preview' => '投稿の公開に失敗しました',
        'heading' => '投稿の公開に失敗しました',
        'body' => ':workspace の投稿を公開できませんでした。',
        'button' => '投稿を見る',
    ],

    'post_published' => [
        'subject' => ':workspace で投稿が公開されました',
        'title' => '投稿が公開されました',
        'preview' => '投稿が正常に公開されました。',
        'heading' => '投稿が公開されました',
        'body' => 'ワークスペース :workspace の投稿が正常に公開されました。',
        'button' => 'SNSで投稿を見る',
        'open_in_app' => 'Social HQで開く',
    ],

    'webhook_paused' => [
        'subject' => 'Webhookを一時停止しました: :endpoint',
        'title' => '連続した失敗のためWebhookを一時停止しました',
        'preview' => '配信が5回連続で失敗したため、Webhookを一時停止しました。',
        'heading' => '連続した失敗のためWebhookを一時停止しました',
        'body' => '配信が5回連続で失敗したため、Webhookを一時停止しました。',
        'next_steps' => 'Endpointを確認し、Webhookの詳細ページから再度有効にしてください。',
        'button' => 'Webhookを見る',
    ],

    'workspace_connections_disconnected' => [
        'subject' => '{1} :workspace で :count 件のアカウントを再接続する必要があります|[0,*] :workspace で :count 件のアカウントを再接続する必要があります',
        'title' => 'アカウントの再接続が必要です',
        'heading' => 'アカウントの再接続が必要です',
        'intro' => '<strong>:workspace</strong> ワークスペースの以下のソーシャルアカウントが接続解除されており、再接続が必要です:',
        'reasons_title' => '次の理由が考えられます:',
        'reason_expired' => 'アクセストークンの有効期限が切れた',
        'reason_revoked' => 'プラットフォーム上で Social HQ へのアクセスを取り消した',
        'reason_changed' => 'プラットフォームが認証要件を変更した',
        'reconnect_cta' => '投稿のスケジュールと公開を続けるには、これらのアカウントを再接続してください。',
        'button' => 'アカウントを再接続',
    ],

    'workspace_invite' => [
        'subject' => ':workspace への招待が届いています',
        'title' => ':workspace への招待が届いています',
        'preview' => ':workspace への招待が届いています',
        'heading' => '招待が届いています',
        'intro' => 'ワークスペース <strong>:workspace</strong> での共同作業に招待されました。',
        'intro_from' => '<strong>:inviter</strong> さんから、ワークスペース <strong>:workspace</strong> での共同作業に招待されました。',
        'role' => '<strong>:role</strong> として招待されました。',
        'roles' => ['admin' => '管理者', 'member' => 'メンバー', 'needs_approval' => 'メンバー（投稿は承認が必要）'],
        'button' => '招待を承認',
        'expiry' => 'この招待は 14 日間有効です。',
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
