<?php
require_once __DIR__ . '/includes/auth.php';
ordena_session_start();
unset($_SESSION['ordena_dealer']);
header('Location: dealer-login.php');
exit;
