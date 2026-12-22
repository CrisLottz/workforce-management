<?php
require_once __DIR__ . '/../../includes/functions.php';
signOut('admin');
header('Location: login.php');
exit;
