<?php

return [
    'nav' => 'Integrations',
    'model' => 'provider',
    'models' => 'providers',
    'subheading' => 'The services Sufra sends through: e-mail, push, SMS, WhatsApp and maps. Switch one provider on per channel. A channel with no provider switched on uses the server settings.',
    'delete_help' => 'This channel goes back to the server settings, or stops if there are none.',

    'channels' => [
        'email' => 'E-mail',
        'push' => 'Push notifications',
        'sms' => 'SMS',
        'whatsapp' => 'WhatsApp',
        'maps' => 'Maps',
    ],

    'drivers' => [
        'smtp' => 'SMTP e-mail',
        'fcm' => 'Firebase Cloud Messaging',
        'whatsapp_cloud' => 'WhatsApp Cloud API (Meta)',
        'google_maps' => 'Google Maps',
    ],

    'sections' => [
        'provider' => 'Provider',
        'settings' => 'Connection',
        'settings_help' => 'Secrets are stored encrypted and never shown again.',
    ],

    'fields' => [
        'channel' => 'Channel',
        'driver' => 'Service',
        'name' => 'Name',
        'name_help' => 'For you, e.g. "Office 365" or "Firebase (production)".',
        'active' => 'In use',
        'active_help' => 'Switching this on switches off the other providers of the same channel.',
        'secret_kept' => 'Saved. Leave empty to keep it.',

        'smtp' => [
            'host' => 'Server',
            'port' => 'Port',
            'encryption' => 'Security',
            'username' => 'Username',
            'password' => 'Password',
            'from_address' => 'Sender address',
            'from_name' => 'Sender name',
        ],
        'fcm' => [
            'service_account' => 'Service account (JSON)',
            'web_api_key' => 'Web API key',
            'web_sender_id' => 'Sender ID',
            'web_app_id' => 'Web app ID',
            'web_vapid_key' => 'Web push key (VAPID)',
            'android_app_customer' => 'Android app ID: customer',
            'android_app_restaurant' => 'Android app ID: restaurant',
            'android_app_driver' => 'Android app ID: driver',
            'android_api_key' => 'Android API key',
        ],
        'whatsapp_cloud' => [
            'phone_number_id' => 'Phone number ID',
            'business_account_id' => 'WhatsApp Business account ID',
            'access_token' => 'Access token',
            'app_secret' => 'App secret',
            'verify_token' => 'Webhook verify token',
            'display_number' => 'Business number',
            'api_version' => 'Graph API version',
        ],
        'google_maps' => [
            'api_key' => 'API key',
            'map_type' => 'Map style',
        ],
    ],

    'help' => [
        'smtp' => [
            'host' => 'e.g. smtp.office365.com or smtp.gmail.com',
            'encryption' => 'TLS (port 587) for most services; SSL for port 465.',
            'from_address' => 'Customers and managers see e-mails from this address.',
        ],
        'fcm' => [
            'service_account' => 'Firebase console → Project settings → Service accounts → Generate new private key. Paste the whole file.',
            'web_api_key' => 'Project settings → General → your web app. Needed for browser push on the web app.',
            'web_vapid_key' => 'Project settings → Cloud Messaging → Web Push certificates → Key pair.',
            'android_app_customer' => 'Project settings → General → Add app → Android, once per app: com.multibrand.customer, com.multibrand.restaurant and com.multibrand.driver. Copy each App ID (1:…:android:…). The apps pick them up when they open; rebuild the APKs so pushes also arrive while an app is closed.',
            'android_api_key' => 'Optional. From the google-services.json of any of the Android apps (current_key). Empty uses the web API key.',
        ],
        'whatsapp_cloud' => [
            'phone_number_id' => 'Meta for Developers → your app → WhatsApp → API setup.',
            'business_account_id' => 'Shown beside the phone number ID. Used to sync message templates.',
            'access_token' => 'A permanent token of a system user with whatsapp_business_messaging.',
            'app_secret' => 'App settings → Basic. Signs the delivery and reply webhooks.',
            'verify_token' => 'Any secret word. Enter the same one in Meta with the callback URL :url',
            'display_number' => 'The number customers message, with country code, e.g. +97450000000.',
        ],
        'google_maps' => [
            'api_key' => 'Google Cloud console → APIs & Services → Credentials. Enable the Map Tiles API, then restrict the key to that API and to the website :site* (the apps send this address too). Map labels follow each user\'s language.',
        ],
    ],

    'upload' => [
        'label' => 'Firebase files',
        'help' => 'Drop the files Firebase gives you and the fields below fill in: the service account key (.json), google-services.json from an Android app, and the web app’s config (firebaseConfig, saved as .js or .txt). Nothing else is kept.',
        'done' => 'Read from your files',
        'nothing' => 'Nothing to fill from these files',
        'filled' => 'Filled: :fields. Press Save to keep them.',
        'apple' => 'GoogleService-Info.plist is for the iPhone apps, which are not built yet: nothing to fill from it.',
        'unknown' => ':file is not a Firebase file this page knows.',
        'no_match' => 'The :kind file has no app of ours (com.multibrand.customer, .restaurant or .driver).',
        'kinds' => [
            'service_account' => 'service account',
            'android' => 'Android',
            'web' => 'web',
            'apple' => 'Apple',
        ],
    ],
    'options' => [
        'tls' => 'TLS (STARTTLS)',
        'ssl' => 'SSL',
        'none' => 'None',
        'roadmap' => 'Road map',
        'satellite' => 'Satellite',
        'terrain' => 'Terrain',
    ],

    'columns' => [
        'check' => 'Check',
        'checked_at' => 'Last checked',
        'never_checked' => 'Not checked yet',
    ],

    'empty' => [
        'heading' => 'No providers yet',
        'description' => 'Add your e-mail, push, SMS, WhatsApp or maps provider. Until then the server settings are used.',
    ],

    'check' => [
        'action' => 'Check',
        'heading' => 'Check :name',
        'description' => 'Connects to the service with the saved settings. Nothing is sent to customers.',
        'description_send' => 'Sends one test message with the saved settings.',
        'submit' => 'Run check',
        'recipient' => 'Send the test to',
        'ok' => 'It works',
        'not_ok' => 'The check failed',
        'failed' => 'The service answered: :reason',
        'recipient_email' => 'Enter an e-mail address for the test.',
        'email_subject' => 'Sufra test e-mail',
        'email_body' => 'This is a test from the Sufra admin. Your e-mail settings work.',
        'email_sent' => 'A test e-mail went to :to.',
        'fcm_json' => 'Paste the whole service-account JSON file from Firebase.',
        'fcm_ok' => 'Firebase accepted the service account (project :project).',
        'whatsapp_ok' => 'Connected to :name (:number).',
        'maps_ok' => 'Google Maps accepted the key.',
        'unknown_driver' => 'This service is not available any more.',
    ],
];
