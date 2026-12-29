<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
unset($_SESSION['staff_id'], $_SESSION['staff_name'], $_SESSION['staff_role'], $_SESSION['staff_phone']);
session_regenerate_id(true);
header('Location: login.php');
exit;
