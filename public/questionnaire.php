<?php
// TRC website applicant questionnaire: emails the answers to the Mentor Facilitator (copy to the
// Membership Secretary). Runs on the club's NetFirms hosting. Nothing is stored except a
// short-lived per-visitor counter (to slow down spam) in the server's temp folder.
// Managed in GitHub (public/questionnaire.php). Edit there, not on the server.

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function reply($ok, $msg = '', $code = 200) {
    http_response_code($code);
    echo json_encode(['success' => $ok ? 'true' : 'false', 'message' => $msg]);
    exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') reply(false, 'POST only', 405);

$domain = 'torontorevolverclub.com';
$to = "mentor@$domain";
$cc = "membershipsecretary@$domain";

$origin = $_SERVER['HTTP_ORIGIN'] ?? ($_SERVER['HTTP_REFERER'] ?? '');
if ($origin !== '' && !preg_match('#^https?://(www\.)?torontorevolverclub\.(com|ca)(/|$)#i', $origin)) reply(false, 'Not allowed', 403);
if (!empty($_POST['_honey'])) reply(true);

$one = function ($v, $max) {
    if (is_array($v)) $v = implode(', ', $v);
    return mb_substr(trim(str_replace("\0", '', (string)$v)), 0, $max);
};
$name  = $one($_POST['Full_name'] ?? '', 100);
$email = $one($_POST['email'] ?? '', 200);
if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $name . $email)) reply(false, 'Please give your full name and a valid email.', 400);

// Rate limit: max 3 questionnaires per visitor per 10 minutes.
$ip = $_SERVER['REMOTE_ADDR'] ?? 'x';
$f = sys_get_temp_dir() . '/trc_q_' . md5($ip);
$now = time();
$hits = array_filter(array_map('intval', @file($f, FILE_IGNORE_NEW_LINES) ?: []), fn($t) => $t > $now - 600);
if (count($hits) >= 3) reply(false, 'Too many submissions. Please try again in a few minutes.', 429);
$hits[] = $now;
@file_put_contents($f, implode("\n", $hits));

// Every answer, in the order the form sent it. (PHP turns spaces in field names into _ .)
$lines = [];
$total = 0;
foreach ($_POST as $k => $v) {
    if (in_array($k, ['_honey', '_subject', '_template', '_cc'], true)) continue;
    $label = str_replace('_', ' ', $k);
    $val = $one($v, 4000);
    $total += strlen($val);
    if ($total > 30000) break;
    $lines[] = "$label:\n" . ($val === '' ? '(blank)' : $val) . "\n";
}

$subject = 'New applicant questionnaire: ' . $name;
$body = "New applicant questionnaire from the TRC website\n\n" . implode("\n", $lines)
      . "\n--\nReply to this email to answer $name directly.\n";
$headers = "From: TRC Website <webmaster@$domain>\r\n"
         . "Cc: $cc\r\n"
         . "Reply-To: " . str_replace(['"', '<', '>'], '', $name) . " <$email>\r\n"
         . "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\nX-Mailer: TRC-website";
$enc = '=?UTF-8?B?' . base64_encode($subject) . '?=';
$ok = @mail($to, $enc, $body, $headers, '-f webmaster@' . $domain);
if (!$ok) $ok = @mail($to, $enc, $body, $headers);
if (!$ok) reply(false, 'mail() failed', 500);

// Automatic confirmation to the applicant (fixed text only).
$ackBody = "Hello $name,\n\n"
         . "Thank you for completing the Toronto Revolver Club applicant questionnaire. Your answers have been "
         . "received by the club's Mentor Facilitator and Membership Secretary, who will be in touch by email.\n\n"
         . "This is an automatic confirmation. If you need to add anything, simply reply to this email.\n\n"
         . "Toronto Revolver Club\nhttps://torontorevolverclub.com\n";
$ackHeaders = "From: Toronto Revolver Club <webmaster@$domain>\r\nReply-To: $cc\r\n"
            . "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n"
            . "Auto-Submitted: auto-replied\r\nX-Mailer: TRC-website";
$ackEnc = '=?UTF-8?B?' . base64_encode('Toronto Revolver Club: we received your questionnaire') . '?=';
if (!@mail($email, $ackEnc, $ackBody, $ackHeaders, '-f webmaster@' . $domain)) @mail($email, $ackEnc, $ackBody, $ackHeaders);

reply(true);
