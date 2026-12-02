# Changelog

## Unreleased

### ♻️ Changes
- Config values are read with [presentkim/config-reader](https://github.com/presentkim-pm/config-reader): invalid values now log a warning with the full key and fall back to the default
- `update-delay` is rounded up to a whole tick instead of rounded down
- The light block is shown with a [client-block-utils](https://github.com/presentkim-pm/client-block-utils) overlay, so
  it is painted again when its chunk is sent again or the real block there changes, instead of disappearing until the
  player moves
- `Flashlight::createLightPackets()` and `Flashlight::createRestorePackets()` are removed; the overlay sends the packets

### 🔧 Development
- PHPStan level 9 with strict rules runs in CI (`composer analyse`).

## 2.1.0 (2026-12-01)

### ⚠️ Breaking changes (code API only, `config.yml` is unchanged)
- `utils\LightLevelCalculator` (static) is replaced by `LightLevelRegistry`, an instance owned by the plugin:
  `Main::getLightLevelRegistry()->set($item, $level)` / `->get($item)`.
- `FlashlightTask` is no longer created per player. The light of each player is a `Flashlight`, kept by
  `FlashlightManager` (`Main::getFlashlightManager()`), and one `FlashlightTask` updates them all.

### ⚡ Performance
- One repeating task for the whole server instead of one task per player.
- Only the liquid layer is sent for the light block, so moving sends 2 `UpdateBlockPacket`s instead of 4
  (the normal layer is sent too only when the player's head is in a liquid).
- Changes to inventory slots other than the held slot no longer trigger a light level recalculation.
- The network IDs of the light blocks are cached.

### 🐛 Fixes
- The light block was placed at the nearest block instead of the block of the player's head (the position was rounded
  with `+0.5` instead of floored), so it was often one block off and could end up inside a wall.
- The light block now follows the eye height, so it stays at the head while swimming or gliding.
- Players already online when the plugin is enabled (for example after a plugin reload) now get a flashlight.
- The light blocks are removed when the plugin is disabled.
- Switching the held slot is detected after the change instead of from the cancellable `PlayerItemHeldEvent`.
- The inventory listeners are removed when the player quits.
- No light block is sent above or below the world height.

## 2.0.0 (2026-11-27)

The Poggit plugin version for the original [pmmp/PocketMine-MP](https://github.com/pmmp/PocketMine-MP) 5.x is kept on the
[`legacy/pmmp-5.44`](https://github.com/presentkim-pm/FlashLight/tree/legacy/pmmp-5.44) branch.

### ⚠️ Breaking changes
- Targets [axolotl-pm/PocketMine-MP](https://github.com/axolotl-pm/PocketMine-MP) `5.51` (BedrockProtocol 64,
  Bedrock `1.26.60`) and **PHP 8.4+**.
- Distributed as a phar from GitHub Releases instead of Poggit.
- The light level of the light block is now calculated as `item light level - 1` (a torch gives a level 13 light
  block, a lava bucket 14). Because of an operator precedence bug it used to be `item light level & 14`
  (a torch gave 14, a lava bucket 14, and a level 13 item gave 12).
- `FlashlightTask::LIGHT_BLOCK` (unused) is removed.

### 🔄 Changes
- `composer.json` added (Composer is only used for development and testing); `plugin.yml` has
  `src-namespace-prefix`, and the sources moved from `src/kim/present/flashlight/` to `src/`.
- PHPUnit tests for the light level calculation and for the `UpdateBlockPacket`s the task sends, plus a class load test.
- Invalid `update-delay` / `item-light-levels` values in `config.yml` are reported in the console instead of crashing.

### 🐛 Fixes
- `config.yml` was never saved to the data folder (`saveDefaultConfig()` was missing), so the documented settings
  (`update-delay`, `item-light-levels`) could not be edited.
- The light block was left behind (as an invisible level 0 light block) when the player put the light source away. It
  is now restored to the real block.
- Quitting a player whose task had not been registered raised an undefined array key warning.
