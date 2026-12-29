<?php
require_once __DIR__ . '/../config/db.php';
unset($_SESSION['driver_id'], $_SESSION['driver_name'], $_SESSION['driver_role']);
header('Location: login.php');
exit;
