#!/usr/bin/env bash
set -Eeuo pipefail
set +x
umask 077

SRC=/src
QA="$(mktemp -d /tmp/zianka-router-qa.XXXXXXXX)"
PID=""

cleanup() {
    local rc=$?
    trap - EXIT

    if test -n "$PID"; then
        kill "$PID" 2>/dev/null || true
        wait "$PID" 2>/dev/null || true
    fi

    if test -f "$QA/runtime.log"; then
        if test -n "${GEEM_ROUTER_DIAGNOSTIC_DIR:-}"; then
            cp "$QA/runtime.log" \
                "$GEEM_ROUTER_DIAGNOSTIC_DIR/runtime.log"
        fi

        if grep -Eq 'GEEM_FATAL_TYPE=|PHP Fatal error:|PHP Parse error:' \
            "$QA/runtime.log"; then
            echo "RUNTIME_FATAL_ERROR=PRESENT"
            rc=1
        else
            echo "RUNTIME_FATAL_ERROR=NOT_DETECTED"
        fi
    fi

    rm -rf -- "$QA"
    test ! -e "$QA"

    echo "FIXTURE_CLEANUP=PASS"
    exit "$rc"
}

trap cleanup EXIT

mkdir -p \
    "$QA/application/config" \
    "$QA/application/controllers" \
    "$QA/application/core" \
    "$QA/application/cache" \
    "$QA/application/logs"

cp -R "$SRC/system" "$QA/system"

cp "$SRC/index.php" "$QA/index.php"

for FILE in config.php constants.php routes.php mimes.php; do
    cp "$SRC/application/config/$FILE" \
       "$QA/application/config/$FILE"
done

mkdir -p "$QA/application/errors"

for FILE in error_php.php error_general.php error_404.php; do
    cp "$SRC/application/errors/$FILE" \
       "$QA/application/errors/$FILE"
done

# Fixture-only overrides. Do not alter deployed configuration.
php -r '
    $path = $argv[1];
    $source = file_get_contents($path);

    $old = "ini_set(\x27display_errors\x27, \x271\x27);";
    $new = "ini_set(\x27display_errors\x27, \x270\x27);";

    $source = str_replace($old, $new, $source, $count);

    if ($count !== 1) {
        exit(1);
    }

    $old = "\x24config[\x27log_threshold\x27] = 1;";
    $new = "\x24config[\x27log_threshold\x27] = 0;";

    $source = str_replace($old, $new, $source, $count);

    if ($count !== 1) {
        exit(1);
    }

    if (file_put_contents($path, $source) === false) {
        exit(1);
    }
' "$QA/application/config/config.php"

echo "SYNTHETIC_ERROR_TEMPLATES=PASS"
echo "SYNTHETIC_MIME_CONFIGURATION=PASS"
echo "SYNTHETIC_LOGGING_DISABLED=YES"

cp "$SRC/application/core/MY_Router.php" \
   "$QA/application/core/MY_Router.php"

cat > "$QA/application/config/autoload.php" <<'PHP'
<?php
$autoload = array(
    'packages' => array(),
    'libraries' => array(),
    'helper' => array(),
    'config' => array(),
    'language' => array(),
    'model' => array()
);
PHP

cat > "$QA/application/controllers/Login.php" <<'PHP'
<?php

class Login extends CI_Controller
{
    public function index()
    {
        echo 'GEEM_ROUTER_INDEX_OK';
    }

    public function register()
    {
        echo 'GEEM_ROUTER_LOGIN_OK';
    }

    public function _hidden()
    {
        echo 'GEEM_FORBIDDEN_METHOD_EXECUTED';
    }

    private function privateAction()
    {
        echo 'GEEM_FORBIDDEN_METHOD_EXECUTED';
    }
}
PHP

cat > "$QA/application/controllers/Inicio.php" <<'PHP'
<?php

class Inicio extends CI_Controller
{
    public function index()
    {
        echo 'GEEM_ROUTER_INICIO_OK';
    }
}
PHP

for NAME in Ambiguous AMBIGUOUS; do
    cat > "$QA/application/controllers/$NAME.php" <<'PHP'
<?php

class Ambiguous extends CI_Controller
{
    public function index()
    {
        echo 'GEEM_ROUTER_EXACT_OK';
    }
}
PHP
done

test -f "$QA/application/controllers/Login.php"
test ! -e "$QA/application/controllers/login.php"

test -f "$QA/application/controllers/Ambiguous.php"
test -f "$QA/application/controllers/AMBIGUOUS.php"

echo "LINUX_CASE_SENSITIVE_FILESYSTEM=PASS"

php -l "$QA/application/core/MY_Router.php"

cat > "$QA/router.php" <<'PHP'
<?php
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['PHP_SELF'] = '/index.php';

