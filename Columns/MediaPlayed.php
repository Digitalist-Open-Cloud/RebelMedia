<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\RebelMedia\Columns;

use Piwik\Columns\Dimension;
use Piwik\Plugins\RebelMedia\Categories\MediaCategory;
use Piwik\Plugins\RebelMedia\Dao\LogMedia;

/**
 * Whether a video or recording a visitor saw was played: 1 for played, 0 for only seen.
 */
class MediaPlayed extends Dimension
{
    protected $type = self::TYPE_BOOL;
    protected $dbTableName = LogMedia::TABLE;
    protected $columnName = 'played';
    protected $segmentName = 'mediaPlayed';
    protected $nameSingular = 'RebelMedia_DimensionPlayed';
    protected $namePlural = 'RebelMedia_DimensionPlayed';
    protected $category = MediaCategory::ID;
    protected $acceptValues = '1, 0';

    public function __construct()
    {
        $this->suggestedValuesCallback = function () {
            return ['1', '0'];
        };
    }
}
