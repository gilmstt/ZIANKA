<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}
if ($argc === 3 && $argv[1] === '--worker') {
    define('BASEPATH', __DIR__);
    define('APPPATH', $argv[2] . '/');
    require dirname(__DIR__, 2) . '/application/libraries/Zianka_login_limiter.php';
    echo (new Zianka_login_limiter())->reserve('192.0.2.10') ? 'ALLOW' : 'DENY';
    exit(0);
}
$root = sys_get_temp_dir() . '/zianka-concurrency-' . bin2hex(random_bytes(16));
if (!mkdir($root, 0700)) {
    throw new RuntimeException('QA directory unavailable');
}
$workers = array();
try {
    if (!mkdir($root . '/logs', 0700)) {
        throw new RuntimeException('QA logs unavailable');
    }
    for ($i = 0; $i < 20; $i++) {
        $pipes = array();
        $process = proc_open(
            array(PHP_BINARY, __FILE__, '--worker', $root),
            array(0 => array('pipe', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')),
            $pipes
        );
        if (!is_resource($process)) {
            throw new RuntimeException('Worker launch failed');
        }
        fclose($pipes[0]);
        $workers[] = array($process, $pipes[1], $pipes[2]);
    }
    $counts = array('ALLOW' => 0, 'DENY' => 0);
    foreach ($workers as $i => $worker) {
        $output = stream_get_contents($worker[1]);
        $errors = stream_get_contents($worker[2]);
        fclose($worker[1]);
        fclose($worker[2]);
        $status = proc_close($worker[0]);
        unset($workers[$i]);
        if ($status !== 0 || !isset($counts[$output]) || $errors !== '') {
            throw new RuntimeException('Worker failed: ' . $i);
        }
        $counts[$output]++;
    }
    if ($counts['ALLOW'] !== 5 || $counts['DENY'] !== 15) {
        throw new RuntimeException('Concurrent limit violated');
    }
    echo "ALLOWED=5\nDENIED=15\nLOGIN_LIMITER_CONCURRENCY=PASS\n";
} finally {
    foreach ($workers as $worker) {
        proc_terminate($worker[0]);
        fclose($worker[1]);
        fclose($worker[2]);
        proc_close($worker[0]);
    }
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
