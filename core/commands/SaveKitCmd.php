<?php

namespace core\commands;

use core\scenes\hub\Hub;
use core\SwimCore;
use core\systems\player\SwimPlayer;
use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\utils\TextFormat;

// /savekit: finish a lobby kit edit (started from the Edit Kits item) and get the lobby items back
class SaveKitCmd extends Command
{

  public function __construct(private readonly SwimCore $core)
  {
    parent::__construct("savekit", "Save the kit you are editing", "/savekit");
    $this->setPermission("use.all");
  }

  public function execute(CommandSender $sender, string $commandLabel, array $args): bool
  {
    if (!$sender instanceof SwimPlayer) return true;
    $scene = $sender->getSceneHelper()?->getScene();
    if (!$scene instanceof Hub || !$sender->getKits()?->saveEditing()) {
      $sender->sendMessage(TextFormat::DARK_GRAY . "You are not editing a kit. Open Menu > Kit Editor in the lobby.");
      return true;
    }
    $scene->setHubKit($sender);
    $sender->sendMessage(TextFormat::AQUA . "Kit saved!");
    return true;
  }

}
