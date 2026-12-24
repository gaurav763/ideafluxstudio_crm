<?php
/**
 * Google sign-in.
 *
 * The browser only ever hands back the signed ID token Google minted. Nothing here
 * trusts an email address typed into the page: the address comes out of a token Google
 * signed, and it is accepted only when Google itself says the address is verified and
 * the token was minted for this app.
 *
 * Credentials live in the hosting environment, never in this file:
 *   YBT_GOOGLE_CLIENT_ID, YBT_GOOGLE_CLIENT_SECRET
 * While the client id is missing the sign-in button is simply not drawn.
 */

declare(strict_types=1);

function google_client_id(): string
{
    return trim((string)(getenv('YBT_GOOGLE_CLIENT_ID') ?: ''));
}

function google_client_secret(): string
{
    return trim((string)(getenv('YBT_GOOGLE_CLIENT_SECRET') ?: ''));
}

/** True when a client id is configured, i.e. the button may be drawn. */
function google_enabled(): bool
{
    return google_client_id() !== '';
}

/** Small GET helper with a short timeout; returns the body or null. */
function google_http_get(string $url): ?string
{
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_HTTPHEADER     => ['Accept: application/json'],
        ]);
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if (is_string($body) && $body !== '' && $code < 500) {
            return $body;
        }
        return null;
    }

    $ctx = stream_context_create(['http' => ['timeout' => 10, 'header' => "Accept: application/json\r\n"]]);
    $body = @file_get_contents($url, false, $ctx);
    return is_string($body) && $body !== '' ? $body : null;
}

/**
 * Ask Google to check an ID token and return who it belongs to.
 *
 * @return array{ok:bool,error?:string,email?:string,name?:string,sub?:string}
 */
function google_verify_id_token(string $idToken): array
{
    $idToken = trim($idToken);
    if ($idToken === '') {
        return ['ok' => false, 'error' => 'Google did not return a sign-in token. Please try again.'];
    }
    if (!google_enabled()) {
        return ['ok' => false, 'error' => 'Google sign-in is not switched on yet.'];
    }

    $raw = google_http_get('https://oauth2.googleapis.com/tokeninfo?id_token=' . urlencode($idToken));
    if ($raw === null) {
        return ['ok' => false, 'error' => 'Google could not be reached to check that sign-in. Please try again.'];
    }

    $data = json_decode($raw, true);
    if (!is_array($data)) {
        return ['ok' => false, 'error' => 'Google returned an unreadable answer. Please try again.'];
    }
    if (!empty($data['error']) || !empty($data['error_description'])) {
        return ['ok' => false, 'error' => 'Google rejected that sign-in. Please try again.'];
    }

    $aud = (string)($data['aud'] ?? '');
    if ($aud === '' || !hash_equals(google_client_id(), $aud)) {
        return ['ok' => false, 'error' => 'That sign-in was issued for a different app.'];
    }

    $iss = (string)($data['iss'] ?? '');
    if ($iss !== 'accounts.google.com' && $iss !== 'https://accounts.google.com') {
        return ['ok' => false, 'error' => 'That sign-in did not come from Google.'];
    }

    $verified = $data['email_verified'] ?? false;
    if ($verified !== true && $verified !== 'true') {
        return ['ok' => false, 'error' => 'Your Google email address is not verified.'];
    }

    $exp = (int)($data['exp'] ?? 0);
    if ($exp > 0 && $exp < time()) {
        return ['ok' => false, 'error' => 'That sign-in has expired. Please try again.'];
    }

    $email = strtolower(trim((string)($data['email'] ?? '')));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'Google did not share a usable email address.'];
    }

    $name = trim((string)($data['name'] ?? ''));
    if ($name === '') {
        $name = trim(((string)($data['given_name'] ?? '')) . ' ' . ((string)($data['family_name'] ?? '')));
    }

    return [
        'ok'    => true,
        'email' => $email,
        'name'  => $name,
        'sub'   => (string)($data['sub'] ?? ''),
    ];
}

/** The "Continue with Google" block shared by the login and signup pages. */
function google_signin_block(): string
{
    if (!google_enabled()) {
        return '';
    }

    $clientId  = e(google_client_id());
    $actionUrl = e(app_url('google-auth.php'));
    $csrf      = csrf_field();

    return <<<HTML
    <div style="display:flex;align-items:center;gap:10px;margin:16px 0 14px;color:var(--text-muted,#64748B);font-size:0.78rem;">
      <span style="flex:1;height:1px;background:var(--border,#E2E8F0);"></span>or<span style="flex:1;height:1px;background:var(--border,#E2E8F0);"></span>
    </div>
    <form method="post" action="{$actionUrl}" id="google-signin-form" style="display:flex;justify-content:center;">
      {$csrf}
      <input type="hidden" name="credential" id="google-credential" value="">
      <div id="g_id_onload" data-client_id="{$clientId}" data-callback="ifGoogleCredential" data-auto_prompt="false" data-ux_mode="popup"></div>
      <div class="g_id_signin" data-type="standard" data-shape="pill" data-theme="outline" data-text="continue_with" data-size="large" data-logo_alignment="left" data-width="300"></div>
    </form>
    <script src="https://accounts.google.com/gsi/client" async defer></script>
    <script>
      function ifGoogleCredential(response) {
        var input = document.getElementById('google-credential');
        var form = document.getElementById('google-signin-form');
        if (!input || !form || !response || !response.credential) { return; }
        input.value = response.credential;
        form.submit();
      }
    </script>
    HTML;
}

