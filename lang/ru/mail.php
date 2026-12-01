<?php

declare(strict_types=1);

return [

    'layout' => [
        'tagline' => 'Отправлено командой :brand',
        'manage_notifications' => 'Управлять уведомлениями',
    ],

    'account_disconnected' => [
        'subject' => 'Аккаунт :platform в :workspace нужно переподключить',
        'title' => 'Аккаунт :platform нужно переподключить',
        'preview' => 'Переподключите аккаунт :platform в :workspace, чтобы продолжить планировать посты.',
        'heading' => 'Аккаунт отключён',
        'intro' => 'Следующий аккаунт отключён от рабочего пространства :workspace.',
        'reasons_title' => 'Это могло произойти потому, что:',
        'reason_expired' => 'Срок действия токена доступа истёк',
        'reason_revoked' => 'Вы отозвали доступ у Social HQ',
        'reason_error' => 'Произошла ошибка аутентификации',
        'reconnect_cta' => 'Переподключите аккаунт, чтобы продолжить планировать и публиковать посты.',
        'button' => 'Переподключить аккаунт',
    ],

    'email_verification' => [
        'subject' => 'Подтвердите адрес электронной почты',
        'preview' => 'Подтвердите адрес электронной почты.',
        'greeting' => 'Привет, :name!',
        'body' => 'Подтвердите адрес электронной почты, нажав кнопку ниже:',
        'button' => 'Подтвердить адрес',
        'ignore' => 'Если вы не создавали аккаунт, просто проигнорируйте это письмо.',
    ],

    'password_reset' => [
        'subject' => 'Сбросьте пароль',
        'preview' => 'Сбросьте пароль.',
        'greeting' => 'Привет, :name!',
        'body' => 'Мы получили запрос на сброс пароля. Нажмите кнопку, чтобы задать новый:',
        'button' => 'Сбросить пароль',
        'expiry' => 'Ссылка действует 60 минут. Если вы не запрашивали сброс, просто проигнорируйте это письмо.',
    ],

    'post_at_risk' => [
        'subject' => ':count пост под угрозой в :workspace|:count поста под угрозой в :workspace|:count постов под угрозой в :workspace',
        'title' => 'Посты могут не опубликоваться',
        'heading' => 'Посты могут не опубликоваться',
        'intro' => 'Следующие аккаунты в рабочем пространстве :workspace нужно переподключить, чтобы эти запланированные посты опубликовались:',
        'posts_label' => ':count запланированный пост: :times (:timezone)|:count запланированных поста: :times (:timezone)|:count запланированных постов: :times (:timezone)',
        'reconnect_cta' => 'Переподключите эти аккаунты сейчас, чтобы не пропустить запланированные посты.',
        'button' => 'Переподключить аккаунты',
    ],

    'post_note_added' => [
        'subject' => ':author добавил(а) заметку к публикации',
        'title' => 'Новая заметка от :author',
        'heading' => 'Новая заметка к публикации',
        'body' => ':author добавил(а) заметку к публикации в рабочем пространстве :workspace.',
        'post_title' => 'Публикация',
        'post_without_text' => 'В этой публикации пока нет текста.',
        'button' => 'Открыть заметку',
    ],
    'post_approval_requested' => [
        'subject' => ':name просит одобрить публикацию',
        'title' => 'Публикация ждёт вашего одобрения',
        'preview' => ':name запросил(а) одобрение в :workspace.',
        'heading' => 'Публикация ждёт вашего одобрения',
        'body' => ':name (:email) запросил(а) одобрение в рабочем пространстве :workspace.',
        'channel' => 'Канал',
        'requested_time' => 'Запрошенное время',
        'next_queue_slot' => 'Следующее место в очереди',
        'as_soon_as_approved' => 'Сразу после одобрения',
        'post_without_text' => 'У этой публикации пока нет текста.',
        'button' => 'Посмотреть публикации на одобрении',
    ],

    'post_approved' => [
        'subject' => ':name одобрил(а) вашу публикацию',
        'title' => 'Ваша публикация одобрена',
        'preview' => ':name одобрил(а) вашу публикацию в :workspace.',
        'heading' => 'Ваша публикация одобрена',
        'body' => ':name одобрил(а) вашу публикацию в рабочем пространстве :workspace.',
        'channel' => 'Канал',
        'goes_out' => 'Будет опубликована',
        'channel_time' => ':channel: :time',
        'publishing_now' => 'Публикуется сейчас',
        'button' => 'Посмотреть в очереди',
    ],

    'post_rejected' => [
        'subject' => ':name не одобрил(а) вашу публикацию',
        'title' => 'Ваша публикация не одобрена',
        'preview' => ':name вернул(а) вашу публикацию в черновики.',
        'heading' => 'Ваша публикация не одобрена',
        'body' => ':name вернул(а) вашу публикацию в рабочем пространстве :workspace в черновики.',
        'channel' => 'Канал',
        'reason' => 'Причина',
        'button' => 'Посмотреть в черновиках',
    ],

    'post_preview' => [
        'no_text' => 'Публикация без текста',
        'error' => 'Что произошло',
    ],

    'post_publish_failed' => [
        'subject' => 'Не удалось опубликовать пост в :workspace',
        'title' => 'Не удалось опубликовать пост',
        'preview' => 'Не удалось опубликовать пост',
        'heading' => 'Не удалось опубликовать пост',
        'body' => 'Не удалось опубликовать ваш пост в :workspace.',
        'button' => 'Открыть пост',
    ],

    'post_published' => [
        'subject' => 'Ваш пост опубликован в :workspace',
        'title' => 'Ваш пост опубликован',
        'preview' => 'Ваш пост успешно опубликован.',
        'heading' => 'Ваш пост опубликован',
        'body' => 'Ваш пост в рабочем пространстве :workspace успешно опубликован.',
        'button' => 'Открыть в соцсети',
        'open_in_app' => 'Открыть в Social HQ',
    ],

    'webhook_paused' => [
        'subject' => 'Вебхук приостановлен: :endpoint',
        'title' => 'Вебхук приостановлен после повторных ошибок',
        'preview' => 'Мы приостановили вебхук после 5 подряд неудачных доставок.',
        'heading' => 'Вебхук приостановлен после повторных ошибок',
        'body' => 'Мы приостановили вебхук после 5 подряд неудачных доставок.',
        'next_steps' => 'Проверьте endpoint и включите его снова на странице вебхука.',
        'button' => 'Открыть вебхук',
    ],

    'workspace_connections_disconnected' => [
        'subject' => 'Нужно переподключить :count аккаунт в :workspace|Нужно переподключить :count аккаунта в :workspace|Нужно переподключить :count аккаунтов в :workspace',
        'title' => 'Аккаунты требуют переподключения',
        'heading' => 'Аккаунты требуют переподключения',
        'intro' => 'Следующие социальные аккаунты в рабочем пространстве <strong>:workspace</strong> были отключены и требуют переподключения:',
        'reasons_title' => 'Это могло произойти по следующим причинам:',
        'reason_expired' => 'Истёк срок действия токенов доступа',
        'reason_revoked' => 'Вы отозвали доступ Social HQ на платформе',
        'reason_changed' => 'Платформа изменила требования к аутентификации',
        'reconnect_cta' => 'Пожалуйста, переподключите эти аккаунты, чтобы продолжить планировать и публиковать посты.',
        'button' => 'Переподключить аккаунты',
    ],

    'workspace_invite' => [
        'subject' => 'Вас пригласили присоединиться к :workspace',
        'title' => 'Вас пригласили присоединиться к :workspace',
        'preview' => 'Вас пригласили присоединиться к :workspace',
        'heading' => 'Вас пригласили!',
        'intro' => 'Вас пригласили к совместной работе в рабочем пространстве <strong>:workspace</strong>.',
        'intro_from' => 'Вы получили приглашение от <strong>:inviter</strong> к совместной работе в рабочем пространстве <strong>:workspace</strong>.',
        'role' => 'Вас пригласили как <strong>:role</strong>.',
        'roles' => ['admin' => 'Администратор', 'member' => 'Участник', 'needs_approval' => 'Участник (публикации требуют одобрения)'],
        'button' => 'Принять приглашение',
        'expiry' => 'Приглашение действует 14 дней.',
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
