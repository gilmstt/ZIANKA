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
            $isBcrypt = password_get_info($stored)['algoName'] === 'bcrypt';

            // One-time compatibility: verify the legacy value, then immediately
            // replace it with bcrypt. Never return the stored credential.
            $valid = $isBcrypt
                ? password_verify($data['PSWD_USUARIO'], $stored)
                : hash_equals($stored, $data['PSWD_USUARIO']);

            if (!$valid) {
                return array();
            }

            if (!$isBcrypt) {
                $replacement = password_hash($data['PSWD_USUARIO'], PASSWORD_BCRYPT);
                if (!is_string($replacement) || strlen($replacement) > 100) {
                    return array();
                }
                $this->db->where('ID_USUARIO', $rows[0]['ID_USUARIO']);
                $this->db->where('PASSWD_USUARIO', $stored);
                $this->db->where('VIGENCIA_USUARIO', VIGENTE);
                if (!$this->db->update('usuario', array('PASSWD_USUARIO' => $replacement)) ||
                    $this->db->affected_rows() !== 1) {
                    log_message('error', 'Legacy credential upgrade failed');
                    return array();
                }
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
