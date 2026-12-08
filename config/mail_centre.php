<?php

declare(strict_types=1);

/*
 * MAIL-01..: the Email Centre (shared inbox inside the staff app).
 */
return [

    // Automated tests never connect to a real mailbox: every mailbox uses the in-memory test server.
    'fake_servers' => (bool) env('MAIL_CENTRE_FAKE_SERVERS', false),

    // Most messages saved per folder in one sync run; the rest follow on the next run.
    'batch_size' => (int) env('MAIL_CENTRE_BATCH_SIZE', 200),

    // Longest one folder is read in one run, counted from the moment its lock is taken (listing it, asking again for
    // held emails and reading new ones all share this time); the rest follow on the next run. Its lock lasts
    // longer by the slowest step that may already be under way (MailboxSync::lockSeconds), so a check that was
    // stopped half-way blocks that folder for about two and a half minutes at most.
    'folder_seconds' => (int) env('MAIL_CENTRE_FOLDER_SECONDS', 40),

    // OPS-MEM: the largest email brought in whole (KB). A bigger one arrives as a short notice with its sender,
    // subject and date, because loading it would take several times its size in memory. 0 switches the limit off.
    'max_message_kb' => (int) env('MAIL_CENTRE_MAX_MESSAGE_KB', 10240),

    // Back-off after failed syncs: 2, 4, 8 … minutes, never more than this.
    'max_backoff_minutes' => 60,

    // Where the original messages and opened attachments are kept (private).
    'disk' => env('MAIL_CENTRE_DISK', env('FILESYSTEM_DISK', 'local')),

    // Sending (MAIL-02): attachment limits.
    'max_attachment_kb' => 10240,
    'max_attachments_total_kb' => 20480,
    'max_recipients' => 50,

    // Safety while testing: when set (comma-separated), email is sent only to these addresses and anything
    // else is refused. The laptop uses the test mailbox only. Leave empty on the live site.
    'allowed_recipients' => array_values(array_filter(array_map(
        fn (string $address): string => strtolower(trim($address)),
        explode(',', (string) env('MAIL_CENTRE_ALLOWED_RECIPIENTS', '')),
    ))),

];
