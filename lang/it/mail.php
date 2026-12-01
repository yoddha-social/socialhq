<?php

declare(strict_types=1);

return [

    'layout' => [
        'tagline' => 'Inviato dal team :brand',
        'manage_notifications' => 'Gestisci le notifiche',
    ],

    'account_disconnected' => [
        'subject' => 'Il tuo account :platform in :workspace deve essere ricollegato',
        'title' => 'Il tuo account :platform deve essere ricollegato',
        'preview' => 'Ricollega il tuo account :platform in :workspace per continuare a pianificare i post.',
        'heading' => 'Account disconnesso',
        'intro' => 'Il seguente account è stato disconnesso dallo spazio di lavoro :workspace.',
        'reasons_title' => 'Può essere successo perché:',
        'reason_expired' => 'Il tuo token di accesso è scaduto',
        'reason_revoked' => 'Hai revocato l’accesso a Social HQ',
        'reason_error' => 'Si è verificato un errore di autenticazione',
        'reconnect_cta' => 'Ricollega il tuo account per continuare a pianificare e pubblicare.',
        'button' => 'Ricollega account',
    ],

    'email_verification' => [
        'subject' => 'Verifica il tuo indirizzo email',
        'preview' => 'Verifica il tuo indirizzo email.',
        'greeting' => 'Ciao :name,',
        'body' => 'Conferma il tuo indirizzo email facendo clic sul pulsante qui sotto:',
        'button' => 'Verifica email',
        'ignore' => 'Se non hai creato un account, puoi ignorare questa email.',
    ],

    'password_reset' => [
        'subject' => 'Reimposta la tua password',
        'preview' => 'Reimposta la tua password.',
        'greeting' => 'Ciao :name,',
        'body' => 'Abbiamo ricevuto una richiesta di reimpostazione della password. Fai clic sul pulsante per crearne una nuova:',
        'button' => 'Reimposta password',
        'expiry' => 'Questo link scade tra 60 minuti. Se non hai richiesto la reimpostazione, puoi ignorare questa email.',
    ],

    'post_at_risk' => [
        'subject' => '{1} :count post a rischio in :workspace|[0,*] :count post a rischio in :workspace',
        'title' => 'I post potrebbero non essere pubblicati',
        'heading' => 'I post potrebbero non essere pubblicati',
        'intro' => 'I seguenti account nello spazio di lavoro :workspace devono essere ricollegati prima che questi post pianificati possano essere pubblicati:',
        'posts_label' => '{1} :count post pianificato: :times (:timezone)|[0,*] :count post pianificati: :times (:timezone)',
        'reconnect_cta' => 'Ricollega subito questi account per non perdere i post pianificati.',
        'button' => 'Ricollega account',
    ],

    'post_note_added' => [
        'subject' => ':author ha aggiunto una nota a un post',
        'title' => 'Nuova nota da :author',
        'heading' => 'Nuova nota su un post',
        'body' => ':author ha aggiunto una nota a un post nel workspace :workspace.',
        'post_title' => 'Post',
        'post_without_text' => 'Questo post non ha ancora testo.',
        'button' => 'Vedi nota',
    ],
    'post_approval_requested' => [
        'subject' => ':name ti ha chiesto di approvare un post',
        'title' => 'Un post richiede la tua approvazione',
        'preview' => ':name ha chiesto un\'approvazione in :workspace.',
        'heading' => 'Un post richiede la tua approvazione',
        'body' => ':name (:email) ha chiesto un\'approvazione nel workspace :workspace.',
        'channel' => 'Canale',
        'requested_time' => 'Orario richiesto',
        'next_queue_slot' => 'Prossimo slot della coda',
        'as_soon_as_approved' => 'Appena viene approvato',
        'post_without_text' => 'Questo post non ha ancora testo.',
        'button' => 'Vedi i post in attesa di approvazione',
    ],

    'post_approved' => [
        'subject' => ':name ha approvato il tuo post',
        'title' => 'Il tuo post è stato approvato',
        'preview' => ':name ha approvato il tuo post in :workspace.',
        'heading' => 'Il tuo post è stato approvato',
        'body' => ':name ha approvato il tuo post nel workspace :workspace.',
        'channel' => 'Canale',
        'goes_out' => 'Verrà pubblicato',
        'channel_time' => ':channel: :time',
        'publishing_now' => 'Pubblicazione in corso',
        'button' => 'Vedi nella coda',
    ],

    'post_rejected' => [
        'subject' => ':name non ha approvato il tuo post',
        'title' => 'Il tuo post non è stato approvato',
        'preview' => ':name ha riportato il tuo post nelle bozze.',
        'heading' => 'Il tuo post non è stato approvato',
        'body' => ':name ha riportato il tuo post del workspace :workspace nelle bozze.',
        'channel' => 'Canale',
        'reason' => 'Motivo',
        'button' => 'Vedi nelle bozze',
    ],

    'post_preview' => [
        'no_text' => 'Post senza testo',
        'error' => 'Cosa è successo',
    ],

    'post_publish_failed' => [
        'subject' => 'La pubblicazione del tuo post in :workspace non è riuscita',
        'title' => 'La pubblicazione del tuo post non è riuscita',
        'preview' => 'La pubblicazione del tuo post non è riuscita',
        'heading' => 'La pubblicazione del tuo post non è riuscita',
        'body' => 'Non è stato possibile pubblicare il tuo post in :workspace.',
        'button' => 'Vedi post',
    ],

    'post_published' => [
        'subject' => 'Il tuo post è stato pubblicato in :workspace',
        'title' => 'Il tuo post è stato pubblicato',
        'preview' => 'Il tuo post è stato pubblicato correttamente.',
        'heading' => 'Il tuo post è stato pubblicato',
        'body' => 'Il tuo post nello spazio di lavoro :workspace è stato pubblicato correttamente.',
        'button' => 'Vedi sul social',
        'open_in_app' => 'Apri in Social HQ',
    ],

    'webhook_paused' => [
        'subject' => 'Webhook in pausa: :endpoint',
        'title' => 'Webhook messo in pausa dopo errori ripetuti',
        'preview' => 'Abbiamo messo in pausa un webhook dopo 5 errori di consegna consecutivi.',
        'heading' => 'Webhook messo in pausa dopo errori ripetuti',
        'body' => 'Abbiamo messo in pausa un webhook dopo 5 errori di consegna consecutivi.',
        'next_steps' => 'Controlla l\'endpoint e riattivalo dalla pagina dei dettagli del webhook.',
        'button' => 'Vedi webhook',
    ],

    'workspace_connections_disconnected' => [
        'subject' => '{1} :count account deve essere ricollegato in :workspace|[0,*] :count account devono essere ricollegati in :workspace',
        'title' => 'Alcuni account devono essere ricollegati',
        'heading' => 'Alcuni account devono essere ricollegati',
        'intro' => 'I seguenti account social nel tuo workspace <strong>:workspace</strong> sono stati scollegati e devono essere ricollegati:',
        'reasons_title' => 'Questo potrebbe essere accaduto perché:',
        'reason_expired' => 'I token di accesso sono scaduti',
        'reason_revoked' => 'Hai revocato l\'accesso a Social HQ sulla piattaforma',
        'reason_changed' => 'La piattaforma ha modificato i propri requisiti di autenticazione',
        'reconnect_cta' => 'Ricollega questi account per continuare a programmare e pubblicare i post.',
        'button' => 'Ricollega account',
    ],

    'workspace_invite' => [
        'subject' => 'Sei stato invitato a unirti a :workspace',
        'title' => 'Sei stato invitato a unirti a :workspace',
        'preview' => 'Sei stato invitato a unirti a :workspace',
        'heading' => 'Sei stato invitato!',
        'intro' => 'Sei stato invitato a collaborare nello spazio di lavoro <strong>:workspace</strong>.',
        'intro_from' => '<strong>:inviter</strong> ti ha invitato a collaborare nello spazio di lavoro <strong>:workspace</strong>.',
        'role' => 'Sei stato invitato come <strong>:role</strong>.',
        'roles' => ['admin' => 'Amministratore', 'member' => 'Membro', 'needs_approval' => 'Membro (i post richiedono approvazione)'],
        'button' => 'Accetta invito',
        'expiry' => 'Questo invito scade tra 14 giorni.',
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
