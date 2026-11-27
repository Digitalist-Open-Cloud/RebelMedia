<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\RebelMedia\Categories;

use Piwik\Category\Subcategory;

class OverviewSubcategory extends Subcategory
{
    public const ID = 'General_Overview';

    protected $categoryId = MediaCategory::ID;
    protected $id = self::ID;
    protected $order = 1;
}
