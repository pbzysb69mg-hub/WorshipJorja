<?php
// Advent Tasks: task text lives here (private/ is never served) and is only released by api/advent.php once a day has unlocked.
declare(strict_types=1);

const ADVENT_TZ = 'Europe/London';
const ADVENT_THRONE = 'https://throne.com/worshipjorja';
const ADVENT_THRONE_10 = 'https://throne.com/worshipjorja/item/823B9D35-66BD-40CD-8F04-645CDA9F822F';
const ADVENT_TRIBUTE = 10;
const ADVENT_X = 'worshipjorja';
const ADVENT_FIRST = 10;
const ADVENT_LAST = 25;

/**
 * Unix time a day unlocks: 00:00 (midnight) Europe/London.
 * Day 10 opened early on 9 Dec (launch day). After that a new door opens every night at midnight UK time:
 * Day 11 on 10 Dec, Day 12 on 11 Dec, ... Day 25 on 24 Dec (open for Christmas Day).
 */
function advent_unlock_ts(int $day): int {
    $dom = $day <= ADVENT_FIRST ? 9 : $day - 1;
    $dt = new DateTimeImmutable(sprintf('2026-12-%02d 00:00:00', $dom), new DateTimeZone(ADVENT_TZ));
    return $dt->getTimestamp();
}

function advent_unlock_label(int $day): string {
    $dt = (new DateTimeImmutable('@' . advent_unlock_ts($day)))->setTimezone(new DateTimeZone(ADVENT_TZ));
    return $dt->format('j M');
}

function advent_is_open(int $day, ?int $now = null): bool {
    return $day >= ADVENT_FIRST && $day <= ADVENT_LAST && ($now ?? time()) >= advent_unlock_ts($day);
}

