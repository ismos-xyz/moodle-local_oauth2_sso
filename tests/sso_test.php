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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests for the single sign-on helper.
 *
 * @package    local_oauth2_sso
 * @category   test
 * @copyright  2026 ISMOS
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(sso::class)]
#[CoversClass(hook_callbacks::class)]
final class sso_test extends \advanced_testcase {
    /**
     * Create an issuer usable for login, enable auth_oauth2 and select the issuer in the plugin settings.
     *
     * @param int $showonloginpage One of the issuer::* login page constants.
     * @return issuer
     */
    private function configure_issuer(int $showonloginpage = issuer::LOGINONLY): issuer {
        $this->setAdminUser(); // Creating issuers requires moodle/site:config.
        $issuer = \core\oauth2\api::create_standard_issuer('google');
        $issuer->set('clientid', 'client');
        $issuer->set('clientsecret', 'secret');
        $issuer->set('showonloginpage', $showonloginpage);
        $issuer->update();
        set_config('auth', 'oauth2');
        set_config('issuerid', $issuer->get('id'), 'local_oauth2_sso');
        set_config('hidebutton', 1, 'local_oauth2_sso');
        $this->setUser(null);
        return $issuer;
    }

    /**
     * Path of a URL on this site, without wwwroot or query string.
     *
     * @param \moodle_url $url
     * @return string
     */
    private static function local_path(\moodle_url $url): string {
        return (new \moodle_url($url->out_omit_querystring()))->out_as_local_url(false);
    }

    /**
     * Accepted destinations keep their path and query.
     *
     * @param string $wantsurl
     */
    #[DataProvider('valid_wantsurl_provider')]
    public function test_clean_wantsurl_accepts_site_paths(string $wantsurl): void {
        $this->resetAfterTest();
        $this->assertSame($wantsurl, sso::clean_wantsurl($wantsurl)->out_as_local_url(false));
    }

    /**
     * Destinations start.php must accept.
     *
     * @return array
     */
    public static function valid_wantsurl_provider(): array {
        return [
            'dashboard' => ['/my/'],
            'course by shortname' => ['/course/view.php?name=BUZZ101'],
            'encoded shortname' => ['/course/view.php?name=Buzz%20101'],
            'course by id' => ['/course/view.php?id=70'],
        ];
    }

    /**
     * Anything that is not a plain path on this site falls back to the dashboard.
     *
     * @param string $wantsurl
     */
    #[DataProvider('invalid_wantsurl_provider')]
    public function test_clean_wantsurl_rejects_everything_else(string $wantsurl): void {
        $this->resetAfterTest();
        $this->assertSame(sso::DEFAULT_WANTSURL, sso::clean_wantsurl($wantsurl)->out_as_local_url(false));
    }

    /**
     * Destinations start.php must refuse.
     *
     * @return array
     */
    public static function invalid_wantsurl_provider(): array {
        return [
            'empty' => [''],
            'external' => ['https://evil.example/'],
            'protocol relative' => ['//evil.example/'],
            'backslash' => ['/\\evil.example/'],
            'javascript' => ['javascript:alert(1)'],
            'relative without slash' => ['course/view.php?id=2'],
            'absolute on this site' => ['https://www.example.com/moodle/my/'],
            'newline' => ["/my/\nLocation: https://evil.example/"],
            'encoded backslash' => ['/%5Cevil.example/'],
            'encoded backslash lowercase' => ['/%5cevil.example/'],
            'leading encoded slash' => ['/%2Fevil.example/'],
            'parent segment' => ['/../other-app/'],
            'parent segment inside' => ['/my/../../other-app/'],
            'encoded parent segment' => ['/%2e%2e/other-app/'],
            'double encoded parent segment' => ['/%252e%252e/other-app/'],
            'current segment' => ['/./my/'],
        ];
    }

    /**
     * A visitor who is not signed in is sent through the issuer, with a session key and the destination.
     */
    public function test_target_url_starts_issuer_login(): void {
        $this->resetAfterTest();
        $issuer = $this->configure_issuer();

        $target = sso::target_url(sso::clean_wantsurl('/course/view.php?name=BUZZ101'));

        $this->assertSame('/auth/oauth2/login.php', self::local_path($target));
        $this->assertEquals($issuer->get('id'), $target->get_param('id'));
        $this->assertSame('/course/view.php?name=BUZZ101', $target->get_param('wantsurl'));
        $this->assertSame(sesskey(), $target->get_param('sesskey'));
    }