register_shutdown_function(function () {
    $last = error_get_last();

    if ($last !== null && in_array(
        $last['type'],
        array(
            E_ERROR,
            E_PARSE,
            E_CORE_ERROR,
            E_COMPILE_ERROR,
            E_USER_ERROR
        ),
        true
    )) {
        error_log(
            'GEEM_FATAL_TYPE=' . $last['type']
            . ' FILE=' . basename($last['file'])
            . ' LINE=' . $last['line']
        );
    }
});

require __DIR__ . '/index.php';
PHP

cd "$QA"

php \
    -d display_errors=0 \
    -d log_errors=1 \
    -S 127.0.0.1:18765 \
    -t "$QA" \
    "$QA/router.php" \
    > "$QA/runtime.log" 2>&1 &

PID=$!

php <<'PHP'
<?php

for ($i = 0; $i < 50; $i++) {
    $socket = @fsockopen(
        '127.0.0.1',
        18765,
        $errno,
        $error,
        0.2
    );

    if ($socket !== false) {
        fclose($socket);
        echo "PRIVATE_HTTP_READY=PASS\n";
        exit(0);
    }

    usleep(100000);
}

echo "PRIVATE_HTTP_READY=FAIL\n";
exit(1);
PHP

php <<'PHP'
<?php

$tests = array(
    array(
        'DEFAULT_ROUTE',
        '/',
        200,
        'GEEM_ROUTER_LOGIN_OK'
    ),
    array(
        'EXACT_CONTROLLER',
        '/Login/register',
        200,
        'GEEM_ROUTER_LOGIN_OK'
    ),
    array(
        'LOWERCASE_CONTROLLER',
        '/login/register',
        200,
        'GEEM_ROUTER_LOGIN_OK'
    ),
    array(
        'UPPERCASE_CONTROLLER',
        '/LOGIN/register',
        200,
        'GEEM_ROUTER_LOGIN_OK'
    ),
    array(
        'MIXED_CASE_CONTROLLER',
        '/LoGiN/register',
        200,
        'GEEM_ROUTER_LOGIN_OK'
    ),
    array(
        'EXPLICIT_INDEX_ROUTE',
        '/index.php/login/register',
        200,
        'GEEM_ROUTER_LOGIN_OK'
    ),
    array(
        'SECOND_CONTROLLER',
        '/inicio/index',
        200,
        'GEEM_ROUTER_INICIO_OK'
    ),
    array(
        'CLASS_NAMED_METHOD',
        '/login/login',
        200,
        'GEEM_ROUTER_INDEX_OK'
    ),
    array(
        'UNKNOWN_CONTROLLER',
        '/missingcontroller/index',
        404,
        null
    ),
    array(
        'UNDERSCORE_METHOD_DENIED',
        '/login/_hidden',
        404,
        null
    ),
    array(
        'PRIVATE_METHOD_DENIED',
        '/login/privateAction',
        404,
        null
    ),
    array(
        'BASE_CONTROLLER_METHOD_DENIED',
        '/login/get_instance',
        404,
        null
    ),
    array(
        'UNKNOWN_METHOD_DENIED',
        '/login/missingmethod',
        404,
        null
    ),
    array(
        'AMBIGUOUS_CONTROLLER_DENIED',
        '/ambiguous/index',
        404,
        null
    ),
    array(
        'AMBIGUOUS_EXACT_ROUTE_PRESERVED',
        '/Ambiguous/index',
        200,
        'GEEM_ROUTER_EXACT_OK'
    )
);

$context = stream_context_create(array(
    'http' => array(
        'ignore_errors' => true,
        'follow_location' => 0,
        'timeout' => 5
    )
));

$passed = 0;

foreach ($tests as $test) {
    list($name, $path, $expected, $marker) = $test;

    unset($http_response_header);

    $body = @file_get_contents(
        'http://127.0.0.1:18765' . $path,
        false,
        $context
    );

    $status = 0;

    if (isset($http_response_header[0])) {
        if (preg_match(
            '/^HTTP\/\S+ ([0-9]{3})/',
            $http_response_header[0],
            $match
        )) {
            $status = (int) $match[1];
        }
    }

    $ok = $body !== false
        && $status === $expected
        && strpos(
            $body,
            'GEEM_FORBIDDEN_METHOD_EXECUTED'
        ) === false;

    if ($marker !== null) {
        $ok = $ok && strpos($body, $marker) !== false;
    }

    if ($marker === null) {
        $ok = $ok
            && strpos($body, 'GEEM_ROUTER_') === false;
    }

    echo $name . '_HTTP=' . $status . PHP_EOL;
    echo $name . '=' . ($ok ? 'PASS' : 'FAIL') . PHP_EOL;

    if ($ok) {
        $passed++;
    }
}

echo 'TESTS_TOTAL=' . count($tests) . PHP_EOL;
echo 'TESTS_PASSED=' . $passed . PHP_EOL;

$success = $passed === count($tests);

echo 'ROUTER_REGRESSION='
    . ($success ? 'PASS' : 'FAIL')
    . PHP_EOL;

exit($success ? 0 : 1);
PHP
