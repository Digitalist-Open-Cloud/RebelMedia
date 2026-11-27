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
use Piwik\Plugins\RebelMedia\Categories\VideoAndAudioSubcategory;
use Piwik\Period\Factory as PeriodFactory;
use Piwik\Request;
use Piwik\Site;
use Piwik\Widget\Widget;
use Piwik\Widget\WidgetConfig;

/**
 * The page of videos and recordings. Its script asks the API for them.
 *
 * Not named GetMedia: the report of that name has the address a widget of that name would have.
 */
class GetOverview extends Widget
{
    // The periods the plays of a video are shown over, the one of the page included.
    private const PERIODS_OVER_TIME = 12;

    private const TEXTS = [
        'tilePlayed', 'tileHalf', 'tileEnd', 'sayUnplayed', 'sayLost', 'sayKept', 'name', 'video', 'audio',
        'seen', 'played', 'plays', 'timeWatched', 'finished', 'stillWatching', 'allMedia', 'stillAt', 'page', 'device', 'pressPlayAfter', 'size', 'inFullScreen',
    ];

    public static function configure(WidgetConfig $config)
    {
        $config->setCategoryId(MediaCategory::ID);
        $config->setSubcategoryId(VideoAndAudioSubcategory::ID);
        $config->setName(VideoAndAudioSubcategory::ID);
        $config->setIsWide();
        $config->setOrder(1);
    }

    public function render()
    {
        $request = Request::fromRequest();
        $idSite = $request->getIntegerParameter('idSite', 0);
        Piwik::checkUserHasViewAccess($idSite);

        // A range has no periods before it to compare with.
        $period = $request->getStringParameter('period', '');
        $overTime = '';
        if ($period !== 'range') {
            $end = PeriodFactory::makePeriodFromQueryParams(Site::getTimezoneFor($idSite), $period, $request->getStringParameter('date', 'today'))->getDateStart();
            $overTime = $end->subPeriod(self::PERIODS_OVER_TIME - 1, $period)->toString() . ',' . $end->toString();
        }

        $texts = ['noData' => Piwik::translate('CoreHome_ThereIsNoDataForThisReport')];
        foreach (self::TEXTS as $text) {
            $texts[$text] = Piwik::translate('RebelMedia_' . ucfirst($text));
        }

        return $this->renderTemplate('mediaPage', ['texts' => $texts, 'overTime' => $overTime]);
    }
}
