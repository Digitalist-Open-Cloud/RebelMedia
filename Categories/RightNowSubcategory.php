<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\RebelMedia\Categories;

use Piwik\Category\Subcategory;

class RightNowSubcategory extends Subcategory
{
    public const ID = 'RebelMedia_RightNow';

    protected $categoryId = MediaCategory::ID;
    protected $id = self::ID;
    protected $order = 2;
}
