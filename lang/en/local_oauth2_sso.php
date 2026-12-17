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
 * English strings for local_oauth2_sso.
 *
 * @package    local_oauth2_sso
 * @copyright  2026 ISMOS
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['hidebutton'] = 'Hide the button on the login page';
$string['hidebutton_desc'] = 'Hide this service\'s button on the login and sign-up pages. Moodle only allows signing in through a service shown on the login page, so the button exists; this keeps it out of sight. It does not stop anyone from using the service. When it is the only button there, the empty block of login services and the line above it are hidden too.';
$string['issuerid'] = 'OAuth 2 service';
$string['issuerid_desc'] = 'The service used for single sign-on. Only services set to be shown on the login page can be chosen.';
$string['pluginname'] = 'OAuth 2 single sign-on';
$string['privacy:metadata'] = 'The OAuth 2 single sign-on plugin does not store any personal data. Signing in is done by the OAuth 2 authentication plugin.';
$string['usage'] = 'Usage';
$string['usage_desc'] = 'Link from the other site to <code>{$a}</code>. Replace <code>/my/</code> with the page to open after signing in, for example <code>/course/view.php?name=SHORTNAME</code>, URL-encoded. Only paths on this site are accepted; anything else opens the dashboard.';