/** Day => [title, task, tribute amount in pounds]. All tributes are the £10 Throne item. */
function advent_tasks(): array {
    return [
    10 => ['Welcome to the Naughty List 🎀',
        "Welcome to my naughty list, pet. Day 10 and you're already late, so let's get you started. Say out loud (somewhere private, I'm not cruel): \"I am Goddess Jorja's festive wallet.\" Say it like you mean it. Oh, and you do this task naked or in sissy wear, a G-string at minimum. 🎀 Then send your £10 tribute on Throne. Bratty bonus: put a line in the Throne note about why you deserve a gold star. Spoiler: you don't, but I like reading them.", 10],
    11 => ['Lock-Screen Loser 📱',
        "Save today's pic of me and make it your phone's lock screen for the next 24 hours. Every time you check your phone you'll see exactly who owns your attention. Don't swap it back early, I'll know. 😘 Tribute £10 on Throne for the privilege of looking at me all day. Do this naked or in sissy wear, a G-string at minimum. 🎀", 11],
    12 => ['Lines, Loser ✍️',
        "Grab a toothbrush, some cleaner and get down on your hands and knees, naked or in sissy wear, a G-string at minimum. 🎀 Scrub your toilet until it sparkles, rim and all, like the good little toilet slave you are. Afterwards wash your hands properly, then write \"I am Goddess Jorja's toilet slave\" 20 times on paper and snap a photo of the page (no face, no name). Then a £10 tribute for the paper cuts to your ego (not your fingers, be gentle with yourself).", 12],
    13 => ['Grovel Tweet 🐑',
        "Time to post your most pathetic compliment about me. Tag @worshipjorja, use at least three emojis, and make it embarrassingly over the top. Use an anonymous account if you like, I only care about the groveling. Then tribute £10 on Throne. Do this naked or in sissy wear, a G-string at minimum. 🎀", 13],
    14 => ['Window-Shopping Isn\'t Free 🛍️',
        "Browse my Throne wishlist right now. Pick the one thing you'd buy me if you were rich enough to deserve me. Then tell me in the Throne note which one it was and why I'd love it. If it's out of budget, send a £10 tribute instead and feel small about it. Only spend what you can comfortably afford, good boys know their limits. Do this naked or in sissy wear, a G-string at minimum. 🎀", 14],
    15 => ['Kneel and Thank 🙏',
        "Kneel on a cushion or the floor in front of your (flushed) toilet, naked or in sissy wear, a G-string at minimum. 🎀 Lean your head over the bowl, no touching the water and no drinking anything, and write me a grovelling apology letter for being such a pathetic little wallet. Read it out loud when you're done. Send me one line from it with your £10 tribute.", 15],
    16 => ['Pink Fit Check 💗',
        "Wear something pink or festive at home for the rest of the day: a sock, a scrunchie, a ridiculous Santa hat, anything. No face needed in the photo. Post it on X tagging @worshipjorja with \"Dressed up for Goddess Jorja 🎀\". Tribute £10 on Throne for being such a silly little elf. Do this naked or in sissy wear, a G-string at minimum. 🎀", 16],
    17 => ['Confession Time 🤫',
        "Time to get something off your chest. Using a washable marker, write \"TOILET SLAVE\" on your thigh or stomach, naked or in sissy wear, a G-string at minimum. 🎀 Then write your most embarrassing confession about how much I affect your spending (no real names, no personal details). Members can drop it on the Confession Wall. Everyone else, say it out loud to your mirror and cringe. Wash the marker off afterwards. Then a £10 tribute on Throne, because confessing without paying is just talking.", 17],
    18 => ['Dear Santa, Dear Goddess 🎅',
        "Write a letter to Santa. Tell him you've been a very silly boy this year and you'd like to be Goddess Jorja's good boy for Christmas instead of anything he can bring. Read it out loud, then post your favourite line on X tagging @worshipjorja. Tribute £10 on Throne, delivered faster than any reindeer. Do this naked or in sissy wear, a G-string at minimum. 🎀", 18],
    19 => ['Silent Night, Obedient Night 🕯️',
        "Find a pair of your dirty, worn socks. Naked or in sissy wear, a G-string at minimum, 🎀 sit still for 10 minutes with those socks draped over your face, no scrolling, no snacks, no distractions. Just look at today's pic of me (through the stink, if you can) and think about how lucky you are to be allowed on my naughty list. Don't put them in your mouth. When the timer goes off, say \"Thank you, Goddess\" and send a £10 tribute on Throne for being a patient little pet.", 19],
    20 => ['The 12 Days of Jorja 🎶',
        "A festive parody for you. Write 12 lines in the style of \"On the twelfth day of Christmas my Goddess gave to me...\" with a silly line each. Keep it fun and non-graphic. Post your best one on X tagging @worshipjorja. Then send a £10 tribute on Throne as your fee for taking up my attention. Do this naked or in sissy wear, a G-string at minimum. 🎀", 20],
    21 => ['Wishlist Reality Check 🎁',
        "Longest night of the year and I'm feeling generous (to myself). Open my Throne wishlist and buy me something. Anything you can comfortably afford, even the cheapest thing, I'm judging effort here. If you can't, send a £10 tribute instead, and say \"Sorry I'm broke, Goddess\" in the note. Do this naked or in sissy wear, a G-string at minimum. 🎀", 21],
    22 => ['The Humble Stocking 🧦',
        "Clean your toilet seat with bleach, then rinse it thoroughly with clean water until there's no bleach left. Naked or in sissy wear, a G-string at minimum, 🎀 kneel down and give that freshly cleaned, rinsed seat one little kiss, then say \"Thank you, Goddess Jorja, for letting me be your toilet slave.\" Hang a sock or stocking somewhere at home with a note: \"For Goddess Jorja\". A £10 tribute on Throne goes in your imaginary stocking.", 22],
    23 => ['Yes Goddess Spam 💬',
        "Go to my X profile. Like and repost three of my posts and reply \"Yes Goddess\" under each. Make your replies cute, not creepy, and don't be rude to other people. Then a £10 tribute on Throne, because Christmas Eve Eve is not a day off from worship. Do this naked or in sissy wear, a G-string at minimum. 🎀", 23],
    24 => ['CHRISTMAS EVE: The Grand Ceremony 👑🎄',
        "The big one, my little elves. Tonight you do ALL of this: put on something pink or festive, kneel on a cushion (or sit tall if you can't) and write \"I live to serve Goddess Jorja\" 24 times. Post a thank-you on X tagging @worshipjorja, and pick something from my Throne wishlist. Send the £10 Christmas Eve tribute, or more if you're feeling generous. Santa won't be getting any of it, he's not on my list. Do this naked or in sissy wear, a G-string at minimum. 🎀", 24],
    25 => ['CHRISTMAS DAY: Worship Day 🎁👑',
        "Merry Christmas, my favourite little wallets. The grandest day of the calendar and it's all about me. Open the Throne wishlist and spoil me with a gift, or send the £10 tribute, or more if you're feeling generous (only ever within what you can afford). Put my pic on your lock screen one last time. Then post on X: \"Merry Christmas to my Goddess Jorja, thank you for letting me serve you 🎀\" tagging @worshipjorja. You've been so good. Good boys get a gold star from me. 💖 Do this naked or in sissy wear, a G-string at minimum. 🎀", 25],
    ];
}
