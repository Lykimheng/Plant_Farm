<?php

return [

    // Shown on the public privacy, terms and support pages. Keep them the same
    // as HelpContact in the app (Features/Profile/Help/HelpView.swift).
    'support_email' => env('SUPPORT_EMAIL', 'support@plantfarm.app'),
    'support_phone' => env('SUPPORT_PHONE', '+855 23 999 123'),

    // Times are stored in UTC. The admin panel and the driver portal show them,
    // and work out "today", in the shop's own time zone.
    'timezone' => env('SHOP_TIMEZONE', 'Asia/Phnom_Penh'),

];
