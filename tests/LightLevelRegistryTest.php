<?php

declare(strict_types=1);

namespace kim\present\flashlight\tests;

use kim\present\flashlight\LightLevelRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use pocketmine\block\VanillaBlocks;
use pocketmine\item\VanillaItems;

final class LightLevelRegistryTest extends TestCase{

    /** @return iterable<string, array{int, int}> */
    public static function lightBlockLevelProvider() : iterable{
        yield "no light" => [0, 0];
        yield "weakest light" => [1, 0];
        yield "torch" => [14, 13];
        yield "full light" => [15, 14];
        yield "out of range is clamped" => [40, 14];
        yield "negative is clamped" => [-3, 0];
    }

    #[DataProvider('lightBlockLevelProvider')]
    public function testToLightBlockLevel(int $itemLevel, int $expected) : void{
        self::assertSame($expected, LightLevelRegistry::toLightBlockLevel($itemLevel));
    }

    public function testGetUsesTheLightLevelOfTheBlock() : void{
        $registry = new LightLevelRegistry();
        self::assertSame(0, $registry->get(VanillaItems::APPLE()));
        self::assertSame(14, $registry->get(VanillaBlocks::TORCH()->asItem()));
        self::assertSame(15, $registry->get(VanillaBlocks::GLOWSTONE()->asItem()));
    }

    public function testGetUsesTheConfiguredLightLevel() : void{
        $registry = new LightLevelRegistry();
        $bucket = VanillaItems::LAVA_BUCKET();
        self::assertSame(0, $registry->get($bucket));
        $registry->set($bucket, 15);
        self::assertSame(15, $registry->get($bucket));
    }

    public function testSetClampsTheLightLevel() : void{
        $registry = new LightLevelRegistry();
        $registry->set(VanillaItems::NETHER_STAR(), 99);
        $registry->set(VanillaItems::APPLE(), -1);
        self::assertSame(15, $registry->get(VanillaItems::NETHER_STAR()));
        self::assertSame(0, $registry->get(VanillaItems::APPLE()));
    }

    public function testRegistriesAreIndependent() : void{
        $a = new LightLevelRegistry();
        $a->set(VanillaItems::NETHER_STAR(), 10);
        self::assertSame(0, (new LightLevelRegistry())->get(VanillaItems::NETHER_STAR()));
    }
}
