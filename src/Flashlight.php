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

use kim\present\clientblockutils\ClientBlockLayer;
use kim\present\clientblockutils\ClientBlockOverlay;
use kim\present\clientblockutils\ClientBlocks;
use pocketmine\block\Liquid;
use pocketmine\block\VanillaBlocks;
use pocketmine\inventory\CallbackInventoryListener;
use pocketmine\inventory\Inventory;
use pocketmine\inventory\InventoryListener;
use pocketmine\item\Item;
use pocketmine\math\Vector3;
use pocketmine\player\Player;

use function floor;
use function max;

/**
 * The light of one player: a light block that only exists on the clients, placed at the block of the player's head.
 *
 * The light block is sent on the liquid layer so the real block stays as it is. When the real block is a liquid,
 * the liquid is moved to the liquid layer and the light block takes the normal layer.
 *
 * Every player who sees the chunk sees the light, including players who come into view later: the client block
 * overlay paints it again when a chunk is resent or the real block changes.
 */
final class Flashlight{

    /** Whether the held items changed since the light level was last calculated */
    private bool $dirty = true;
    /** Light level of the light block, 0 when the player holds no light source */
    private int $lightLevel = 0;

    /** The overlay of the world the player was last lit in, null before the first light */
    private ?ClientBlockOverlay $overlay = null;
    /** Where the light block is now, null when there is none */
    private ?Vector3 $lightPos = null;

    private InventoryListener $inventoryListener;
    private InventoryListener $offHandListener;
    /** @var \Closure(int) : void */
    private \Closure $heldIndexListener;

    public function __construct(
        private readonly Player $player,
        private readonly LightLevelRegistry $registry
    ){
        $inventory = $player->getInventory();
        // Only the held slot matters, changes to the rest of the inventory are ignored
        $this->inventoryListener = new CallbackInventoryListener(
            function(Inventory $unused, int $slot, Item $unusedB) use ($inventory) : void{
                if($slot === $inventory->getHeldItemIndex()){
                    $this->dirty = true;
                }
            },
            function(Inventory $unused, array $unusedB) : void{
                $this->dirty = true;
            }
        );
        $this->offHandListener = CallbackInventoryListener::onAnyChange(function(Inventory $unused) : void{
            $this->dirty = true;
        });
        $this->heldIndexListener = function(int $unused) : void{
            $this->dirty = true;
        };

        $inventory->getListeners()->add($this->inventoryListener);
        $inventory->getHeldItemIndexChangeListeners()->add($this->heldIndexListener);
        $player->getOffHandInventory()->getListeners()->add($this->offHandListener);
    }

    public function getLightLevel() : int{
        return $this->lightLevel;
    }

    /**
     * Recalculates the light level if the held items changed, and moves the light block to the player's head.
     * Does nothing (and touches no block) while the player holds no light source and has no light block.
     */
    public function update() : void{
        if($this->dirty){
            $this->dirty = false;
            $lightLevel = LightLevelRegistry::toLightBlockLevel(max(
                $this->registry->get($this->player->getInventory()->getItemInHand()),
                $this->registry->get($this->player->getOffHandInventory()->getItem(0))
            ));
            if($lightLevel !== $this->lightLevel){
                $this->lightLevel = $lightLevel;
                // Removed so that it is placed again below with the new level, even if the player did not move
                $this->restore();
            }
        }
        if($this->lightLevel <= 0){
            return;
        }

        $pos = $this->player->getPosition();
        $world = $pos->getWorld();
        $x = (int) floor($pos->x);
        $y = (int) floor($pos->y + $this->player->getEyeHeight());
        $z = (int) floor($pos->z);
        if($this->lightPos !== null && $this->overlay?->getWorld() === $world && $this->lightPos->equals(new Vector3($x, $y, $z))){
            return;
        }

        $this->restore();
        if($y < $world->getMinY() || $y >= $world->getMaxY()){
            return;
        }
        if($this->overlay === null || $this->overlay->getWorld() !== $world){
            $this->overlay = ClientBlocks::forWorld($world);
        }
        $this->lightPos = $pos = new Vector3($x, $y, $z);

        $light = VanillaBlocks::LIGHT()->setLightLevel($this->lightLevel);
        $block = $world->getBlockAt($x, $y, $z);
        if($block instanceof Liquid){
            // The light block takes the normal layer, the liquid moves to the liquid layer
            $this->overlay->set($pos, $light)->set($pos, $block, ClientBlockLayer::LIQUID);
        }else{
            $this->overlay->set($pos, $light, ClientBlockLayer::LIQUID);
        }
    }

    /** Removes the light block and the inventory listeners. */
    public function close() : void{
        $this->restore();
        $this->player->getInventory()->getListeners()->remove($this->inventoryListener);
        $this->player->getInventory()->getHeldItemIndexChangeListeners()->remove($this->heldIndexListener);
        $this->player->getOffHandInventory()->getListeners()->remove($this->offHandListener);
    }

    /** Sends the real block back in place of the light block, if there is one. */
    private function restore() : void{
        if($this->lightPos === null){
            return;
        }
        $this->overlay?->remove($this->lightPos);
        $this->lightPos = null;
    }
}
