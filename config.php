<?php
declare(strict_types=1);

define('DB_HOST', getenv('HRIS_DB_HOST') ?: '127.0.0.1');
define('DB_NAME', getenv('HRIS_DB_NAME') ?: 'hris');
define('DB_USER', getenv('HRIS_DB_USER') ?: 'root');
define('DB_PASS', getenv('HRIS_DB_PASS') ?: '');

