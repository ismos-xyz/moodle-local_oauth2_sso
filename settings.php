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
 * Admin settings for local_oauth2_sso.
 *
 * @package    local_oauth2_sso
 * @copyright  2026 ISMOS
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    $settings = new admin_settingpage('local_oauth2_sso', new lang_string('pluginname', 'local_oauth2_sso'));
    $ADMIN->add('localplugins', $settings);

    if ($ADMIN->fulltree) {
        $choices = [0 => new lang_string('none')];
        foreach (\core\oauth2\api::get_all_issuers(true) as $issuer) {
            if ($issuer->is_available_for_login()) {
                $choices[$issuer->get('id')] = format_string($issuer->get('name'));
            }
        }
        $settings->add(new admin_setting_configselect(
            'local_oauth2_sso/issuerid',
            new lang_string('issuerid', 'local_oauth2_sso'),
            new lang_string('issuerid_desc', 'local_oauth2_sso'),
            0,
            $choices
        ));
        $settings->add(new admin_setting_configcheckbox(
            'local_oauth2_sso/hidebutton',
            new lang_string('hidebutton', 'local_oauth2_sso'),
            new lang_string('hidebutton_desc', 'local_oauth2_sso'),
            1
        ));
        $starturl = (new moodle_url('/local/oauth2_sso/start.php', ['wantsurl' => '/my/']))->out(false);
        $settings->add(new admin_setting_description(
            'local_oauth2_sso/usage',
            new lang_string('usage', 'local_oauth2_sso'),
            new lang_string('usage_desc', 'local_oauth2_sso', s($starturl))
        ));
    }
}
