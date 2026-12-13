<?php
// =====================================================================================
//  CONTROL APP SETTINGS  (Ellie: edit prices and Throne links here, OR in Owner > Control > Settings)
//  Anything saved in the Owner panel overrides the values in this file.
//  Prices are in pounds. Links must be https Throne / LoyalFans links.
// =====================================================================================
return [
    'prices' => [
        'enrol'  => 50,    // enrolment, covers the first week
        'weekly' => 20,    // ongoing control, per week
        'buyout' => 150,   // buy your freedom back
    ],
    'links' => [
        // THRONE LINK PLACEHOLDERS: swap any of these for a specific Throne item link.
        'enrol'  => 'https://throne.com/worshipjorja/item/01C50571-2C14-4D5B-A01D-18EC18ED96BD',  // £50 enrolment
        'weekly' => 'https://throne.com/worshipjorja/item/D425682B-CA6C-4BEA-8BEA-9C073C03744D',  // £20 weekly
        'buyout' => 'https://throne.com/worshipjorja/item/39E3076E-1EC0-4B47-891E-A1F641E8A935',  // £150 buyout
        'addons' => 'https://throne.com/worshipjorja',                                             // add-ons + paying off what they owe
    ],
    'fallback_link' => 'https://throne.com/worshipjorja',
    // Paid add-ons (key => label, price, emoji, blurb). Editable in the Owner panel too.
    'addons' => [
        'lockdown' => ['label' => 'Extra lockdown time', 'price' => 20, 'emoji' => '🔒', 'blurb' => '+24 hours locked out, because you asked for it.'],
        'ping'     => ['label' => 'Location ping',       'price' => 10, 'emoji' => '📍', 'blurb' => 'I demand where you are, you send it. Instantly.'],
        'anydesk'  => ['label' => "30-min AnyDesk \"I'm in your phone\" session", 'price' => 50, 'emoji' => '💻', 'blurb' => 'Live, on your screen, poking through your apps.'],
        'kidslox'  => ['label' => 'Kidslox real-control tier', 'price' => 25, 'emoji' => '📱', 'blurb' => 'Per week, on top. Real limits, real blocks, from my phone.'],
    ],
    'buyout_days'   => 30,   // default buyout countdown after enrolment (days)
    'lock_grace_h'  => 2,    // hours after a lockdown ends to tap "I obeyed" before it counts as missed
    'withdraw_auto_days' => 7, // withdrawal requests are auto-deleted after this many days if not processed
];
