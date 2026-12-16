<?php
define('BASEPATH', __DIR__);
define('ADMINISTRADOR', 1);
define('RECEPCION', 2);
define('ALMACEN', 3);
define('MEDICO', 4);
class QASession {
    public function userdata($key) { return $GLOBALS['identity'][$key] ?? null; }
}
class QALoader {
    public function helper($name) { $GLOBALS['loads']++; }
    public function model($name) { $GLOBALS['loads']++; }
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
$count = 0;
foreach (['Patient'=>[1,2,4], 'Schedule'=>[1,2,4], 'Consult'=>[1,2,4], 'Inventary'=>[1,3]] as $class=>$allowed) {
    require __DIR__ . '/../../application/controllers/' . $class . '.php';
    $cases = [[[], 'REDIRECT:login/salir'], [['VET_USER_ID'=>100], 'REDIRECT:login/salir']];
    foreach ([1,2,3,4,'1','2','3','4',0,999,null,'01'] as $role) {
        $expected = in_array((string)$role, array_map('strval', $allowed), true) ? 'ALLOWED' : 'HTTP:403';
        $cases[] = [['CAREYES_ID_USUARIO'=>100,'CAREYES_ID_ROL'=>$role], $expected];
    }
    foreach ($cases as $case) {
        $GLOBALS['identity'] = $case[0];
        $GLOBALS['loads'] = 0;
        try { new $class(); $actual = 'ALLOWED'; }
        catch (RuntimeException $e) { $actual = $e->getMessage(); }
        if ($actual !== $case[1] || ($actual !== 'ALLOWED' && $GLOBALS['loads'] !== 0)) {
            fwrite(STDERR, 'Authorization case failed: ' . $class . PHP_EOL);
            exit(1);
        }
        $count++;
    }
}
echo 'MODULE_AUTHORIZATION_' . $count . '_OF_56=PASS' . PHP_EOL;
