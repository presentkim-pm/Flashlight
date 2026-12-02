<?php

declare(strict_types=1);

namespace kim\present\flashlight\tests;

use kim\present\flashlight\Flashlight;
use kim\present\flashlight\LightLevelRegistry;
use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;
use PHPUnit\Framework\TestCase;
use pocketmine\block\Block;
use pocketmine\block\VanillaBlocks;
use pocketmine\inventory\PlayerInventory;
use pocketmine\inventory\PlayerOffHandInventory;
use pocketmine\item\VanillaItems;
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\convert\TypeConverter;
use pocketmine\network\mcpe\protocol\ClientboundPacket;
use pocketmine\network\mcpe\protocol\types\BlockPosition;
use pocketmine\network\mcpe\protocol\UpdateBlockPacket;
use pocketmine\player\Player;
use pocketmine\world\Position;
use pocketmine\world\World;

final class FlashlightTest extends TestCase{

    /** @var list<array{int, int, int, int, int}> sent packets as [x, y, z, layer, network ID] */
    private array $sent = [];
    /** @var list<UpdateBlockPacket> sent packets */
    private array $packets = [];
    /** @var array<string, Block> blocks of the fake world by "x:y:z", air elsewhere */
    private array $blocks = [];
    private Vector3 $playerPos;

    private Player $player;
    private PlayerInventory $inventory;
    private PlayerOffHandInventory $offHand;

    protected function setUp() : void{
        $this->sent = [];
        $this->blocks = [];
        $this->playerPos = new Vector3(10.7, 64, -20.2);

        $world = self::createStub(World::class);
        $world->method('isLoaded')->willReturn(true);
        $world->method('getMinY')->willReturn(-64);
        $world->method('getMaxY')->willReturn(320);
        $world->method('getBlockAt')->willReturnCallback(
            fn(int $x, int $y, int $z) : Block => $this->blocks["$x:$y:$z"] ?? VanillaBlocks::AIR()
        );
        // The real blocks, as World::createBlockUpdatePackets() sends them
        $world->method('createBlockUpdatePackets')->willReturnCallback(
            fn(array $positions) : array => array_map(fn(Vector3 $v) : UpdateBlockPacket => UpdateBlockPacket::create(
                BlockPosition::fromVector3($v),
                self::id($this->blocks["{$v->getFloorX()}:{$v->getFloorY()}:{$v->getFloorZ()}"] ?? VanillaBlocks::AIR()),
                UpdateBlockPacket::FLAG_NETWORK,
                UpdateBlockPacket::DATA_LAYER_NORMAL
            ), array_values($positions))
        );
        $world->method('broadcastPacketToViewers')->willReturnCallback(
            function(Vector3 $pos, ClientboundPacket $pk) : void{
                self::assertInstanceOf(UpdateBlockPacket::class, $pk);
                $this->packets[] = $pk;
                $p = $pk->blockPosition;
                self::assertSame([$pos->getFloorX(), $pos->getFloorY(), $pos->getFloorZ()], [$p->getX(), $p->getY(), $p->getZ()]);
                $this->sent[] = [$p->getX(), $p->getY(), $p->getZ(), $pk->dataLayerId, $pk->blockRuntimeId];
            }
        );

        // A Player built without its constructor: only what Flashlight uses is overridden
        $test = $this;
        $player = (new \ReflectionClass(TestPlayer::class))->newInstanceWithoutConstructor();
        $player->inventory = new PlayerInventory($player);
        $player->offHandInventory = new PlayerOffHandInventory($player);
        $player->positionProvider = fn() => Position::fromObject($test->playerPos, $world);
        $this->player = $player;
        $this->inventory = $player->inventory;
        $this->offHand = $player->offHandInventory;
    }

    private static function id(Block $block) : int{
        return TypeConverter::getInstance()->getBlockTranslator()->internalIdToNetworkId($block->getStateId());
    }

    private static function light(int $level) : int{
        return self::id(VanillaBlocks::LIGHT()->setLightLevel($level));
    }

    /** @return list<array{int, int, int, int, int}> */
    private function takeSent() : array{
        $sent = $this->sent;
        $this->sent = [];
        return $sent;
    }

    public function testNothingIsSentWithoutALightSource() : void{
        $flashlight = new Flashlight($this->player, new LightLevelRegistry());
        $this->inventory->setItemInHand(VanillaItems::APPLE());
        $flashlight->update();
        $flashlight->update();
        self::assertSame([], $this->takeSent());
        self::assertSame(0, $flashlight->getLightLevel());
    }

    public function testLightFollowsTheHeadBlock() : void{
        $flashlight = new Flashlight($this->player, new LightLevelRegistry());
        $this->inventory->setItemInHand(VanillaBlocks::TORCH()->asItem());

        $flashlight->update();
        // Head block: floor(10.7), floor(64 + 1.62), floor(-20.2); only the liquid layer is touched
        self::assertSame([[10, 65, -21, UpdateBlockPacket::DATA_LAYER_LIQUID, self::light(13)]], $this->takeSent());

        // Moving inside the same block sends nothing
        $this->playerPos = new Vector3(10.1, 64.3, -20.9);
        $flashlight->update();
        self::assertSame([], $this->takeSent());

        // Moving to another block removes the old light block and places a new one
        $this->playerPos = new Vector3(11.2, 64, -20.2);
        $flashlight->update();
        self::assertSame([
            [10, 65, -21, UpdateBlockPacket::DATA_LAYER_LIQUID, self::id(VanillaBlocks::AIR())],
            [11, 65, -21, UpdateBlockPacket::DATA_LAYER_LIQUID, self::light(13)],
        ], $this->takeSent());
    }

