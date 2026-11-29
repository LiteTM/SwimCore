<?php

namespace core\systems\player\components;

use core\custom\prefabs\boombox\KnockerBox;
use core\custom\prefabs\pearl\SwimPearlItem;
use core\database\SwimDB;
use core\SwimCore;
use core\systems\player\Component;
use core\systems\player\SwimPlayer;
use core\utils\InventoryUtil;
use pocketmine\utils\TextFormat;

class Kits extends Component
{

  private array $bedFight;
  private array $skywars;
  private array $bridge;
  private array $buhc;
  private array $fireball;
  private array $sg;

  // duel kit layouts edited in the lobby: mode => [slot => item state id]
  private array $layouts = [];
  private ?string $editingMode = null;

  // modes the lobby kit editor supports, with the duel's own kit function
  public const EDITABLE_MODES = ["nodebuff" => "Nodebuff", "midfight" => "Midfight", "boxing" => "Boxing"];

  public static function giveDefaultKit(string $mode, SwimPlayer $player): void
  {
    match ($mode) {
      "nodebuff" => InventoryUtil::potKit($player, false),
      "midfight" => (function () use ($player) {
        InventoryUtil::midfKit($player);
        // midfight rounds also hand out a pearl (slot 1) and knocker box (slot 2), include them so they can be placed
        $player->getInventory()->setItem(1, new SwimPearlItem($player));
        $box = (new KnockerBox())->asItem();
        $box->setCustomName(TextFormat::RESET . TextFormat::AQUA . "Knocker Box");
        $player->getInventory()->setItem(2, $box);
      })(),
      "boxing" => InventoryUtil::boxingKit($player),
      default => null,
    };
  }

  public function isEditing(): bool
  {
    return $this->editingMode !== null;
  }

  // clears the inventory and hands out the mode's kit to arrange; /savekit stores it
  public function startEditing(string $mode): void
  {
    if (!isset(self::EDITABLE_MODES[$mode])) return;
    $this->editingMode = $mode;
    $inv = $this->swimPlayer->getInventory();
    $inv->clearAll();
    self::giveDefaultKit($mode, $this->swimPlayer);
    $this->applyLayout($mode);
    $this->swimPlayer->sendMessage(TextFormat::AQUA . "Editing your " . self::EDITABLE_MODES[$mode] . " kit. Move items where you want them, then type "
      . TextFormat::WHITE . "/savekit" . TextFormat::AQUA . ". Use /lobby or /hub to cancel.");
  }

  // returns false if nothing was being edited
  public function saveEditing(): bool
  {
    if ($this->editingMode === null) return false;
    $layout = [];
    foreach ($this->swimPlayer->getInventory()->getContents() as $slot => $item) {
      $layout[$slot] = $item->getStateId();
    }
    $this->layouts[$this->editingMode] = $layout;
    $this->editingMode = null;
    $this->saveKits();
    return true;
  }

  public function cancelEditing(): void
  {
    $this->editingMode = null;
  }

  // rearranges the kit already in the inventory to the saved layout; items the layout doesn't mention keep a free slot
  public function applyLayout(string $mode): void
  {
    $layout = $this->layouts[$mode] ?? null;
    if (!is_array($layout) || $layout === []) return;
    $inv = $this->swimPlayer->getInventory();
    $size = $inv->getSize();
    $pool = [];
    foreach ($inv->getContents() as $item) {
      $pool[$item->getStateId()][] = $item;
    }
    $new = [];
    foreach ($layout as $slot => $stateId) {
      $slot = (int)$slot;
      if ($slot < 0 || $slot >= $size) continue;
      if (!empty($pool[$stateId])) $new[$slot] = array_shift($pool[$stateId]);
    }
    $free = 0;
    foreach ($pool as $items) {
      foreach ($items as $item) {
        while ($free < $size && isset($new[$free])) $free++;
        if ($free >= $size) break 2;
        $new[$free] = $item;
      }
    }
    $inv->setContents($new);
  }

