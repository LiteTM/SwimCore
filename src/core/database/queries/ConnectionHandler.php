<?php

namespace core\database\queries;

use core\database\SwimDB;
use core\systems\player\SwimPlayer;
use core\utils\cordhook\CordHook;
use core\utils\TimeHelper;
use pocketmine\utils\TextFormat as TF;

class ConnectionHandler
{

  public static function handlePlayerJoin(SwimPlayer $player): void
  {
    $name = $player->getName();
    $xuid = $player->getXuid();
    SwimDB::upsert("Connections", $xuid, ["name" => $name]);
    self::checkPunishments($player, $xuid);
  }

  public static function updateDiscordLink(string $xuid, string $discordId): void
  {
    SwimDB::upsert("Discord", $xuid, ["id" => $discordId]);
  }

  public static function removeDiscordLink(string $xuid): void
  {
    SwimDB::delete("Discord", $xuid);
  }

  public static function getDiscordLink(string $xuid, callable $cb): void
  {
    $cb((string)(SwimDB::get("Discord", $xuid)["id"] ?? ""));
  }

  private static function checkPunishments(SwimPlayer $swimPlayer, string $xuid): void
  {
    $row = SwimDB::get("Punishments", $xuid);
    if ($row !== null) {
      if (self::checkBan($xuid, $row)) {
        $timeString = TimeHelper::formatTime((int)$row['unbanTime'] - time());
        $money = "\n" . TF::BLUE . "Purchase Unban at " . TF::AQUA . "swim.tebex.io" . TF::GRAY . " | " . TF::BLUE . "Support: " . TF::AQUA . "discord.gg/swim";
        $banMessage = TF::RED . "You are Banned for: " . TF::YELLOW . ($row['banReason'] ?? "") . "\n" . TF::GOLD . "Ban expires in " . $timeString . $money;
        $swimPlayer->kick("banned player connection rejected", null, $banMessage);
        return;
      }
      if (self::checkMute($xuid, $row)) {
        $swimPlayer->getChatHandler()?->setMute((string)($row['muteReason'] ?? ""), (int)$row['unmuteTime']);
      } else {
        SwimDB::delete("Punishments", $xuid); // nothing active left
      }
    }

    if ($swimPlayer->isOnline()) {
      $server = $swimPlayer->getServer();
      $msg = $swimPlayer->getName() . " Logged in! (" . count($server->getOnlinePlayers()) . "/" . $server->getMaxPlayers() . ")";
      CordHook::sendEmbed($msg, "Microsoft Telemetry", "Made by Swim Services", 0x66CC66);
      $swimPlayer->loadData();
    }
  }

  private static function checkMute(string $xuid, array $row): bool
  {
    if (empty($row['muted'])) return false;
    if ((int)($row['unmuteTime'] ?? 0) > time()) return true;
    SwimDB::upsert("Punishments", $xuid, ["muted" => 0, "unmuteTime" => null]);
    return false;
  }

  private static function checkBan(string $xuid, array $row): bool
  {
    if (empty($row['banned'])) return false;
    if ((int)($row['unbanTime'] ?? 0) > time()) return true;
    SwimDB::upsert("Punishments", $xuid, ["banned" => 0, "unbanTime" => null]);
    return false;
  }

}
