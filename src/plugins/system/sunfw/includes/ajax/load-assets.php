<?php
/**
 * @version    $Id$
 * @package    SUN Framework
 * @author     JoomlaShine Team <support@joomlashine.com>
 * @copyright  Copyright (C) 2012 JoomlaShine.com. All Rights Reserved.
 * @license    GNU/GPL v2 or later http://www.gnu.org/licenses/gpl-2.0.html
 *
 * Websites: http://www.joomlashine.com
 * Technical Support:  Feedback - http://www.joomlashine.com/contact-us/get-support.html
 */

// No direct access to this file
defined('_JEXEC') or die('Restricted access');

/**
 * Handle Ajax requests from menu assignment pane.
 *
 * @package  SUN Framework
 * @since    1.0.0
 */
#[\AllowDynamicProperties]
class SunFwAjaxLoadAssets extends SunFwAjax
{

	/**
	 * Handle Ajax request for loading Javascript files.
	 *
	 * @return  void
	 */
	public function getJsAction()
	{
		// Get request variables.
		$scripts = isset($_REQUEST['files']) ? $_REQUEST['files'] : null;

		if (empty($scripts))
		{
			return;
		}

		// Get content of script files to load.
		$scripts = explode(',', $scripts);
		$content = '';

		$root = realpath(JPATH_ROOT);

		foreach ($scripts as $script)
		{
			// Only serve .js files from a template's js folder or the framework's
			// assets. Anything else (configuration.php, ../ paths) is skipped.
			$script = realpath(JPATH_ROOT . '/' . ltrim($script, '/'));

			if ($script === false || !is_file($script) || strtolower(pathinfo($script, PATHINFO_EXTENSION)) !== 'js')
			{
				continue;
			}

			$relative = str_replace('\\', '/', substr($script, strlen($root)));

			if (strpos($script, $root . DIRECTORY_SEPARATOR) !== 0
				|| !preg_match('#^/(templates/[^/]+/js/|plugins/system/sunfw/assets/)#', $relative))
			{
				continue;
			}

			$content .= ";\n" . file_get_contents($script);

			if (preg_match('#/templates/[^/]+/js/template\.js$#', $relative))
			{
				$content = preg_replace('#jQuery\s*\(\s*window\s*\)\s*\.load\s*\(#', "window.addEventListener('load', ", $content);
			}
		}

		// Set necessary headers.
		header('Content-Type: application/javascript; charset=UTF-8');
		header('Content-Length: ' . strlen($content));
		header('Expires: ' . gmdate('D, d M Y H:i:s', time() + ( 365 * 24 * 60 * 60 )) . ' GMT');
		header('Cache-Control: public, max-age=' . ( 365 * 24 * 60 * 60 ));

		// Output the content.
		echo $content;

		exit();
	}
}
