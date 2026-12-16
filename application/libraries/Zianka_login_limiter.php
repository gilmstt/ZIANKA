<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Zianka_login_limiter {
    private const LIMIT = 5;
    private const WINDOW = 60;

    public function reserve($address) {
        $packed = is_string($address) ? @inet_pton($address) : false;
        if ($packed === false) {
            throw new RuntimeException('Invalid authentication origin');
        }
        if (strlen($packed) === 16 && substr($packed, 0, 12) === str_repeat("\0", 10) . "\xff\xff") {
            $packed = substr($packed, 12);
        }
        // Group IPv6 clients by /64 to reduce trivial address rotation.
        if (strlen($packed) === 16) {
            $packed = substr($packed, 0, 8);
        }
        $key = hash('sha256', $packed);
        $dir = APPPATH . 'logs/auth-rate-limit';
        $oldMask = umask(0077);
        $db = null;
        $active = false;
        try {
            if (!is_dir($dir) && !@mkdir($dir, 0700) && !is_dir($dir)) {
                throw new RuntimeException('Authentication storage unavailable');
            }
            if (is_link($dir) || (fileperms($dir) & 0777) !== 0700) {
                throw new RuntimeException('Unsafe authentication storage');
            }
            $path = $dir . '/attempts.sqlite';
            if (is_link($path) || (file_exists($path) &&
                (!is_file($path) || (fileperms($path) & 0777) !== 0600))) {
                throw new RuntimeException('Unsafe authentication database');
            }
            $db = new PDO('sqlite:' . $path, null, null, array(
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
            ));
            $db->exec('PRAGMA busy_timeout = 3000');
            $db->exec('BEGIN IMMEDIATE');
            $active = true;
            $db->exec('CREATE TABLE IF NOT EXISTS attempts (origin TEXT NOT NULL, attempted_at INTEGER NOT NULL)');
            $db->exec('CREATE INDEX IF NOT EXISTS attempts_time ON attempts(attempted_at)');
            $db->exec('CREATE INDEX IF NOT EXISTS attempts_origin ON attempts(origin, attempted_at)');
            $now = time();
            $stmt = $db->prepare('DELETE FROM attempts WHERE attempted_at <= ?');
            $stmt->execute(array($now - self::WINDOW));
            $stmt = $db->prepare('SELECT COUNT(*) FROM attempts WHERE origin = ?');
            $stmt->execute(array($key));
            $allowed = (int) $stmt->fetchColumn() < self::LIMIT;
            $stmt->closeCursor();
            if ($allowed) {
                $stmt = $db->prepare('INSERT INTO attempts(origin, attempted_at) VALUES (?, ?)');
                $stmt->execute(array($key, $now));
            }
            $db->exec('COMMIT');
            $active = false;
            return $allowed;
        } finally {
            try {
                if ($active && $db !== null) {
                    $db->exec('ROLLBACK');
                }
            } finally {
                $db = null;
                umask($oldMask);
            }
        }
    }
}
