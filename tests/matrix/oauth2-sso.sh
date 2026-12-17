#!/bin/bash
# setup.d script for moodle-plugin-matrix (https://github.com/ismos-xyz/moodle-plugin-matrix).
#
# Configures each local Moodle for single sign-on through a local Authentik:
#   - auth_oauth2 enabled, next to manual (email) accounts;
#   - an OpenID Connect issuer "Authentik" (login only, account creation allowed, no email confirmation);
#   - local_oauth2_sso pointing at that issuer, with its button hidden on the login page.
#
# Reads the Authentik details from authentik.env in this directory (not in git):
#   AUTHENTIK_BASEURL=https://172.17.0.1:9444/application/o/<application slug>/
#   AUTHENTIK_CLIENT_ID=...
#   AUTHENTIK_CLIENT_SECRET=...
# Moodle only accepts https issuers. The base URL must work both from the browser and from inside the container
# (the docker0 address does). If the identity provider uses a local CA (for example a Caddy proxy with
# `tls internal`), put its root certificate in local-ca.crt here (not in git) and the containers will trust it.
# Idempotent: runs on every boot and updates the issuer in place.
set -euo pipefail

ENV_FILE="$(dirname "$0")/authentik.env"
if [ ! -f "$ENV_FILE" ]; then
    echo "oauth2-sso: $ENV_FILE not found, skipping"
    exit 0
fi
# shellcheck disable=SC1090
. "$ENV_FILE"
export AUTHENTIK_BASEURL AUTHENTIK_CLIENT_ID AUTHENTIK_CLIENT_SECRET

CA_FILE="$(dirname "$0")/local-ca.crt"
if [ -f "$CA_FILE" ]; then
    cp "$CA_FILE" /usr/local/share/ca-certificates/oauth2-sso-local-ca.crt
    update-ca-certificates >/dev/null
fi

runuser -u www-data --preserve-environment -- php <<'PHP'
<?php
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
require_once($CFG->libdir . '/adminlib.php');

// Local only: the identity provider lives on a private address, which Moodle blocks by default.
set_config('curlsecurityblockedhosts', '');
set_config('curlsecurityallowedport', '');

$auths = array_filter(explode(',', (string) get_config('core', 'auth')));
if (!in_array('oauth2', $auths)) {
    $auths[] = 'oauth2';
    set_config('auth', implode(',', $auths));
}

\core\session\manager::set_user(get_admin());
$data = (object) [
    'name' => 'Authentik',
    'image' => '',
    'basicauth' => 0,
    'loginparams' => '',
    'loginparamsoffline' => '',
    'alloweddomains' => '',
    'baseurl' => getenv('AUTHENTIK_BASEURL'),
    'clientid' => getenv('AUTHENTIK_CLIENT_ID'),
    'clientsecret' => getenv('AUTHENTIK_CLIENT_SECRET'),
    'loginscopes' => 'openid profile email',
    'loginscopesoffline' => 'openid profile email offline_access',
    'showonloginpage' => \core\oauth2\issuer::LOGINONLY,
    'requireconfirmation' => 0,
    'enabled' => 1,
];
$issuer = \core\oauth2\issuer::get_record(['name' => 'Authentik']);
$oldbaseurl = $issuer ? $issuer->get('baseurl') : null;
if ($issuer) {
    $data->id = $issuer->get('id');
    $issuer = \core\oauth2\api::update_issuer($data);
} else {
    $issuer = \core\oauth2\api::create_issuer($data);
}
if (empty($issuer->get_endpoint_url('userinfo')) || $oldbaseurl !== $issuer->get('baseurl')) {
    // Discovery failed (identity provider not up yet when the container booted), or the issuer moved to another
    // identity provider and its endpoints still point at the old one: discover them again.
    \core\oauth2\service\custom::discover_endpoints($issuer);
}

set_config('authpreventaccountcreation', 0);
set_config('issuerid', $issuer->get('id'), 'local_oauth2_sso');
set_config('hidebutton', 1, 'local_oauth2_sso');
echo 'oauth2-sso: issuer ' . $issuer->get('id') . ', available for login: '
    . ($issuer->is_available_for_login() ? 'yes' : 'NO (is Authentik up?)') . "\n";
PHP
