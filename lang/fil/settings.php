<?php

// Settings screens shared with the setup wizard (Group 3). Natural Taglish; technical terms stay English.
return [
    'log_title' => 'Activity log',
    'log_intro' => 'Makikita sa log kung sino ang nagbago ng ano, para madali ang audit. Bawat entry ay isang row sa database: mga :n bawat araw sa school mo ngayon. Okay lang ang hanggang mga 10,000 bawat araw sa ordinaryong office computer na may SSD.',
    'log_heavy' => 'Lampas 10,000 log rows bawat araw ang naisusulat ng school mo. Piliin ang "Mahahalagang pagbabago lang" o mas maikling panahon, o ilipat ang database sa hiwalay na server.',
    'log_what' => 'Ano ang ire-record',
    'log_all' => 'Lahat',
    'log_all_help' => 'Bawat pagbabago sa bawat record. Pinakamaganda para sa audit.',
    'log_critical' => 'Mahahalagang pagbabago lang',
    'log_critical_help' => 'Bayad, grades, student records, accounts at settings.',
    'log_off' => 'Off',
    'log_off_help' => 'Security events lang: login, export, backup at pagbabago ng permission. Laging nire-record ang mga ito.',
    'log_keep' => 'Itago ang routine log entries nang',
    'log_keep_help' => 'Binubura ang mas lumang entries tuwing 2:00 AM. Hindi kailanman binubura ang security events. Tantiyang laki sa ganitong bilis:',
    'log_rows' => 'rows',
    'log_off_note' => 'Hindi nire-record ang routine na pagbabago, kaya walang itatago. Laging naitatago ang security events.',
    'keep_m6' => '6 na buwan',
    'keep_y1' => '1 taon',
    'keep_y2' => '2 taon (recommended)',
    'keep_y5' => '5 taon',
    'keep_y10' => '10 taon',
    'rerun_title' => 'Patakbuhin ulit ang setup wizard',
    'rerun_help' => 'Dadaanan ulit ang bawat part. Walang mabubura: bubukas ang bawat part na may kasalukuyang settings mo, at ang isine-save mo lang ang magbabago.',
    'rerun' => 'Patakbuhin ulit ang setup wizard',
];
