<?php
require_once __DIR__ . '/includes/bootstrap.php';
if (is_post()) {
    if (!current_user()) { // the session already ended: there is nothing left to log out of
        flash('info', 'You are logged out. Your session had expired.');
        redirect('login.php');
    }
    verify_csrf();
    logout_user();
    session_start();
    session_regenerate_id(true); // send the new session cookie, so the message below survives
    flash('success', 'You have been logged out.');
}
redirect('login.php');
