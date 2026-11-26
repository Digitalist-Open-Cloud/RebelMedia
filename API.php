<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\RebelMedia;

use Piwik\Archive;
use Piwik\DataTable;
use Piwik\DataTable\Row;
use Piwik\Piwik;
use Piwik\Plugins\RebelMedia\Dao\LogMedia;
use Piwik\Plugins\RebelMedia\RecordBuilders\Media;
use Piwik\Plugins\RebelMedia\Tracker\MediaReport;

/**
 * The videos and recordings visitors had on the pages of a website.
 *
 * @method static API getInstance()
 */
class API extends \Piwik\Plugin\API
{
    /**
     * A row for each video or recording, the most seen first: kind (video or audio), length in
     * seconds, nb_impressions for the page views it was seen in, nb_plays, play_rate,
     * sum_time_watched and avg_time_watched in seconds, and finish_rate for the plays that had
     * its last part. nb_part_0 to nb_part_19 are the plays that had each twentieth of it.
     *
     * @param int $idSite
     * @param string $period
     * @param string $date
     * @param string|bool $segment
     * @return DataTable|DataTable\Map
     */
    public function getMedia($idSite, $period, $date, $segment = false)
    {
        Piwik::checkUserHasViewAccess($idSite);

        $table = Archive::createDataTableFromArchive(Media::RECORD, $idSite, $period, $date, $segment);
        $table->filter('Sort', ['nb_impressions', 'desc']);
        $table->queueFilter(function (DataTable $table) {
            foreach ($table->getRows() as $row) {
                self::addRates($row);
            }
        });

        return $table;
    }

    /**
     * The pages a video or recording was on, the page it was seen most on first, with
     * nb_impressions and nb_plays.
     *
     * @param int $idSite
     * @param string $period
     * @param string $date
     * @param int $idSubtable idsubdatatable of the row of getMedia
     * @param string|bool $segment
     * @return DataTable|DataTable\Map
     */
    public function getPages($idSite, $period, $date, $idSubtable, $segment = false)
    {
        Piwik::checkUserHasViewAccess($idSite);

        $table = Archive::createDataTableFromArchive(Media::RECORD, $idSite, $period, $date, $segment, false, false, $idSubtable);
        $table->filter('Sort', ['nb_impressions', 'desc']);

        return $table;
    }

    private static function addRates(Row $row): void
    {
        $plays = (int) $row->getColumn('nb_plays');
        $impressions = (int) $row->getColumn('nb_impressions');
        $last = (int) $row->getColumn(Media::getPartColumn(LogMedia::PARTS - 1));

        $row->setColumn('kind', (int) $row->getColumn('kind') === MediaReport::AUDIO ? 'audio' : 'video');
        $row->setColumn('play_rate', $impressions ? round($plays / $impressions, 3) : 0);
        $row->setColumn('avg_time_watched', $plays ? (int) round($row->getColumn('sum_time_watched') / $plays) : 0);
        $row->setColumn('finish_rate', $plays ? round($last / $plays, 3) : 0);
        $row->deleteColumn('sum_time_to_play');
    }
}
