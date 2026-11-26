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
 * The page a video or recording is on, without what follows ? and #.
 */
class MediaPage extends Dimension
{
    protected $type = self::TYPE_URL;
    protected $dbTableName = LogMedia::TABLE;
    protected $columnName = 'page_url';
    protected $nameSingular = 'RebelMedia_Page';
    protected $category = MediaCategory::ID;
}
