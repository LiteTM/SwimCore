<?php

namespace core\forms\parties;

use core\SwimCore;
use core\systems\party\Party;
use core\systems\player\SwimPlayer;
use core\forms\SimpleForm;
use pocketmine\utils\TextFormat;

class FormPartyExit
{

  public static function formPartyDisband(SwimCore $core, SwimPlayer $player, Party $party): void
  {
    $form = new SimpleForm(function (SwimPlayer $player, $data) use ($core, $party) {
      if ($data === null) return;

      if ($data == 0 && $party) {
        $core->getSystemManager()->getPartySystem()->disbandParty($party);
      }
    });

    $form->setTitle(TextFormat::DARK_GRAY . "Disband Party");
    $form->setContent(TextFormat::DARK_GRAY . "Are you sure you want to disband the party?");
    $form->addButton("Yes");
    $form->addButton("No");
    $player->sendForm($form);
  }

  public static function formPartyLeave(SwimCore $core, SwimPlayer $player, Party $party): void
  {
    $form = new SimpleForm(function (SwimPlayer $player, $data) use ($core, $party) {
      if ($data === null) return;

      if ($data == 0 && $party) {
        $party->removePlayerFromParty($player);
        $party->partyMessage(TextFormat::WHITE . $player->getNicks()->getNick() . " has left the party. " . $party->formatSize());
      }
    });

    $msg = "Are you sure you want to leave the party? If you are the leader, a new leader will be selected. If the party becomes empty, it will be disbanded.";

    $form->setTitle(TextFormat::DARK_GRAY . "Leave Party");
    $form->setContent(TextFormat::DARK_GRAY . $msg);
    $form->addButton("Yes");
    $form->addButton("No");
    $player->sendForm($form);
  }

}