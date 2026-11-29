<?php

namespace core\forms\hub;

use core\scenes\hub\Hub;
use core\SwimCore;
use core\systems\player\SwimPlayer;
use core\forms\SimpleForm;
use pocketmine\utils\TextFormat;

class FormServerSelector
{

  private const LOCAL = "__local__";

  public static function serverSelectorForm(SwimPlayer $player, SwimCore $core): void
  {
    $regions = $core->getCommunicator()->getOtherRegions();
    $form = new SimpleForm(function (SwimPlayer $player, $data) use ($regions) {
      if ($data === null) {
        return;
      }

      // fake region: stay on this server and get the full practice lobby
      if ($data === self::LOCAL) {
        Hub::setPracticeLobby($player, true);
        $player->getSceneHelper()?->setNewScene("Hub"); // already in Hub -> restart -> lobby items
        $player->sendMessage(TextFormat::AQUA . "Joined " . TextFormat::WHITE . "Local Practice");
        return;
      }

      $region = $regions[$data] ?? null;
      if (isset($region)) {
        $player->sendMessage(TextFormat::AQUA . "Joining " . TextFormat::WHITE . $region->displayName);
        $player->transfer($region->ip, $region->port);
      }
    });

    $form->setTitle(TextFormat::AQUA . "Select Server Region");

    $form->addButton(TextFormat::AQUA . "Local Practice | " . TextFormat::WHITE . count($core->getServer()->getOnlinePlayers()), -1, "", self::LOCAL);
    foreach ($regions as $key => $region) {
      $players = $core->getCommunicator()->getRegionPlayers($key);
      $form->addButton(TextFormat::AQUA . $region->displayName . " | " . TextFormat::WHITE . (isset($players) ? count($players) : TextFormat::DARK_GRAY . "Offline"), -1, "", (string)$key);
    }

    $player->sendForm($form);
  }
}
