<?php

if (!defined('BASEPATH'))
    exit('No direct script access allowed');

class Login extends CI_Controller {

    public function __construct() {
        parent::__construct();

        $this->load->model('mlogin');
    }

    public function register() {
        if (empty($this->session->userdata('CAREYES_ID_USUARIO'))) {
            // echo "alo";
            $token = $this->session->userdata('ZIANKA_LOGIN_CSRF');
            if (!is_string($token) || strlen($token) !== 64) {
                $token = bin2hex(random_bytes(32));
                $this->session->set_userdata('ZIANKA_LOGIN_CSRF', $token);
            }
            $this->load->view('Login/v_register', array('login_csrf' => $token));
        } else {
            redirect('inicio/index');
        }
    }

    public function ajax_validate_user() {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            show_error('Método no permitido.', 405);
            return;
        }
        if (($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') === 'cross-site') {
            show_error('Solicitud no autorizada.', 403);
            return;
        }
        $expected = $this->session->userdata('ZIANKA_LOGIN_CSRF');
        $provided = $this->input->post('login_csrf');
        if (!is_string($expected) || !is_string($provided) ||
            !hash_equals($expected, $provided)) {
            show_error('Solicitud no autorizada.', 403);
            return;
        }
        if ($this->input->is_ajax_request()):
            if (!empty($this->input->post('USR_USUARIO')) && !empty($this->input->post('PSWD_USUARIO'))):
                $data['USR_USUARIO'] = $this->input->post('USR_USUARIO');
                $data['PSWD_USUARIO'] = $this->input->post('PSWD_USUARIO');
                try {
                    $this->load->library('zianka_login_limiter');
                    $allowed = $this->zianka_login_limiter->reserve($_SERVER['REMOTE_ADDR'] ?? '');
                } catch (Throwable $e) {
                    log_message('error', 'Authentication limiter unavailable');
                    show_error('Servicio de autenticación temporalmente no disponible.', 503);
                    return;
                }
                if (!$allowed) {
                    header('Retry-After: 60');
                    show_error('Demasiados intentos. Intente nuevamente más tarde.', 429);
                    return;
                }
                $result = $this->mlogin->login($data);
                if (is_array($result) && count($result) === 1):
                    if (session_status() !== PHP_SESSION_ACTIVE ||
                        !session_regenerate_id(true)) {
                        log_message('error', 'Authentication session regeneration failed');
                        echo '<b>No fue posible iniciar sesión.</b>';
                        return;
                    }

                    $datosSesion = array(
                        'CAREYES_ID_USUARIO' => $result[0]["ID_USUARIO"],
                        'CAREYES_NOMBRE_USUARIO' => $result[0]["USERNAME_USUARIO"],
                        'CAREYES_ID_ROL' => $result[0]["ID_ROL"]
                    );

                    //var_dump($result);
                    $this->session->unset_userdata('ZIANKA_LOGIN_CSRF');
                    $this->session->set_userdata($datosSesion);
                    $this->mlogin->update_last_login($result[0]["ID_USUARIO"]);
                    echo 'Ok';

                else:
                    echo '<b>¡ Datos de acceso incorrectos !</b>';
                endif;
            else:
                echo '<b>* Debe introducir usuario y contraseña</b>';
            //redirect('login/salir');
            endif;
        else:
            redirect('login/salir');
        endif;
    }

    public function salir() {
        $this->session->sess_destroy();
        redirect(base_url());
    }

}

/* End of file welcome.php */
/* Location: ./application/controllers/welcome.php */