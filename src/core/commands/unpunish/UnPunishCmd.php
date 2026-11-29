<?php

namespace core\commands\unpunish;

use core\database\SwimDB;
use core\SwimCore;
use core\systems\player\SwimPlayer;
use CortexPE\Commando\BaseCommand;
use pocketmine\command\CommandSender;
use pocketmine\utils\TextFormat;

class UnPunishCmd extends BaseCommand
{

  private SwimCore $core;

  public function __construct(SwimCore $core)
  {
    $this->core = $core;
    $this->setPermission("use.staff");
    parent::__construct($core, "unpunish", "unpunish a player");
  }

  public function prepare(): void
  {
    $this->registerSubCommand(new UnbanCmd($this->core));
    $this->registerSubCommand(new UnmuteCmd($this->core));
  }

  public function onRun(CommandSender $sender, string $aliasUsed, array $args): void
  {
    $sender->sendMessage(TextFormat::RED . "Incorrect usage. Proper usage: /unpunish ban|mute, 'playerName'");
  }

  public static function punishmentLogic(CommandSender $sender, string $playerName, string $punishment, SwimCore $core): void
  {
    if (str_starts_with($punishment, "m")) {
      self::removePunishment($sender, $playerName, 'muted');
      self::unmuteInGame($playerName, $core);
    } elseif (str_starts_with($punishment, "b")) {
      self::removePunishment($sender, $playerName, 'banned');
    } else {
      $sender->sendMessage(TextFormat::RED . "Incorrect punishment type specified, must be ban or mute");
    }
  }

  private static function removePunishment(CommandSender $sender, string $playerName, string $type): void
  {
    $found = SwimDB::findByName("Punishments", $playerName);
    if ($found !== null) {
      [$xuid, $row] = $found;
      $row[$type] = 0;
      if (empty($row['banned']) && empty($row['muted'])) {
        SwimDB::delete("Punishments", $xuid);
      } else {
        SwimDB::upsert("Punishments", $xuid, [$type => 0]);
      }
    }
    $sender->sendMessage(TextFormat::GREEN . "Un" . $type . " " . $playerName);
  }

  private static function unmuteInGame(string $playerName, SwimCore $core): void
  {
    $player = $core->getServer()->getPlayerExact($playerName);
    if ($player instanceof SwimPlayer && $player->isOnline()) {
      $player->getChatHandler()->unMute();
    }
  }

  public function getPermission(): ?string
  {
    return "use.staff";
  }

}