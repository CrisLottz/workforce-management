<?php
// /admin/ opens the dashboard, which sends a guest to the login (and a fresh install to the setup).
header('Location: dashboard.php');
exit;
