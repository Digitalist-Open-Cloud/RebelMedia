<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\RebelMedia\Categories;

use Piwik\Category\Category;

class MediaCategory extends Category
{
    public const ID = 'RebelMedia_Media';

    protected $id = self::ID;
    protected $order = 15;
    protected $icon = 'rebelMediaIcon';
}
