<?php

namespace core\scenes\hub;

use core\commands\cosmetic\CosmeticsCommand;
use core\custom\behaviors\player_event_behaviors\MaxDistance;
use core\custom\prefabs\hub\HubEntities;
use core\custom\prefabs\hub\ServerSelectorCompass;
use core\forms\hub\FormDuelRequests;
use core\forms\hub\FormDuels;
use core\forms\hub\FormEventCreate;
use core\forms\hub\FormFFA;
use core\forms\hub\FormSettings;
use core\forms\hub\FormSpectate;
use core\forms\parties\FormPartyCreate;
use core\systems\player\components\Kits;
use core\systems\player\components\Rank;
use core\systems\player\SwimPlayer;
use core\systems\scene\Scene;
use core\utils\BehaviorEventEnum;
use core\utils\InventoryUtil;
use core\utils\PositionHelper;
use core\forms\SimpleForm;
use jackmd\scorefactory\ScoreFactory;
use jackmd\scorefactory\ScoreFactoryException;
use pocketmine\block\Block;
use pocketmine\block\VanillaBlocks;
use pocketmine\event\block\BlockPlaceEvent;
use pocketmine\event\player\PlayerItemUseEvent;
use pocketmine\item\Item;
use pocketmine\item\ItemTypeIds;
use pocketmine\item\VanillaItems;
use pocketmine\network\mcpe\protocol\LevelEventPacket;
use pocketmine\network\mcpe\protocol\types\LevelEvent;
use pocketmine\player\GameMode;
use pocketmine\Server;
use pocketmine\utils\TextFormat;
use ReflectionException;

class Hub extends Scene
{

  public static function AutoLoad(): bool
  {
    return true;
  }

  /**
   * @throws ReflectionException
   */
  function init(): void
  {
    $this->registerCanceledEvents([
      BehaviorEventEnum::ENTITY_DAMAGE_EVENT,
      BehaviorEventEnum::ENTITY_DAMAGE_BY_ENTITY_EVENT,
      BehaviorEventEnum::ENTITY_DAMAGE_BY_CHILD_ENTITY_EVENT,
      BehaviorEventEnum::PLAYER_DROP_ITEM_EVENT,
      BehaviorEventEnum::PROJECTILE_LAUNCH_EVENT,
      BehaviorEventEnum::BLOCK_BREAK_EVENT,
      BehaviorEventEnum::BLOCK_PLACE_EVENT,
      BehaviorEventEnum::PLAYER_ITEM_CONSUME_EVENT
    ]);

    $this->setWorld($this->core->getHubWorld());

    // spawn in our hub entities for the scene
    HubEntities::spawnToScene($this);
  }

  public function playerAdded(SwimPlayer $player): void
  {
    $player->getEventBehaviorComponentManager()?->clear(false);
    InventoryUtil::fullPlayerReset($player);
    $player->getEventBehaviorComponentManager()->registerComponent(new MaxDistance("max", $this->core, $player));
    $this->restart($player);
    if ($player->getRank()?->getRankLevel() ?? 0 >= Rank::BOOSTER_RANK) $player->setAllowFlight(true);
  }

  // when leaving the hub we remove any duel invites they sent to any players who are in the hub
  public function playerRemoved(SwimPlayer $player): void
  {
    $player->getKits()?->cancelEditing();
    $name = $player->getName();
    if (!$player->isConnected()) unset(self::$inPracticeLobby[$name]);
    foreach ($this->players as $plr) {
      if ($plr instanceof SwimPlayer) {
        if ($plr !== $player) {
          $plr->getInvites()->prunePlayerFromDuelInvites($name);
        }
      }
    }
  }

  public function restart(SwimPlayer $swimPlayer): void
  {
    $this->teleportToHub($swimPlayer);
    $this->setHubKit($swimPlayer);
    $this->setHubTags($swimPlayer);
    $swimPlayer->getCosmetics()->refresh();
    $swimPlayer->setGamemode(GameMode::ADVENTURE);
    $swimPlayer->getNetworkSession()->sendDataPacket(LevelEventPacket::create(LevelEvent::STOP_RAIN, 10000, null));
  }

  private function teleportToHub(SwimPlayer $player): void
  {
    $hub = $this->core->getHubWorld();
    $safeSpawn = $hub->getSafeSpawn();
    $player->teleport(PositionHelper::centerPosition($safeSpawn), 90, 0);
  }

  // players who picked the practice lobby (/lobby or "Local Practice") keep lobby items instead of the region compass
  private static array $inPracticeLobby = []; // name => true

  public static function setPracticeLobby(SwimPlayer $player, bool $on): void
  {
    if ($on) self::$inPracticeLobby[$player->getName()] = true;
    else unset(self::$inPracticeLobby[$player->getName()]);
  }

