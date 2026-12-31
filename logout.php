<?php
// UC-04: ends the session and goes to the login page, also when the session had already expired.
require __DIR__ . '/app/bootstrap.php';

if (is_post()) {
    end_login();
    flash('You are logged out.');
}
redirect('login.php');
