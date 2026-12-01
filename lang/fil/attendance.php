<?php

return [
    // Class sessions
    'already_started' => 'Naka-start na ang attendance ng class na ito ngayong araw. Ituloy mo lang kung saan ka huminto.',
    'no_class_today' => 'Walang pasok ngayon (:reason), kaya hindi puwedeng mag-start ng attendance.',
    'started' => 'Naka-start na ang session. Late na ang darating pagkalipas ng :time.',
    'started_qr' => 'Naka-start na ang QR session. Late na ang darating pagkalipas ng :time.',
    'start_first' => 'I-start muna ang attendance ngayong araw bago mag-save.',
    'other_day' => 'Ibang araw kinuha ang attendance na ito, kaya hindi na-save.',
    'not_your_class' => 'Hindi mo ito class. Ang teacher nito, ang substitute ngayong araw, o ang registrar lang ang puwedeng kumuha ng attendance.',
    'saved' => 'Na-save ang attendance.',
    'saved_closed' => 'Na-save ang attendance at sarado na ang session.',

    // Checklist
    'status' => ['present' => 'Present', 'late' => 'Late', 'absent' => 'Absent', 'excused' => 'Excused', 'none' => 'Wala pang marka'],
    'tap_to_change' => 'I-tap para palitan',
    'mark_all_present' => 'I-mark na present ang natitira',
    'search' => 'Hanapin ang student',
    'filter_all' => 'Lahat',
    'unsaved' => '{1} :count pagbabago na hindi pa na-save|[2,*] :count pagbabago na hindi pa na-save',
    'no_match' => 'Walang student na tugma sa hinanap mo.',
    'save' => 'I-save ang attendance',
    'saving' => 'Sine-save…',

    // Scanner
    'scan_stale' => 'Galing sa ibang araw ang naka-queue na scan na ito, kaya hindi na-record.',
    'cam_insecure_title' => 'Naka-block ang camera sa address na ito',
    'cam_insecure_body' => 'Pinapayagan lang ng browser ang camera sa secure (https://) na address o sa mismong server computer. Binuksan mo ang :origin gamit ang http:// lang, na normal sa LAN ng school.',
    'cam_insecure_fix' => 'Paano ayusin: gumamit ng USB QR scanner o i-type ang student number sa ibaba; buksan ang scanner sa server computer (localhost); o hilingin sa admin na i-on ang HTTPS o secure tunnel para sa address ng school.',
    'cam_denied' => 'Hindi pinayagan ang camera. I-tap ang camera icon sa address bar, piliin ang Allow, tapos i-start ulit ang camera.',
    'cam_none' => 'Walang nakitang camera sa device na ito. Magkabit ng webcam, o gumamit ng USB QR scanner.',
    'cam_busy' => 'May ibang app o tab na gumagamit ng camera. Isara muna iyon, tapos i-start ulit ang camera.',
    'cam_other' => 'Hindi ma-start ang camera. Subukan ulit, o gumamit ng USB QR scanner.',
    'torch_on' => 'I-on ang flashlight',
    'torch_off' => 'I-off ang flashlight',
    'switch_camera' => 'Palitan ang camera (harap/likod)',
    'result' => [
        'present' => 'Naka-check IN',
        'late' => 'Naka-check IN – late',
        'out' => 'Naka-check OUT',
        'already' => 'Na-scan na',
        'unknown' => 'Hindi nakita',
        'wrong_class' => 'Ibang section',
        'inactive' => 'Hindi active',
        'invalid' => 'Invalid na code',
        'stale' => 'Hindi na-record',
        'queued' => 'Naka-save offline – ipapadala pagbalik ng internet',
        'network' => 'May problema sa connection – subukan ulit',
    ],
    'queued_count' => '{1} :count scan na naghihintay ipadala|[2,*] :count scan na naghihintay ipadala',
];
