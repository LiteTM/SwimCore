<?php

namespace core\systems\player\components;

use core\database\SwimDB;
use core\SwimCore;
use core\systems\player\Component;
use core\systems\player\SwimPlayer;
use core\utils\TimeHelper;
use jackmd\scorefactory\ScoreFactoryException;
use pocketmine\entity\effect\EffectInstance;
use pocketmine\entity\effect\VanillaEffects;
use pocketmine\network\mcpe\protocol\CameraShakePacket;
use pocketmine\network\mcpe\protocol\GameRulesChangedPacket;
use pocketmine\network\mcpe\protocol\SetTimePacket;
use pocketmine\network\mcpe\protocol\types\BoolGameRule;

class Settings extends Component
{

  private array $toggles;

  // these are class fields because much faster to look up as they are called on every tick almost
  private bool $dc = false;
  private bool $sprint = false;
  private int $scrimRole = 0;
  private int $shopType = 0;

  // Centralized definition of settings and their default values
  private const DEFAULTS = [
    'showCPS' => true,
    'showScoreboard' => true,
    'fullBright' => false,
    'duelInvites' => true,
    'partyInvites' => true,
    'showCords' => false,
    'showScoreTags' => true,
    'msg' => true,
    'pearl' => false, // animated pearl teleport animation
    'nhc' => false, // no hurt cam
    'dc' => false,
    'sprint' => false,
    'personalTime' => 1000, // default day time
    // scrim settings from here:
    'shopType' => 0, // default 0 for forms, 1 for chest UI style
    'scrimRole' => 0, // enum for scrim role for matchmaking (Banker, Staller, Rusher, Bower)
  ];

  public function __construct(SwimCore $core, SwimPlayer $swimPlayer)
  {
    parent::__construct($core, $swimPlayer);
    $this->toggles = self::DEFAULTS;
  }

  /**
   * @throws ScoreFactoryException
   */
  public function updateSettings(): void
  {
    // toggle viewable score tag cps for that player
    $this->swimPlayer->getClickHandler()->showCPS($this->getToggle('showCPS'));
    // turn on cords for that player
    $pk = new GameRulesChangedPacket();
    $pk->gameRules = ["showCoordinates" => new BoolGameRule($this->getToggle('showCords'), false)];
    $this->swimPlayer->getNetworkSession()->sendDataPacket($pk);
    // remove scoreboard if toggled on
    if (!$this->getToggle('showScoreboard')) {
      $this->swimPlayer->removeScoreboard();
    }
    $this->swimPlayer->getNetworkSession()->sendDataPacket(CameraShakePacket::create(0.00001, 3000000000000000000, CameraShakePacket::TYPE_ROTATIONAL, CameraShakePacket::ACTION_STOP)); // stop existing shake if present
    if ($this->getToggle('nhc')) {
      $this->swimPlayer->getNetworkSession()->sendDataPacket(CameraShakePacket::create(0.00001, 3000000000000000000, CameraShakePacket::TYPE_ROTATIONAL, CameraShakePacket::ACTION_ADD)); // hack to suppress hurt cam
    }
    // set time
    if ($this->getToggleInt('personalTime')) {
      $this->swimPlayer->getNetworkSession()->sendDataPacket(SetTimePacket::create($this->getToggleInt('personalTime') + 2000000000));
    }

    // set our quick booleans and integers
    $this->dc = $this->getToggle('dc');
    $this->sprint = $this->getToggle('sprint');
    $this->shopType = $this->getToggleInt('shopType');
    $this->scrimRole = $this->getToggleInt('scrimRole');

    // full bright is just night vision
    $this->refreshFullBright();
  }

  public function refreshFullBright(): void
  {
    $this->swimPlayer->getNetworkSession()->sendDataPacket(SetTimePacket::create($this->getToggleInt('personalTime') + 2000000000));
    if ($this->getToggle('fullBright')) {
      $this->swimPlayer->getEffects()->add(new EffectInstance(VanillaEffects::NIGHT_VISION(), TimeHelper::minutesToTicks(900), 1, false));
    } else {
      $this->swimPlayer->getEffects()->clear();
    }
  }

  public function dcPreventOn(): bool
  {
    return $this->dc;
  }

  public function isAutoSprint(): bool
  {
    return $this->sprint;
  }

  public function getShopType(): int
  {
    return $this->shopType;
  }

  public function getScrimRole(): int
  {
    return $this->scrimRole;
  }

  public function setToggle(string $setting, bool $state): void
  {
    if (isset($this->toggles[$setting])) {
      $this->toggles[$setting] = $state;
    }
  }

  public function setToggleInt(string $setting, int $state): void
  {
    if (isset($this->toggles[$setting])) {
      $this->toggles[$setting] = $state;
    }
  }

  public function getToggle(string $setting): ?bool
  {
    return $this->toggles[$setting] ?? null;
  }

  public function getToggleInt(string $setting): ?int
  {
    if (!isset($this->toggles[$setting])) return null;
    return (int)$this->toggles[$setting] ?? null;
  }

  /**
   * Save settings to the database (upsert).
   */
  public function saveSettings(): void
  {
    $values = [];
    foreach (self::DEFAULTS as $col => $default) {
      $values[$col] = (int)($this->toggles[$col] ?? $default);
    }
    SwimDB::upsert("Settings", $this->swimPlayer->getXuid(), $values);
  }

  /**
   * Load settings from storage (defaults if missing).
   * @throws ScoreFactoryException
   */
  public function load(): void
  {
    $data = SwimDB::get("Settings", $this->swimPlayer->getXuid()) ?? [];
    if (!$this->swimPlayer->isConnected() || !$this->swimPlayer->isOnline()) return;
    foreach (self::DEFAULTS as $key => $default) {
      $this->toggles[$key] = isset($data[$key]) ? (is_bool($default) ? (bool)$data[$key] : (int)$data[$key]) : $default;
    }
    $this->updateSettings();
  }

  public function getToggles(): array
  {
    return $this->toggles;
  }

}