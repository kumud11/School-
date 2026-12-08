<?php
require_once 'config/database.php';

if (isLoggedIn()) {
    if (isAdmin()) redirect('admin/index.php');
    elseif (isTeacher()) redirect('teacher/select_session.php');
    elseif (isStudent()) redirect('student/index.php');
    else redirect('login.php');
} else {
    redirect('login.php');
}
