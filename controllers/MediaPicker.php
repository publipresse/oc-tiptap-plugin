<?php namespace Publipresse\Tiptap\Controllers;

use ForbiddenException;
use Media\Widgets\MediaManager;
use Media\Classes\MediaLibrary;
use Backend\Classes\Controller;
use Media\Classes\MediaLibraryItem;

/**
 * MediaPicker shows October's media manager in a bare page, opened in a frame
 * by the frontend editor. The selected file is posted back to the page.
 *
 * @link https://docs.octobercms.com/4.x/extend/system/controllers.html
 */
class MediaPicker extends Controller
{
    /**
     * @var array required permissions
     */
    public $requiredPermissions = ['publipresse.tiptap.editor'];

    /**
     * @var string layout without the backend navigation
     */
    public $layout = 'picker';

    /**
     * beforeDisplay binds the media manager, which also handles its uploads.
     */
    public function beforeDisplay()
    {
        if (!$this->user->hasAccess('media.library')) {
            throw new ForbiddenException;
        }

        $manager = new MediaManager($this, ['alias' => 'manager']);
        $manager->bottomToolbar = true;
        $manager->cropAndInsertButton = true;
        $manager->bindToController();
    }

    /**
     * index opens the media manager on the requested type and folder.
     */
    public function index()
    {
        $this->pageTitle = 'backend::lang.media.menu_label';

        $filter = get('filter');
        $folder = get('folder');
        $filters = [MediaLibraryItem::FILE_TYPE_IMAGE, MediaLibraryItem::FILE_TYPE_VIDEO, MediaManager::FILTER_EVERYTHING];

        // The media manager keeps its filter and folder behind protected session helpers
        (function () use ($filter, $folder, $filters) {
            if (in_array($filter, $filters, true)) {
                $this->setFilter($filter);
            }

            if (is_string($folder) && $folder !== '' && MediaLibrary::instance()->folderExists(MediaLibrary::validatePath($folder))) {
                $this->setCurrentFolder($folder);
            }
        })->call($this->widget->manager);
    }
}