/** The account for a verified Google email, with its business row, or null. */
function google_user_by_email(string $email): ?array
{
    $user = DB::fetchOne(
        'SELECT u.*, b.is_active AS business_active
         FROM users u
         INNER JOIN businesses b ON b.id = u.business_id
         WHERE LOWER(u.email) = ?',
        [strtolower(trim($email))]
    );
    return is_array($user) ? $user : null;
}

/**
 * Create a workspace for a Google user who has no account yet: the same shape as the
 * email signup path, including the free trial.
 *
 * @return array{ok:bool,error?:string,user?:array}
 */
function google_create_workspace(string $email, string $name): array
{
    $email = strtolower(trim($email));
    $name  = trim($name) !== '' ? trim($name) : ucfirst(strtok($email, '@'));
    $ip    = client_ip();

    $recent = (int)DB::fetchValue(
        "SELECT COUNT(*) FROM login_attempts WHERE ip_address = ? AND reason = 'signup' AND attempted_at >= (NOW() - INTERVAL 60 MINUTE)",
        [$ip],
        0
    );
    if ($recent >= 5) {
        return ['ok' => false, 'error' => 'Too many workspaces were created from this network in the last hour. Please try again later.'];
    }

    // A Google account signs in with Google; the password column still needs a value,
    // so it gets a random one nobody knows and password login stays closed until the
    // owner sets a password of their own.
    $randomPassword = bin2hex(random_bytes(24));

    try {
        $newBizId = DB::transaction(static function () use ($name, $email, $randomPassword): int {
            sync_permissions_catalog();

            DB::query("INSERT IGNORE INTO roles (slug, name, description, is_system) VALUES ('owner', 'Owner', 'Full administrative & approval access', 1)");
            DB::query("INSERT IGNORE INTO roles (slug, name, description, is_system) VALUES ('manager', 'Manager', 'Permission-controlled staff role', 1)");

            $bizId = DB::insert(
                "INSERT INTO businesses (name, owner_name, email, phone, country, gst_status, is_demo_mode, is_active)
                 VALUES (?, ?, ?, NULL, 'India', 'unregistered', 0, 1)",
                [$name, $name, $email]
            );

            $userId = DB::insert(
                "INSERT INTO users (business_id, full_name, email, phone, password_hash, role_slug, is_active, is_demo, password_changed_at)
                 VALUES (?, ?, ?, NULL, ?, 'owner', 1, 0, NOW())",
                [$bizId, $name, $email, password_hash($randomPassword, PASSWORD_DEFAULT)]
            );

            $ownerRoleId = (int)DB::fetchValue("SELECT id FROM roles WHERE slug = 'owner'", [], 0);
            if ($ownerRoleId > 0) {
                DB::query('INSERT IGNORE INTO user_roles (user_id, role_id) VALUES (?, ?)', [$userId, $ownerRoleId]);
            }

            $categories = [
                ['Office Rent', '#075985'],
                ['Software & Cloud', '#0EA5E9'],
                ['Salaries & Contractors', '#16A34A'],
                ['Marketing & Ads', '#EAB308'],
                ['Travel & Operations', '#DC2626'],
            ];
            foreach ($categories as $cat) {
                DB::insert(
                    'INSERT INTO expense_categories (business_id, name, color, is_demo) VALUES (?, ?, ?, 0)',
                    [$bizId, $cat[0], $cat[1]]
                );
            }

            log_activity(
                $bizId,
                $userId,
                'business.created',
                'New workspace created with Google: ' . $name . ' (' . $email . ')',
                'business',
                $bizId
            );

            return $bizId;
        });
    } catch (Throwable $ex) {
        app_log('error', 'Google signup failed: ' . $ex->getMessage());
        return ['ok' => false, 'error' => 'We could not create your workspace just now. Please try again in a moment.'];
    }

    if ($newBizId <= 0) {
        return ['ok' => false, 'error' => 'We could not create your workspace just now. Please try again in a moment.'];
    }

    billing_start_trial($newBizId);

    DB::insert(
        "INSERT INTO login_attempts (email, ip_address, succeeded, reason) VALUES (?, ?, 1, 'signup')",
        [$email, $ip]
    );

    $user = google_user_by_email($email);
    if ($user === null) {
        return ['ok' => false, 'error' => 'Your workspace was created but the account could not be loaded. Please sign in.'];
    }

    return ['ok' => true, 'user' => $user];
}
