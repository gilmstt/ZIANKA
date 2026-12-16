<?php
// Standalone regression: legacy status catalog must accept HTTP 429.
define('BASEPATH', __DIR__ . '/../../system/');
require BASEPATH . 'core/Common.php';

foreach ([200, 403, 405, 429, 503, 500] as $code) {
    set_status_header($code);
    if (http_response_code() !== $code) {
        fwrite(STDERR, "FAIL=HTTP_STATUS_" . $code . PHP_EOL);
        exit(1);
    }
}
echo "HTTP_STATUS_CATALOG_6_OF_6=PASS" . PHP_EOL;
