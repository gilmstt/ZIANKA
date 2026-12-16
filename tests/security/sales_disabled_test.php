<?php
define('BASEPATH', __DIR__);
class CI_Controller { public function __construct() {} }
function show_404() { throw new RuntimeException('HTTP:404'); }
require __DIR__ . '/../../application/controllers/Ventas.php';
try { new Ventas(); } catch (RuntimeException $e) {
    if ($e->getMessage() === 'HTTP:404') {
        echo "SALES_MVP_DISABLED=PASS\n"; exit(0);
    }
}
exit(1);