  public function setHubKit(SwimPlayer $player): void
  {
    $player->getKits()?->cancelEditing(); // getting hub items again ends any unfinished kit edit
    $inventory = $player->getInventory();
    $inventory->setHeldItemIndex(4);
    $inventory->clearAll();
    if ($this->core->getRegionInfo()->isHub() && !isset(self::$inPracticeLobby[$player->getName()])) {
      // region selector: just the compass in the middle, plus cosmetics and settings
      $compass = new ServerSelectorCompass();
      $inventory->setItem(4, self::hubItem($compass, TextFormat::AQUA, "Select Region", "Pick a server, or Local Practice"));
      $inventory->setItem(8, self::menuItem());
    } else {
      self::giveLobbyKit($player);
    }
  }

  // full practice lobby items, used by non-hub regions, /lobby and the "Local Practice" selector entry.
  // Every item only reacts to right-click (sceneItemUseEvent), none can be placed, equipped or thrown.
  public static function giveLobbyKit(SwimPlayer $player): void
  {
    $inventory = $player->getInventory();
    $inventory->clearAll();
    $inventory->setHeldItemIndex(0);
    // play items on the left, social/menu on the right; everything else lives in the Menu star
    $inventory->setItem(0, self::hubItem(VanillaItems::IRON_SWORD()->setUnbreakable(), TextFormat::AQUA, "Duels", "Queue a 1v1"));
    $inventory->setItem(1, self::hubItem(VanillaItems::DIAMOND_SWORD()->setUnbreakable(), TextFormat::WHITE, "Free For All", "Jump into an arena"));
    $inventory->setItem(7, self::hubItem(VanillaItems::NAME_TAG(), TextFormat::WHITE, "Party", "Play with friends"));
    $inventory->setItem(8, self::menuItem());
  }

  private static function menuItem(): Item
  {
    return self::hubItem(VanillaItems::NETHER_STAR(), TextFormat::AQUA, "Menu", "Requests, spectate, events, kits, cosmetics, settings");
  }

  // everything that isn't Duels/FFA/Party, one tap away
  public function lobbyMenu(SwimPlayer $swimPlayer): void
  {
    $form = new SimpleForm(function (SwimPlayer $player, $data) {
      if (!is_string($data) || !$player->getSceneHelper()?->getScene() instanceof Hub) return;
      match ($data) {
        "requests" => FormDuelRequests::duelSelectionBase($this->core, $player),
        "spectate" => FormSpectate::spectateSelectionForm($this->core, $player),
        "events" => FormEventCreate::eventBaseForm($this->core, $player),
        "kits" => self::editKitConfirm($player),
        "cosmetics" => ($player->getRank()?->getRankLevel() ?? 0) >= Rank::VIP // same rule as /cosmetics
          ? CosmeticsCommand::cosmeticsForm($player)
          : $player->sendMessage(TextFormat::WHITE . "Cosmetics need VIP or MVP rank."),
        "settings" => FormSettings::settingsForm($player),
        default => null,
      };
    });
    $form->setTitle(TextFormat::WHITE . "Menu");
    $form->addButton(TextFormat::AQUA . "Duel Requests", 0, "textures/items/paper", "requests");
    $form->addButton(TextFormat::AQUA . "Spectate", 0, "textures/items/spyglass", "spectate");
    $form->addButton(TextFormat::AQUA . "Events", 0, "textures/items/nether_star", "events");
    $form->addButton(TextFormat::AQUA . "Kit Editor", 0, "textures/items/book_normal", "kits");
    $form->addButton(TextFormat::AQUA . "Cosmetics", 0, "textures/items/blaze_powder", "cosmetics");
    $form->addButton(TextFormat::AQUA . "Settings", 0, "textures/items/clock_item", "settings");
    $swimPlayer->sendForm($form);
  }

  // one consistent look: bold colored name + a single gray line saying what it does
  public static function hubItem(Item $item, string $color, string $name, string $description): Item
  {
    return $item
      ->setCustomName(TextFormat::RESET . TextFormat::BOLD . $color . $name . TextFormat::RESET . TextFormat::DARK_GRAY . " (Right Click)")
      ->setLore([TextFormat::RESET . TextFormat::GRAY . $description]);
  }

  // Nick component uses this
  public static function setHubTags(SwimPlayer $swimPlayer): void
  {
    // $swimPlayer->genericNameTagHandling();
    $swimPlayer->getCosmetics()->tagNameTag();
    $swimPlayer->getRank()->rankScoreTag();
  }

  // at scene update we call the scoreboard behavior function

  /**
   * @throws ScoreFactoryException
   */
  function updateSecond(): void
  {
    foreach ($this->players as $player) {
      $this->hubBoard($player);
    }
  }

