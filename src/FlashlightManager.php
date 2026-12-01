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

use kim\present\utils\session\PlayerMap;
use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;

/**
 * Keeps the flashlight of every online player and updates them from one repeating task.
 * A flashlight is closed when its player quits or the plugin is disabled.
 */
final class FlashlightManager{

    /** @var PlayerMap<Flashlight> */
    private PlayerMap $flashlights;

    public function __construct(PluginBase $plugin, private readonly LightLevelRegistry $registry){
        $this->flashlights = new PlayerMap($plugin);
        $this->flashlights->onRemove(static function(Player $unused, Flashlight $flashlight) : void{
            $flashlight->close();
        });
    }

    public function add(Player $player) : void{
        $this->flashlights->getOrCreate($player, fn(Player $player) : Flashlight => new Flashlight($player, $this->registry));
    }

    public function remove(Player $player) : void{
        $this->flashlights->remove($player);
    }

    public function get(Player $player) : ?Flashlight{
        return $this->flashlights->get($player);
    }

    public function updateAll() : void{
        foreach($this->flashlights as $flashlight){
            $flashlight->update();
        }
    }

    public function closeAll() : void{
        $this->flashlights->clear();
    }
}