    /**
     * Guests are treated like visitors who are not signed in.
     */
    public function test_target_url_guest_starts_issuer_login(): void {
        $this->resetAfterTest();
        $this->configure_issuer();
        $this->setGuestUser();

        $target = sso::target_url(sso::clean_wantsurl('/my/'));

        $this->assertSame('/auth/oauth2/login.php', self::local_path($target));
    }

    /**
     * A signed-in user goes straight to the destination.
     */
    public function test_target_url_signed_in_goes_to_destination(): void {
        $this->resetAfterTest();
        $this->configure_issuer();
        $this->setUser($this->getDataGenerator()->create_user());

        $target = sso::target_url(sso::clean_wantsurl('/course/view.php?name=BUZZ101'));

        $this->assertSame('/course/view.php?name=BUZZ101', $target->out_as_local_url(false));
    }

    /**
     * Without a usable issuer the visitor gets the standard login page, never an error.
     *
     * @param string $case
     */
    #[DataProvider('unusable_issuer_provider')]
    public function test_target_url_falls_back_to_login_page(string $case): void {
        $this->resetAfterTest();
        $issuer = $this->configure_issuer();
        switch ($case) {
            case 'not configured':
                set_config('issuerid', 0, 'local_oauth2_sso');
                break;
            case 'deleted':
                $issuer->delete();
                break;
            case 'disabled':
                $issuer->set('enabled', 0);
                $issuer->update();
                break;
            case 'service only':
                $issuer->set('showonloginpage', issuer::SERVICEONLY);
                $issuer->update();
                break;
            case 'auth_oauth2 disabled':
                set_config('auth', '');
                break;
        }

        $this->assertNull(sso::get_issuer());
        $target = sso::target_url(sso::clean_wantsurl('/my/'));
        $this->assertSame(get_login_url(), $target->out(false));
    }

    /**
     * States in which single sign-on is not available.
     *
     * @return array
     */
    public static function unusable_issuer_provider(): array {
        return [
            'not configured' => ['not configured'],
            'deleted' => ['deleted'],
            'disabled' => ['disabled'],
            'service only' => ['service only'],
            'auth_oauth2 disabled' => ['auth_oauth2 disabled'],
        ];
    }

    /**
     * The CSS hides exactly the configured issuer's button.
     */
    public function test_login_page_css_targets_issuer(): void {
        $this->resetAfterTest();
        $issuer = $this->configure_issuer();
        $id = $issuer->get('id');

        $css = sso::login_page_css();

        $this->assertStringContainsString('a[href*="/auth/oauth2/login.php?id=' . $id . '&"]', $css);
        $this->assertStringContainsString('a[href$="/auth/oauth2/login.php?id=' . $id . '"]', $css);
        $this->assertStringContainsString('display: none', $css);
    }

    /**
     * When the issuer's button is the only one, the whole block of login services and the line above it go too.
     */
    public function test_login_page_css_hides_block_when_only_button(): void {
        $this->resetAfterTest();
        $issuer = $this->configure_issuer();

        $this->assertTrue(sso::is_only_login_button((int) $issuer->get('id')));
        $css = sso::login_page_css(true);
        $this->assertStringContainsString('.login-identityproviders,', $css);
        $this->assertStringContainsString('.login-divider:has(+ .login-identityproviders)', $css);
        $this->assertStringContainsString(
            '.login-separator:has(+ .login-identityproviders):not(:has(~ #guestlogin))',
            $css
        );

        // Two rules: a browser that cannot parse :has() drops only the second one and still hides the button.
        $this->assertSame(2, substr_count($css, '<style>'));
        [$buttonrule] = explode('</style>', $css, 2);
        $this->assertStringContainsString('/auth/oauth2/login.php?id=' . $issuer->get('id'), $buttonrule);
        $this->assertStringNotContainsString(':has(', $buttonrule);

        // Other login-layout pages show no block of login services: only the button rule.
        $this->assertSame(1, substr_count(sso::login_page_css(), '<style>'));
        $this->assertStringNotContainsString('.login-identityproviders', sso::login_page_css());
    }

