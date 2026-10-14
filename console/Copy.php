<?php namespace Publipresse\Tiptap\Console;

use Log;
use Site;
use File;
use Config;
use ApplicationException;
use Illuminate\Console\Command;

/**
 * Copy duplicates the zone content of a site into another site.
 *
 * @link https://docs.octobercms.com/4.x/extend/console-commands.html
 */
class Copy extends Command
{
    /**
     * @var string signature for the console command.
     */
    protected $signature = 'tiptap:copy {from? : ID of the source site} {to? : ID of the target site} {--ignore= : Comma separated folders to skip} {--o|overwrite : Overwrite existing files}';

    /**
     * @var string description is the console command description
     */
    protected $description = 'Copy the frontend editor content of a site to another site';

    /**
     * handle executes the console command.
     */
    public function handle(): int
    {
        $from = $this->argument('from') ?: $this->ask('ID of the source site');
        $to = $this->argument('to') ?: $this->ask('ID of the target site');
        $ignore = $this->option('ignore') ?? $this->ask('Folders to skip, separated by commas (optional)', '');
        $overwrite = $this->option('overwrite') ?: $this->confirm('Overwrite existing files?', false);

        $ignoredFolders = array_filter(array_map('trim', explode(',', (string) $ignore)));

        $errors = static::copyFiles((int) $from, (int) $to, (bool) $overwrite, $ignoredFolders);

        if ($errors) {
            $this->error('Some files could not be copied, see the event log for details.');

            return self::FAILURE;
        }

        $this->info('All files copied successfully.');

        return self::SUCCESS;
    }

    /**
     * copyFiles copies the `content/{site code}` folder of a theme between two
     * sites, returning the error messages of the files that failed.
     *
     * @param array<int, string> $ignoredFolders
     * @return array<int, string>
     * @throws ApplicationException
     */
    public static function copyFiles(int $fromId, int $toId, bool $overwrite = false, array $ignoredFolders = []): array
    {
        $from = Site::getSiteFromId($fromId);
        $to = Site::getSiteFromId($toId);

        if (!$from || !$to) {
            throw new ApplicationException(__('publipresse.tiptap::lang.copy.site_not_found'));
        }

        $fromTheme = $from->theme ?: Config::get('cms.active_theme');
        $toTheme = $to->theme ?: Config::get('cms.active_theme');

        if ($fromTheme !== $toTheme) {
            throw new ApplicationException(__('publipresse.tiptap::lang.copy.same_theme'));
        }

        if ($from->code === $to->code) {
            throw new ApplicationException(__('publipresse.tiptap::lang.copy.different_sites'));
        }

        $source = themes_path($fromTheme.'/content/'.$from->code);
        $target = themes_path($toTheme.'/content/'.$to->code);

        if (!File::isDirectory($source)) {
            throw new ApplicationException(__('publipresse.tiptap::lang.copy.no_content'));
        }

        $errors = [];

        foreach (File::allFiles($source) as $file) {
            $relativePath = $file->getRelativePathname();
            $folder = str_replace('\\', '/', dirname($relativePath));

            foreach ($ignoredFolders as $ignoredFolder) {
                if (str_contains('/'.$folder.'/', '/'.trim($ignoredFolder, '/').'/')) {
                    continue 2;
                }
            }

            $targetPath = $target.'/'.$relativePath;

            if (!$overwrite && File::exists($targetPath)) {
                continue;
            }

            try {
                File::ensureDirectoryExists(dirname($targetPath));
                File::copy($file->getRealPath(), $targetPath);
            }
            catch (\Throwable $e) {
                $errors[] = "Error copying file {$relativePath}: ".$e->getMessage();
            }
        }

        if ($errors) {
            Log::error('Tiptap content copy failed', $errors);
        }

        return $errors;
    }
}
