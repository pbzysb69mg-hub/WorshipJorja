<?php
// Payment-processor postback / webhook (CCBill now, Segpay later): creates the unlock and emails the access link.
//
//   POST /api/payment-webhook.php?p=ccbill      (default)
//   POST /api/payment-webhook.php?p=segpay
//
// SECURITY: nothing is accepted unless verify_request() says the call really came from the processor.
//   * PRODUCTION mode: verify_request() is a TODO and returns false, so EVERYTHING is rejected (403) until
//     real processor credentials are added and the TODOs below are finished.
//   * TEST mode: only a request carrying the secret test key (header X-Test-Key) is accepted, so the
//     pipeline can be exercised without a processor.
declare(strict_types=1);
require __DIR__ . '/../private/lib.php';

function reject(int $code = 403): never { json_out($code, ['ok' => false]); }

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { reject(405); }
$processor = strtolower((string)($_GET['p'] ?? 'ccbill'));
if (!in_array($processor, ['ccbill', 'segpay'], true)) { reject(400); }

/** Body as an array: JSON (CCBill webhooks) or form fields (CCBill approval post / Segpay postback), plus the query string. */
function request_data(): array {
    $raw = (string)file_get_contents('php://input');
    $data = [];
    if (stripos((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'json') !== false) {
        $j = json_decode($raw, true);
        if (is_array($j)) { $data = $j; }
    } else {
        $data = $_POST;
    }
    return $data + $_GET;
}

/**
 * Is this request really from the processor?
 *
 * TODO(CCBill): once CCBill approves the account, verify in one or more of these ways, then return true:
 *   - source IP is in CCBill's published webhook IP list (note: the host's proxy may hide the real IP, so
 *     prefer a secret in the URL path/query that only CCBill knows: ?p=ccbill&s=<long random secret>),
 *   - for Dynamic Pricing / approval posts: compare the digest. responseDigest = md5(subscriptionId . "1" . SALT)
 *     (use cfg()['ccbill']['salt']; compare with hash_equals),
 *   - clientAccnum / clientSubacc in the payload match cfg()['ccbill'].
 * TODO(Segpay): verify Segpay's postback signature/secret per their docs.
 */
function verify_request(string $processor, array $data): bool {
    if (pay_mode() === 'test') {
        $keyHash = (string)(cfg()['test_key_hash'] ?? '');
        $given = (string)($_SERVER['HTTP_X_TEST_KEY'] ?? '');
        return $keyHash !== '' && $given !== '' && hash_equals($keyHash, hash('sha256', $given));
    }
    return false; // TODO: real signature / salt verification. Until then production rejects everything.
}

try {
    $data = request_data();
    if (rate_count('webhook', 3600) >= 300) { reject(429); }
    rate_record('webhook');
    if (!verify_request($processor, $data)) { reject(403); }

    // ---- Normalise the processor's fields (TODO: confirm exact field names against CCBill / Segpay docs) ----
    $event = (string)($data['eventType'] ?? 'NewSaleSuccess');   // CCBill webhooks use eventType; approval posts have none
    if ($event !== 'NewSaleSuccess') { json_out(200, ['ok' => true, 'ignored' => $event]); }
    $email = strtolower(trim((string)($data['email'] ?? $data['customerEmail'] ?? '')));
    $txn = trim((string)($data['transactionId'] ?? $data['subscriptionId'] ?? $data['transid'] ?? ''));
    $videoId = (string)($data['X-videoId'] ?? $data['videoId'] ?? '');
    if ($videoId === '') {                                         // otherwise map the processor product id
        $pid = (string)($data['productId'] ?? $data['formName'] ?? $data['subscriptionTypeId'] ?? '');
        foreach (videos_all() as $v) { if ($pid !== '' && (string)($v['processor_product_id'] ?? '') === $pid) { $videoId = (string)$v['id']; } }
    }
    $video = video_find($videoId);
    if (!valid_email($email) || $txn === '' || !$video) { reject(422); }

    $amount = isset($data['billedInitialPrice']) ? (float)$data['billedInitialPrice'] : (float)$video['price_gbp'];
    // The consent tick is captured on our own checkout page before the customer is sent to the processor.
    $u = create_unlock($email, $videoId, $processor, $txn, $amount, false);
    $mailed = send_access_mail($email, (string)$video['title'], $u['token'], $u['lib_token']);

    $resp = ['ok' => true, 'emailed' => $mailed];
    if (pay_mode() === 'test') { $resp['access_url'] = access_url($u['token']); }   // never returned in production
    json_out(200, $resp);
} catch (Throwable $ex) {
    error_log('webhook error: ' . $ex->getMessage());
    reject(500);
}
