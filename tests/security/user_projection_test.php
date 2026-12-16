<?php
define('VIGENTE', 1);
class CI_Model {
    public $db;
    public function __construct() {}
}
class QAQuery {
    public function result_array() { return []; }
}
class QADB {
    public $fields;
    public $tables = [];
    public $conditions = [];
    public $joins = [];
    public function select($fields) { $this->fields = explode(', ', $fields); return $this; }
    public function from($table) { $this->tables[] = $table; return $this; }
    public function where($key, $value) { $this->conditions[] = [$key, $value]; return $this; }
    public function join($table, $condition) { $this->joins[] = [$table, $condition]; return $this; }
    public function get() { return new QAQuery(); }
}
require __DIR__ . '/../../application/models/mconfig.php';
$model = new Mconfig();
$model->db = new QADB();
$result = $model->get_all_valid_users();
if ($result !== [] || $model->db->fields !== ['u.ID_USUARIO','u.ID_ROL','u.NOMBRE_USUARIO','u.APELLIDO_USUARIO','u.USERNAME_USUARIO','u.ULTIMO_LOGIN_USUARIO','u.VIGENCIA_USUARIO','r.NOMBRE_ROL'] || $model->db->tables !== ['usuario as u'] || $model->db->joins !== [['rol as r','u.id_rol= r.id_rol']] || $model->db->conditions !== [['VIGENCIA_USUARIO', VIGENTE]]) {
    fwrite(STDERR, "USER_LIST_CONTRACT=FAIL\n"); exit(1);
}
$model->db = new QADB();
$result = $model->get_user_by_id(123);
if ($result !== [] || $model->db->fields !== ['ID_USUARIO','ID_ROL','NOMBRE_USUARIO','APELLIDO_USUARIO','USERNAME_USUARIO'] || $model->db->tables !== ['usuario'] || $model->db->conditions !== [['ID_USUARIO',123]]) {
    fwrite(STDERR, "USER_DETAIL_CONTRACT=FAIL\n"); exit(1);
}
echo "USER_PROJECTION_REGRESSION=PASS\n";
