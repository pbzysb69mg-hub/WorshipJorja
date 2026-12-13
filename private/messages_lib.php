<?php
// Private member <-> Jorja messaging. One 1-on-1 thread per member. Members write from messages.php,
// the owner reads and replies from admin/messages.php. Times are stored in UTC and shown in UK time.
declare(strict_types=1);
require_once __DIR__ . '/lib.php';

const MSG_MAX_CHARS = 2000;
const MSG_RATE_MAX = 5;          // member messages allowed ...
const MSG_RATE_WINDOW = 600;     // ... per this many seconds
const MSG_THREAD_VIEW = 300;     // newest messages shown in a thread

function messages_schema(): void {
    static $done = false;
    if ($done) { return; }
    $done = true;
    db()->exec("CREATE TABLE IF NOT EXISTS member_messages (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        member_id INT UNSIGNED NOT NULL,
        sender_role ENUM('member','owner') NOT NULL,
        body TEXT NOT NULL,
        is_read_by_owner TINYINT(1) NOT NULL DEFAULT 0,
        is_read_by_member TINYINT(1) NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL,
        KEY idx_member (member_id),
        KEY idx_created (created_at),
        KEY idx_unread_owner (is_read_by_owner),
        KEY idx_member_id (member_id, id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

/** Clean a message: normalise newlines, drop control chars and tags, cap blank lines. Returns '' if empty. */
function messages_clean(string $s): string {
    $s = str_replace(["\r\n", "\r"], "\n", $s);
    $s = preg_replace('/[\x00-\x09\x0B-\x1F\x7F]+/u', '', $s) ?? '';
    $s = trim(strip_tags($s));
    $s = preg_replace("/\n{3,}/", "\n\n", $s) ?? '';
    return $s;
}

function messages_uk_time(string $utc): string {
    try {
        return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Europe/London'))->format('j M Y, H:i');
    } catch (Throwable $ex) { return $utc; }
}

/** Replies from Jorja the member hasn't opened yet. */
function messages_unread_for_member(int $memberId): int {
    try {
        messages_schema();
        $st = db()->prepare("SELECT COUNT(*) FROM member_messages WHERE member_id = ? AND sender_role = 'owner' AND is_read_by_member = 0");
        $st->execute([$memberId]);
        return (int)$st->fetchColumn();
    } catch (Throwable $ex) { error_log('messages_unread_for_member: ' . $ex->getMessage()); return 0; }
}

/** Member messages the owner hasn't opened yet (all members). */
function messages_unread_for_owner(): int {
    try {
        messages_schema();
        return (int)db()->query("SELECT COUNT(*) FROM member_messages WHERE sender_role = 'member' AND is_read_by_owner = 0")->fetchColumn();
    } catch (Throwable $ex) { error_log('messages_unread_for_owner: ' . $ex->getMessage()); return 0; }
}

function messages_nav_badge(): string {
    $n = messages_unread_for_owner();
    return $n > 0 ? ' <span style="background:#ff00aa;color:#fff;border-radius:9999px;padding:1px 8px;font-size:0.75rem;font-weight:700">' . $n . '</span>' : '';
}

/** How many more messages this member may send right now. */
function messages_member_allowance(int $memberId): int {
    messages_schema();
    $st = db()->prepare("SELECT COUNT(*) FROM member_messages WHERE member_id = ? AND sender_role = 'member' AND created_at > (UTC_TIMESTAMP() - INTERVAL " . MSG_RATE_WINDOW . " SECOND)");
    $st->execute([$memberId]);
    return max(0, MSG_RATE_MAX - (int)$st->fetchColumn());
}

function messages_add(int $memberId, string $role, string $body): int {
    messages_schema();
    $fromMember = $role === 'member';
    db()->prepare('INSERT INTO member_messages (member_id, sender_role, body, is_read_by_owner, is_read_by_member, created_at) VALUES (?,?,?,?,?,?)')
        ->execute([$memberId, $fromMember ? 'member' : 'owner', $body, $fromMember ? 0 : 1, $fromMember ? 1 : 0, now_utc()]);
    return (int)db()->lastInsertId();
}

/** Newest MSG_THREAD_VIEW messages of a member's thread, oldest first. */
function messages_thread(int $memberId): array {
    messages_schema();
    $st = db()->prepare('SELECT id, sender_role, body, is_read_by_owner, is_read_by_member, created_at FROM member_messages WHERE member_id = ? ORDER BY id DESC LIMIT ' . MSG_THREAD_VIEW);
    $st->execute([$memberId]);
    return array_reverse($st->fetchAll());
}

function messages_mark_read_by_member(int $memberId): void {
    messages_schema();
    db()->prepare("UPDATE member_messages SET is_read_by_member = 1 WHERE member_id = ? AND sender_role = 'owner' AND is_read_by_member = 0")->execute([$memberId]);
}

function messages_mark_read_by_owner(int $memberId): void {
    messages_schema();
    db()->prepare("UPDATE member_messages SET is_read_by_owner = 1 WHERE member_id = ? AND sender_role = 'member' AND is_read_by_owner = 0")->execute([$memberId]);
}

function messages_delete_one(int $messageId): void {
    messages_schema();
    db()->prepare('DELETE FROM member_messages WHERE id = ?')->execute([$messageId]);
}

function messages_delete_for_member(int $memberId): void {
    messages_schema();
    db()->prepare('DELETE FROM member_messages WHERE member_id = ?')->execute([$memberId]);
}
