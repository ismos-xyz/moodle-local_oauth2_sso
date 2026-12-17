<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace local_oauth2_sso;

use core\oauth2\issuer;
use moodle_url;

/**
 * Single sign-on from an external site into Moodle through one OAuth 2 issuer.
 *
 * The external site links to start.php. If the visitor is already signed in to Moodle they go straight to the
 * requested page; otherwise they are sent through the configured issuer (Moodle's own auth/oauth2 login), which
 * signs them in silently when they already hold a session with the identity provider.
 *
 * @package    local_oauth2_sso
 * @copyright  2026 ISMOS
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sso {
    /** Page the visitor lands on when start.php gets no usable wantsurl. */
    public const DEFAULT_WANTSURL = '/my/';

    /**
     * The issuer configured for single sign-on, if it can be used to log in right now.
     *
     * @return issuer|null Null when none is configured, it no longer exists, it is disabled or not usable for
     *     login, or the OAuth 2 authentication plugin is disabled.
     */
    public static function get_issuer(): ?issuer {
        $issuerid = (int) get_config('local_oauth2_sso', 'issuerid');
        if ($issuerid <= 0 || !\auth_oauth2\api::is_enabled()) {
            return null;
        }
        $issuer = issuer::get_record(['id' => $issuerid]);
        if (!$issuer || !$issuer->is_available_for_login()) {
            return null;
        }
        return $issuer;
    }

    /**
     * Turn the wantsurl request parameter into a URL on this site.
     *
     * Only root-relative paths are accepted (for example /course/view.php?name=BUZZ101). Anything else (absolute
     * URLs, including ones on this site, protocol-relative URLs, backslashes, encoded backslashes, a leading encoded
     * slash, control characters) falls back to the default page, so start.php can never be used as an open redirect.
     *
     * @param string $wantsurl Raw value from the request.
     * @return moodle_url
     */
    public static function clean_wantsurl(string $wantsurl): moodle_url {
        $wantsurl = trim($wantsurl);
        $isrootrelative = str_starts_with($wantsurl, '/') && !str_starts_with($wantsurl, '//');
        $hasunsafechars = strpbrk($wantsurl, "\\\r\n\t\0") !== false
            // Defence in depth: encoded backslashes, or an encoded slash right after the first one. Moodle keeps
            // them on this site, but nothing legitimate needs them and a decoding proxy could turn them into a host.
            || stripos($wantsurl, '%5c') !== false
            || stripos($wantsurl, '/%2f') === 0
            || self::has_dot_segment($wantsurl);
        if (!$isrootrelative || $hasunsafechars || clean_param($wantsurl, PARAM_LOCALURL) !== $wantsurl) {
            return new moodle_url(self::DEFAULT_WANTSURL);
        }
        return new moodle_url($wantsurl);
    }

    /**
     * Whether the path has a "." or ".." segment, also percent-encoded.
     *
     * They would let a path climb out of a wwwroot with a subdirectory (https://host/moodle/../other-app/).
     *
     * @param string $wantsurl
     * @return bool
     */
    private static function has_dot_segment(string $wantsurl): bool {
        $path = strtok($wantsurl, '?#');
        $segments = explode('/', strtolower(rawurldecode(rawurldecode((string) $path))));
        return in_array('.', $segments, true) || in_array('..', $segments, true);
    }

    /**
     * Where start.php sends the browser.
     *
     * @param moodle_url $wantsurl Cleaned destination, from clean_wantsurl().
     * @return moodle_url The destination itself when the visitor is signed in; the issuer login otherwise; the
     *     site's login page (get_login_url(), so alternateloginurl is respected) when single sign-on is not
     *     available, so nobody hits a dead end.
     */
    public static function target_url(moodle_url $wantsurl): moodle_url {
        if (isloggedin() && !isguestuser()) {
            return $wantsurl;
        }
        $issuer = self::get_issuer();
        if (!$issuer) {
            return new moodle_url(get_login_url());
        }
        return new moodle_url('/auth/oauth2/login.php', [
            'id' => $issuer->get('id'),
            'wantsurl' => $wantsurl->out_as_local_url(false),
            'sesskey' => sesskey(),
        ]);
    }

    /**
     * CSS that hides the issuer's button on the login and sign-up pages.
     *
     * Moodle only lets an issuer be used for login if it is offered on the login page, so the button exists; this
     * keeps it out of sight. It is not an access control: the issuer can still be used by anyone who reaches it.
     *
     * @param bool $loginform True on the login page itself, where the block of login services is shown.
     * @return string A style element, or an empty string when hiding is off or there is no usable issuer.
     */
    public static function login_page_css(bool $loginform = false): string {
        if (!get_config('local_oauth2_sso', 'hidebutton')) {
            return '';
        }
        $issuer = self::get_issuer();
        if (!$issuer) {
            return '';
        }
        $id = (int) $issuer->get('id');
        // Buttons link to /auth/oauth2/login.php?id=<id>&wantsurl=…&sesskey=…; match the id exactly.
        $selectors = [
            'a[href*="/auth/oauth2/login.php?id=' . $id . '&"]',
            'a[href$="/auth/oauth2/login.php?id=' . $id . '"]',
        ];
        $css = '<style>' . implode(', ', $selectors) . ' { display: none !important; }</style>';
        if ($loginform && self::is_only_login_button($id)) {
            // Nothing else would show in the block of login services: hide the block, its heading (Moodle 5.1 and 5.2)
            // and the line above it. Moodle 5.3 puts an "or" there that also leads to the guest login button, so it
            // stays when that button follows. A rule of its own: a browser without :has() drops the whole rule, and
            // must still hide the button.
            $block = [
                '.login-identityproviders',
                '.login-divider:has(+ .login-identityproviders)',
                '.login-separator:has(+ .login-identityproviders):not(:has(~ #guestlogin))',
            ];
            $css .= '<style>' . implode(', ', $block) . ' { display: none !important; }</style>';
        }
        return $css;
    }

    /**
     * Whether the issuer's button would be the only one in the login page's block of login services.
     *
     * @param int $issuerid
     * Only buttons listed by the authentication plugins' loginpage_idp_list() count. A button that a plugin or theme adds
     * to the page some other way (with JavaScript, for example) is not seen.
     *
     * @return bool False when another service or authentication plugin also shows a button there, or the list fails.
     */
    public static function is_only_login_button(int $issuerid): bool {
        $loginpath = (new moodle_url('/auth/oauth2/login.php'))->get_path();
        try {
            $providers = \auth_plugin_base::get_identity_providers(get_enabled_auth_plugins());
        } catch (\Throwable $e) {
            // Another authentication plugin failed: keep the block rather than break the login page.
            debugging('local_oauth2_sso: could not list the login services: ' . $e->getMessage(), DEBUG_DEVELOPER);
            return false;
        }
        foreach ($providers as $provider) {
            $url = $provider['url'] ?? null;
            if (!$url instanceof moodle_url || $url->get_path() !== $loginpath || (int) $url->get_param('id') !== $issuerid) {
                return false;
            }
        }
        return true;
    }
}