  /**
   * @throws ScoreFactoryException
   */
  private function hubBoard(SwimPlayer $swimPlayer): void
  {
    $player = $swimPlayer;
    if ($swimPlayer->isScoreboardEnabled()) {
      try {
        $swimPlayer->refreshScoreboard(TextFormat::AQUA . "Swimgg.club");
        ScoreFactory::sendObjective($player);
        $ping = $swimPlayer->getNslHandler()->getPing();
        if ($this->core->getRegionInfo()->isHub()) {
          ScoreFactory::setScoreLine($player, 1, " §7Ping: §f" . $ping);
          ScoreFactory::setScoreLine($player, 2, " §bdiscord.gg/§bswim");
          ScoreFactory::setScoreLine($player, 3, " §bswimgg.§bclub");
          $line = 4;
          foreach ($this->core->getCommunicator()->getAllRegionPlayers() as $region => $players) {
            $numPlayers = isset($players) ? count(value: $players) : "§COffline";
            ScoreFactory::setScoreLine($player, $line, " §b" . $region . ":§f " . $numPlayers);
            $line++;
          }
        } else {
          // variables needed
          $onlineCount = count($player->getServer()->getOnlinePlayers());
          $maxPlayers = $player->getServer()->getMaxPlayers();
          // define lines
          ScoreFactory::setScoreLine($player, 1, " §7Online: §f" . $onlineCount . "§7 / §b" . $maxPlayers);
          ScoreFactory::setScoreLine($player, 2, " §7Ping: §f" . $ping);
          ScoreFactory::setScoreLine($player, 3, " §7Queued: §f" . $this->sceneSystem->getQueuedCount());
          ScoreFactory::setScoreLine($player, 4, " §7In Duel: §f" . $this->sceneSystem->getInDuelsCount());
          ScoreFactory::setScoreLine($player, 5, " §7In FFA: §f" . $this->sceneSystem->getInFFACount());
          ScoreFactory::setScoreLine($player, 6, " §bswimgg.§bclub");
          ScoreFactory::setScoreLine($player, 7, " §bdiscord.gg/§bswim");
        }
        // send lines
        ScoreFactory::sendLines($player);
      } catch (ScoreFactoryException $e) {
        Server::getInstance()->getLogger()->info($e->getMessage());
      }
    }
  }

  // when placing cake
  public function sceneBlockPlaceEvent(BlockPlaceEvent $event, SwimPlayer $swimPlayer): void
  {
    foreach ($event->getTransaction()->getBlocks() as [$x, $y, $z, $block]) {
      if ($block instanceof Block) {
        if ($block->getTypeId() == VanillaBlocks::CAKE()->getTypeId()) {
          FormPartyCreate::partyBaseForm($this->core, $swimPlayer);
        }
      }
    }
    $event->cancel();
  }

  // using hub items to open forms
  public function sceneItemUseEvent(PlayerItemUseEvent $event, SwimPlayer $swimPlayer): void
  {
    $item = $event->getItem();

    // editing a kit: the kit's items must not open lobby menus or be used (pots, pearls)
    if ($swimPlayer->getKits()?->isEditing()) {
      $event->cancel();
      return;
    }

    // party items instead
    $sh = $swimPlayer->getSceneHelper();
    if ($sh?->isInParty()) {
      $sh->getParty()?->partyItemHandle($swimPlayer, $item);
      return;
    }

    switch ($item->getTypeId()) {
      case ItemTypeIds::IRON_SWORD:
        FormDuels::duelBaseForm($swimPlayer);
        break;
      case ItemTypeIds::DIAMOND_SWORD:
        FormFFA::ffaSelectionForm($swimPlayer);
        break;
      case ItemTypeIds::NAME_TAG:
        FormPartyCreate::partyBaseForm($this->core, $swimPlayer);
        break;
      case ItemTypeIds::NETHER_STAR:
        $this->lobbyMenu($swimPlayer);
        break;
    }
  }

  public static function editKitConfirm(SwimPlayer $swimPlayer): void
  {
    // edit in place in the lobby (this fork has no KitEditor scene)
    $form = new SimpleForm(function (SwimPlayer $player, $data) {
      if (!is_string($data) || !isset(Kits::EDITABLE_MODES[$data])) return;
      if (!$player->getSceneHelper()?->getScene() instanceof Hub) return;
      $player->getKits()?->startEditing($data);
    });

    $form->setTitle("Kit Editor");
    $form->setContent("Pick a kit to arrange:");
    foreach (Kits::EDITABLE_MODES as $mode => $display) {
      $form->addButton(TextFormat::AQUA . $display, -1, "", $mode);
    }
    $swimPlayer->sendForm($form);
  }

} // class Hub
