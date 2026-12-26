<?php

return [
    'base_dir' => env('COMIC_BASE_DIR', storage_path('app/comics')),
    'thumb_dir' => env('COMIC_THUMB_DIR', public_path('thumbs')),

    // Listening. The button appears only where Piper and both voices are installed.
    'audio' => [
        'dir' => env('COMIC_AUDIO_DIR', storage_path('app/audio')),
        'piper' => env('COMIC_AUDIO_PIPER', '/opt/piper/bin/piper'),
        'voice_dir' => env('COMIC_AUDIO_VOICE_DIR', '/opt/piper/voices'),
        'voices' => [
            'ml' => env('COMIC_AUDIO_VOICE_ML', 'ml_IN-meera-medium'),
            'en' => env('COMIC_AUDIO_VOICE_EN', 'en_US-lessac-medium'),
        ],
        'ocr_languages' => env('COMIC_AUDIO_OCR', 'mal+eng'),
        'queue' => env('COMIC_AUDIO_QUEUE', 'default'),
    ],
];
