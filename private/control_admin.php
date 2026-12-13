<?php
// Owner-panel helpers for the Control App (alert card shared by admin/index.php and admin/control.php).
declare(strict_types=1);
require_once __DIR__ . '/control_lib.php';

const CTL_ADMIN_CSS = '
 .ctl-alert { border-radius: 18px; padding: 16px 18px; margin: 0 0 1.4rem; background: linear-gradient(135deg, rgba(255,40,90,0.22), rgba(255,0,170,0.14)); border: 1px solid #ff3c78; box-shadow: 0 0 22px rgba(255,40,110,0.25); }
 .ctl-alert h2 { margin: 0 0 10px !important; font-family: "Space Grotesk", sans-serif; font-size: 1.15rem !important; color: #ffd3e6 !important; }
 .ctl-alert .cnt { background: #ff2f6d; color: #fff; border-radius: 9999px; padding: 1px 9px; font-size: 0.85rem; margin-left: 6px; }
 .ctl-arow { display: flex; flex-wrap: wrap; gap: 6px 10px; align-items: center; padding: 9px 0; border-top: 1px solid rgba(255,255,255,0.1); }
 .ctl-arow:first-of-type { border-top: 0; }
 .ctl-arow .who { color: #ff9ed2; font-weight: 700; text-decoration: none; min-width: 110px; }
 .ctl-arow .lbl { flex: 1 1 220px; word-break: break-word; font-size: 0.9rem; } .ctl-arow .late { color: #ff8aa0; font-weight: 700; font-size: 0.85rem; white-space: nowrap; }
 .ctl-arow form { display: inline-flex; gap: 4px; margin: 0; align-items: center; }
 .ctl-arow select, .ctl-arow input { background: #1a0012; color: #fff; border: 1px solid rgba(255,158,210,0.6); border-radius: 9999px; padding: 4px 8px; font-size: 0.78rem; width: auto; }
 .qa { background: transparent; color: #fff; border: 1px solid rgba(255,255,255,0.35); border-radius: 9999px; padding: 5px 11px; cursor: pointer; font-size: 0.78rem; white-space: nowrap; }
 .qa.pun { border-color: #ff3c5a; color: #ffb3c2; } .qa.chk { border-color: #ffd86b; color: #ffd86b; } .qa.dis { color: #aaa; }
';

/** Red/pink "missed" alert card with quick actions. $base = path to admin/control.php from the current page. */
function control_alert_card(array $alerts, string $csrf, string $base = 'control.php', string $return = ''): string {
    if (!$alerts) { return ''; }
    $h = '<section class="ctl-alert" role="alert"><h2>🚨 Missed &amp; overdue<span class="cnt">' . count($alerts) . '</span></h2>';
    foreach ($alerts as $a) {
        $mid = (int)$a['member_id'];
        $hid = '<input type="hidden" name="csrf" value="' . e($csrf) . '"><input type="hidden" name="member" value="' . $mid . '"><input type="hidden" name="atype" value="' . e($a['type']) . '"><input type="hidden" name="aid" value="' . (int)$a['id'] . '"><input type="hidden" name="return" value="' . e($return) . '">';
        $h .= '<div class="ctl-arow"><a class="who" href="' . e($base) . '?toy=' . $mid . '">' . e((string)$a['handle']) . ' →</a>'
            . '<span class="lbl">' . e((string)$a['label']) . '</span><span class="late">' . e(ctl_ago((int)$a['overdue'])) . ' late</span>'
            . '<form method="post" action="' . e($base) . '">' . $hid . '<input type="hidden" name="action" value="punish"><select name="punish" aria-label="Punishment">'
            . '<option value="lock:12">🔒 Lockdown 12h</option><option value="lock:24">🔒 Lockdown 24h</option><option value="lock:48">🔒 Lockdown 48h</option>'
            . '<option value="fee:10">💸 Fine £10</option><option value="fee:20" selected>💸 Fine £20</option><option value="fee:50">💸 Fine £50</option></select><button class="qa pun" type="submit">Punish</button></form>'
            . '<form method="post" action="' . e($base) . '">' . $hid . '<input type="hidden" name="action" value="alert_checkin"><button class="qa chk" type="submit" title="Send: Explain yourself. Now. (60 min deadline)">⏰ New check-in</button></form>'
            . '<form method="post" action="' . e($base) . '">' . $hid . '<input type="hidden" name="action" value="dismiss"><button class="qa dis" type="submit">Dismiss</button></form></div>';
    }
    return $h . '</section>';
}
