<?php

return [
    'attendance_shortage_threshold' => (int) env('LMS_ATTENDANCE_THRESHOLD', 75),

    'grading_scale' => [
        'type' => env('LMS_GRADING_SCALE', 'letter_and_10pt_cgpa'),
        'grades' => [
            ['grade' => 'A+', 'min_percentage' => 90, 'grade_point' => 10.0],
            ['grade' => 'A',  'min_percentage' => 80, 'grade_point' => 9.0],
            ['grade' => 'B+', 'min_percentage' => 70, 'grade_point' => 8.0],
            ['grade' => 'B',  'min_percentage' => 60, 'grade_point' => 7.0],
            ['grade' => 'C',  'min_percentage' => 50, 'grade_point' => 6.0],
            ['grade' => 'D',  'min_percentage' => 40, 'grade_point' => 5.0],
            ['grade' => 'F',  'min_percentage' => 0,  'grade_point' => 0.0],
        ],
    ],

    'enrolment' => [
        'student_self_unenroll' => (bool) env('LMS_STUDENT_SELF_UNENROLL', false),
    ],

    'attachments_disk' => env('LMS_ATTACHMENTS_DISK', 'local'),

    'providers' => [
        'storage' => env('FILESYSTEM_DISK', 'local'),
        'mail' => env('MAIL_MAILER', 'smtp'),
        'live_class' => env('LMS_LIVE_CLASS_PROVIDER', 'jitsi'),
        'ai' => env('LMS_AI_PROVIDER', 'disabled'),
    ],
];
