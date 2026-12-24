<?php
/**
 * Receives the Google sign-in, checks it with Google, and signs the person in.
 *
 * The page posts the signed ID token here. The email is read out of that token after
 * Google confirms it, never from anything the browser typed. A known address lands in
 * its own workspace; an unknown one gets a new workspace with the same free trial as
 * the email signup path.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

if (!is_post()) {
    redirect('login.php');
}

csrf_require();

$check = google_verify_id_token((string)($_POST['credential'] ?? ''));
if (!$check['ok']) {
    flash('error', (string)($check['error'] ?? 'Google sign-in failed. Please try again.'));
    redirect('login.php');
}

$email = (string)$check['email'];
$name  = (string)($check['name'] ?? '');
$user  = google_user_by_email($email);
$isNew = false;

if ($user === null) {
    $created = google_create_workspace($email, $name);
    if (!$created['ok']) {
        flash('error', (string)($created['error'] ?? 'We could not create your workspace just now.'));
        redirect('signup.php');
    }
    $user  = $created['user'];
    $isNew = true;
} elseif ((int)$user['is_active'] !== 1 || (int)$user['business_active'] !== 1) {
    flash('error', 'Your account has been deactivated. Contact the business Owner.');
    redirect('login.php');
}

auth_start_session_for_user($user, false);

if (!billing_is_active((int)$user['business_id'])) {
    unset($_SESSION['intended_url']);
    redirect('pending.php');
}

if ($isNew) {
    flash('success', 'Workspace created. ' . billing_trial_days() . ' days free, then pay to keep it.');
    redirect('pay.php');
}

flash('success', 'Signed in with Google.');
redirect('dashboard.php');
