<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\RebelMedia\Columns;

use Piwik\Columns\Dimension;
use Piwik\Common;
use Piwik\Plugins\RebelMedia\Categories\MediaCategory;
use Piwik\Plugins\RebelMedia\Dao\LogMedia;

class MediaName extends Dimension
{
    protected $type = self::TYPE_TEXT;
    protected $dbTableName = LogMedia::TABLE;
    protected $columnName = 'media_name';
    protected $segmentName = 'mediaName';
    protected $nameSingular = 'RebelMedia_Name';
    protected $namePlural = 'RebelMedia_Names';
    protected $category = MediaCategory::ID;
    // The names are stored encoded for HTML, so a value to compare with is encoded the same way.
    protected $sqlFilterValue = [Common::class, 'sanitizeInputValue'];

    public function __construct()
    {
        // Matomo only knows the page views and events of a visit, not its videos.
        $this->suggestedValuesCallback = function ($idSite, $maxValuesToReturn) {
            return (new LogMedia())->getMostSeenNames((int) $idSite, (int) $maxValuesToReturn);
        };
    }
}
