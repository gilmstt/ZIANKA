<?php
define('BASEPATH', __DIR__);
define('ADMINISTRADOR', 1);
class QASession {
    public function userdata($key) { return $GLOBALS['identity'][$key] ?? null; }
}
class QALoader {
    public function helper($name) {}
    public function model($name) {}
}
class CI_Controller {
    public $session;
    public $load;
    public function __construct() {
        $this->session = new QASession();
        $this->load = new QALoader();
    }
}
function redirect($target) { throw new RuntimeException('REDIRECT:' . $target); }
function show_error($message, $status) { throw new RuntimeException('HTTP:' . $status); }
require __DIR__ . '/../../application/controllers/Report.php';
$cases = [
    [[], 'REDIRECT:login/salir'],
    [['CAREYES_ID_USUARIO'=>100,'CAREYES_ID_ROL'=>1], 'ALLOWED'],
    [['CAREYES_ID_USUARIO'=>100,'CAREYES_ID_ROL'=>'1'], 'ALLOWED'],
    [['CAREYES_ID_USUARIO'=>101,'CAREYES_ID_ROL'=>2], 'HTTP:403'],
    [['CAREYES_ID_USUARIO'=>102,'CAREYES_ID_ROL'=>3], 'HTTP:403'],
    [['CAREYES_ID_USUARIO'=>103,'CAREYES_ID_ROL'=>4], 'HTTP:403'],
    [['CAREYES_ID_USUARIO'=>104,'CAREYES_ID_ROL'=>999], 'HTTP:403'],
    [['CAREYES_ID_USUARIO'=>105], 'HTTP:403'],
    [['VET_USER_ID'=>106,'VET_ROL_ID'=>1], 'REDIRECT:login/salir']
];
foreach ($cases as $i => $case) {
    $GLOBALS['identity'] = $case[0];
    try { new Report(); $actual = 'ALLOWED'; }
    catch (RuntimeException $e) { $actual = $e->getMessage(); }
    if ($actual !== $case[1]) { fwrite(STDERR, 'Case failed: ' . $i . PHP_EOL); exit(1); }
}
echo "REPORT_AUTHORIZATION_9_OF_9=PASS\n";
