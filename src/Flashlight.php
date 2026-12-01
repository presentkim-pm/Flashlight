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

use pocketmine\block\Block;
use pocketmine\block\Liquid;
use pocketmine\block\VanillaBlocks;
use pocketmine\inventory\CallbackInventoryListener;
use pocketmine\inventory\Inventory;
use pocketmine\inventory\InventoryListener;
use pocketmine\item\Item;
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\convert\TypeConverter;
use pocketmine\network\mcpe\protocol\types\BlockPosition;
use pocketmine\network\mcpe\protocol\UpdateBlockPacket;
use pocketmine\player\Player;
use pocketmine\world\World;

use function floor;
use function max;

/**
 * The light of one player: a light block that only exists on the clients, placed at the block of the player's head.
 *
 * The light block is sent on the liquid layer so the real block stays as it is. When the real block is a liquid,
 * the liquid is moved to the liquid layer and the light block takes the normal layer.
 */
final class Flashlight{

    /** @var array<int, int> light level => network block ID, filled on demand */
    private static array $lightNetworkIds = [];
    private static ?int $airNetworkId = null;

    /** Whether the held items changed since the light level was last calculated */
    private bool $dirty = true;
    /** Light level of the light block, 0 when the player holds no light source */
    private int $lightLevel = 0;

    /** Where the light block is now, null when there is none */
    private ?World $world = null;
    private int $x = 0;
    private int $y = 0;
    private int $z = 0;
    /** Whether the real block there was a liquid, so the light block took its normal layer */
    private bool $swapped = false;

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
        if($this->world === $world && $this->x === $x && $this->y === $y && $this->z === $z){
            return;
        }

        $this->restore();
        if($y < $world->getMinY() || $y >= $world->getMaxY()){
            return;
        }
        $this->world = $world;
        $this->x = $x;
        $this->y = $y;
        $this->z = $z;

        $block = $world->getBlockAt($x, $y, $z);
        $this->swapped = $block instanceof Liquid;
        $this->broadcast(self::createLightPackets(new BlockPosition($x, $y, $z), $block, $this->lightLevel));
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
        if($this->world === null){
            return;
        }
        if($this->world->isLoaded()){
            $this->broadcast(self::createRestorePackets(
                new BlockPosition($this->x, $this->y, $this->z),
                $this->world->getBlockAt($this->x, $this->y, $this->z),
                $this->swapped
            ));
        }
        $this->world = null;
    }

    /** @param UpdateBlockPacket[] $packets */
    private function broadcast(array $packets) : void{
        if($this->world === null){
            return;
        }
        // The world buffers packets by chunk and sends them in one batch at the end of the tick
        $pos = new Vector3($this->x, $this->y, $this->z);
        foreach($packets as $packet){
            $this->world->broadcastPacketToViewers($pos, $packet);
        }
    }

    /**
     * Packets that place a light block at the position, keeping the real block visible.
     * A light block is sent on the liquid layer only, unless the real block is a liquid.
     *
     * @return UpdateBlockPacket[]
     */
    public static function createLightPackets(BlockPosition $pos, Block $realBlock, int $lightLevel) : array{
        $lightId = self::lightNetworkId($lightLevel);
        if($realBlock instanceof Liquid){
            return [
                self::createPacket($pos, $lightId, UpdateBlockPacket::DATA_LAYER_NORMAL),
                self::createPacket($pos, self::networkId($realBlock), UpdateBlockPacket::DATA_LAYER_LIQUID),
            ];
        }
        return [self::createPacket($pos, $lightId, UpdateBlockPacket::DATA_LAYER_LIQUID)];
    }

    /**
     * Packets that remove the light block sent by {@link createLightPackets()} and show the real block again.
     *
     * @param bool $swapped whether the light block was sent on the normal layer (the real block was a liquid)
     *
     * @return UpdateBlockPacket[]
     */
    public static function createRestorePackets(BlockPosition $pos, Block $realBlock, bool $swapped) : array{
        $packets = [self::createPacket($pos, self::airNetworkId(), UpdateBlockPacket::DATA_LAYER_LIQUID)];
        if($swapped){
            $packets[] = self::createPacket($pos, self::networkId($realBlock), UpdateBlockPacket::DATA_LAYER_NORMAL);
        }
        return $packets;
    }

    private static function createPacket(BlockPosition $pos, int $networkId, int $layer) : UpdateBlockPacket{
        return UpdateBlockPacket::create($pos, $networkId, UpdateBlockPacket::FLAG_NETWORK, $layer);
    }

    private static function networkId(Block $block) : int{
        return TypeConverter::getInstance()->getBlockTranslator()->internalIdToNetworkId($block->getStateId());
    }

    private static function lightNetworkId(int $lightLevel) : int{
        return self::$lightNetworkIds[$lightLevel] ??= self::networkId(VanillaBlocks::LIGHT()->setLightLevel($lightLevel));
    }

    private static function airNetworkId() : int{
        return self::$airNetworkId ??= self::networkId(VanillaBlocks::AIR());
    }
}
