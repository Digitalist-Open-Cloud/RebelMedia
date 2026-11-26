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
use Piwik\Config;
use Piwik\Container\StaticContainer;
use Piwik\DataAccess\LogQueryBuilder;
use Piwik\DataTable;
use Piwik\Plugins\RebelMedia\Dao\LogMedia;

/**
 * The videos and recordings of a period: a row for each with how often it was seen and played,
 * and how many of the plays had each of its parts. Under a row are the pages it was on.
 */
class Media extends RecordBuilder
{
    public const RECORD = 'RebelMedia_media';

    private const MAX_PAGES_OF_A_VIDEO = 100;

    public function __construct()
    {
        $maxRows = (int) Config::getInstance()->General['datatable_archiving_maximum_rows_standard'];
        parent::__construct($maxRows ?: null, self::MAX_PAGES_OF_A_VIDEO, 'nb_impressions', ['length' => 'max', 'kind' => 'max']);
    }

    public function getRecordMetadata(ArchiveProcessor $archiveProcessor): array
    {
        return [Record::make(Record::TYPE_BLOB, self::RECORD)];
    }

    protected function aggregate(ArchiveProcessor $archiveProcessor): array
    {
        // These count videos, so the rows are not to be grouped to one for each visit.
        $queryBuilder = StaticContainer::get(LogQueryBuilder::class);
        $grouping = $queryBuilder->getForcedInnerGroupBySubselect();
        $queryBuilder->forceInnerGroupBySubselect(LogQueryBuilder::FORCE_INNER_GROUP_BY_NO_SUBSELECT);
        try {
            return [self::RECORD => $this->countMedia($archiveProcessor)];
        } finally {
            $queryBuilder->forceInnerGroupBySubselect($grouping);
        }
    }

    private function countMedia(ArchiveProcessor $archiveProcessor): DataTable
    {
        $logAggregator = $archiveProcessor->getLogAggregator();
        $log = LogMedia::TABLE;

        $parts = '';
        for ($part = 0; $part < LogMedia::PARTS; $part++) {
            $parts .= ", SUM($log.parts >> $part & 1) AS " . self::getPartColumn($part);
        }

        $query = $logAggregator->generateQuery(
            "$log.media_name AS label, MAX($log.kind) AS kind, MAX($log.length) AS length, COUNT(*) AS nb_impressions,
             SUM($log.played) AS nb_plays, SUM($log.time_watched) AS sum_time_watched, SUM($log.time_to_play) AS sum_time_to_play" . $parts,
            [$log],
            $logAggregator->getWhereStatement($log, 'server_time'),
            'label',
            'nb_impressions DESC'
        );

        $table = new DataTable();
        foreach ($logAggregator->getDb()->fetchAll($query['sql'], $query['bind']) as $media) {
            $table->addRowFromSimpleArray(array_map('intval', array_slice($media, 1)) + ['label' => $media['label']]);
        }

        $query = $logAggregator->generateQuery(
            "$log.media_name AS media_name, $log.page_url AS label, COUNT(*) AS nb_impressions, SUM($log.played) AS nb_plays",
            [$log],
            $logAggregator->getWhereStatement($log, 'server_time'),
            'media_name, label',
            'nb_impressions DESC'
        );
        foreach ($logAggregator->getDb()->fetchAll($query['sql'], $query['bind']) as $page) {
            $row = $table->getRowFromLabel($page['media_name']);
            if ($row) {
                $pages = $row->getSubtable() ?: $row->setSubtable(new DataTable());
                $pages->addRowFromSimpleArray(['label' => $page['label'], 'nb_impressions' => (int) $page['nb_impressions'], 'nb_plays' => (int) $page['nb_plays']]);
            }
        }

        return $table;
    }

    /**
     * The column with the plays that had a part, 0 for the first part.
     */
    public static function getPartColumn(int $part): string
    {
        return 'nb_part_' . $part;
    }
}
