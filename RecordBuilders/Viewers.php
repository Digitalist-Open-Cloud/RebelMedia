<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\RebelMedia\RecordBuilders;

use Piwik\ArchiveProcessor;
use Piwik\ArchiveProcessor\Record;
use Piwik\ArchiveProcessor\RecordBuilder;
use Piwik\Container\StaticContainer;
use Piwik\DataAccess\LogQueryBuilder;
use Piwik\DataTable;
use Piwik\Plugins\RebelMedia\Dao\LogMedia;

/**
 * Who played a broadcast by the clock: a row for each broadcast and minute someone played it in,
 * labelled with the name, the separator of Media and the minute in UTC. A broadcast is a video or
 * recording without a length.
 *
 * The rows of the days of a longer period are kept as they are: a minute is in one day.
 * ponytail: a row for every minute. Wider steps for long periods if the records get large.
 */
class Viewers extends RecordBuilder
{
    public const RECORD = 'RebelMedia_viewers';
    public const MINUTE = 'Y-m-d H:i';

    // A play that is longer is taken for a player that was left on.
    private const MAX_MINUTES_OF_A_PLAY = 12 * 60;

    public function getRecordMetadata(ArchiveProcessor $archiveProcessor): array
    {
        return [Record::make(Record::TYPE_BLOB, self::RECORD)];
    }

    protected function aggregate(ArchiveProcessor $archiveProcessor): array
    {
        $logAggregator = $archiveProcessor->getLogAggregator();
        $log = LogMedia::TABLE;

        // A row for each play, so the rows are not to be grouped to one for each visit.
        $queryBuilder = StaticContainer::get(LogQueryBuilder::class);
        $grouping = $queryBuilder->getForcedInnerGroupBySubselect();
        $queryBuilder->forceInnerGroupBySubselect(LogQueryBuilder::FORCE_INNER_GROUP_BY_NO_SUBSELECT);
        try {
            $query = $logAggregator->generateQuery(
                "$log.media_name AS media_name, $log.first_play_time AS first_play_time, $log.last_time AS last_time",
                [$log],
                $logAggregator->getWhereStatement($log, 'server_time', "$log.played = 1 AND $log.length = 0 AND $log.first_play_time IS NOT NULL"),
                false,
                false
            );
        } finally {
            $queryBuilder->forceInnerGroupBySubselect($grouping);
        }

        $viewers = [];
        $cursor = $logAggregator->getDb()->query($query['sql'], $query['bind']);
        while ($play = $cursor->fetch()) {
            $minute = (int) floor(strtotime($play['first_play_time'] . ' UTC') / 60);
            $last = min((int) floor(strtotime($play['last_time'] . ' UTC') / 60), $minute + self::MAX_MINUTES_OF_A_PLAY);
            for (; $minute <= $last; $minute++) {
                $label = $play['media_name'] . Media::SEPARATOR . gmdate(self::MINUTE, $minute * 60);
                $viewers[$label] = ($viewers[$label] ?? 0) + 1;
            }
        }

        $table = new DataTable();
        foreach ($viewers as $label => $count) {
            $table->addRowFromSimpleArray(['label' => $label, 'nb_media_viewers' => $count]);
        }

        return [self::RECORD => $table];
    }
}
