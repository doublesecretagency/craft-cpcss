<?php
/**
 * Control Panel CSS plugin for Craft CMS
 *
 * Add custom CSS to your Control Panel.
 *
 * @author    Double Secret Agency
 * @link      https://www.doublesecretagency.com/
 * @copyright Copyright (c) 2014 Double Secret Agency
 */

namespace doublesecretagency\cpcss\web\assets;

use Craft;
use craft\helpers\App;
use craft\web\AssetBundle;
use craft\web\assets\cp\CpAsset;
use doublesecretagency\cpcss\CpCss;
use doublesecretagency\cpcss\models\Settings;
use Throwable;

/**
 * Class CustomAssets
 * @since 2.1.0
 */
class CustomAssets extends AssetBundle
{

    /**
     * @inheritdoc
     */
    public function init(): void
    {
        parent::init();

        // Requires standard CP assets to be loaded first
        $this->depends = [CpAsset::class];

        // Get plugin settings
        /** @var Settings $settings */
        $settings = CpCss::$plugin->getSettings();

        // Get the file (or files) specified
        $file = trim($settings['cssFile']);

        // If no file was specified, bail
        if (!$file) {
            return;
        }

        // Allow for comma-separated file paths
        $files = explode(',', $file);

        // Loop through specified files
        foreach ($files as $file) {

            // Parse each filename for aliases
            $file = App::parseEnv(trim($file));

            // If no file specified, skip to the next
            if (!$file) {
                continue;
            }

            // If cache busting is enabled
            if ($settings['cacheBusting']) {
                // Reference file with a hash
                $this->css[] = $this->_addHash($file);
            } else {
                // Reference file without a hash
                $this->css[] = $file;
            }

        }
    }

    /**
     * Add a unique file hash for cache busting.
     *
     * @param string $file
     * @return string
     */
    private function _addHash(string $file): string
    {
        // Get a hash of the file's contents
        $hash = $this->_localHash($file);

        // If it isn't a file on this site, load it remotely instead
        if (null === $hash) {
            $hash = $this->_remoteHash($file);
        }

        // If unable to hash the file
        if (!$hash) {
            // Log warning
            Craft::warning("Can't bust cache of CP CSS, unable to load contents of $file");
            // Return file without hash
            return $file;
        }

        // Return file with hash
        return "{$file}?e={$hash}";
    }

    /**
     * Hash a file in this site's web root, straight from disk.
     *
     * Never requests the file over HTTP, which would hold up every CP page while it loads.
     *
     * @param string $file URL of the file.
     * @return string|null Hash of the file, empty if this site has no such file, or null if the URL isn't on this site.
     */
    private function _localHash(string $file): ?string
    {
        // Get the URL without any query string or fragment
        $url = strtok($file, '?#');

        // Get the site's base URL
        $baseUrl = rtrim((string) Craft::getAlias('@web'), '/');

        // If the URL starts with the base URL, strip it to leave the path
        if ($baseUrl && str_starts_with($url, "{$baseUrl}/")) {
            $url = substr($url, strlen($baseUrl));
        }

        // If the URL isn't a path on this site, bail
        if (!str_starts_with($url, '/') || str_starts_with($url, '//')) {
            return null;
        }

        // Get the web root and the file's real path
        $webroot = realpath((string) Craft::getAlias('@webroot'));
        $path = realpath($webroot.rawurldecode($url));

        // If the file doesn't exist inside the web root, bail without a hash
        if (!$webroot || !$path || !is_file($path) || !str_starts_with($path, $webroot.DIRECTORY_SEPARATOR)) {
            return '';
        }

        // Return the hash of the file's contents
        return (sha1_file($path) ?: '');
    }

    /**
     * Hash a remote file, caching the result for an hour.
     *
     * A failure is cached too, so a slow or broken URL costs one short request an hour.
     *
     * @param string $file URL of the file.
     * @return string|null Hash of the file, or null if it couldn't be loaded.
     */
    private function _remoteHash(string $file): ?string
    {
        // Get the hash from the cache, or load the file to create it
        $hash = Craft::$app->getCache()->getOrSet(['cpcss-hash', $file], static function() use ($file) {
            try {
                // Load the file, giving up quickly
                $contents = (string) Craft::createGuzzleClient()
                    ->get($file, ['connect_timeout' => 3, 'timeout' => 3])
                    ->getBody();
            } catch (Throwable) {
                // Remember the failure
                return '';
            }

            // Return the hash of the file's contents
            return ($contents ? sha1($contents) : '');
        }, 3600);

        // Return the hash, if there is one
        return ($hash ?: null);
    }

}
