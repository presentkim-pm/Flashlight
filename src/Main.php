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

use kim\present\flashlight\listener\EventListener;
use kim\present\flashlight\task\FlashlightTask;
use pocketmine\item\LegacyStringToItemParser;
use pocketmine\item\LegacyStringToItemParserException;
use pocketmine\item\StringToItemParser;
use pocketmine\plugin\PluginBase;

use function is_array;
use function is_float;
use function is_int;
use function max;

final class Main extends PluginBase{

    private const float DEFAULT_UPDATE_DELAY = 0.25;

    private LightLevelRegistry $lightLevels;
    private FlashlightManager $flashlights;

    protected function onEnable() : void{
        $this->saveDefaultConfig();

        $this->lightLevels = new LightLevelRegistry();
        $this->loadItemLightLevels();

        $this->flashlights = new FlashlightManager($this->lightLevels);
        foreach($this->getServer()->getOnlinePlayers() as $player){
            $this->flashlights->add($player);
        }
        $this->getServer()->getPluginManager()->registerEvents(new EventListener($this->flashlights), $this);
        $this->getScheduler()->scheduleRepeatingTask(new FlashlightTask($this->flashlights), $this->loadUpdateDelay());
    }

    protected function onDisable() : void{
        // Not set if onEnable() failed before creating it
        if(isset($this->flashlights)){
            $this->flashlights->closeAll();
        }
    }

    public function getLightLevelRegistry() : LightLevelRegistry{
        return $this->lightLevels;
    }

    public function getFlashlightManager() : FlashlightManager{
        return $this->flashlights;
    }

    /** @return int ticks between updates */
    private function loadUpdateDelay() : int{
        $updateDelay = $this->getConfig()->getNested("update-delay", self::DEFAULT_UPDATE_DELAY);
        if(!is_int($updateDelay) && !is_float($updateDelay)){
            $this->getLogger()->warning("'update-delay' must be a number, using the default value (" . self::DEFAULT_UPDATE_DELAY . ")");
            $updateDelay = self::DEFAULT_UPDATE_DELAY;
        }
        return max(1, (int) ($updateDelay * 20));
    }

    private function loadItemLightLevels() : void{
        $itemLightLevels = $this->getConfig()->getNested("item-light-levels", []);
        if(!is_array($itemLightLevels)){
            $this->getLogger()->warning("'item-light-levels' must be a map of item names to light levels, ignoring it");
            return;
        }
        $stringToItemParser = StringToItemParser::getInstance();
        $legacyParser = LegacyStringToItemParser::getInstance();
        foreach($itemLightLevels as $itemString => $lightLevel){
            $itemString = (string) $itemString;
            if(!is_int($lightLevel)){
                $this->getLogger()->error("Light level of '$itemString' in 'item-light-levels' must be an integer");
                continue;
            }
            try{
                $item = $stringToItemParser->parse($itemString) ?? $legacyParser->parse($itemString);
            }catch(LegacyStringToItemParserException){
                $this->getLogger()->error("'$itemString' in 'item-light-levels' is not a valid item name");
                continue;
            }
            $this->lightLevels->set($item, $lightLevel);
        }
    }
}
