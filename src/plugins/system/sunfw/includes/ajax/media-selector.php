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

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;


/**
 * Media selector widget.
 *
 * @package  SUN Framework
 * @since    1.0.0
 */
#[\AllowDynamicProperties]
class SunFwAjaxMediaSelector extends SunFwAjax
{

	/**
	 * Define supported file types.
	 *
	 * @var  array
	 */
	protected static $supported_file_types = array(
		'image' => '/\.(bmp|gif|ico|jpe?g|png)$/i',
		'font' => '/\.(eot|otf|svg|ttf|woff|woff2)$/i'
	);

	/**
	 * Working directory (absolute path).
	 *
	 * @var  string
	 */
	protected $abs_dir;

	/**
	 * Working directory (relative path).
	 *
	 * @var  string
	 */
	protected $rel_dir;

	/**
	 * Requested file type.
	 *
	 * @var  string
	 */
	protected $type;

	public function __construct()
	{
		parent::__construct();

		// Get working directory.
		$this->rel_dir = $this->app->input->getString('dir');

		if (trim($this->rel_dir, '\\/') == '')
		{
			$this->abs_dir = JPATH_ROOT;
		}
		else
		{
			$this->abs_dir = JPATH_ROOT . '/' . $this->rel_dir;
		}

		// Make sure the working directory is not outside the Joomla root.
		if (!self::isInsideRoot($this->abs_dir, true))
		{
			$this->abs_dir = JPATH_ROOT;
			$this->rel_dir = '';
		}

		// Get requested file type.
		$this->type = $this->app->input->getCmd('type');

		// Make sure file type is supported.
		if (!array_key_exists($this->type, self::$supported_file_types))
		{
			$this->type = 'image';
		}
	}

	/**
	 * Check that a path is the Joomla root or somewhere below it.
	 *
	 * @param   string   $path       Absolute path. Need not exist yet if $mustExist is false.
	 * @param   boolean  $allowRoot  Whether the Joomla root itself counts.
	 * @param   boolean  $mustExist  Whether the path itself must already exist.
	 *
	 * @return  boolean
	 */
	protected static function isInsideRoot($path, $allowRoot = false, $mustExist = true)
	{
		$root = realpath(JPATH_ROOT);
		$real = realpath($path);

		// For a path that does not exist yet, check its parent folder instead.
		if ($real === false && !$mustExist)
		{
			$parent = realpath(dirname($path));
			$real = $parent === false ? false : $parent . DIRECTORY_SEPARATOR . basename($path);
		}

		if ($real === false || $root === false)
		{
			return false;
		}

		if ($real === $root)
		{
			return $allowRoot;
		}

		return strpos($real, $root . DIRECTORY_SEPARATOR) === 0;
	}

	/**
	 * Check a file or folder name: no path separators, no dot-files.
	 *
	 * @param   string  $name  Name to check.
	 *
	 * @return  boolean
	 */
	protected static function isSafeName($name)
	{
		return is_string($name) && $name !== '' && $name[0] !== '.' && strpbrk($name, "/\\\x00") === false;
	}

	/**
	 * Refuse with a JSON error and stop.
	 *
	 * @return  void
	 */
	protected function refuse()
	{
		jexit(json_encode(array(
			'success' => false,
			'message' => Text::_('SUNFW_UPLOADED_FILE_IS_NOT_ALLOWED')
		)));
	}

	/**
	 * Top-level folders of the Joomla install (and the root itself) may not be
	 * deleted or renamed through the media selector.
	 *
	 * @param   string  $path  Absolute path.
	 *
	 * @return  boolean
	 */
	protected static function isProtectedFolder($path)
	{
		$root = realpath(JPATH_ROOT);
		$real = realpath($path);

		return $real === false || $real === $root || dirname($real) === $root;
	}

	public function indexAction()
	{
		// Get Joomla document object.
		$doc = Factory::getDocument();

		// Get base URLs.
		$root = Uri::root(true);

		// Clear all currently loaded assets.
		$doc->_styleSheets = $doc->_style = $doc->_scripts = $doc->_script = array();

		// Load required stylesheets.
		$doc->addStylesheet("{$root}/plugins/system/sunfw/assets/3rd-party/font-awesome/css/font-awesome.min.css");
		$doc->addStylesheet("{$root}/plugins/system/sunfw/assets/bravebits/bootstrap.min.css");
		$doc->addStylesheet("{$root}/plugins/system/sunfw/assets/bravebits/jsn-override.css");

		// Load required scripts.
		SunFwCompat::loadJquery();

		$doc->addScript("{$root}/plugins/system/sunfw/assets/3rd-party/react/react.min.js");
		$doc->addScript("{$root}/plugins/system/sunfw/assets/3rd-party/react/react-dom.min.js");
		$doc->addScript("{$root}/plugins/system/sunfw/assets/3rd-party/underscore/underscore-min.js");
		$doc->addScript("{$root}/plugins/system/sunfw/assets/bravebits/bb-media-selector.js");

		$this->render('index');
	}

