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
 * Spanish strings for local_oauth2_sso.
 *
 * @package    local_oauth2_sso
 * @copyright  2026 ISMOS
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['hidebutton'] = 'Ocultar el botón en la página de entrada';
$string['hidebutton_desc'] = 'Oculta el botón de este servicio en las páginas de entrada y de registro. Moodle solo deja entrar con un servicio que se muestra en la página de entrada, así que el botón existe; esto lo deja fuera de la vista. No impide que alguien use el servicio. Si es el único botón, también oculta el bloque de servicios, que quedaría vacío, y la línea de encima.';
$string['issuerid'] = 'Servicio OAuth 2';
$string['issuerid_desc'] = 'El servicio que se usa para el inicio de sesión único. Solo se pueden elegir servicios configurados para mostrarse en la página de entrada.';
$string['pluginname'] = 'Inicio de sesión único con OAuth 2';
$string['privacy:metadata'] = 'El plugin de inicio de sesión único con OAuth 2 no guarda datos personales. La entrada la hace el plugin de autenticación OAuth 2.';
$string['usage'] = 'Uso';
$string['usage_desc'] = 'Enlaza desde el otro sitio a <code>{$a}</code>. Cambia <code>/my/</code> por la página que se abre después de entrar, por ejemplo <code>/course/view.php?name=NOMBRECORTO</code>, codificada para URL. Solo se aceptan rutas de este sitio; cualquier otra cosa abre el área personal.';
