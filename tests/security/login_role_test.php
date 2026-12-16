<?php
// Standalone model contract test; no database or production credentials.
define('VIGENTE', 1);
class CI_Model {
    public $db;
}
function log_message($level, $message) {}
require __DIR__ . '/../../application/models/mlogin.php';

class FakeResult {
    private $rows;
    function __construct($rows) { $this->rows = $rows; }
    function result_array() { return $this->rows; }
    function num_rows() { return count($this->rows); }
}
class FakeDb {
    public $users = [];
    public $roles = [];
    private $table;
    private $filters = [];
    function select($fields) { return $this; }
    function from($table) { $this->table = $table; return $this; }
    function where($key, $value) { $this->filters[$key] = $value; return $this; }
    function get() {
        $rows = $this->table === 'usuario' ? $this->users : $this->roles;
        $filters = $this->filters;
        $this->filters = [];
        return new FakeResult(array_values(array_filter($rows, function ($row) use ($filters) {
            foreach ($filters as $key => $value) {
                if (!isset($row[$key]) || (string)$row[$key] !== (string)$value) return false;
            }
            return true;
        })));
    }
}
function check_case($name, $condition) {
    if (!$condition) { fwrite(STDERR, "FAIL=$name\n"); exit(1); }
    echo "PASS=$name\n";
}
$password = bin2hex(random_bytes(16));
$user = ['ID_USUARIO'=>1,'USERNAME_USUARIO'=>'qa-user','PASSWD_USUARIO'=>password_hash($password,PASSWORD_BCRYPT),'VIGENCIA_USUARIO'=>1,'ID_ROL'=>1];
$role = ['ID_ROL'=>1,'VIGENCIA_ROL'=>1];
$model = (new ReflectionClass('Mlogin'))->newInstanceWithoutConstructor();
$model->db = new FakeDb();
$cases = [
    ['valid', [$user], [$role], $password, true],
    ['wrong_password', [$user], [$role], 'wrong', false],
    ['inactive_user', [array_replace($user,['VIGENCIA_USUARIO'=>0])], [$role], $password, false],
    ['duplicate_user', [$user,$user], [$role], $password, false],
    ['missing_role', [$user], [], $password, false],
    ['inactive_role', [$user], [array_replace($role,['VIGENCIA_ROL'=>0])], $password, false],
    ['null_role', [array_replace($user,['ID_ROL'=>null])], [$role], $password, false],
    ['zero_role', [array_replace($user,['ID_ROL'=>0])], [$role], $password, false],
    ['legacy_password', [array_replace($user,['PASSWD_USUARIO'=>$password])], [$role], $password, false],
    ['oversized_password', [$user], [$role], str_repeat('a',73), false],
];
foreach ($cases as [$name,$users,$roles,$provided,$expected]) {
    $model->db = new FakeDb();
    $model->db->users = $users;
    $model->db->roles = $roles;
    $result = $model->login(['USR_USUARIO'=>'qa-user','PSWD_USUARIO'=>$provided]);
    check_case($name, $expected ? count($result) === 1 && !array_key_exists('PASSWD_USUARIO',$result[0]) : $result === []);
}
echo "LOGIN_ROLE_REGRESSION=PASS\n";
