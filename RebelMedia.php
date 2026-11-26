<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\RebelMedia;

use Piwik\Common;
use Piwik\Plugin;
use Piwik\Plugins\RebelMedia\Dao\LogMedia;

class RebelMedia extends Plugin
{
    public const METRICS = [
        'nb_media_impressions' => 'Seen',
        'nb_media_plays' => 'Plays',
        'media_play_rate' => 'Played',
        'avg_media_time_to_play' => 'TimeToPlay',
        'avg_media_time_watched' => 'TimeWatched',
        'media_finish_rate' => 'Finished',
    ];

    public function registerEvents()
    {
        return [
            'AssetManager.getStylesheetFiles' => 'getStylesheetFiles',
            'AssetManager.getJavaScriptFiles' => 'getJavaScriptFiles',
            'Db.getTablesInstalled' => 'getTablesInstalled',
            'Metrics.getDefaultMetricTranslations' => 'addMetricTranslations',
            'Metrics.getDefaultMetricDocumentationTranslations' => 'addMetricDocumentationTranslations',
        ];
    }

    public function isTrackerPlugin()
    {
        return true;
    }

    public function install()
    {
        (new LogMedia())->install();
    }

    public function uninstall()
    {
        (new LogMedia())->uninstall();
    }

    public function getStylesheetFiles(&$stylesheets)
    {
        $stylesheets[] = 'plugins/RebelMedia/stylesheets/menuIcon.less';
        $stylesheets[] = 'plugins/RebelMedia/stylesheets/media.less';
    }

    public function getJavaScriptFiles(&$files)
    {
        $files[] = 'plugins/RebelMedia/javascripts/mediaPage.js';
    }

    public function addMetricTranslations(&$translations)
    {
        foreach (self::METRICS as $metric => $key) {
            $translations[$metric] = 'RebelMedia_' . $key;
        }
    }

    public function addMetricDocumentationTranslations(&$translations)
    {
        foreach (self::METRICS as $metric => $key) {
            $translations[$metric] = 'RebelMedia_' . $key . 'Documentation';
        }
    }

    public function getTablesInstalled(&$tables)
    {
        $tables[] = Common::prefixTable(LogMedia::TABLE);
    }
}
