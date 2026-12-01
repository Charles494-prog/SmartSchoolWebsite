<?php

// Settings screens shared with the setup wizard (Group 3: log retention, schedules, departments, re-run wizard, presets, divisions).
return [
    'log_title' => 'Activity log',
    'log_intro' => 'The log shows who changed what, which helps in audits. Each entry is one more row in the database: about :n a day at your school right now. Up to roughly 10,000 a day is fine on an ordinary office computer with an SSD.',
    'log_heavy' => 'Your school writes more than 10,000 log rows a day. Use "Important changes only" or a shorter period, or move the database to a separate server.',
    'log_what' => 'What to record',
    'log_all' => 'Everything',
    'log_all_help' => 'Every change to every record. Best for audits.',
    'log_critical' => 'Important changes only',
    'log_critical_help' => 'Payments, grades, student records, accounts and settings.',
    'log_off' => 'Off',
    'log_off_help' => 'Only security events: sign-ins, exports, backups and permission changes. These are always recorded.',
    'log_keep' => 'Keep routine log entries for',
    'log_keep_help' => 'Older entries are deleted every night at 2:00 AM. Security events are never deleted. Estimated size at this rate:',
    'log_rows' => 'rows',
    'log_off_note' => 'Routine changes are not recorded, so there is nothing to keep. Security events are always kept.',
    'keep_m6' => '6 months',
    'keep_y1' => '1 year',
    'keep_y2' => '2 years (recommended)',
    'keep_y5' => '5 years',
    'keep_y10' => '10 years',
    'rerun_title' => 'Run setup wizard again',
    'rerun_help' => 'Walk through every part again. Nothing is deleted: each part opens with your current settings, and only what you save changes.',
    'rerun' => 'Run setup wizard again',
];
