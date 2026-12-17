# local_oauth2_sso: single sign-on into Moodle from another site

A Moodle local plugin that lets another site send a signed-in user straight into Moodle, already logged in, through an OAuth 2 / OpenID Connect issuer that Moodle already trusts (Authentik, Keycloak, Microsoft Entra ID or any other).

The other site only needs a link. The issuer can be kept off the login page, so the rest of your users keep the usual login options and never see it.

Example: at [ISMOS](https://ismos.xyz), teachers sign in on [ismos.xyz](https://ismos.xyz) with GitHub through Authentik. From there, **Take me to the campus** and **Take me to my course** open the campus (Moodle) already signed in, with no second login. Students keep the normal campus login page and never see the Authentik option.

## How it works

1. Moodle has an OAuth 2 issuer for the identity provider, set to **Login page only**. This plugin hides its button on the login and sign-up pages. When that button is the only one there, it also hides the empty block of login services and the line above it (on the login page only). It counts the buttons that authentication plugins list for the login page; a button that a plugin or theme adds some other way, for example with JavaScript, is not counted. A theme with its own login template may use other class names, and then only the button is hidden.
2. The other site links to:

   ```
   https://campus.example/local/oauth2_sso/start.php?wantsurl=%2Fcourse%2Fview.php%3Fname%3DSHORTNAME
   ```

3. `start.php`:
   - if the visitor is already signed in to Moodle, opens `wantsurl`;
   - otherwise, starts Moodle's own OAuth 2 login (`/auth/oauth2/login.php`) with the issuer and a session key. Moodle requires that session key, which is why another site cannot link to `/auth/oauth2/login.php` directly.
4. The identity provider sees that the user already has a session and sends them back without asking anything. Moodle signs them in (creating or linking the account by email, as `auth_oauth2` always does) and opens `wantsurl`.

`wantsurl` only accepts paths on the Moodle site (`/my/`, `/course/view.php?name=…`). Anything else (other hosts, `//host`, absolute URLs, backslashes, encoded backslashes, `.` and `..` segments, control characters) opens the dashboard instead, so `start.php` is not an open redirect. When no usable issuer is configured, `start.php` sends the visitor to the site's login page (`alternateloginurl` if set) and back to `wantsurl` afterwards.

**Encoding `wantsurl`.** Build the path with each query value encoded, then encode the whole path once more as the `wantsurl` value. For a course with the short name `Peña 101`:

```js
const path = '/course/view.php?name=' + encodeURIComponent('Peña 101'); // /course/view.php?name=Pe%C3%B1a%20101
const link = 'https://campus.example/local/oauth2_sso/start.php?wantsurl=' + encodeURIComponent(path);
```

Encoding only once turns the space or the `ñ` back into raw characters, which Moodle rejects, and the user ends on the dashboard.

## Security notes

- **Signing in without a click.** Moodle's own login button carries a session key so that another site cannot start a login on its own; `start.php` creates that key on purpose, because starting the login from another site is what it is for. Any page can therefore send a visitor through `start.php`: if they have a session with the identity provider, they end up signed in to Moodle as themselves (and, if account creation is allowed, with a new account). It cannot sign them in as someone else: the OAuth 2 callback still checks the session key bound to the visitor's own session in `state`, and the session is regenerated on login. This is why `start.php` has no `require_login()`.
- **Hiding the button is not an access control.** Anyone who reaches the identity provider can use it to sign in, exactly as with any other issuer on the login page.
- **Signing out of Moodle does not sign out of the identity provider.** The next link through `start.php` signs the user in again without a prompt. On shared computers, users must also sign out of the identity provider.
- **Live security tests** (`tests/security/`, pytest) check the redirects of `start.php` against a running Moodle: see *Development*.

## Requirements

- Moodle 5.1 to 5.3.
- The **OAuth 2** authentication plugin enabled.
- An OAuth 2 issuer for the identity provider, set to **Login page only**, configured and enabled.

## Installation and configuration

1. Install the plugin in `local/oauth2_sso` (or upload the release zip in *Site administration > Plugins > Install plugins*).
2. In the identity provider, create an OpenID Connect application for Moodle with the redirect URI `https://<moodle>/admin/oauth2callback.php` and the scopes `openid email profile`.
3. In *Site administration > Server > OAuth 2 services*, create a custom service with the provider's base URL, client ID and secret:
   - *Login page*: **Login page only**;
   - *Scopes for login*: `openid profile email`;
   - *Require email verification*: off only if the identity provider only passes verified email addresses.
4. In *Site administration > Plugins > Local plugins > OAuth 2 single sign-on*, choose that service and keep **Hide the button on the login page** on.
5. Make sure new accounts can be created through OAuth 2 (*Prevent account creation when authenticating* off), or create the accounts beforehand.

## Accounts

`auth_oauth2` matches the identity provider's user to a Moodle account by email:

- no account with that email: a new account is created on first sign-in;
- an account with the same email: it is linked (after email confirmation, unless *Require email verification* is off);
- an account with another email: a **new** account is created. Link these by hand first (*Linked logins* in the user's preferences, as the user) if the person already has an account.

## Identity provider tips

- **Send a first and a last name.** Moodle requires both. If the provider only sends `name` (Authentik's default `profile` scope does), the account is created without a last name and the user lands on *Edit profile* the first time instead of on `wantsurl`. Map `given_name` and `family_name` in the provider. For Authentik, a scope mapping for `profile` such as:

  ```python
  name = (request.user.name or "").strip() or request.user.username
  first, _, last = name.partition(" ")
  return {"name": name, "given_name": first, "family_name": last.strip() or first,
          "preferred_username": request.user.username, "nickname": request.user.username}
  ```

- **Only send verified email addresses** if you turn *Require email verification* off, since accounts are linked by email.
- **Keep the provider's session** long enough that the silent sign-in works when the user clicks the link (no prompt means the provider already knows the user).

## Development

PHPUnit tests are in `tests/`. CI runs [moodle-plugin-ci](https://github.com/moodlehq/moodle-plugin-ci) on Moodle 5.1, 5.2 and 5.3.

To try the full sign-in locally against several Moodle versions, use [moodle-plugin-matrix](https://github.com/ismos-xyz/moodle-plugin-matrix):

```sh
# matrix.conf
MOODLE_VERSIONS="v5.1.8 v5.3.0"
PLUGINS="local/oauth2_sso=../moodle-local_oauth2_sso"
SETUP_DIR="../moodle-local_oauth2_sso/tests/matrix"
```

`tests/matrix/oauth2-sso.sh` configures each site (OAuth 2 enabled, the issuer, the plugin settings) from `tests/matrix/authentik.env`, which is not in git:

```sh
AUTHENTIK_BASEURL=https://172.17.0.1:9444/application/o/<application slug>/
AUTHENTIK_CLIENT_ID=...
AUTHENTIK_CLIENT_SECRET=...
```

Moodle only accepts https issuers: put a TLS proxy with a local CA in front of a local identity provider (for example Caddy with `tls internal`) and copy its root certificate to `tests/matrix/local-ca.crt`, which the script installs in the containers. Use an address that works both from the browser and from inside the containers, such as the `docker0` address. Then sign in to the identity provider in the browser and open `http://localhost:8051/local/oauth2_sso/start.php?wantsurl=%2Fmy%2F`.

With the sites up, run the live security tests against each of them:

```sh
./matrix test -- pytest ../moodle-local_oauth2_sso/tests/security -q
```

## License

GNU GPL v3 or later. See [LICENSE](LICENSE).
