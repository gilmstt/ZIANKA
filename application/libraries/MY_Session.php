<?php  if (!defined('BASEPATH')) exit('No direct script access allowed');
/**
* Session class using native PHP session.
*
* @package     CodeIgniter
* @subpackage  Libraries
* @category    Sessions
* @author      Yvo van Dillen
* @link        http://www.atomicon.nl
*/

/*
Example config file: session.php

<?php

//The session name (leave empty for cross application sessions)
$config['sess_name']       = '';

//Time to expire a session AND/OR regenerate the session id
$config['sess_expiration'] = 7200;

//If you want to change the session id every 'sess_expiration' seconds
//turn this to true
$config['sess_regenerate'] = FALSE;

//The flashdata key (this only applies to flashmessages)
$config['sess_flash_key']  = 'flash';


*/


class MY_Session
{
	function __construct()
	{
		log_message('debug', "MY_Session Class Initialized");
        get_instance()->load->config('session', FALSE, TRUE);
		$this->_sess_run();
        $this->_validate_careyes_identity();
	}

    private function _validate_careyes_identity()
    {
        if (!isset($_SESSION['CAREYES_ID_USUARIO'])) {
            return;
        }

        $id = $_SESSION['CAREYES_ID_USUARIO'];
        $role = $_SESSION['CAREYES_ID_ROL'] ?? null;
        $valid = false;

        try {
            if ((is_int($id) || is_string($id)) &&
                (is_int($role) || is_string($role)) &&
                ctype_digit((string) $id) && (int) $id > 0 &&
                ctype_digit((string) $role) && (int) $role > 0) {
                $ci = get_instance();
                $query = $ci->db->select('usuario.ID_USUARIO')
                    ->from('usuario')
                    ->join('rol', 'rol.ID_ROL = usuario.ID_ROL')
                    ->where('usuario.ID_USUARIO', $id)
                    ->where('usuario.ID_ROL', $role)
                    ->where('usuario.VIGENCIA_USUARIO', VIGENTE)
                    ->where('rol.VIGENCIA_ROL', VIGENTE)
                    ->get();
                $valid = $query && $query->num_rows() === 1;
            }
        } catch (Throwable $e) {
            log_message('error', 'Session identity validation failed');
        }

        if (!$valid) {
            $this->destroy();
            show_error('La sesión ya no está autorizada.', 403);
            exit;
        }
    }

    function data()
    {
        return $_SESSION;
    }

	/**
    * Regenerates session id
    */
	function regenerate_id()
	{
		return session_status() === PHP_SESSION_ACTIVE && session_regenerate_id(true);
	}

	/**
    * Destroys the session and erases session storage
    */
	function destroy()
	{
		$_SESSION = array();
		if ( isset( $_COOKIE[session_name()] ) )
		{
			$params = session_get_cookie_params();
            setcookie(session_name(), '', array(
                'expires' => time() - 42000,
                'path' => $params['path'],
                'domain' => $params['domain'],
                'secure' => $params['secure'],
                'httponly' => $params['httponly'],
                'samesite' => $params['samesite']
            ));
		}
		if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
	}

	function sess_create()
	{
		$this->_sess_run();
	}

	function sess_destroy()
	{
		$this->destroy();
	}

	/**
    * Reads given session attribute value
    */
	function userdata($item)
	{
		if($item == 'session_id'){ //added for backward-compatibility
			return session_id();
		}else{
			return ( ! isset($_SESSION[$item])) ? false : $_SESSION[$item];
		}
	}

	public function all_userdata()
	{
		return (array)$_SESSION;
	}

	/**
    * Sets session attributes to the given values
    */
	function set_userdata($newdata = array(), $newval = '')
	{
		if (is_string($newdata))
		{
			$newdata = array($newdata => $newval);
		}

		if (count($newdata) > 0)
		{
			foreach ($newdata as $key => $val)
			{
				$_SESSION[$key] = $val;
			}
		}
	}

	/**
    * Erases given session attributes
    */
	function unset_userdata($newdata = array())
	{
		if (is_string($newdata))
		{
			$newdata = array($newdata => '');
		}

		if (count($newdata) > 0)
		{
			foreach ($newdata as $key => $val)
			{
				unset($_SESSION[$key]);
			}
		}
	}

