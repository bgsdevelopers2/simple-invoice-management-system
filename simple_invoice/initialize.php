<?php
// Load local .env file if present (for local development)
$envFile = dirname(__DIR__) . '/.env';
if (is_file($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) {
            continue;
        }
        list($name, $value) = explode('=', $line, 2);
        $name = trim($name);
        $value = trim($value, " \t\n\r\0\x0B\"'");
        if (getenv($name) === false) {
            putenv("{$name}={$value}");
            $_ENV[$name] = $value;
        }
    }
}

$dev_data = array('id'=>'-1','firstname'=>'Developer','lastname'=>'','username'=>'dev_oretnom','password'=>'5da283a2d990e8d8512cf967df5bc0d0','last_login'=>'','date_updated'=>'','date_added'=>'');

if (!defined('base_url')) {
    $envBaseUrl = getenv('BASE_URL');
    if (!empty($envBaseUrl)) {
        $resolvedBaseUrl = rtrim($envBaseUrl, '/') . '/';
    } else {
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && stripos($_SERVER['HTTP_X_FORWARDED_PROTO'], 'https') !== false)
            || (!empty($_SERVER['HTTP_X_FORWARDED_SSL']) && $_SERVER['HTTP_X_FORWARDED_SSL'] === 'on')
            || (isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443);
        $protocol = $isHttps ? 'https' : 'http';
        $host = !empty($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'localhost';
        $resolvedBaseUrl = $protocol . '://' . $host . '/';
    }
    define('base_url', $resolvedBaseUrl);
}

if(!defined('base_app')) define('base_app', str_replace('\\','/',__DIR__).'/' );
if(!defined('dev_data')) define('dev_data',$dev_data);

// Cloudflare D1 Configuration
if(!defined('CF_ACCOUNT_ID')) define('CF_ACCOUNT_ID', getenv('CF_ACCOUNT_ID') ?: '');
if(!defined('CF_D1_DATABASE_ID')) define('CF_D1_DATABASE_ID', getenv('CF_D1_DATABASE_ID') ?: '');
if(!defined('CF_API_TOKEN')) define('CF_API_TOKEN', getenv('CF_API_TOKEN') ?: '');
?>
