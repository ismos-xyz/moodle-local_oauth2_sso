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
 * Brazilian Portuguese strings for local_oauth2_sso.
 *
 * @package    local_oauth2_sso
 * @copyright  2026 ISMOS
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['hidebutton'] = 'Ocultar o botão na página de login';
$string['hidebutton_desc'] = 'Oculta o botão deste serviço nas páginas de login e de cadastro. O Moodle só permite entrar com um serviço exibido na página de login, então o botão existe; isto o mantém fora de vista. Não impede que alguém use o serviço. Se for o único botão, também oculta o bloco de serviços, que ficaria vazio, e a linha acima dele.';
$string['issuerid'] = 'Serviço OAuth 2';
$string['issuerid_desc'] = 'O serviço usado para o login único. Só é possível escolher serviços configurados para aparecer na página de login.';
$string['pluginname'] = 'Login único com OAuth 2';
$string['privacy:metadata'] = 'O plugin de login único com OAuth 2 não armazena dados pessoais. O login é feito pelo plugin de autenticação OAuth 2.';
$string['usage'] = 'Uso';
$string['usage_desc'] = 'No outro site, crie um link para <code>{$a}</code>. Troque <code>/my/</code> pela página a abrir depois do login, por exemplo <code>/course/view.php?name=NOMEBREVE</code>, codificada para URL. Só são aceitos caminhos deste site; qualquer outra coisa abre o painel.';
