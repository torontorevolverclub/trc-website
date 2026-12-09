<?php
// TRC website contact form: emails each message to the chosen role's club mailbox.
// Runs on the club's NetFirms hosting. Nothing is stored except a short-lived
// per-visitor counter (to slow down spam) in the server's temp folder.
// Managed in GitHub (public/contact.php). Edit there, not on the server.

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

// Health check (sends nothing): /contact.php?ping=1
if (isset($_GET['ping'])) {
    echo json_encode(['ok' => true, 'php' => PHP_VERSION, 'mail' => function_exists('mail')]);
    exit;
}

function reply($ok, $msg = '', $code = 200) {
    http_response_code($code);
    echo json_encode(['success' => $ok ? 'true' : 'false', 'message' => $msg]);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') reply(false, 'POST only', 405);

$domain = 'torontorevolverclub.com';
$roles = [
    'President'            => 'president',
    'Membership Secretary' => 'membershipsecretary',
    'Match Director'       => 'matchdirector',
    'Club Treasurer'       => 'treasurer',
];

// Only accept posts from the club's own pages.
$origin = $_SERVER['HTTP_ORIGIN'] ?? ($_SERVER['HTTP_REFERER'] ?? '');
if ($origin !== '' && !preg_match('#^https?://(www\.)?torontorevolverclub\.(com|ca)(/|$)#i', $origin)) {
    reply(false, 'Not allowed', 403);
}

// Honeypot: bots fill the hidden field; pretend success.
if (!empty($_POST['_honey'])) reply(true);

$clean = function ($s, $max) {
    $s = trim((string)$s);
    $s = str_replace("\0", '', $s);
    return mb_substr($s, 0, $max);
};
$name    = $clean($_POST['name'] ?? '', 100);
$email   = $clean($_POST['email'] ?? '', 200);
$message = $clean($_POST['message'] ?? '', 5000);
$role    = $clean($_POST['role'] ?? '', 50);

if ($name === '' || $message === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) reply(false, 'Please fill in your name, a valid email and a message.', 400);
if (!isset($roles[$role])) $role = 'Membership Secretary';
if (preg_match('/[\r\n]/', $name . $email)) reply(false, 'Invalid input', 400);

// Simple rate limit: max 5 messages per visitor per 10 minutes.
$ip = $_SERVER['REMOTE_ADDR'] ?? 'x';
$f = sys_get_temp_dir() . '/trc_contact_' . md5($ip);
$now = time();
$hits = array_filter(array_map('intval', @file($f, FILE_IGNORE_NEW_LINES) ?: []), fn($t) => $t > $now - 600);
if (count($hits) >= 5) reply(false, 'Too many messages. Please try again in a few minutes.', 429);
$hits[] = $now;
@file_put_contents($f, implode("\n", $hits));

$to      = $roles[$role] . '@' . $domain;
$subject = 'TRC website: message for the ' . $role;
$body    = "New message from the TRC website contact form\n\n"
         . "To: $role\n"
         . "Name: $name\n"
         . "Email: $email\n\n"
         . "Message:\n$message\n\n"
         . "--\nReply to this email to answer $name directly.\n";
$headers = "From: TRC Website <webmaster@$domain>\r\n"
         . "Reply-To: " . str_replace(['"', '<', '>'], '', $name) . " <$email>\r\n"
         . "MIME-Version: 1.0\r\n"
         . "Content-Type: text/plain; charset=UTF-8\r\n"
         . "Content-Transfer-Encoding: 8bit\r\n"
         . "X-Mailer: TRC-website";
// Membership Secretary messages are also copied to the Mentor Facilitator.
if ($roles[$role] === 'membershipsecretary') $headers = "Cc: mentor@$domain\r\n" . $headers;

$encSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
$ok = @mail($to, $encSubject, $body, $headers, '-f webmaster@' . $domain);
if (!$ok) $ok = @mail($to, $encSubject, $body, $headers);   // some hosts refuse the -f option
if (!$ok) reply(false, 'mail() failed', 500);

// Automatic "we received your message" email to the sender (fixed text only, so it can't be misused).
$ackSubject = 'Toronto Revolver Club: we received your message';
$ackBody = "Hello $name,\n\n"
         . "Thank you for contacting the Toronto Revolver Club. Your message to the $role has been received, "
         . "and we will reply by email as soon as we can.\n\n"
         . "Interested in joining the club to take part in competitive sport pistol shooting? "
         . "Please complete our short applicant questionnaire (about 10 minutes):\n"
         . "https://torontorevolverclub.com/questionnaire.html\n\n"
         . "This is an automatic confirmation. If you need to add anything, simply reply to this email.\n\n"
         . "Toronto Revolver Club\nhttps://torontorevolverclub.com\n";
$ackHeaders = "From: Toronto Revolver Club <webmaster@$domain>\r\n"
            . "Reply-To: $to\r\n"
            . "MIME-Version: 1.0\r\n"
            . "Content-Type: text/plain; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: 8bit\r\n"
            . "Auto-Submitted: auto-replied\r\n"
            . "X-Mailer: TRC-website";
$ackEnc = '=?UTF-8?B?' . base64_encode($ackSubject) . '?=';
if (!@mail($email, $ackEnc, $ackBody, $ackHeaders, '-f webmaster@' . $domain)) @mail($email, $ackEnc, $ackBody, $ackHeaders);

reply(true);
