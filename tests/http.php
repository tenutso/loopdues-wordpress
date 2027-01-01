<?php
// Over HTTP, like visitors and LoopDues: members-only pages, sign-in and webhooks.
$base = $argv[1];
$secret = 'whsec_'.str_repeat('a', 48);

function check($what, $ok)
{
    echo $ok ? "ok   $what\n" : "FAILED: $what\n";
    if (! $ok) {
        exit(1);
    }
}

function request($url, $cookies = '', $body = null, $headers = [])
{
    $curl = curl_init($url);
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_COOKIE => $cookies, CURLOPT_HTTPHEADER => $headers, CURLOPT_TIMEOUT => 60]);
    if ($body !== null) {
        curl_setopt($curl, CURLOPT_POSTFIELDS, $body);
    }
    [$head, $text] = explode("\r\n\r\n", curl_exec($curl), 2);
    preg_match_all('/^Set-Cookie: ([^;]+)/mi', $head, $set);
    preg_match('/^Location: (.+?)\r?$/mi', $head, $location);

    return ['code' => curl_getinfo($curl, CURLINFO_RESPONSE_CODE), 'head' => $head, 'body' => $text, 'cookies' => implode('; ', $set[1]), 'location' => $location[1] ?? ''];
}

/** Which pages show their text. */
function visible($cookies = '')
{
    global $base;
    $shown = [];
    foreach (['plain', 'elementor', 'beaver'] as $builder) {
        foreach (['open', 'members', 'tier'] as $name) {
            $page = request("$base/?pagename=$builder-$name", $cookies);
            $rest = request("$base/?rest_route=/wp/v2/pages&slug=$builder-$name");
            $text = '/PLAINTEXT|BUILDERTEXT/';
            if ($page['code'] !== 200 || $rest['code'] !== 200) {
                check("$builder-$name loads", false);
            }
            if ($name !== 'open' && preg_match($text, $rest['body'])) {
                check("$builder-$name hidden in the REST API", false);
            }
            if (preg_match($text, $page['body'])) {
                $shown[] = "$builder-$name";
            }
        }
    }

    return $shown;
}

function webhook($type, $member, $secret)
{
    global $base;
    $body = json_encode(['id' => 'evt_1', 'type' => $type, 'created_at' => gmdate('c'), 'data' => ['member' => $member]]);
    $t = time();

    return request("$base/?rest_route=/loopdues/v1/webhook", '', $body, ['Content-Type: application/json', "LoopDues-Signature: t=$t,v1=".hash_hmac('sha256', "$t.$body", $secret)]);
}

$open = ['plain-open', 'elementor-open', 'beaver-open'];
$members = ['plain-open', 'plain-members', 'elementor-open', 'elementor-members', 'beaver-open', 'beaver-members'];
$all = ['plain-open', 'plain-members', 'plain-tier', 'elementor-open', 'elementor-members', 'elementor-tier', 'beaver-open', 'beaver-members', 'beaver-tier'];
check('visitors see open pages only, with every builder', visible() === $open);
$feed = request("$base/?s=TEXT&post_type=page&feed=rss2")['body'];
preg_match_all('#<item>.*?</item>#s', $feed, $items);
check('feed hides members-only pages', ! array_filter($items[0], fn ($i) => preg_match('#<title>\w+-(members|tier)</title>#', $i) && preg_match('/<!\[CDATA\[(?:(?!\]\]>).)*(PLAINTEXT|BUILDERTEXT)/s', $i)));

$member = ['id' => 41, 'email' => 'bob@example.test', 'first_name' => 'Bob', 'last_name' => 'Roy', 'status' => 'active', 'tier' => ['id' => 3, 'name' => 'Active Member'], 'paid_through' => gmdate('Y-m-d', time() + 9e6)];
$signIn = function ($member, $key, $redirect = '&redirect_to=plain-members') use ($base) {
    $start = request("$base/?loopdues_login=1".str_replace('plain-members', rawurlencode("$base/?pagename=plain-members"), $redirect));
    parse_str(parse_url($start['location'], PHP_URL_QUERY), $query);
    $payload = rtrim(strtr(base64_encode(json_encode(['site' => 9, 'state' => $query['state'], 'iat' => time(), 'exp' => time() + 120, 'member' => $member])), '+/', '-_'), '=');

    return [$start, request("$base/?loopdues_sso=1&ld_token=$payload.".hash_hmac('sha256', $payload, $key), $start['cookies'])];
};
[$start, $finish] = $signIn($member, $secret);
check('sign-in goes to LoopDues and is not cached', strpos($start['location'], 'https://test.loopdues.com/connect/sso?site=9&') === 0 && stripos($start['head'], 'no-store') !== false);
check('sign-in returns to the page', $finish['code'] === 302 && $finish['location'] === "$base/?pagename=plain-members");
check('sign-in without a return page goes to the home page', rtrim($signIn($member, $secret, '')[1]['location'], '/') === $base);
check('a member sees everything', visible($finish['cookies']) === $all);
check('a forged sign-in is refused', $signIn($member, 'wrong')[1]['code'] === 400);
check('a staff account cannot be signed into', $signIn(['id' => 99, 'email' => 'admin@example.test'] + $member, $secret)[1]['code'] === 400);

check('a forged webhook is refused', webhook('membership.lapsed', ['status' => 'expired'] + $member, 'wrong')['code'] === 401);
check('tier change', webhook('membership.updated', ['tier' => ['id' => 4, 'name' => 'Other']] + $member, $secret)['code'] === 200 && visible($finish['cookies']) === $members);
check('lapse', webhook('membership.lapsed', ['status' => 'expired'] + $member, $secret)['code'] === 200 && visible($finish['cookies']) === $open);
