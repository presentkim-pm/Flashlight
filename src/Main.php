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

use kim\present\clientblockutils\ClientBlocks;
use kim\present\configreader\ConfigReader;
use kim\present\flashlight\listener\EventListener;
use kim\present\flashlight\task\FlashlightTask;
use pocketmine\plugin\PluginBase;

final class Main extends PluginBase{

    private const float DEFAULT_UPDATE_DELAY = 0.25;

    private LightLevelRegistry $lightLevels;
    private FlashlightManager $flashlights;

    protected function onEnable() : void{
        $this->saveDefaultConfig();

        $reader = ConfigReader::fromConfig($this->getConfig());
        $this->lightLevels = new LightLevelRegistry();
        $this->loadItemLightLevels($reader);
        $updateDelay = $this->loadUpdateDelay($reader);
        $reader->logWarnings($this->getLogger());

        ClientBlocks::register($this);
        $this->flashlights = new FlashlightManager($this, $this->lightLevels);
        foreach($this->getServer()->getOnlinePlayers() as $player){
            $this->flashlights->add($player);
        }
        $this->getServer()->getPluginManager()->registerEvents(new EventListener($this->flashlights), $this);
        $this->getScheduler()->scheduleRepeatingTask(new FlashlightTask($this->flashlights), $updateDelay);
    }

    public function getLightLevelRegistry() : LightLevelRegistry{
        return $this->lightLevels;
    }

    public function getFlashlightManager() : FlashlightManager{
        return $this->flashlights;
    }

    /** @return int ticks between updates */
    private function loadUpdateDelay(ConfigReader $reader) : int{
        return $reader->ticks("update-delay", self::DEFAULT_UPDATE_DELAY, 1);
    }

    private function loadItemLightLevels(ConfigReader $reader) : void{
        $section = $reader->section("item-light-levels");
        foreach($section->getKeys() as $itemString){
            $item = ConfigReader::parseItem($itemString);
            if($item === null){
                $section->warn($itemString, "is not a valid item name, skipping it");
                continue;
            }
            $this->lightLevels->set($item, $section->int($itemString, 0, 0, 15));
        }
    }
}
