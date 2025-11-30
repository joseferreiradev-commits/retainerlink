<?php
/**
 * RetainerLink - Logout
 * Destroy session and redirect
 */

require_once '../config/database.php';
require_once '../includes/auth.php';

logout();
header('Location: index.php?msg=logged_out');
exit;
?>