    /**
     * When another service also shows a button, only the issuer's button is hidden.
     */
    public function test_login_page_css_keeps_block_with_other_buttons(): void {
        $this->resetAfterTest();
        $issuer = $this->configure_issuer();
        $this->setAdminUser();
        $other = \core\oauth2\api::create_standard_issuer('microsoft');
        $other->set('clientid', 'client');
        $other->set('clientsecret', 'secret');
        $other->set('showonloginpage', issuer::EVERYWHERE);
        $other->update();
        $this->setUser(null);

        $this->assertFalse(sso::is_only_login_button((int) $issuer->get('id')));
        $css = sso::login_page_css(true);
        $this->assertStringContainsString('/auth/oauth2/login.php?id=' . $issuer->get('id'), $css);
        $this->assertStringNotContainsString('.login-identityproviders', $css);
    }

    /**
     * No CSS when hiding is switched off or there is no usable issuer.
     */
    public function test_login_page_css_empty_when_off(): void {
        $this->resetAfterTest();
        $this->configure_issuer();

        set_config('hidebutton', 0, 'local_oauth2_sso');
        $this->assertSame('', sso::login_page_css());

        set_config('hidebutton', 1, 'local_oauth2_sso');
        set_config('issuerid', 0, 'local_oauth2_sso');
        $this->assertSame('', sso::login_page_css());
    }

    /**
     * The button the login page renders for the issuer matches the CSS selector, and other issuers' do not.
     */
    public function test_login_page_css_matches_real_button_url(): void {
        $this->resetAfterTest();
        $issuer = $this->configure_issuer();
        $this->setAdminUser();
        $other = \core\oauth2\api::create_standard_issuer('microsoft');
        $other->set('clientid', 'client');
        $other->set('clientsecret', 'secret');
        $other->set('showonloginpage', issuer::EVERYWHERE);
        $other->update();
        $this->setUser(null);

        $auth = get_auth_plugin('oauth2');
        $urls = [];
        foreach ($auth->loginpage_idp_list('/my/') as $idp) {
            $urls[(int) $idp['url']->get_param('id')] = $idp['url']->out(false);
        }

        $id = (int) $issuer->get('id');
        $prefix = '/auth/oauth2/login.php?id=' . $id . '&';
        $this->assertStringContainsString($prefix, $urls[$id]);
        $this->assertStringNotContainsString($prefix, $urls[(int) $other->get('id')]);
    }

    /**
     * The hook adds the CSS on pages with the login layout and nowhere else.
     */
    public function test_hook_adds_css_on_login_layout_only(): void {
        global $PAGE;
        $this->resetAfterTest();
        $this->configure_issuer();

        $PAGE->set_url('/login/index.php');
        $PAGE->set_pagetype('login-index');
        $PAGE->set_pagelayout('login');
        $hook = new \core\hook\output\before_standard_head_html_generation($PAGE->get_renderer('core'));
        hook_callbacks::before_standard_head_html_generation($hook);
        $this->assertStringContainsString('/auth/oauth2/login.php?id=', $hook->get_output());
        $this->assertStringContainsString('.login-identityproviders', $hook->get_output());

        // Another page with the login layout: the button is hidden, the login services are not looked up.
        $PAGE = new \moodle_page();
        $PAGE->set_url('/login/forgot_password.php');
        $PAGE->set_pagetype('login-forgot_password');
        $PAGE->set_pagelayout('login');
        $hook = new \core\hook\output\before_standard_head_html_generation($PAGE->get_renderer('core'));
        hook_callbacks::before_standard_head_html_generation($hook);
        $this->assertStringContainsString('/auth/oauth2/login.php?id=', $hook->get_output());
        $this->assertStringNotContainsString('.login-identityproviders', $hook->get_output());

        $this->resetDebugging();
        $PAGE = new \moodle_page();
        $PAGE->set_url('/my/');
        $PAGE->set_pagelayout('mydashboard');
        $hook = new \core\hook\output\before_standard_head_html_generation($PAGE->get_renderer('core'));
        hook_callbacks::before_standard_head_html_generation($hook);
        $this->assertSame('', $hook->get_output());
    }
}
