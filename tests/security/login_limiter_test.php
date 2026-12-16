<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}
$root = sys_get_temp_dir() . '/zianka-qa-' . bin2hex(random_bytes(16));
if (!mkdir($root, 0700)) {
    throw new RuntimeException('QA directory unavailable');
}
define('BASEPATH', __DIR__);
define('APPPATH', $root . '/');
require dirname(__DIR__, 2) . '/application/libraries/Zianka_login_limiter.php';

function check($condition, $label) {
    if (!$condition) {
        throw new RuntimeException($label);
    }
    echo $label . "=PASS\n";
}

try {
    if (!mkdir(APPPATH . 'logs', 0700)) {
        throw new RuntimeException('QA logs unavailable');
    }
    for ($i = 0; $i < 5; $i++) {
        check((new Zianka_login_limiter())->reserve('192.0.2.1'), 'ALLOW_' . ($i + 1));
    }
    check(!(new Zianka_login_limiter())->reserve('192.0.2.1'), 'PERSISTENT_LIMIT');
    check(!(new Zianka_login_limiter())->reserve('::ffff:192.0.2.1'), 'MAPPED_IPV4');
    check((new Zianka_login_limiter())->reserve('192.0.2.2'), 'INDEPENDENT_ORIGIN');
    for ($i = 1; $i <= 5; $i++) {
        check((new Zianka_login_limiter())->reserve('2001:db8::' . $i), 'IPV6_ALLOW_' . $i);
    }
    check(!(new Zianka_login_limiter())->reserve('2001:db8::6'), 'IPV6_PREFIX_LIMIT');
    $path = APPPATH . 'logs/auth-rate-limit/attempts.sqlite';
    $db = new PDO('sqlite:' . $path);
    $db->exec('UPDATE attempts SET attempted_at = 0');
    $db = null;
    check((new Zianka_login_limiter())->reserve('192.0.2.1'), 'EXPIRED_WINDOW');
    check((fileperms($path) & 0777) === 0600, 'PRIVATE_DATABASE');
    $rejected = false;
    try {
        (new Zianka_login_limiter())->reserve('invalid');
    } catch (RuntimeException $e) {
        $rejected = true;
    }
    check($rejected, 'INVALID_ORIGIN');
    chmod($path, 0644);
    clearstatcache();
    $rejected = false;
    try {
        (new Zianka_login_limiter())->reserve('192.0.2.3');
    } catch (RuntimeException $e) {
        $rejected = true;
    }
    check($rejected, 'UNSAFE_STORAGE_REJECTED');
    echo "LOGIN_LIMITER_REGRESSION=PASS\n";
} finally {
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $entry) {
        if ($entry->isDir() && !$entry->isLink()) {
            rmdir($entry->getPathname());
        } else {
            unlink($entry->getPathname());
        }
    }
    rmdir($root);
}
