<?php

namespace core\commands\debugCommands;

use core\custom\prefabs\bots\BotPlayer;
use core\custom\prefabs\bots\SimpleCombat;
use core\custom\prefabs\bots\SimpleFollow;
use core\custom\prefabs\bots\SimpleMover;
use core\scenes\duel\Duel;
use core\scenes\hub\Queue;
use core\SwimCore;
use core\systems\player\SwimPlayer;
use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\permission\DefaultPermissions;
use pocketmine\utils\TextFormat;

// /test [mode]: solo test duel. Duels only accept real players, so you are put on both sides (SwimCore's
// built-in solo-test path) and a bot that follows and fights you is spawned in the match.
// shortcut: the bot is not a duel participant, so killing it doesn't end the match; use /hub to leave.
class TestCmd extends Command
{

  private SwimCore $core;

  public function __construct(SwimCore $core)
  {
    parent::__construct("test", "Start a solo test duel against a bot that follows you", "/test [mode]");
    $this->core = $core;
    $this->setPermission("use.op");
  }

  public function execute(CommandSender $sender, string $commandLabel, array $args): bool
  {
    if (!$sender instanceof SwimPlayer || !$sender->hasPermission(DefaultPermissions::ROOT_OPERATOR)) {
      return true;
    }

    $current = $sender->getSceneHelper()?->getScene();
    if ($current instanceof Duel) {
      $sender->sendMessage(TextFormat::RED . "You are already in a duel, use /hub first");
      return true;
    }

    $queue = $this->core->getSystemManager()->getSceneSystem()->getScene("Queue");
    if (!$queue instanceof Queue) {
      $sender->sendMessage(TextFormat::RED . "Queue scene is not loaded");
      return true;
    }

    $mode = strtolower($args[0] ?? "nodebuff");
    $queue->publicDuelStart($sender, $sender, $mode); // messages the player itself on unknown mode / no map

    $duel = $sender->getSceneHelper()?->getScene();
    if (!$duel instanceof Duel) {
      $sender->sendMessage(TextFormat::RED . "Could not start a test duel for mode '$mode' (modes: nodebuff, midfight, boxing)");
      return true;
    }

    // same setup as /callbot follow combat
    $bot = new BotPlayer($sender->getLocation(), $duel);
    $eb = $bot->getEntityBehaviorManager();
    $eb->addBehavior(new SimpleMover($bot, $duel), "mover");
    $eb->addBehavior(new SimpleFollow($bot, $duel), "follow");
    $combat = new SimpleCombat($bot, $duel);
    $combat->setBotPlayer($bot);
    $eb->addBehavior($combat, "combat");

    $sender->sendMessage(TextFormat::GREEN . "Test duel started (" . $mode . "), a bot is following you. Use /hub to leave.");
    return true;
  }

}
