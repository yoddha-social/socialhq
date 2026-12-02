<?php

declare(strict_types=1);

return [

    'layout' => [
        'tagline' => 'Надіслано командою :brand',
        'manage_notifications' => 'Керувати сповіщеннями',
    ],

    'account_disconnected' => [
        'subject' => 'Обліковий запис :platform у :workspace потребує повторного підключення',
        'title' => 'Обліковий запис :platform потребує повторного підключення',
        'preview' => 'Підключіть обліковий запис :platform у :workspace повторно, щоб далі планувати дописи.',
        'heading' => 'Обліковий запис відключено',
        'intro' => 'Наведений нижче обліковий запис від’єднано від робочого простору :workspace.',
        'reasons_title' => 'Це могло статися, тому що:',
        'reason_expired' => 'Термін дії токена доступу минув',
        'reason_revoked' => 'Ви скасували доступ для Social HQ',
        'reason_error' => 'Сталася помилка автентифікації',
        'reconnect_cta' => 'Підключіть обліковий запис повторно, щоб далі планувати й публікувати дописи.',
        'button' => 'Підключити повторно',
    ],

    'email_verification' => [
        'subject' => 'Підтвердьте свою електронну адресу',
        'preview' => 'Підтвердьте свою електронну адресу.',
        'greeting' => 'Привіт, :name!',
        'body' => 'Підтвердьте свою електронну адресу, натиснувши кнопку нижче:',
        'button' => 'Підтвердити адресу',
        'ignore' => 'Якщо ви не створювали обліковий запис, просто проігноруйте цей лист.',
    ],

    'password_reset' => [
        'subject' => 'Скиньте свій пароль',
        'preview' => 'Скиньте свій пароль.',
        'greeting' => 'Привіт, :name!',
        'body' => 'Ми отримали запит на скидання пароля. Натисніть кнопку, щоб створити новий:',
        'button' => 'Скинути пароль',
        'expiry' => 'Це посилання діє 60 хвилин. Якщо ви не надсилали запит, просто проігноруйте цей лист.',
    ],

    'post_at_risk' => [
        'subject' => ':count допис під загрозою в :workspace|:count дописи під загрозою в :workspace|:count дописів під загрозою в :workspace',
        'title' => 'Дописи можуть не опублікуватися',
        'heading' => 'Дописи можуть не опублікуватися',
        'intro' => 'Наведені облікові записи в робочому просторі :workspace потрібно підключити повторно, щоб ці заплановані дописи опублікувалися:',
        'posts_label' => ':count запланований допис: :times (:timezone)|:count заплановані дописи: :times (:timezone)|:count запланованих дописів: :times (:timezone)',
        'reconnect_cta' => 'Підключіть ці облікові записи зараз, щоб не пропустити заплановані дописи.',
        'button' => 'Підключити повторно',
    ],

    'post_note_added' => [
        'subject' => ':author додав(ла) нотатку до публікації',
        'title' => 'Нова нотатка від :author',
        'heading' => 'Нова нотатка до публікації',
        'body' => ':author додав(ла) нотатку до публікації в робочому просторі :workspace.',
        'post_title' => 'Публікація',
        'post_without_text' => 'У цій публікації ще немає тексту.',
        'button' => 'Переглянути нотатку',
    ],
    'post_approval_requested' => [
        'subject' => ':name просить схвалити публікацію',
        'title' => 'Публікація чекає на ваше схвалення',
        'preview' => ':name запросив(-ла) схвалення в :workspace.',
        'heading' => 'Публікація чекає на ваше схвалення',
        'body' => ':name (:email) запросив(-ла) схвалення в робочому просторі :workspace.',
        'channel' => 'Канал',
        'requested_time' => 'Запитаний час',
        'next_queue_slot' => 'Наступне місце в черзі',
        'as_soon_as_approved' => 'Щойно його схвалять',
        'post_without_text' => 'У цієї публікації ще немає тексту.',
        'button' => 'Переглянути публікації на схваленні',
    ],

    'post_approved' => [
        'subject' => ':name схвалив(-ла) вашу публікацію',
        'title' => 'Вашу публікацію схвалено',
        'preview' => ':name схвалив(-ла) вашу публікацію в :workspace.',
        'heading' => 'Вашу публікацію схвалено',
        'body' => ':name схвалив(-ла) вашу публікацію в робочому просторі :workspace.',
        'channel' => 'Канал',
        'goes_out' => 'Буде опубліковано',
        'channel_time' => ':channel: :time',
        'publishing_now' => 'Публікується зараз',
        'button' => 'Переглянути в черзі',
    ],

    'post_rejected' => [
        'subject' => ':name не схвалив(-ла) вашу публікацію',
        'title' => 'Вашу публікацію не схвалено',
        'preview' => ':name повернув(-ла) вашу публікацію до чернеток.',
        'heading' => 'Вашу публікацію не схвалено',
        'body' => ':name повернув(-ла) вашу публікацію в робочому просторі :workspace до чернеток.',
        'channel' => 'Канал',
        'reason' => 'Причина',
        'button' => 'Переглянути в чернетках',
    ],

    'post_preview' => [
        'no_text' => 'Публікація без тексту',
        'error' => 'Що сталося',
    ],

    'post_publish_failed' => [
        'subject' => 'Не вдалося опублікувати допис у :workspace',
        'title' => 'Не вдалося опублікувати допис',
        'preview' => 'Не вдалося опублікувати допис',
        'heading' => 'Не вдалося опублікувати допис',
        'body' => 'Не вдалося опублікувати ваш допис у :workspace.',
        'button' => 'Переглянути допис',
    ],

    'post_published' => [
        'subject' => 'Ваш допис опубліковано в :workspace',
        'title' => 'Ваш допис опубліковано',
        'preview' => 'Ваш допис успішно опубліковано.',
        'heading' => 'Ваш допис опубліковано',
        'body' => 'Ваш допис у робочому просторі :workspace успішно опубліковано.',
        'button' => 'Відкрити в соцмережі',
        'open_in_app' => 'Відкрити в Social HQ',
    ],

    'webhook_paused' => [
        'subject' => 'Вебхук призупинено: :endpoint',
        'title' => 'Вебхук призупинено після повторних помилок',
        'preview' => 'Ми призупинили вебхук після 5 підряд невдалих доставок.',
        'heading' => 'Вебхук призупинено після повторних помилок',
        'body' => 'Ми призупинили вебхук після 5 підряд невдалих доставок.',
        'next_steps' => 'Перевірте endpoint і ввімкніть його знову на сторінці вебхука.',
        'button' => 'Відкрити вебхук',
    ],

    'workspace_connections_disconnected' => [
        'subject' => '{1} :count акаунт потрібно перепідключити в :workspace|[0,*] :count акаунтів потрібно перепідключити в :workspace',
        'title' => 'Акаунти потребують перепідключення',
        'heading' => 'Акаунти потребують перепідключення',
        'intro' => 'Наступні соціальні акаунти у вашому робочому просторі <strong>:workspace</strong> було від’єднано, і їх потрібно перепідключити:',
        'reasons_title' => 'Це могло статися через:',
        'reason_expired' => 'Термін дії токенів доступу минув',
        'reason_revoked' => 'Ви відкликали доступ Social HQ на платформі',
        'reason_changed' => 'Платформа змінила вимоги до автентифікації',
        'reconnect_cta' => 'Перепідключіть ці акаунти, щоб продовжити планування та публікацію постів.',
        'button' => 'Перепідключити акаунти',
    ],

    'workspace_invite' => [
        'subject' => 'Вас запросили приєднатися до :workspace',
        'title' => 'Вас запросили приєднатися до :workspace',
        'preview' => 'Вас запросили приєднатися до :workspace',
        'heading' => 'Вас запрошено!',
        'intro' => 'Вас запросили до співпраці в робочому просторі <strong>:workspace</strong>.',
        'intro_from' => 'Ви отримали запрошення від <strong>:inviter</strong> до співпраці в робочому просторі <strong>:workspace</strong>.',
        'role' => 'Вас запросили як <strong>:role</strong>.',
        'roles' => ['admin' => 'Адміністратор', 'member' => 'Учасник', 'needs_approval' => 'Учасник (публікації потребують схвалення)'],
        'button' => 'Прийняти запрошення',
        'expiry' => 'Це запрошення діє 14 днів.',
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
