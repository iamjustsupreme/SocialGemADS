<?php
require_once __DIR__ . '/includes/auth.php';
SGAuth::logout();
header('Location: index.php');
exit();
