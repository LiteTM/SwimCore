<?php

namespace core\commands;

use core\scenes\hub\Hub;
use core\SwimCore;
use core\systems\player\SwimPlayer;
use pocketmine\command\Command;
use pocketmine\command\CommandSender;

// /lobby: practice lobby with lobby items (FFA, duels, kits...). Ends any duel you're in; party/event
// leaving is HubCmd::goHub's.
class LobbyCmd extends Command
{

  public function __construct(private readonly SwimCore $core)
  {
    parent::__construct("lobby", "Go to the practice lobby", "/lobby", ["l"]);
    $this->setPermission("use.all");
  }

  public function execute(CommandSender $sender, string $commandLabel, array $args): bool
  {
    if (!$sender instanceof SwimPlayer) return true;
    Hub::setPracticeLobby($sender, true);
    // no combat check: /lobby is meant to end a duel (leaving counts as elimination, the opponent wins)
    HubCmd::goHub($sender, false);
    return true;
  }

}
