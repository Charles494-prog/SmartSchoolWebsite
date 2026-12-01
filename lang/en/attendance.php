<?php

return [
    // Class sessions
    'already_started' => 'Attendance for this class is already started today. You can continue where you left off.',
    'no_class_today' => 'No classes today (:reason), so attendance cannot be started.',
    'started' => 'Session started. Students are late after :time.',
    'started_qr' => 'QR session started. Students are late after :time.',
    'start_first' => 'Start today\'s attendance first, then save.',
    'other_day' => 'This attendance was taken on another day, so it was not saved.',
    'not_your_class' => 'This is not your class. Only its teacher, a substitute covering it today, or the registrar can take its attendance.',
    'saved' => 'Attendance saved.',
    'saved_closed' => 'Attendance saved and the session is closed.',

    // Checklist
    'status' => ['present' => 'Present', 'late' => 'Late', 'absent' => 'Absent', 'excused' => 'Excused', 'none' => 'Not marked'],
    'tap_to_change' => 'Tap to change',
    'mark_all_present' => 'Mark the rest present',
    'search' => 'Search students',
    'filter_all' => 'All',
    'unsaved' => '{1} :count unsaved change|[2,*] :count unsaved changes',
    'no_match' => 'No student matches your search.',
    'save' => 'Save attendance',
    'saving' => 'Saving…',

    // Scanner
    'scan_stale' => 'This queued scan is from another day, so it was not recorded.',
    'cam_insecure_title' => 'The camera is blocked on this address',
    'cam_insecure_body' => 'Browsers only allow the camera on secure (https://) addresses or on the server computer itself. You opened :origin over plain http://, which is normal on a school LAN.',
    'cam_insecure_fix' => 'Ways to fix it: use a USB QR scanner or type the student number below; open the scanner on the server computer (localhost); or ask the admin to turn on HTTPS or a secure tunnel for the school address.',
    'cam_denied' => 'Camera permission was refused. Tap the camera icon in the address bar, choose Allow, then start the camera again.',
    'cam_none' => 'No camera was found on this device. Plug in a webcam, or use a USB QR scanner.',
    'cam_busy' => 'Another app or tab is using the camera. Close it, then start the camera again.',
    'cam_other' => 'The camera could not start. Try again, or use a USB QR scanner.',
    'torch_on' => 'Turn on flashlight',
    'torch_off' => 'Turn off flashlight',
    'switch_camera' => 'Switch front/back camera',
    'result' => [
        'present' => 'Checked IN',
        'late' => 'Checked IN – late',
        'out' => 'Checked OUT',
        'already' => 'Already scanned',
        'unknown' => 'Not found',
        'wrong_class' => 'Wrong section',
        'inactive' => 'Not active',
        'invalid' => 'Invalid code',
        'stale' => 'Not recorded',
        'queued' => 'Saved offline – will send when back online',
        'network' => 'Connection problem – try again',
    ],
    'queued_count' => '{1} :count scan waiting to send|[2,*] :count scans waiting to send',
];
