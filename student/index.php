<?php
require_once '../config/database.php';
requireAuth();

// Redirect student to student dashboard (content library)
header('Location: ../student/content.php');
exit();
?>