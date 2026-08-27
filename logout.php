<?php
require_once __DIR__ . '/includes/auth.php';
ordena_session_start();
ordena_logout();
header('Location: login.php');
exit;
