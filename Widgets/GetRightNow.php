<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\RebelMedia\Widgets;

use Piwik\Piwik;
use Piwik\Plugins\RebelMedia\Categories\MediaCategory;
use Piwik\Plugins\RebelMedia\Categories\RightNowSubcategory;
use Piwik\Request;
use Piwik\Widget\Widget;
use Piwik\Widget\WidgetConfig;

/**
 * What is played at this moment. Its script asks the API again and again.
 */
class GetRightNow extends Widget
{
    private const TEXTS = [
        'tileNowPlaying', 'tileNowStarted', 'tileNowMedia', 'name', 'video', 'audio', 'playingNow', 'startedLately',
        'live', 'broadcast', 'minutesAgo', 'now',
    ];

    public static function configure(WidgetConfig $config)
    {
        $config->setCategoryId(MediaCategory::ID);
        $config->setSubcategoryId(RightNowSubcategory::ID);
        $config->setName(RightNowSubcategory::ID);
        $config->setIsWide();
        $config->setOrder(2);
    }

    public function render()
    {
        Piwik::checkUserHasViewAccess(Request::fromRequest()->getIntegerParameter('idSite', 0));

        $texts = [];
        foreach (self::TEXTS as $text) {
            $texts[$text] = Piwik::translate('RebelMedia_' . ucfirst($text));
        }

        return $this->renderTemplate('rightNow', ['texts' => $texts]);
    }
}
