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

use pocketmine\player\Player;

use function spl_object_id;

/** Keeps the flashlight of every online player and updates them from one repeating task. */
final class FlashlightManager{

    /** @var array<int, Flashlight> spl_object_id(Player) => Flashlight */
    private array $flashlights = [];

    public function __construct(private readonly LightLevelRegistry $registry){}

    public function add(Player $player) : void{
        $this->flashlights[spl_object_id($player)] ??= new Flashlight($player, $this->registry);
    }

    public function remove(Player $player) : void{
        $id = spl_object_id($player);
        if(isset($this->flashlights[$id])){
            $this->flashlights[$id]->close();
            unset($this->flashlights[$id]);
        }
    }

    public function get(Player $player) : ?Flashlight{
        return $this->flashlights[spl_object_id($player)] ?? null;
    }

    public function updateAll() : void{
        foreach($this->flashlights as $flashlight){
            $flashlight->update();
        }
    }

    public function closeAll() : void{
        foreach($this->flashlights as $flashlight){
            $flashlight->close();
        }
        $this->flashlights = [];
    }
}