	/**
	 * Send list of file in a directory.
	 *
	 * @return  void
	 */
	public function getListFilesAction()
	{
		// Send response.
		echo json_encode($this->listFiles());

		exit();
	}

	/**
	 * Handle uploading file.
	 *
	 * @return  void
	 */
	public function uploadFileAction()
	{
		if (isset($_POST['data_uri']) && isset($_POST['filename']))
		{
			$_POST['filename'] = is_string($_POST['filename']) ? $_POST['filename'] : '';

			// Verify uploaded file type.
			if (!self::isSafeName($_POST['filename']) || !preg_match(self::$supported_file_types[$this->type], $_POST['filename']))
			{
				jexit(json_encode(array(
					'success' => false,
					'message' => Text::_('SUNFW_UPLOADED_FILE_IS_NOT_ALLOWED')
				)));
			}

			// Check if file already exists?
			$path = $this->abs_dir . '/' . $_POST['filename'];

			if (is_file($path))
			{
				jexit(
					json_encode(
						array(
							'message' => Text::_('SUNFW_FILE_ALREADY_EXISTS'),
							'uri' => $_POST['filename'],
							'list' => $this->listFiles()
						)));
			}

			// Create file.
			$data = $_POST['data_uri'];

			if (!is_string($data) || strpos($data, ',') === false)
			{
				$this->refuse();
			}

			list($temp, $data) = explode(',', $data, 2);

			$data = base64_decode($data, true);

			if ($data === false)
			{
				$this->refuse();
			}

			// Check the content in a temporary file first, so nothing unsafe is
			// ever written inside the web root.
			$tmp = tempnam(sys_get_temp_dir(), 'sunfw');

			if ($tmp === false || file_put_contents($tmp, $data) === false)
			{
				$this->refuse();
			}

			if (!SunFwUtils::check_upload(array('name' => $_POST['filename'], 'tmp_name' => $tmp)) || !SunFwUtils::check_xss($tmp))
			{
				@unlink($tmp);

				$this->refuse();
			}

			$moved = @rename($tmp, $path) || (@copy($tmp, $path) && @unlink($tmp));

			if (!$moved)
			{
				@unlink($tmp);

				$this->refuse();
			}
		}

		jexit(json_encode(array(
			'message' => 'done',
			'uri' => $_POST['filename'],
			'list' => $this->listFiles()
		)));
	}

	/**
	 * Create a directory.
	 *
	 * @return  void
	 */
	public function createFolderAction()
	{
		$name = $this->app->input->getString('name', '');
		$path = $this->abs_dir . '/' . $name;

		if (!self::isSafeName($name))
		{
			$this->refuse();
		}

		if (is_dir($path))
		{
			$result = array(
				'success' => false,
				'message' => Text::_('SUNFW_FOLDER_ALREADY_EXISTS'),
				'path' => $this->rel_dir . '/' . $name
			);
		}
		elseif (SunFwFolder::create($path))
		{
			$result = array(
				'success' => true,
				'message' => Text::_('SUNFW_NEW_FOLDER_SUCCESSFULLY_CREATED'),
				'path' => $this->rel_dir . '/' . $name
			);
		}
		else
		{
			$result = array(
				'success' => false,
				'message' => Text::_('SUNFW_CREATING_NEW_FOLDER_FAILED'),
				'path' => $this->rel_dir . '/' . $name
			);
		}

		echo json_encode($result);

		exit();
	}

	/**
	 * Delete a directory.
	 *
	 * @return  void
	 */
	public function deleteFolderAction()
	{
		if (self::isProtectedFolder($this->abs_dir))
		{
			$this->refuse();
		}

		if (is_dir($this->abs_dir))
		{
			if (SunFwFolder::delete($this->abs_dir))
			{
				$result = array(
					'success' => true,
					'message' => Text::sprintf('SUNFW_THE_FOLDER_HAS_BEEN_DELETED', $this->rel_dir),
					'path' => $this->rel_dir
				);
			}
			else
			{
				$result = array(
					'success' => false,
					'message' => Text::_('SUNFW_DELETING_FOLDER_FAILED'),
					'path' => $this->rel_dir
				);
			}
		}
		else
		{
			$result = array(
				'success' => false,
				'message' => Text::_('SUNFW_FOLDER_DOES_NOT_EXIST'),
				'path' => $this->rel_dir
			);
		}

		echo json_encode($result);

		exit();
	}

	/**
	 * Delete a file.
	 *
	 * @return  void
	 */
	public function deleteFileAction()
	{
		if (!preg_match(self::$supported_file_types[$this->type], $this->abs_dir))
		{
			$this->refuse();
		}

		if (is_file($this->abs_dir))
		{
			if (SunFwFile::delete($this->abs_dir))
			{
				$result = array(
					'success' => true,
					'message' => Text::sprintf('SUNFW_THE_FILE_HAS_BEEN_DELETED', $this->rel_dir),
					'path' => $this->rel_dir
				);
			}
			else
			{
				$result = array(
					'success' => false,
					'message' => Text::_('SUNFW_DELETING_FILE_FAILED'),
					'path' => $this->rel_dir
				);
			}
		}
		else
		{
			$result = array(
				'success' => false,
				'message' => Text::_('SUNFW_FILE_DOES_NOT_EXIST'),
				'path' => $this->rel_dir
			);
		}

		echo json_encode($result);

		exit();
	}

