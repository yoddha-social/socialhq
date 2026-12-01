<?php

declare(strict_types=1);

// Social HQ copy, English only: bin/socialhq-sync-lang copies it to the other locales.

return [
    'title' => 'Events',
    'description' => 'Festivals, holidays and other days your brands can post about. The AI plans only around dates someone on your team has confirmed.',
    'read_only' => 'People who approve plan work add, change and confirm dates. If a date looks wrong, flag it and say what\'s right.',
    'shared_read_only' => 'You can add and change this brand\'s own dates. Only the account owner can change dates shared by every brand.',

    'view' => [
        'label' => 'Period',
        'month' => 'Month',
        'upcoming' => 'Next 90 days',
    ],
    'nav' => [
        'previous' => 'Previous month',
        'next' => 'Next month',
        'this_month' => 'This month',
    ],

    'filters' => [
        'label' => 'Show dates',
        'all' => 'All',
        'nepal' => 'Nepal',
        'international' => 'International',
        'brand' => 'This brand only',
        'unverified' => 'Needs check',
        'flagged' => 'Flagged',
        'country' => 'Country',
        'all_countries' => 'All countries',
        'country_hint' => 'Dates for :country, plus international days and your brands\' own dates.',
    ],

    'categories' => [
        'festival' => 'Festival',
        'public_holiday' => 'Public holiday',
        'national_day' => 'National day',
        'international_day' => 'International day',
        'commercial' => 'Shopping day',
        'observance' => 'Observance',
        'brand' => 'Brand date',
    ],
    'regions' => [
        'nepal' => 'Nepal',
        'international' => 'International',
        'country' => 'Another country',
        'brand' => 'This brand',
    ],

    'badges' => [
        'public_holiday' => 'Public holiday',
        'needs_check' => 'Needs check',
        'confirmed_by' => 'Confirmed by :name',
        'confirmed' => 'Confirmed',
        'brand_only' => 'This brand only',
        'delisted' => 'No longer listed',
    ],
    'until' => 'Until :date',
    'today' => 'Today',

    'actions' => [
        'confirm' => 'Confirm date',
        'unconfirm' => 'Undo confirmation',
        'edit' => 'Edit',
        'delete' => 'Delete',
        'more' => 'More actions for :name',
        'add' => 'Add a date',
        'import' => 'Import official dates',
        'add_country' => 'Add a country',
    ],

    'dialog' => [
        'add_title' => 'Add a date',
        'add_description' => 'A date your brand plans around, like a launch or an anniversary. It starts as confirmed, so the AI can plan around it right away.',
        'edit_title' => 'Edit date',
        'edit_description' => 'If you change the name or dates, use Confirm date again after saving.',
        'name' => 'Name',
        'name_placeholder' => 'Store anniversary',
        'name_ne' => 'Nepali name',
        'name_local' => 'Local name',
        'category' => 'Kind',
        'starts_on' => 'Starts',
        'ends_on' => 'Ends',
        'bs_date' => 'Nepali date (BS)',
        'bs_date_hint' => 'Copy it from the official list, like 2083 Kartik 17.',
        'public_holiday' => 'Public holiday',
        'public_holiday_hint' => 'Offices and schools close that day.',
        'description' => 'Notes',
        'source_url' => 'Source link',
        'source_url_placeholder' => 'https://',
        'brand_only' => 'Only this brand',
        'brand_only_hint' => 'The other brands of your account won\'t see it.',
        'brand_only_locked' => 'Only the account owner can add dates for every brand.',
        'cancel' => 'Cancel',
        'save' => 'Save date',
    ],

    'confirm_shown' => [
        'button' => 'Confirm all shown',
        'title' => '{1} Confirm 1 date?|[0,*] Confirm :count dates?',
        'description' => 'These are the dates in the list that need checking. The AI plans around them once confirmed, so check them against their source first.',
        'confirm' => 'Confirm dates',
        'cancel' => 'Cancel',
        'done' => '{0} There were no dates left to confirm.|{1} 1 date confirmed.|[2,*] :count dates confirmed.',
        'undo' => 'Undo',
        'undone' => '{0} Nothing to undo: those dates changed since.|{1} 1 confirmation undone.|[2,*] :count confirmations undone.',
    ],

    'confirm' => [
        'done' => 'Date confirmed.',
    ],

    'brand_countries' => [
        'label' => 'Dates for',
        'international' => 'international days',
        'change' => 'Change countries',
        'title' => 'Countries this brand follows',
        'description' => 'Their festivals and holidays show here and in the plan, and the AI plans around them. International days and this brand\'s own dates always show.',
        'none' => 'No countries: international days and this brand\'s own dates only.',
        'add_hint' => 'To follow a country that isn\'t listed, add its holidays with Add a country.',
        'save' => 'Save countries',
        'cancel' => 'Cancel',
        'saved' => 'Countries saved.',
        'audience_hint' => 'Your audience is in :countries, but this brand doesn\'t follow their dates yet. To plan around their holidays, add them.',
        'audience_hint_member' => 'Your audience is in :countries, but this brand doesn\'t follow their dates yet. To plan around their holidays, someone who approves plan work needs to add them.',
        'audience_add' => 'Add their holidays',
        'audience_follow' => 'Follow their dates',
    ],

    // One event in several countries: a row per country, each checked on its own.
    'group' => [
        'summary_countries' => ':confirmed of :total countries confirmed',
        'summary' => ':confirmed of :total confirmed',
        'confirm' => 'Confirm',
        'confirm_for' => 'Confirm the date for :country',
        'flag_for' => 'Flag the date for :country',
    ],

    'hide' => [
        'action' => 'Hide for this brand',
        'done' => ':name is hidden for this brand.',
        'undone' => ':name shows again for this brand.',
        'own_date' => 'This date is this brand\'s own. To remove it, delete it.',
        'hidden_title' => 'Hidden for this brand',
        'hidden_description' => 'Other brands still see these dates. This brand\'s plan and the AI leave them out.',
        'show' => 'Show again',
    ],

    'flag' => [
        'action' => 'Flag this date',
        'title' => 'Flag this date',
        'description' => 'Tell the approvers what looks wrong, for example the right day. They see your note on the date and in Waiting for you.',
        'note' => 'What looks wrong?',
        'note_placeholder' => 'Tihar is on 1 November, not 2 November.',
        'send' => 'Send flag',
        'cancel' => 'Cancel',
        'sent' => 'Flag sent. An approver will check the date.',
        'resolve' => 'Mark handled',
        'resolved' => 'Flag marked as handled.',
        'by' => ':name: :note',
        'badge' => 'Flagged',
    ],

    'delete' => [
        'title' => 'Delete :name?',
        'description' => 'It\'s removed from the events list and publish calendar of every brand that sees it.',
        'confirm' => 'Delete',
    ],

    'empty' => [
        'title' => 'You haven\'t added any dates yet',
        'title_member' => 'No dates yet',
        'description' => 'To plan around festivals and holidays, use Import official dates. You confirm each date before the AI uses it.',
        'description_member' => 'To plan around festivals and holidays, someone who approves plan work needs to add the dates.',
        'description_brand' => 'To plan around festivals and holidays, the account owner imports the official dates. You can add this brand\'s own dates with Add a date.',
        'none' => 'No dates in this period',
        'none_hint' => 'Try another month, or the next 90 days.',
        'none_hint_upcoming' => 'Pick Month to see other months.',
        'no_match' => 'No dates match this filter',
        'no_match_hint' => 'Try another filter, or show all dates.',
        'show_all' => 'Show all',
    ],

    'errors' => [
        'ends_before_start' => 'Pick an end date on or after the start date.',
        'too_long' => 'Pick an end date within 31 days of the start date.',
        'duplicate' => 'There\'s already an event with this name on that day. Use another name or day.',
        'source_url' => 'Enter the source link as a full web address, starting with https://.',
        'source_url_long' => 'Use a source link of up to 500 characters.',
        'brand_kind_shared' => 'A brand date belongs to one brand. Switch on Only this brand, or pick another kind.',
        'changed' => 'This date changed after you opened the page. Reload it to check the new date, then confirm.',
        'delisted' => 'Its source no longer lists this date, so it can\'t be confirmed as it is. To keep it, edit it to make it your own date; otherwise delete it.',
    ],

    'import' => [
        'done' => 'Official dates imported: :created new, :updated updated, :skipped unchanged.',
        'missing' => '{1} One date is no longer in the official list. It\'s marked No longer listed, and the AI stops planning around it.|[0,*] :count dates are no longer in the official list. They\'re marked No longer listed, and the AI stops planning around them.',
        'failed' => 'Couldn\'t import the official dates. Try again; if it keeps failing, tell whoever runs Social HQ.',
        'busy' => 'Another import of dates is still running for your company. Wait a minute, then try again.',
    ],

    'countries' => [
        'title' => 'Add a country\'s public holidays',
        'description' => 'Import a country\'s public holidays from Nager.Date. Each date starts as Needs check, and the AI uses it once someone confirms it.',
        'countries' => 'Countries',
        'search' => 'Search countries',
        'selected' => ':count of :max picked',
        'nepal_note' => 'Nepal\'s dates come from Import official dates.',
        'years' => 'Years',
        'loading' => 'Loading countries…',
        'load_failed' => 'Couldn\'t load the countries from Nager.Date. Try again in a few minutes.',
        'retry' => 'Try again',
        'no_match' => 'Our holiday source has no country matching ":search". To plan around its holidays, add each one yourself with Add a date.',
        'cancel' => 'Cancel',
        'import' => 'Import holidays',
        'done' => 'Public holidays imported for :countries: :created new, :updated updated, :skipped unchanged. Check each date before planning around it.',
        'missing' => '{1} One holiday is no longer listed by Nager.Date. It\'s marked No longer listed, and the AI stops planning around it.|[0,*] :count holidays are no longer listed by Nager.Date. They\'re marked No longer listed, and the AI stops planning around them.',
        'unavailable' => 'Couldn\'t reach Nager.Date for :countries, so nothing was imported. Try again in a few minutes.',
        'failed' => 'Couldn\'t import these holidays. Try again; if it keeps failing, tell whoever runs Social HQ.',
        'errors' => [
            'pick_country' => 'Pick at least one country.',
            'too_many' => 'Pick up to :max countries at a time.',
            'nepal' => 'Nepal\'s dates come from the official list: use Import official dates.',
            'unknown' => 'Pick a country from the list.',
            'not_covered' => 'Nager.Date doesn\'t list public holidays for :countries. Pick a country from the list.',
            'pick_year' => 'Pick this year, next year or both.',
        ],
    ],

    'markers' => [
        'label' => 'Events on this day: :names',
        'needs_check' => ':name (needs check)',
    ],
];
