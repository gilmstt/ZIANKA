<?php

if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

/**
 * Preserve existing routes while resolving root controller
 * filenames on case-sensitive Linux filesystems.
 */
class MY_Router extends CI_Router
{
    public function _validate_request($segments)
    {
        if (empty($segments)) {
            return parent::_validate_request($segments);
        }

        $name = $segments[0];
        $directory = APPPATH . 'controllers/';

        // The fallback accepts only valid class identifiers.
        if (!is_string($name)
            || !preg_match('/\A[A-Za-z_][A-Za-z0-9_]*\z/', $name)
        ) {
            return parent::_validate_request($segments);
        }

        // Preserve existing exact controller and directory routes.
        if (file_exists($directory . $name . '.php')
            || is_dir($directory . $name)
        ) {
            return parent::_validate_request($segments);
        }

        $entries = scandir($directory);

        if ($entries === false) {
            show_404($name);
            return array();
        }

        $matches = array();

        foreach ($entries as $entry) {
            if (strcasecmp($entry, $name . '.php') === 0
                && substr($entry, -4) === '.php'
            ) {
                $matches[] = $entry;
            }
        }

        if (count($matches) > 1) {
            show_404($name);
            return array();
        }

        if (count($matches) === 1) {
            $path = $directory . $matches[0];

            if (is_file($path) && !is_link($path)) {
                $segments[0] = substr($matches[0], 0, -4);
            }
        }

        return parent::_validate_request($segments);
    }

    public function fetch_method()
    {
        // Keep class-named methods from becoming callable
        // merely because controller casing was normalized.
        if (strcasecmp($this->method, $this->fetch_class()) === 0) {
            return 'index';
        }

        return parent::fetch_method();
    }
}
