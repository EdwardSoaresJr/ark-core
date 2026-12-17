<?php

return [

    'sip_provisioning' => [
        'default_password' => env('VOICE_SIP_DEFAULT_PASSWORD'),
        'passwords' => [
            '101' => env('PJSIP_101_PASSWORD'),
            '102' => env('PJSIP_102_PASSWORD'),
            'desk1' => env('VOICE_SIP_DESK1_PASSWORD'),
            'desk2' => env('VOICE_SIP_DESK2_PASSWORD'),
        ],
    ],

    'sip_outbound' => [
        // North American area codes outside the US and Canada that desk phones may dial, comma separated.
        // Empty by default: Caribbean, Atlantic and Pacific NANP destinations stay blocked.
        'allowed_area_codes' => array_values(array_filter(array_map('trim', explode(',', (string) env('TELEPHONY_SIP_OUTBOUND_ALLOWED_AREA_CODES', ''))))),

        // Desk SIP outbound recording. Defaults ON so eligible connected calls are recorded when the
        // shop's record_outbound_calls setting (and disclosure) allow it. Set TELEPHONY_SIP_OUTBOUND_RECORDING=false
        // only as an explicit ops kill switch — not as the normal posture.
        'recording' => filter_var(env('TELEPHONY_SIP_OUTBOUND_RECORDING', true), FILTER_VALIDATE_BOOL),
    ],

];
