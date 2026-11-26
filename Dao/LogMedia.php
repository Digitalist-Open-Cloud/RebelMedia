<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\RebelMedia\Dao;

use Piwik\Common;
use Piwik\Db;
use Piwik\DbHelper;

/**
 * One row for each video or recording a visitor had in a page view, with how much of it they played.
 */
class LogMedia
{
    public const TABLE = 'rebelmedia_log';

    // A video or recording is cut in this many parts of equal length. `parts` has a bit for each
    // part that was played, the first part in the lowest bit.
    public const PARTS = 20;

    public function install(): void
    {
        DbHelper::createTable(self::TABLE, "
            `idlog` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `idsite` INT UNSIGNED NOT NULL,
            `idvisit` BIGINT UNSIGNED NOT NULL,
            `idvisitor` BINARY(8) NOT NULL,
            `server_time` DATETIME NOT NULL,
            `idpageview` CHAR(6) NOT NULL,
            `media_index` TINYINT UNSIGNED NOT NULL,
            `media_name` VARCHAR(150) NOT NULL,
            `kind` TINYINT UNSIGNED NOT NULL,
            `player` VARCHAR(20) NOT NULL DEFAULT '',
            `length` INT UNSIGNED NOT NULL DEFAULT 0,
            `played` TINYINT UNSIGNED NOT NULL DEFAULT 0,
            `time_to_play` INT UNSIGNED NOT NULL DEFAULT 0,
            `time_watched` INT UNSIGNED NOT NULL DEFAULT 0,
            `parts` INT UNSIGNED NOT NULL DEFAULT 0,
            `page_url` VARCHAR(500) NOT NULL DEFAULT '',
            PRIMARY KEY (`idlog`),
            UNIQUE KEY `media_of_pageview` (`idvisit`, `idpageview`, `media_index`),
            KEY `site_time` (`idsite`, `server_time`)
        ");
    }

    public function uninstall(): void
    {
        Db::dropTables([$this->table()]);
    }

    /**
     * Stores a video or recording of a page view, or brings the row it has up to date. What was
     * played stays played.
     *
     * @param array<string, mixed> $row
     */
    public function record(array $row): void
    {
        $columns = array_keys($row);
        $sql = sprintf(
            'INSERT INTO %s (%s) VALUES (%s)
             ON DUPLICATE KEY UPDATE
                length = GREATEST(length, VALUES(length)),
                played = GREATEST(played, VALUES(played)),
                time_to_play = IF(time_to_play > 0, time_to_play, VALUES(time_to_play)),
                time_watched = GREATEST(time_watched, VALUES(time_watched)),
                parts = parts | VALUES(parts)',
            $this->table(),
            implode(', ', $columns),
            implode(', ', array_fill(0, count($columns), '?'))
        );
        Db::query($sql, array_values($row));
    }

    /**
     * @param int|string $idVisit
     */
    public function countForVisit($idVisit): int
    {
        return (int) Db::fetchOne('SELECT COUNT(*) FROM ' . $this->table() . ' WHERE idvisit = ?', [$idVisit]);
    }

    private function table(): string
    {
        return Common::prefixTable(self::TABLE);
    }
}
