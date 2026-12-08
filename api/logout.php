<?php
// Simple logout endpoint used by links (GET) as well as fetch (POST).
require_once __DIR__ . '/bootstrap.php';
$_SESSION = [];
session_destroy();
json_out(['ok' => true, 'redirect' => '../login.html']);