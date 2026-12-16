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

/**
 * Entry point for single sign-on from an external site.
 *
 * Link here as /local/oauth2_sso/start.php?wantsurl=/course/view.php?name=SHORTNAME (wantsurl URL-encoded).
 * Moodle's auth/oauth2/login.php needs a sesskey, so it cannot be linked from another site; this page creates the
 * session key and hands over to it.
 *
 * @package    local_oauth2_sso
 * @copyright  2026 ISMOS
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// phpcs:ignore moodle.Files.RequireLogin.Missing -- this page exists to start the login.
require_once(__DIR__ . '/../../config.php');

$wantsurl = \local_oauth2_sso\sso::clean_wantsurl(optional_param('wantsurl', '', PARAM_RAW_TRIMMED));

$PAGE->set_context(context_system::instance());
$PAGE->set_url(new moodle_url('/local/oauth2_sso/start.php'));

$signedin = isloggedin() && !isguestuser();
if (!$signedin && !\local_oauth2_sso\sso::get_issuer()) {
    // No single sign-on available: the site's login page brings the visitor to wantsurl afterwards.
    $SESSION->wantsurl = $wantsurl->out(false);
}
redirect(\local_oauth2_sso\sso::target_url($wantsurl));
