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

use core\hook\output\before_standard_head_html_generation;

/**
 * Hook callbacks for local_oauth2_sso.
 *
 * @package    local_oauth2_sso
 * @copyright  2026 ISMOS
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hook_callbacks {
    /**
     * Hide the single sign-on issuer's button on pages with the login layout (login and sign-up).
     *
     * @param before_standard_head_html_generation $hook
     */
    public static function before_standard_head_html_generation(before_standard_head_html_generation $hook): void {
        global $PAGE;
        if ($PAGE->pagelayout !== 'login' || during_initial_install()) {
            return;
        }
        // The block of login services is only on the login page itself; other login-layout pages need no lookup.
        $hook->add_html(sso::login_page_css($PAGE->pagetype === 'login-index'));
    }
}
