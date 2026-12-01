<?php

declare(strict_types=1);

return [

    'layout' => [
        'tagline' => ':brand ekibi tarafından gönderildi',
        'manage_notifications' => 'Bildirimleri yönet',
    ],

    'account_disconnected' => [
        'subject' => ':workspace çalışma alanındaki :platform hesabının yeniden bağlanması gerekiyor',
        'title' => ':platform hesabının yeniden bağlanması gerekiyor',
        'preview' => 'Gönderi planlamaya devam etmek için :workspace çalışma alanındaki :platform hesabını yeniden bağla.',
        'heading' => 'Hesap bağlantısı kesildi',
        'intro' => 'Aşağıdaki hesabın :workspace çalışma alanıyla bağlantısı kesildi.',
        'reasons_title' => 'Bunun nedeni şunlar olabilir:',
        'reason_expired' => 'Erişim jetonunun süresi doldu',
        'reason_revoked' => 'Social HQ erişimini iptal ettin',
        'reason_error' => 'Bir kimlik doğrulama hatası oluştu',
        'reconnect_cta' => 'Planlamaya ve paylaşmaya devam etmek için hesabını yeniden bağla.',
        'button' => 'Hesabı yeniden bağla',
    ],

    'email_verification' => [
        'subject' => 'E-posta adresini doğrula',
        'preview' => 'Lütfen e-posta adresini doğrula.',
        'greeting' => 'Merhaba :name,',
        'body' => 'Aşağıdaki düğmeye tıklayarak e-posta adresini onayla:',
        'button' => 'E-postayı doğrula',
        'ignore' => 'Bir hesap oluşturmadıysan bu e-postayı yok sayabilirsin.',
    ],

    'password_reset' => [
        'subject' => 'Parolanı sıfırla',
        'preview' => 'Parolanı sıfırla.',
        'greeting' => 'Merhaba :name,',
        'body' => 'Parola sıfırlama isteği aldık. Yeni bir parola oluşturmak için aşağıdaki düğmeye tıkla:',
        'button' => 'Parolayı sıfırla',
        'expiry' => 'Bu bağlantı 60 dakika içinde geçersiz olur. İsteği sen göndermediysen bu e-postayı yok sayabilirsin.',
    ],

    'post_at_risk' => [
        'subject' => '{1} :workspace çalışma alanında :count gönderi risk altında|[0,*] :workspace çalışma alanında :count gönderi risk altında',
        'title' => 'Gönderiler paylaşılamayabilir',
        'heading' => 'Gönderiler paylaşılamayabilir',
        'intro' => 'Planlanan bu gönderilerin paylaşılabilmesi için :workspace çalışma alanındaki şu hesapların yeniden bağlanması gerekiyor:',
        'posts_label' => '{1} :count gönderi planlandı: :times (:timezone)|[0,*] :count gönderi planlandı: :times (:timezone)',
        'reconnect_cta' => 'Planladığın gönderileri kaçırmamak için bu hesapları hemen yeniden bağla.',
        'button' => 'Hesapları yeniden bağla',
    ],

    'post_note_added' => [
        'subject' => ':author bir gönderiye not ekledi',
        'title' => ':author kişisinden yeni not',
        'heading' => 'Bir gönderide yeni not',
        'body' => ':author, :workspace çalışma alanındaki bir gönderiye not ekledi.',
        'post_title' => 'Gönderi',
        'post_without_text' => 'Bu gönderinin henüz metni yok.',
        'button' => 'Notu görüntüle',
    ],
    'post_approval_requested' => [
        'subject' => ':name bir gönderi için onayınızı istedi',
        'title' => 'Bir gönderi onayınızı bekliyor',
        'preview' => ':name, :workspace içinde onay istedi.',
        'heading' => 'Bir gönderi onayınızı bekliyor',
        'body' => ':name (:email), :workspace çalışma alanında onay istedi.',
        'channel' => 'Kanal',
        'requested_time' => 'İstenen saat',
        'next_queue_slot' => 'Kuyruktaki bir sonraki zaman',
        'as_soon_as_approved' => 'Onaylanır onaylanmaz',
        'post_without_text' => 'Bu gönderide henüz metin yok.',
        'button' => 'Onay bekleyen gönderileri görüntüle',
    ],

    'post_approved' => [
        'subject' => ':name gönderinizi onayladı',
        'title' => 'Gönderiniz onaylandı',
        'preview' => ':name, :workspace içindeki gönderinizi onayladı.',
        'heading' => 'Gönderiniz onaylandı',
        'body' => ':name, :workspace çalışma alanındaki gönderinizi onayladı.',
        'channel' => 'Kanal',
        'goes_out' => 'Yayınlanacağı zaman',
        'channel_time' => ':channel: :time',
        'publishing_now' => 'Şimdi yayınlanıyor',
        'button' => 'Kuyrukta görüntüle',
    ],

    'post_rejected' => [
        'subject' => ':name gönderinizi onaylamadı',
        'title' => 'Gönderiniz onaylanmadı',
        'preview' => ':name gönderinizi taslaklara geri taşıdı.',
        'heading' => 'Gönderiniz onaylanmadı',
        'body' => ':name, :workspace çalışma alanındaki gönderinizi taslaklara geri taşıdı.',
        'channel' => 'Kanal',
        'reason' => 'Gerekçe',
        'button' => 'Taslaklarda görüntüle',
    ],

    'post_preview' => [
        'no_text' => 'Metinsiz gönderi',
        'error' => 'Ne oldu',
    ],

    'post_publish_failed' => [
        'subject' => ':workspace çalışma alanında gönderin paylaşılamadı',
        'title' => 'Gönderin paylaşılamadı',
        'preview' => 'Gönderin paylaşılamadı',
        'heading' => 'Gönderin paylaşılamadı',
        'body' => ':workspace içindeki gönderiniz yayınlanamadı.',
        'button' => 'Gönderiyi gör',
    ],

    'post_published' => [
        'subject' => ':workspace çalışma alanında gönderin paylaşıldı',
        'title' => 'Gönderin paylaşıldı',
        'preview' => 'Gönderin başarıyla paylaşıldı.',
        'heading' => 'Gönderin paylaşıldı',
        'body' => ':workspace çalışma alanındaki gönderin başarıyla paylaşıldı.',
        'button' => 'Sosyal ağda görüntüle',
        'open_in_app' => 'Social HQ’ta aç',
    ],

    'webhook_paused' => [
        'subject' => 'Webhook duraklatıldı: :endpoint',
        'title' => 'Webhook tekrarlanan hatalardan sonra duraklatıldı',
        'preview' => 'Üst üste 5 teslim hatasından sonra bir webhooku duraklattık.',
        'heading' => 'Webhook tekrarlanan hatalardan sonra duraklatıldı',
        'body' => 'Üst üste 5 teslim hatasından sonra bir webhooku duraklattık.',
        'next_steps' => 'Endpointi gözden geçirin ve webhook ayrıntı sayfasından yeniden etkinleştirin.',
        'button' => 'Webhooku gör',
    ],

    'workspace_connections_disconnected' => [
        'subject' => '{1} :workspace çalışma alanında :count hesabın yeniden bağlanması gerekiyor|[0,*] :workspace çalışma alanında :count hesabın yeniden bağlanması gerekiyor',
        'title' => 'Hesapların Yeniden Bağlanması Gerekiyor',
        'heading' => 'Hesapların Yeniden Bağlanması Gerekiyor',
        'intro' => '<strong>:workspace</strong> çalışma alanınızdaki aşağıdaki sosyal hesapların bağlantısı kesildi ve yeniden bağlanması gerekiyor:',
        'reasons_title' => 'Bu şu nedenlerle olmuş olabilir:',
        'reason_expired' => 'Erişim tokenlarının süresi doldu',
        'reason_revoked' => 'Platformda Social HQ erişimini iptal ettiniz',
        'reason_changed' => 'Platform kimlik doğrulama gereksinimlerini değiştirdi',
        'reconnect_cta' => 'Gönderi zamanlamaya ve yayınlamaya devam etmek için lütfen bu hesapları yeniden bağlayın.',
        'button' => 'Hesapları Yeniden Bağla',
    ],

    'workspace_invite' => [
        'subject' => ':workspace hesabına katılmaya davet edildin',
        'title' => ':workspace hesabına katılmaya davet edildin',
        'preview' => ':workspace hesabına katılmaya davet edildin',
        'heading' => 'Davet edildin!',
        'intro' => '<strong>:workspace</strong> çalışma alanında birlikte çalışmaya davet edildin.',
        'intro_from' => '<strong>:inviter</strong> seni <strong>:workspace</strong> çalışma alanında birlikte çalışmaya davet etti.',
        'role' => '<strong>:role</strong> olarak davet edildin.',
        'roles' => ['admin' => 'Yönetici', 'member' => 'Üye', 'needs_approval' => 'Üye (gönderileri onay gerektirir)'],
        'button' => 'Daveti kabul et',
        'expiry' => 'Bu davet 14 gün içinde sona erer.',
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
