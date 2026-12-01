<?php

/**
 *  ____                           _   _  ___
 * |  _ \ _ __ ___  ___  ___ _ __ | |_| |/ (_)_ __ ___
 * | |_) | '__/ _ \/ __|/ _ \ '_ \| __| ' /| | '_ ` _ \
 * |  __/| | |  __/\__ \  __/ | | | |_| . \| | | | | | |
 * |_|   |_|  \___||___/\___|_| |_|\__|_|\_\_|_| |_| |_|
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Lesser General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * @author       PresentKim (debe3721@gmail.com)
 * @link         https://github.com/PresentKim
 * @license      https://www.gnu.org/licenses/lgpl-3.0 LGPL-3.0 License
 *
 *   (\ /)
 *  ( . .) ♥
 *  c(")(")
 *
 * @noinspection PhpUnused
 */


declare(strict_types=1);

namespace kim\present\flashlight;

use pocketmine\item\Item;

use function max;
use function min;

/**
 * Light level of each item, by item state ID.
 * Items without an entry fall back to the light level of their block (a torch gives 14, an apple 0) and the result
 * is cached, so each kind of item is calculated only once.
 */
final class LightLevelRegistry{

    /** @var array<int, int> item state ID => light level (0-15) */
    private array $levels = [];

    /**
     * Sets the light level of an item directly, for items whose block gives no light (such as a lava bucket) or
     * custom items.
     */
    public function set(Item $item, int $lightLevel) : void{
        $this->levels[$item->getStateId()] = max(0, min(15, $lightLevel));
    }

    public function get(Item $item) : int{
        return $this->levels[$item->getStateId()] ??= $item->getBlock()->getLightLevel();
    }

    /**
     * Converts the light level of an item to the level of the light block placed for it.
     * The light block is placed at the head of the player, so it is one level weaker than the item itself.
     */
    public static function toLightBlockLevel(int $itemLightLevel) : int{
        return max(0, min(15, $itemLightLevel) - 1);
    }
}
