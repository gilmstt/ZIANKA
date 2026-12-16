<?php
// Standalone contract tests; run each case in a separate PHP process.
define('BASEPATH', __DIR__);
define('VIGENTE', 1);
function log_message($level, $message) {}
function show_error($message, $status) {
    if ($status !== 403 || $_SESSION !== []) exit(2);
    echo "REVOKED\n";
    exit(0);
}
function get_instance() { return $GLOBALS['ci']; }
require __DIR__ . '/../../application/libraries/MY_Session.php';

class SessionQuery {
    private $filters = [];
    public $user;
    public $role;
    public $fail = false;
    public $calls = 0;
    function select($fields) { return $this; }
    function from($table) { return $this; }
    function join($table, $condition) { return $this; }
    function where($key, $value) { $this->filters[$key] = $value; return $this; }
    function get() {
        $this->calls++;
        if ($this->fail) throw new RuntimeException('Synthetic query failure');
        return $this;
    }
    function num_rows() {
        if (!$this->user || !$this->role || $this->user['usuario.ID_ROL'] !== $this->role['id']) return 0;
        $row = $this->user + $this->role;
        foreach ($this->filters as $key => $value) {
            if (!isset($row[$key]) || (string)$row[$key] !== (string)$value) return 0;
        }
        return 1;
    }
}
$cases = [
    'valid'=>'KEPT', 'inactive_user'=>'REVOKED', 'deleted_user'=>'REVOKED',
    'inactive_role'=>'REVOKED', 'deleted_role'=>'REVOKED',
    'changed_role'=>'REVOKED', 'missing_session_role'=>'REVOKED',
    'invalid_identity'=>'REVOKED', 'query_failure'=>'REVOKED',
    'anonymous'=>'KEPT', 'sales_only'=>'KEPT',
];
if ($argc === 1) {
    foreach ($cases as $name => $expected) {
        $output = [];
        $status = 0;
        exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).' '.escapeshellarg($name), $output, $status);
        if ($status !== 0 || $output !== [$expected]) {
            fwrite(STDERR, "FAIL=$name\n");
            exit(1);
        }
        echo "PASS=$name\n";
    }
    echo "SESSION_IDENTITY_REGRESSION=PASS\n";
    exit(0);
}
$name = $argv[1];
if (!isset($cases[$name])) exit(2);
$db = new SessionQuery();
$db->user = ['usuario.ID_USUARIO'=>1,'usuario.ID_ROL'=>1,'usuario.VIGENCIA_USUARIO'=>1];
$db->role = ['id'=>1,'rol.VIGENCIA_ROL'=>1];
$GLOBALS['ci'] = (object)['db'=>$db];
$_SESSION = ['CAREYES_ID_USUARIO'=>'1','CAREYES_ID_ROL'=>'1'];
switch ($name) {
    case 'inactive_user': $db->user['usuario.VIGENCIA_USUARIO']=0; break;
    case 'deleted_user': $db->user=null; break;
    case 'inactive_role': $db->role['rol.VIGENCIA_ROL']=0; break;
    case 'deleted_role': $db->role=null; break;
    case 'changed_role': $db->user['usuario.ID_ROL']=2; $db->role['id']=2; break;
    case 'missing_session_role': unset($_SESSION['CAREYES_ID_ROL']); break;
    case 'invalid_identity': $_SESSION['CAREYES_ID_USUARIO']=[]; break;
    case 'query_failure': $db->fail=true; break;
    case 'anonymous': $_SESSION=[]; break;
    case 'sales_only': $_SESSION=['VET_USER_ID'=>42]; break;
}
$before = $_SESSION;
$reflection = new ReflectionClass('MY_Session');
$session = $reflection->newInstanceWithoutConstructor();
$method = $reflection->getMethod('_validate_careyes_identity');
$method->invoke($session);
if ($cases[$name] !== 'KEPT' || $_SESSION !== $before) exit(2);
$expectedCalls = in_array($name, ['anonymous','sales_only'], true) ? 0 : 1;
if ($db->calls !== $expectedCalls) exit(2);
echo "KEPT\n";
