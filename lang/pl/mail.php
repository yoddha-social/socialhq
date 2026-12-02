<?php

declare(strict_types=1);

return [

    'layout' => [
        'tagline' => 'Wysłane przez zespół :brand',
        'manage_notifications' => 'Zarządzaj powiadomieniami',
    ],

    'account_disconnected' => [
        'subject' => 'Twoje konto :platform w :workspace wymaga ponownego połączenia',
        'title' => 'Twoje konto :platform wymaga ponownego połączenia',
        'preview' => 'Połącz ponownie konto :platform w :workspace, aby dalej planować posty.',
        'heading' => 'Konto rozłączone',
        'intro' => 'Poniższe konto zostało odłączone od przestrzeni roboczej :workspace.',
        'reasons_title' => 'Mogło się to stać, ponieważ:',
        'reason_expired' => 'Twój token dostępu wygasł',
        'reason_revoked' => 'Cofnięto dostęp dla Social HQ',
        'reason_error' => 'Wystąpił błąd uwierzytelniania',
        'reconnect_cta' => 'Połącz konto ponownie, aby dalej planować i publikować posty.',
        'button' => 'Połącz konto ponownie',
    ],

    'email_verification' => [
        'subject' => 'Potwierdź swój adres e-mail',
        'preview' => 'Potwierdź swój adres e-mail.',
        'greeting' => 'Cześć :name,',
        'body' => 'Potwierdź swój adres e-mail, klikając przycisk poniżej:',
        'button' => 'Potwierdź e-mail',
        'ignore' => 'Jeśli nie zakładałeś konta, możesz zignorować tę wiadomość.',
    ],

    'password_reset' => [
        'subject' => 'Zresetuj hasło',
        'preview' => 'Zresetuj hasło.',
        'greeting' => 'Cześć :name,',
        'body' => 'Otrzymaliśmy prośbę o zresetowanie hasła. Kliknij przycisk, aby ustawić nowe:',
        'button' => 'Zresetuj hasło',
        'expiry' => 'Ten link wygasa za 60 minut. Jeśli nie prosiłeś o reset hasła, możesz zignorować tę wiadomość.',
    ],

    'post_at_risk' => [
        'subject' => ':count post jest zagrożony w :workspace|:count posty są zagrożone w :workspace|:count postów jest zagrożonych w :workspace',
        'title' => 'Posty mogą się nie opublikować',
        'heading' => 'Posty mogą się nie opublikować',
        'intro' => 'Poniższe konta w przestrzeni roboczej :workspace wymagają ponownego połączenia, zanim te zaplanowane posty będą mogły zostać opublikowane:',
        'posts_label' => ':count zaplanowany post: :times (:timezone)|:count zaplanowane posty: :times (:timezone)|:count zaplanowanych postów: :times (:timezone)',
        'reconnect_cta' => 'Połącz te konta ponownie już teraz, aby nie przegapić zaplanowanych postów.',
        'button' => 'Połącz konta ponownie',
    ],

    'post_note_added' => [
        'subject' => ':author dodał(a) notatkę do posta',
        'title' => 'Nowa notatka od :author',
        'heading' => 'Nowa notatka do posta',
        'body' => ':author dodał(a) notatkę do posta w przestrzeni roboczej :workspace.',
        'post_title' => 'Post',
        'post_without_text' => 'Ten post nie ma jeszcze tekstu.',
        'button' => 'Zobacz notatkę',
    ],
    'post_approval_requested' => [
        'subject' => ':name prosi o zatwierdzenie posta',
        'title' => 'Post czeka na Twoje zatwierdzenie',
        'preview' => ':name prosi o zatwierdzenie w :workspace.',
        'heading' => 'Post czeka na Twoje zatwierdzenie',
        'body' => ':name (:email) prosi o zatwierdzenie w przestrzeni roboczej :workspace.',
        'channel' => 'Kanał',
        'requested_time' => 'Wybrany czas',
        'next_queue_slot' => 'Następne miejsce w kolejce',
        'as_soon_as_approved' => 'Gdy tylko zostanie zatwierdzony',
        'post_without_text' => 'Ten post nie ma jeszcze tekstu.',
        'button' => 'Zobacz posty czekające na zatwierdzenie',
    ],

    'post_approved' => [
        'subject' => ':name zatwierdził(a) Twój post',
        'title' => 'Twój post został zatwierdzony',
        'preview' => ':name zatwierdził(a) Twój post w :workspace.',
        'heading' => 'Twój post został zatwierdzony',
        'body' => ':name zatwierdził(a) Twój post w przestrzeni roboczej :workspace.',
        'channel' => 'Kanał',
        'goes_out' => 'Zostanie opublikowany',
        'channel_time' => ':channel: :time',
        'publishing_now' => 'Publikowanie teraz',
        'button' => 'Zobacz w kolejce',
    ],

    'post_rejected' => [
        'subject' => ':name nie zatwierdził(a) Twojego posta',
        'title' => 'Twój post nie został zatwierdzony',
        'preview' => ':name przeniósł(a) Twój post z powrotem do wersji roboczych.',
        'heading' => 'Twój post nie został zatwierdzony',
        'body' => ':name przeniósł(a) Twój post w przestrzeni roboczej :workspace z powrotem do wersji roboczych.',
        'channel' => 'Kanał',
        'reason' => 'Powód',
        'button' => 'Zobacz w wersjach roboczych',
    ],

    'post_preview' => [
        'no_text' => 'Post bez tekstu',
        'error' => 'Co się stało',
    ],

    'post_publish_failed' => [
        'subject' => 'Nie udało się opublikować posta w :workspace',
        'title' => 'Nie udało się opublikować posta',
        'preview' => 'Nie udało się opublikować posta',
        'heading' => 'Nie udało się opublikować posta',
        'body' => 'Nie udało się opublikować Twojego posta w :workspace.',
        'button' => 'Zobacz post',
    ],

    'post_published' => [
        'subject' => 'Twój post został opublikowany w :workspace',
        'title' => 'Twój post został opublikowany',
        'preview' => 'Twój post został opublikowany pomyślnie.',
        'heading' => 'Twój post został opublikowany',
        'body' => 'Twój post w przestrzeni roboczej :workspace został opublikowany pomyślnie.',
        'button' => 'Zobacz w serwisie',
        'open_in_app' => 'Otwórz w Social HQ',
    ],

    'webhook_paused' => [
        'subject' => 'Webhook wstrzymany: :endpoint',
        'title' => 'Webhook wstrzymany po powtarzających się błędach',
        'preview' => 'Wstrzymaliśmy webhook po 5 kolejnych błędach dostarczenia.',
        'heading' => 'Webhook wstrzymany po powtarzających się błędach',
        'body' => 'Wstrzymaliśmy webhook po 5 kolejnych błędach dostarczenia.',
        'next_steps' => 'Sprawdź endpoint i włącz go ponownie na stronie szczegółów webhooka.',
        'button' => 'Zobacz webhook',
    ],

    'workspace_connections_disconnected' => [
        'subject' => ':count konto wymaga ponownego połączenia w przestrzeni roboczej :workspace|:count konta wymagają ponownego połączenia w przestrzeni roboczej :workspace|:count kont wymaga ponownego połączenia w przestrzeni roboczej :workspace',
        'title' => 'Konta wymagają ponownego połączenia',
        'heading' => 'Konta wymagają ponownego połączenia',
        'intro' => 'Następujące konta społecznościowe w Twojej przestrzeni roboczej <strong>:workspace</strong> zostały rozłączone i wymagają ponownego połączenia:',
        'reasons_title' => 'Mogło się to zdarzyć, ponieważ:',
        'reason_expired' => 'Tokeny dostępu wygasły',
        'reason_revoked' => 'Cofnąłeś dostęp do Social HQ na danej platformie',
        'reason_changed' => 'Platforma zmieniła swoje wymagania dotyczące uwierzytelniania',
        'reconnect_cta' => 'Połącz te konta ponownie, aby kontynuować planowanie i publikowanie postów.',
        'button' => 'Połącz konta ponownie',
    ],

    'workspace_invite' => [
        'subject' => 'Zaproszono Cię do :workspace',
        'title' => 'Zaproszono Cię do :workspace',
        'preview' => 'Zaproszono Cię do :workspace',
        'heading' => 'Masz zaproszenie!',
        'intro' => 'Zaproszono Cię do współpracy w przestrzeni roboczej <strong>:workspace</strong>.',
        'intro_from' => 'Otrzymujesz zaproszenie od <strong>:inviter</strong> do współpracy w przestrzeni roboczej <strong>:workspace</strong>.',
        'role' => 'Zaproszono Cię jako <strong>:role</strong>.',
        'roles' => ['admin' => 'Administrator', 'member' => 'Członek', 'needs_approval' => 'Członek (posty wymagają zatwierdzenia)'],
        'button' => 'Przyjmij zaproszenie',
        'expiry' => 'To zaproszenie wygasa za 14 dni.',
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
