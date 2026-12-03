<?php
require_once __DIR__ . '/includes/auth.php';
if (isLoggedIn() && currentUser()) {
    go(roleHome());
}
go('login.php');
