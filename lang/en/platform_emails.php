<?php

declare(strict_types=1);

/*
| Default texts of the platform (account) emails. Central admins can override them in
| central Settings → Email. Placeholders: {name} {platform} {minutes}.
| The reset button is added under the body automatically.
*/

return [
    'templates' => [
        'password_reset' => [
            'subject' => 'Reset your {platform} password',
            'body' => "Hello {name},\n\nWe received a request to reset the password of your {platform} account. Use the button below to choose a new password.\n\nThe link expires in {minutes} minutes. If you did not ask for this, you can ignore this email: your password stays the same.\n\nThe {platform} team",
        ],
    ],

    'action_password_reset' => 'Reset password',
    'action_open' => 'Open :platform',
    'announcement_subject' => 'News from :platform',
    'link_fallback' => 'If the button does not work, copy this link into your browser:',
    'sent_by' => 'Sent by :platform',

    'test_subject' => 'Test email from :platform',
    'test_body' => "This is a test email from :platform.\n\nIf you received it, the platform mailbox works and account emails (such as password resets) can be sent.",

    // System health alerts (central admins; always English).
    'health' => [
        'subject_problems' => '{1} [:platform] System health: 1 problem|[2,*] [:platform] System health: :count problems',
        'subject_recovered' => '[:platform] System health: back to normal',
        'subject_test' => '[:platform] System health: test alert',
        'intro' => 'System health check of :platform at :time.',
        'intro_test' => 'This is a test alert from :platform (:time). Real alerts look like this.',
        'all_ok' => 'Everything is OK right now.',
        'heading_new' => 'New problems:',
        'heading_red_now' => 'Red right now:',
        'heading_still' => 'Still not fixed:',
        'heading_recovered' => 'Back to normal:',
        'footer' => 'Open the System health page for details.',
        'action' => 'Open System health',
        'detail_queue' => 'oldest waiting job :minutes min ago, :pending waiting',
        'detail_scheduler' => 'last ran :minutes min ago',
        'detail_scheduler_never' => 'has not run',
        'detail_failed_jobs' => ':count failed in the last 24 hours',
        'detail_disk' => ':percent% full',
        'detail_realtime' => 'server :address not reachable',
        'detail_app' => 'debug mode is on in production',
        'checks' => [
            'database' => 'Database',
            'redis' => 'Redis',
            'queue' => 'Background jobs (queue)',
            'scheduler' => 'Scheduler',
            'failed_jobs' => 'Failed jobs',
            'mail' => 'Email',
            'realtime' => 'Live updates',
            'disk' => 'Disk space',
            'app' => 'Application',
        ],
    ],
];