  public function __construct(SwimCore $core, SwimPlayer $swimPlayer)
  {
    parent::__construct($core, $swimPlayer);

    // make the bedfight array default kit
    $this->bedFight = [
      'sword' => 0,
      'wool' => 1,
      'pickaxe' => 2,
      'axe' => 3,
      'shears' => 4
    ];

    // make the skywars array default kit
    $this->skywars = [
      'sword' => 0,
      'blocks' => 1,
      'bow' => 2,
      'pearl' => 3,
      'snowball' => 4,
      'gap' => 5,
      'pickaxe' => 6,
      'arrow' => 10,
      'knock' => 7,
      'throwing' => 8
    ];

    // bridge default kit
    $this->bridge = [
      'sword' => 0,
      'blocks1' => 1,
      'bow' => 2,
      'pickaxe' => 3,
      'blocks2' => 4,
      'apple' => 5,
      'arrow' => 6
    ];

    // buhc default kit
    $this->buhc = [
      'sword' => 0,
      'rod' => 1,
      'bow' => 2,
      'water1' => 3,
      'lava1' => 4,
      'wood1' => 5,
      'cobble1' => 6,
      'apple' => 7,
      'head' => 8,
      'water2' => 9,
      'lava2' => 10,
      'wood2' => 11,
      'cobble2' => 12,
      'axe' => 13,
      'pick' => 14,
      'arrow' => 15
    ];

    // make the fireball array default kit
    $this->fireball = [
      'sword' => 0,
      'wool' => 1,
      'pickaxe' => 2,
      'axe' => 3,
      'shears' => 4,
      'fireballs' => 5,
      'endstone' => 6,
      'ladder' => 7,
      'tnt' => 8,
    ];

    // make the sg array default kit
    $this->sg = [
      'sword' => 0,
      'bow' => 1,
      'web' => 2,
      'snowball' => 3,
      'arrow' => 4,
    ];
  }

  public function setKitDataRaw(string $mode, array $data): void
  {
    match ($mode) {
      'bedfight' => $this->bedFight = $data,
      'skywars' => $this->skywars = $data,
      'bridge' => $this->bridge = $data,
      'buhc' => $this->buhc = $data,
      'fireball' => $this->fireball = $data,
      'sg' => $this->sg = $data,
    };
  }

  public function setKitSlotData(string $mode, string $item, int $slot): void
  {
    match ($mode) {
      'bedfight' => $this->bedFight[$item] = $slot,
      'skywars' => $this->skywars[$item] = $slot,
      'bridge' => $this->bridge[$item] = $slot,
      'buhc' => $this->buhc[$item] = $slot,
      'fireball' => $this->fireball[$item] = $slot,
      'sg' => $this->sg[$item] = $slot,
      default => null
    };
  }

  public function getKitData(string $mode): ?array
  {
    return match ($mode) {
      'bedfight' => $this->bedFight,
      'skywars' => $this->skywars,
      'bridge' => $this->bridge,
      'buhc' => $this->buhc,
      'fireball' => $this->fireball,
      'sg' => $this->sg,
      default => null
    };
  }

  // Feels dumb to do this everytime a player logs off instead of just when they edit a kit.
  // Maybe a dirty flag for the play session would be better.
  public function saveKits(): void
  {
    SwimDB::upsert("Kits", $this->swimPlayer->getXuid(), [
      "bedfight" => $this->bedFight,
      "skywars" => $this->skywars,
      "bridge" => $this->bridge,
      "buhc" => $this->buhc,
      "fireball" => $this->fireball,
      "sg" => $this->sg,
      "layouts" => $this->layouts,
    ]);
  }

  public function load(): void
  {
    $row = SwimDB::get("Kits", $this->swimPlayer->getXuid());
    if ($row === null || !$this->swimPlayer->isConnected()) return;
    $this->bedFight = is_array($row['bedfight'] ?? null) ? $row['bedfight'] : $this->bedFight;
    $this->skywars = is_array($row['skywars'] ?? null) ? $row['skywars'] : $this->skywars;
    $this->bridge = is_array($row['bridge'] ?? null) ? $row['bridge'] : $this->bridge;
    $this->buhc = is_array($row['buhc'] ?? null) ? $row['buhc'] : $this->buhc;
    $this->fireball = is_array($row['fireball'] ?? null) ? $row['fireball'] : $this->fireball;
    $this->sg = is_array($row['sg'] ?? null) ? $row['sg'] : $this->sg;
    $this->layouts = is_array($row['layouts'] ?? null) ? $row['layouts'] : $this->layouts;
  }

}
