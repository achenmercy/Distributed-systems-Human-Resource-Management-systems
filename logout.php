<?php
declare(strict_types=1);
require_once __DIR__ . '/app.php';
revoke_remember_token();
$_SESSION = [];
session_regenerate_id(true);
session_destroy();
header('Location: login.php');
exit;
