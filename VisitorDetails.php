<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\RebelMedia;

use Piwik\Piwik;
use Piwik\Plugins\Live\VisitorDetailsAbstract;
use Piwik\Plugins\RebelMedia\Dao\LogMedia;
use Piwik\Plugins\RebelMedia\Tracker\MediaReport;
use Piwik\View;

/**
 * Shows the videos and recordings a visitor played among the page views and events of the visit
 * in the visit log.
 */
class VisitorDetails extends VisitorDetailsAbstract
{
    // Not "media": another plugin with media in the visit log would take the action for its own.
    public const ACTION_TYPE = 'rebelMedia';

    public function provideActionsForVisitIds(&$actions, $visitIds)
    {
        foreach ((new LogMedia())->getPlayedMediaOfVisits($visitIds) as $media) {
            $played = self::time((int) $media['time_watched']);
            $actions[$media['idvisit']][] = [
                'type' => self::ACTION_TYPE,
                'serverTimePretty' => $media['server_time'],
                'title' => Piwik::translate($media['kind'] == MediaReport::AUDIO ? 'RebelMedia_Audio' : 'RebelMedia_Video'),
                'subtitle' => $media['media_name'],
                'mediaName' => $media['media_name'],
                'mediaPlayed' => $media['length']
                    ? Piwik::translate('RebelMedia_VisitLogPlayedOf', [$played, self::time((int) $media['length'])])
                    : Piwik::translate('RebelMedia_VisitLogPlayed', [$played]),
            ];
        }
    }

    public function renderAction($action, $previousAction, $visitorDetails)
    {
        if (($action['type'] ?? '') !== self::ACTION_TYPE) {
            return '';
        }

        $view = new View('@RebelMedia/_actionMedia.twig');
        $view->sendHeadersWhenRendering = false;
        $view->action = $action;

        return $view->render();
    }

    /**
     * Seconds as 1:05, or 1:02:05 from an hour on.
     */
    private static function time(int $seconds): string
    {
        return $seconds >= 3600 ? sprintf('%d:%02d:%02d', $seconds / 3600, $seconds % 3600 / 60, $seconds % 60) : sprintf('%d:%02d', $seconds / 60, $seconds % 60);
    }
}
