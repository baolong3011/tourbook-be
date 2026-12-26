<?php

// Only used by the Docker entry point. Never print credentials or connect to a database here.
$fail = static function (string $field): never {
    fwrite(STDERR, "TourBook: check runtime setting $field\n");
    exit(1);
};
foreach (['pdo_mysql', 'gd', 'openssl', 'mbstring', 'curl'] as $ext) {
    if (!extension_loaded($ext)) {
        $fail($ext);
    }
}
foreach (['APP_KEY', 'DB_USERNAME', 'DB_PASSWORD', 'DB_DATABASE'] as $field) {
    if (trim((string) getenv($field)) === '') {
        $fail($field);
    }
}
$key = getenv('APP_KEY');
if (!str_starts_with($key, 'base64:') || strlen((string) base64_decode(substr($key, 7), true)) !== 32) {
    $fail('APP_KEY');
}
foreach (['APP_ENV'=>'production', 'APP_DEBUG'=>'false', 'DB_CONNECTION'=>'mysql',
          'DB_PORT'=>'4000', 'DB_SESSION_TIMEZONE'=>'+07:00', 'VNPAY_ENABLED'=>'false'] as $field=>$value) {
    if (getenv($field) !== $value) {
        $fail($field);
    }
}
if (getenv('DB_URL') || getenv('DB_SOCKET') || !preg_match('/^[a-z0-9.-]+\.tidbcloud\.com$/iD', (string) getenv('DB_HOST'))) {
    $fail('DB_HOST/DB_URL/DB_SOCKET');
}
if (!is_readable((string) getenv('MYSQL_ATTR_SSL_CA'))) {
    $fail('MYSQL_ATTR_SSL_CA');
}
if (!filter_var(getenv('PORT'), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1024,'max_range'=>65535]])) {
    $fail('PORT');
}
foreach (['APP_URL','FRONTEND_URL'] as $field) {
    if (!preg_match('~^https://[a-z0-9.-]+\.[a-z]{2,}/?$~iD', (string) getenv($field))) {
        $fail($field);
    }
}
