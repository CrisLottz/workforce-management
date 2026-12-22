<?php
require_once __DIR__ . '/../../includes/functions.php';
signOut('scheduler');
header('Location: login.php');
exit;
