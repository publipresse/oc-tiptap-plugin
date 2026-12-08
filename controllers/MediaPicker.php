<?php namespace Publipresse\Tiptap\Controllers;

use Event;
use ForbiddenException;
use Media\Widgets\MediaManager;
use Media\Classes\MediaLibrary;
use Backend\Classes\Controller;
use Media\Classes\MediaLibraryItem;
use Publipresse\Tiptap\Classes\ImageOptimizer;
use Symfony\Component\HttpFoundation\File\UploadedFile;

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

        // The media manager stores uploads as soon as it is created
        $this->optimizeUploads();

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

    /**
     * optimizeUploads converts the images uploaded in the media manager to
     * WebP, reduced to the size of the zone that opened the picker. The
     * editor passes that size in the URL, which the uploads are posted to.
     */
    protected function optimizeUploads(): void
    {
        if (!$optimizer = ImageOptimizer::fromSettings()) {
            return;
        }

        $width = $this->dimension('width');
        $height = $this->dimension('height');

        Event::listen('media.file.upload', function (MediaManager $widget, string &$path, UploadedFile $file) use ($optimizer, $width, $height) {
            if ($widget->getController() !== $this) {
                return;
            }

            // Replacing a file keeps its format, so the content linking to it keeps working
            $optimized = $optimizer->optimize(
                $file->getRealPath() ?: $file->getPathname(),
                pathinfo($path, PATHINFO_EXTENSION),
                $width,
                $height,
                (bool) post('force_overwrite')
            );

            if (!$optimized) {
                return;
            }

            $library = MediaLibrary::instance();
            $optimizedPath = ImageOptimizer::convertedPath($path, $optimized['extension'], fn (string $candidate): bool => $library->exists($candidate));

            $library->put($optimizedPath, $optimized['contents']);

            if ($optimizedPath !== $path) {
                $library->deleteFiles([$path]);
                $path = $optimizedPath;
            }
        });
    }

    /**
     * dimension reads a zone size from the URL, null when not constrained.
     */
    protected function dimension(string $name): ?int
    {
        $value = (int) get($name);

        return $value > 0 ? $value : null;
    }
}