	/**
    * Starts up the session system for current request
    */
	function _sess_run()
	{
		if (config_item('sess_name'))
		{
			session_name(config_item('sess_name'));
		}

		if (session_status() !== PHP_SESSION_ACTIVE)
        {
            ini_set('session.use_strict_mode', '1');
            ini_set('session.use_only_cookies', '1');
            $params = session_get_cookie_params();
            $params['httponly'] = true;
            $params['secure'] = $params['secure'] || (bool) config_item('cookie_secure');
            $params['samesite'] = 'Lax';
            session_set_cookie_params($params);
            if (!session_start()) {
                show_error('No fue posible iniciar la sesión.', 503);
                exit;
            }
        }

		// check if session id needs regeneration
		if ( $this->_session_id_expired() )
		{
			// regenerate session id (session data stays the
			// same, but old session storage is destroyed)
			if (config_item('sess_regenerate'))
			{
				$this->regenerate_id();
				return;
			}
		}

		// delete old flashdata (from last request)
		$this->_flashdata_sweep();

		// mark all new flashdata as old (data will be deleted before next request)
		$this->_flashdata_mark();
	}

	/**
    * Checks if session has expired
    */
	function _session_id_expired()
	{
        $sess_expiration = config_item('sess_expiration');
        if (is_numeric($sess_expiration) && $sess_expiration > 0)
		{
            if (config_item('sess_regenerate'))
            {
                if ( !isset($_SESSION['_sess:last-generated']) )
                {
                    $_SESSION['_sess:last-generated'] = time();
                    return false;
                }
                else
                {
                    $expiry_time = $_SESSION['_sess:last-generated'] + $sess_expiration;
                    if (time() >= $expiry_time)
                    {
                        return true;
                    }
                }
            }
            else
            {
            	if (isset($_SESSION['_sess:last-activation']))
	            {
	                $expiry_time = $_SESSION['_sess:last-activation'] + $sess_expiration;
	                if (time() >= $expiry_time)
	                {
	                    $_SESSION = array();
                        if (!$this->regenerate_id()) {
                            show_error('No fue posible renovar la sesión.', 503);
                            exit;
                        }
                        $_SESSION['_sess:last-activation'] = time();
                        return true;
	                }
	            }
	            $_SESSION['_sess:last-activation'] = time();
            }
        }
		return false;
	}

	/**
    * Sets "flash" data which will be available only in next request (then it will
    * be deleted from session). You can use it to implement "Save succeeded" messages
    * after redirect.
    */
	function set_flashdata($key, $value)
	{
		$flash_key = config_item('sess_flash_key').':new:'.$key;
		$this->set_userdata($flash_key, $value);
	}

	/**
    * Keeps existing "flash" data available to next request.
    */
	function keep_flashdata($key)
	{
		$old_flash_key = config_item('sess_flash_key').':old:'.$key;
		$value = $this->userdata($old_flash_key);

		$new_flash_key = config_item('sess_flash_key').':new:'.$key;
		$this->set_userdata($new_flash_key, $value);
	}

	/**
    * Returns "flash" data for the given key.
    */
	function flashdata($key)
	{
		$flash_key = config_item('sess_flash_key').':old:'.$key;
		return $this->userdata($flash_key);
	}

	/**
    * PRIVATE: Internal method - marks "flash" session attributes as 'old'
    */
	function _flashdata_mark()
	{
		foreach ($_SESSION as $name => $value)
		{
			$parts = explode(':new:', $name);
			if (is_array($parts) && count($parts) == 2)
			{
				$new_name = config_item('sess_flash_key').':old:'.$parts[1];
				$this->set_userdata($new_name, $value);
				$this->unset_userdata($name);
			}
		}
	}

	/**
    * PRIVATE: Internal method - removes "flash" session marked as 'old'
    */
	function _flashdata_sweep()
	{
		foreach ($_SESSION as $name => $value)
		{
			$parts = explode(':old:', $name);
			if (is_array($parts) && count($parts) == 2 && $parts[0] == config_item('sess_flash_key'))
			{
				$this->unset_userdata($name);
			}
		}
	}
}
?>