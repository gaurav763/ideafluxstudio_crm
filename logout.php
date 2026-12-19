<?php
require_once __DIR__ . '/includes/bootstrap.php';

$user = current_user();
if (is_post()) {
    csrf_require();
    if ($user) {
        log_activity((int)$user['business_id'], (int)$user['id'], 'auth.logout', $user['full_name'] . ' signed out', 'user', (int)$user['id']);
    }
    auth_destroy_session();
    session_start();
    flash('success', 'You have been signed out securely.');
    redirect('login.php');
}

redirect('dashboard.php');
