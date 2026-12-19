<?php
declare(strict_types=1);

if (!class_exists('LegacyRedirectException')) {
    class LegacyRedirectException extends RuntimeException
    {
        public function __construct(public readonly string $target)
        {
            parent::__construct('Legacy redirect');
        }
    }
}

if (!class_exists('LegacyAbortException')) {
    class LegacyAbortException extends RuntimeException
    {
        public function __construct(string $message, public readonly int $status = 500)
        {
            parent::__construct($message);
        }
    }
}

require_once __DIR__.'/db.php';
require_once __DIR__.'/roles.php';
require_once __DIR__.'/helpers.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_name(PORTALS[session_portal()]['session']);
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'path' => '/',
    ]);
    session_start();
}
