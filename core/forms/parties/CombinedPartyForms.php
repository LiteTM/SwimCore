<?php

namespace core\forms\parties;

use core\SwimCore;
use core\systems\party\Party;
use core\systems\player\SwimPlayer;
use core\forms\SimpleForm;
use pocketmine\utils\TextFormat;

class CombinedPartyForms
{

  public static function combinedJoinInviteRequestForm(SwimCore $core, SwimPlayer $player, Party $party): void
  {
    $form = new SimpleForm(function (SwimPlayer $player, ?int $data = null) use ($core, $party) {
      if ($data === null) return;

      switch ($data) {
        case 0:
          FormPartyInvite::formPartyInvite($core, $player, $party);
          break;

        case 1:
          FormPartyInvite::formPartyRequests($core, $player, $party);
          break;
      }
    });

    $c = count($party->getJoinRequests());
    $txt = TextFormat::DARK_GRAY . "(" . TextFormat::WHITE . $c . TextFormat::DARK_GRAY . ")";

    $form->setTitle(TextFormat::AQUA . "Invite & Joins");
    $form->addButton(TextFormat::AQUA . "Invite Players", 0, "textures/items/name_tag");
    $form->addButton(TextFormat::AQUA . "Party Join Requests $txt", 0, "textures/items/paper");

    $player->sendForm($form);
  }

  public static function combinedDuelRequestForm(SwimCore $core, SwimPlayer $player, Party $party): void
  {
    $form = new SimpleForm(function (SwimPlayer $player, ?int $data = null) use ($core, $party) {
      if ($data === null) return;

      switch ($data) {
        case 0:
          FormPartyDuels::pickOtherPartyToDuel($core, $player, $party);
          break;

        case 1:
          FormPartyDuels::acceptPartyDuelRequests($player, $party);
          break;
      }
    });

    $c = count($party->getDuelRequests());
    $txt = TextFormat::DARK_GRAY . "(" . TextFormat::WHITE . $c . TextFormat::DARK_GRAY . ")";

    $form->setTitle(TextFormat::AQUA . "Duel Requests");
    $form->addButton(TextFormat::AQUA . "Send Duel Request", 0, "textures/items/iron_sword");
    $form->addButton(TextFormat::AQUA . "View Duel Requests $txt",0, "textures/items/book_writable");

    $player->sendForm($form);
  }

  public static function combinedPartyManagementForm(SwimCore $core, SwimPlayer $player, Party $party): void
  {
    $form = new SimpleForm(function (SwimPlayer $player, ?int $data = null) use ($core, $party) {
      if ($data === null) return;

      switch ($data) {
        case 0:
          FormPartySettings::baseSelection($core, $player, $party);
          break;

        case 1:
          FormPartyManagePlayers::listPlayers($core, $player, $party);
          break;

        case 2:
          FormPartyExit::formPartyLeave($core, $player, $party);
          break;
      }
    });

    $c = count($party->getPlayers());
    $txt = TextFormat::DARK_GRAY . "(" . TextFormat::WHITE . $c . TextFormat::DARK_GRAY . ")";

    $form->setTitle(TextFormat::AQUA . "Manage Party");
    $form->addButton(TextFormat::AQUA . "Party Settings", 0, "textures/items/comparator");
    $form->addButton(TextFormat::AQUA . "Manage Players $txt", 0, "textures/items/lead");
    $form->addButton(TextFormat::DARK_GRAY . "Leave Party", 0, "textures/items/door_wood");

    $player->sendForm($form);
  }

}