    public function testOnlyTheHeldSlotAndOffHandChangeTheLight() : void{
        $flashlight = new Flashlight($this->player, new LightLevelRegistry());
        $flashlight->update();

        // Another slot of the inventory: no light
        $this->inventory->setItem(5, VanillaBlocks::TORCH()->asItem());
        $flashlight->update();
        self::assertSame([], $this->takeSent());

        // Switching to that slot lights it up
        $this->inventory->setHeldItemIndex(5);
        $flashlight->update();
        self::assertSame(13, $flashlight->getLightLevel());
        $this->takeSent();

        // Glowstone in the off hand is brighter, so the light is sent again at the same position
        $this->offHand->setItem(0, VanillaBlocks::GLOWSTONE()->asItem());
        $flashlight->update();
        self::assertSame([
            [10, 65, -21, UpdateBlockPacket::DATA_LAYER_LIQUID, self::id(VanillaBlocks::AIR())],
            [10, 65, -21, UpdateBlockPacket::DATA_LAYER_LIQUID, self::light(14)],
        ], $this->takeSent());

        // Putting everything away removes the light block
        $this->offHand->clearAll();
        $this->inventory->clearAll();
        $flashlight->update();
        self::assertSame([[10, 65, -21, UpdateBlockPacket::DATA_LAYER_LIQUID, self::id(VanillaBlocks::AIR())]], $this->takeSent());
        self::assertSame(0, $flashlight->getLightLevel());
    }

    public function testLiquidMovesToTheLiquidLayer() : void{
        $water = VanillaBlocks::WATER();
        $this->blocks["10:65:-21"] = $water;
        $flashlight = new Flashlight($this->player, new LightLevelRegistry());
        $this->inventory->setItemInHand(VanillaBlocks::TORCH()->asItem());
        $flashlight->update();
        self::assertSame([
            [10, 65, -21, UpdateBlockPacket::DATA_LAYER_NORMAL, self::light(13)],
            [10, 65, -21, UpdateBlockPacket::DATA_LAYER_LIQUID, self::id($water)],
        ], $this->takeSent());

        $flashlight->close();
        self::assertSame([
            [10, 65, -21, UpdateBlockPacket::DATA_LAYER_LIQUID, self::id(VanillaBlocks::AIR())],
            [10, 65, -21, UpdateBlockPacket::DATA_LAYER_NORMAL, self::id($water)],
        ], $this->takeSent());
    }

    public function testCloseRemovesTheLightAndTheListeners() : void{
        $flashlight = new Flashlight($this->player, new LightLevelRegistry());
        $this->inventory->setItemInHand(VanillaBlocks::TORCH()->asItem());
        $flashlight->update();
        $this->takeSent();

        $flashlight->close();
        self::assertCount(1, $this->takeSent());
        self::assertCount(0, $this->inventory->getListeners());
        self::assertCount(0, $this->inventory->getHeldItemIndexChangeListeners());
        self::assertCount(0, $this->offHand->getListeners());

        // A second close sends nothing
        $flashlight->close();
        self::assertSame([], $this->takeSent());
    }

    public function testNoLightOutsideTheWorldHeight() : void{
        $this->playerPos = new Vector3(0, 319, 0);
        $flashlight = new Flashlight($this->player, new LightLevelRegistry());
        $this->inventory->setItemInHand(VanillaBlocks::TORCH()->asItem());
        $flashlight->update();
        self::assertSame([], $this->takeSent());
    }

    public function testPacketsAreEncodable() : void{
        $this->blocks["10:65:-21"] = VanillaBlocks::WATER();
        $flashlight = new Flashlight($this->player, new LightLevelRegistry());
        $this->inventory->setItemInHand(VanillaBlocks::TORCH()->asItem());
        $flashlight->update();
        $flashlight->close();
        $packets = $this->packets;
        self::assertCount(4, $packets);
        foreach($packets as $pk){
            $out = new ByteBufferWriter();
            $pk->encode($out);
            $copy = new UpdateBlockPacket();
            $in = new ByteBufferReader($out->getData());
            $copy->decode($in);
            self::assertSame(0, $in->getUnreadLength());
            self::assertSame($pk->blockRuntimeId, $copy->blockRuntimeId);
            self::assertSame($pk->dataLayerId, $copy->dataLayerId);
            self::assertSame($pk->flags, $copy->flags);
        }
    }

    public function testEveryLightLevelHasANetworkId() : void{
        $ids = [];
        for($level = 0; $level <= 14; ++$level){
            $ids[self::light($level)] = true;
        }
        self::assertCount(15, $ids, "Every light level must map to its own block state");
    }
}

/** @internal */
class TestPlayer extends Player{
    public PlayerInventory $inventory;
    public PlayerOffHandInventory $offHandInventory;
    public \Closure $positionProvider;

    public function getInventory() : PlayerInventory{ return $this->inventory; }

    public function getOffHandInventory() : PlayerOffHandInventory{ return $this->offHandInventory; }

    public function getEyeHeight() : float{ return 1.62; }

    public function getPosition() : Position{ return ($this->positionProvider)(); }

    public function __destruct(){}
}
