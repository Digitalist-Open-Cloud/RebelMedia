<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\RebelMedia\Actions;

use Piwik\Date;
use Piwik\Plugin\Manager;
use Piwik\Plugins\RebelMedia\Dao\LogMedia;
use Piwik\Plugins\RebelMedia\Tracker\MediaReport;
use Piwik\Tracker\Action;
use Piwik\Tracker\Request;
use Piwik\Tracker\Visitor;

/**
 * A video or recording a visitor had on a page. It is kept in the table of the plugin and not
 * among the page views and events of the visit.
 */
class ActionMedia extends Action
{
    public const TYPE_MEDIA = 89;
    public const MAX_MEDIA_PER_VISIT = 200;

    public function __construct(Request $request)
    {
        parent::__construct(self::TYPE_MEDIA, $request);
    }

    public static function shouldHandle(Request $request)
    {
        $params = $request->getParams();

        // The media parameters of Matomo are left to the plugin of Matomo when a site has it.
        return array_key_exists(MediaReport::PARAMETER, $params)
            || (array_key_exists(MediaReport::MATOMO_PARAMETER, $params) && !Manager::getInstance()->isPluginActivated('MediaAnalytics'));
    }

    protected function getActionsToLookup()
    {
        return [];
    }

    public function record(Visitor $visitor, $idReferrerActionUrl, $idReferrerActionName)
    {
        $idVisit = $visitor->getVisitorColumn('idvisit');
        $log = new LogMedia();

        $media = MediaReport::fromRequestParams($this->request->getParams());
        // ponytail: counts the rows of the visit on every request. Fine while a row is updated a
        // few times; keep the count with the visit if tracking gets slow.
        if ($media === null || $log->countForVisit($idVisit) > self::MAX_MEDIA_PER_VISIT) {
            return;
        }

        $time = Date::factory((int) $this->request->getCurrentTimestamp())->getDatetime();
        $log->record($media + [
            'idsite' => (int) $this->request->getIdSite(),
            'idvisit' => $idVisit,
            'idvisitor' => $visitor->getVisitorColumn('idvisitor'),
            'server_time' => $time,
            'first_play_time' => $media['played'] ? $time : null,
            'last_time' => $time,
        ]);
    }
}