	/**
	 * Rename a directory.
	 *
	 * @return  void
	 */
	public function renameFolderAction()
	{
		$newPath = trim($this->app->input->getString('newPath', ''), '\\/');

		if (self::isProtectedFolder($this->abs_dir) || !self::isSafeName(basename($newPath))
			|| !self::isInsideRoot(JPATH_ROOT . '/' . $newPath, false, false))
		{
			$this->refuse();
		}

		if (empty($newPath))
		{
			$result = array(
				'success' => false,
				'message' => Text::_('SUNFW_ERROR_OCCURRED_TRY_AGAIN'),
				'path' => $this->rel_dir,
				'newPath' => $newPath
			);
		}
		elseif (is_dir(JPATH_ROOT . '/' . $newPath))
		{
			$result = array(
				'success' => false,
				'message' => Text::_('SUNFW_FOLDER_ALREADY_EXISTS'),
				'path' => $this->rel_dir,
				'newPath' => $newPath
			);
		}
		elseif (SunFwFolder::move($this->abs_dir, JPATH_ROOT . '/' . $newPath))
		{
			$result = array(
				'success' => true,
				'message' => Text::_('SUNFW_RENAMED_FOLDER_SUCCESSFULLY'),
				'path' => $this->rel_dir,
				'newPath' => $newPath
			);
		}
		else
		{
			$result = array(
				'success' => false,
				'message' => Text::_('SUNFW_ERROR_OCCURRED_TRY_AGAIN'),
				'path' => $this->rel_dir,
				'newPath' => $newPath
			);
		}

		echo json_encode($result);

		exit();
	}

	/**
	 * Rename a file.
	 *
	 * @return  void
	 */
	public function renameFileAction()
	{
		$newPath = trim($this->app->input->getString('newPath', ''), '\\/');

		// A file may only be renamed to another name of the same allowed type,
		// so an image cannot be renamed to .php.
		if (!preg_match(self::$supported_file_types[$this->type], $this->abs_dir)
			|| !self::isSafeName(basename($newPath))
			|| !preg_match(self::$supported_file_types[$this->type], $newPath)
			|| !self::isInsideRoot(JPATH_ROOT . '/' . $newPath, false, false))
		{
			$this->refuse();
		}

		if (empty($newPath))
		{
			$result = array(
				'success' => false,
				'message' => Text::_('SUNFW_ERROR_OCCURRED_TRY_AGAIN'),
				'path' => $this->rel_dir,
				'newPath' => $newPath
			);
		}
		elseif (is_file(JPATH_ROOT . '/' . $newPath))
		{
			$result = array(
				'success' => false,
				'message' => Text::_('SUNFW_FILE_ALREADY_EXISTS'),
				'path' => $this->rel_dir,
				'newPath' => $newPath
			);
		}
		else
		{
			if (SunFwFile::move($this->abs_dir, JPATH_ROOT . '/' . $newPath))
			{
				$result = array(
					'success' => true,
					'message' => Text::_('SUNFW_RENAMED_FILE_SUCCESSFULLY'),
					'path' => $this->rel_dir,
					'newPath' => $newPath
				);
			}
			else
			{
				$result = array(
					'success' => false,
					'message' => Text::_('SUNFW_ERROR_OCCURRED_TRY_AGAIN'),
					'path' => $this->rel_dir,
					'newPath' => $newPath
				);
			}
		}

		echo json_encode($result);

		exit();
	}

	/**
	 * Get list of file in a directory.
	 *
	 * @return  array
	 */
	protected function listFiles()
	{
		// Scan base directory for sub-directories and supported files.
		$files = array();
		$dirs = array();

		if ($handle = opendir($this->abs_dir))
		{
			$count = 0;
			$ignore = array(
				'cgi-bin',
				'.',
				'..',
				'._'
			);

			while (false !== ( $file = readdir($handle) ))
			{
				$path = $this->abs_dir . '/' . $file;

				if (in_array($file, $ignore) || substr($file, 0, 1) == '.' ||
					 ( $this->type != 'dir' && is_file($path) && !preg_match(self::$supported_file_types[$this->type], $file) ))
				{
					continue;
				}

				if ($this->type == 'image')
				{
					list($width, $height) = @getimagesize($path);
				}
				else
				{
					$width = $height = null;
				}

				$file_size = round(filesize($path) / 1024, 2);

				$obj = array(
					'name' => $file,
					'key' => $count++,
					'file_size' => $file_size,
					'image_width' => $width,
					'image_height' => $height
				);

				if (is_dir($path))
				{
					$obj['type'] = 'dir';

					$dirs[] = $obj;
				}
				else
				{
					$obj['type'] = 'file';

					$files[] = $obj;
				}
			}

			closedir($handle);
		}

		if ($this->type == 'dir')
		{
			return $dirs;
		}

		return array_merge($dirs, $files);
	}
}
