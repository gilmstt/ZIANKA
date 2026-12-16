<?php

class Mlogin extends CI_Model {

    function __construct() {
        parent::__construct();
    }

    function login($data) {
        try {
            $this->db->select("*");
            $this->db->from("usuario");
            if (!is_string($data['USR_USUARIO']) || !is_string($data['PSWD_USUARIO']) ||
                strlen($data['PSWD_USUARIO']) > 72 || strpos($data['PSWD_USUARIO'], "\0") !== false) {
                return array();
            }
            $this->db->where("USERNAME_USUARIO", $data['USR_USUARIO']);
            $this->db->where("VIGENCIA_USUARIO", VIGENTE);
            $query = $this->db->get();
            if (!$query) {
                return array();
            }
            $rows = $query->result_array();
            if (count($rows) !== 1 || !is_string($rows[0]['PASSWD_USUARIO'])) {
                return array();
            }

            $stored = $rows[0]['PASSWD_USUARIO'];
            if (password_get_info($stored)['algoName'] !== 'bcrypt' ||
                !password_verify($data['PSWD_USUARIO'], $stored)) {
                return array();
            }

            // A valid password does not authorize a missing or disabled role.
            $roleId = $rows[0]['ID_ROL'];
            if ($roleId === null || !ctype_digit((string) $roleId) || (int) $roleId <= 0) {
                return array();
            }
            $role = $this->db->select('ID_ROL')
                ->from('rol')
                ->where('ID_ROL', $roleId)
                ->where('VIGENCIA_ROL', VIGENTE)
                ->get();
            if (!$role || $role->num_rows() !== 1) {
                return array();
            }

            unset($rows[0]['PASSWD_USUARIO']);
            return $rows;
        } catch (Exception $e) {
            log_message("error", "Authentication query failed");
            return array();
        }
    }

    function update_last_login($ID_USUARIO) {
        try {

            $data = array(
                'ULTIMO_LOGIN_USUARIO' => date('Y-m-d H:i:s')
            );

            $this->db->where('ID_USUARIO', $ID_USUARIO);
            $this->db->update('usuario', $data);
            return $this->db->affected_rows();
        } catch (Exception $ex) {

            return $ex->getMessage();
        }
    }

}
