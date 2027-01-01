<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

set_exception_handler(static function (Throwable $error): void {
    fwrite(STDERR, 'HTTP smoke check retry: ' . $error->getMessage() . PHP_EOL);
    exit(1);
});

$port = (int)(getenv('PORT') ?: 10000);
$baseUrl = "http://127.0.0.1:{$port}";
$password = getenv('INITIAL_ADMIN_PASSWORD');
if (!is_string($password) || $password === '') {
    throw new RuntimeException('INITIAL_ADMIN_PASSWORD is required for the HTTP smoke check.');
}

function request(string $url, string $method = 'GET', array $form = [], string $cookie = ''): array
{
    $headers = [
        'User-Agent: inventory-runtime-smoke-check',
        'Connection: close',
    ];
    $content = '';
    if ($form) {
        $content = http_build_query($form, '', '&', PHP_QUERY_RFC3986);
        $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        $headers[] = 'Content-Length: ' . strlen($content);
    }
    if ($cookie !== '') {
        $headers[] = 'Cookie: ' . $cookie;
    }

    $context = stream_context_create([
        'http' => [
            'method' => $method,
            'header' => implode("\r\n", $headers),
            'content' => $content,
            'ignore_errors' => true,
            'follow_location' => 0,
            'timeout' => 5,
        ],
    ]);
    $body = file_get_contents($url, false, $context);
    $responseHeaders = $http_response_header ?? [];
    $status = 0;
    $cookies = [];
    foreach ($responseHeaders as $header) {
        if (preg_match('/^HTTP\/\S+\s+(\d+)/', $header, $match)) {
            $status = (int)$match[1];
        }
        if (stripos($header, 'Set-Cookie: ') === 0
            && preg_match('/^Set-Cookie:\s*([^;]+)/i', $header, $match)) {
            $cookies[] = $match[1];
        }
    }

    return [$status, is_string($body) ? $body : '', $cookies, $responseHeaders];
}

[$loginStatus, $loginBody, $loginCookies] = request($baseUrl . '/?page=login');
if ($loginStatus !== 200 || !str_contains($loginBody, 'name="action" value="login"')) {
    throw new RuntimeException("Login page smoke check failed with HTTP {$loginStatus}.");
}
if (!preg_match('/name="csrf_token" value="([^"]+)"/', $loginBody, $match)) {
    throw new RuntimeException('Login page did not include a CSRF token.');
}

$cookie = implode('; ', $loginCookies);
[$postStatus, , $postCookies, $postHeaders] = request(
    $baseUrl . '/?page=login',
    'POST',
    [
        'csrf_token' => $match[1],
        'action' => 'login',
        'email' => 'demo@quantico.local',
        'password' => $password,
    ],
    $cookie
);
if ($postStatus !== 303) {
    throw new RuntimeException("Login POST smoke check failed with HTTP {$postStatus}.");
}

$cookie = $postCookies ? implode('; ', $postCookies) : $cookie;
[$dashboardStatus, $dashboardBody] = request($baseUrl . '/?page=dashboard', 'GET', [], $cookie);
if ($dashboardStatus !== 200 || !str_contains($dashboardBody, 'Dashboard')) {
    throw new RuntimeException("Authenticated dashboard smoke check failed with HTTP {$dashboardStatus}.");
}
[$cssStatus] = request($baseUrl . '/assets/css/app.css');
[$faviconStatus] = request($baseUrl . '/assets/favicon.svg');
if ($cssStatus !== 200 || $faviconStatus !== 200) {
    throw new RuntimeException("Asset smoke check failed (css={$cssStatus}, favicon={$faviconStatus}).");
}

fwrite(STDOUT, "HTTP smoke check passed: login page 200, login POST 303, dashboard 200, CSS 200, favicon 200.\n");
