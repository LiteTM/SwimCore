<?php

namespace core\systems\player\components;

use core\database\SwimDB;
use core\SwimCore;
use core\systems\player\Component;
use core\systems\player\SwimPlayer;
use pocketmine\permission\DefaultPermissions;
use pocketmine\utils\TextFormat;

class Rank extends Component
{

  public const DEFAULT_RANK = 0;
  public const BOOSTER_RANK = 1;
  public const VIP = 2;
  public const MEDIA_RANK = 3;
  public const YOUTUBE_RANK = 4;
  public const FAMOUS_RANK = 5;
  public const MVP = 6;
  public const HELPER_RANK = 7;
  public const BUILDER_RANK = 8;
  public const MOD_RANK = 9;
  public const OWNER_RANK = 10;

  public static array $ranks = [
    TextFormat::WHITE . "Player", // 0 rank players are just called normal players
    TextFormat::DARK_PURPLE . "Booster", // 1
    TextFormat::AQUA . "VIP", // 2
    TextFormat::LIGHT_PURPLE . "Media", // 3
    TextFormat::RED . "You" . TextFormat::WHITE . "Tube", // 4
    TextFormat::GOLD . "Famous", // 5
    TextFormat::BLUE . "MVP", // 6
    TextFormat::DARK_GREEN . "Builder", // 7
    TextFormat::GREEN . "Helper", // 8
    TextFormat::RED . "Mod", // 9
    TextFormat::YELLOW . "Owner" // 10
  ];

  public static array $rankAbbreviations = [
    "", // no rank tag for default 0 rank
    TextFormat::DARK_PURPLE . "B",
    TextFormat::AQUA . "+",
    TextFormat::LIGHT_PURPLE . "M",
    TextFormat::RED . "Y" . TextFormat::WHITE . "T",
    TextFormat::GOLD . "F",
    TextFormat::BLUE . "++",
    TextFormat::GREEN . "H",
    TextFormat::DARK_GREEN . "B",
    TextFormat::RED . "M",
    TextFormat::YELLOW . "O"
  ];

  public static array $rankColors = [
    TextFormat::GRAY,
    TextFormat::DARK_PURPLE,
    TextFormat::AQUA,
    TextFormat::LIGHT_PURPLE,
    TextFormat::RED,
    TextFormat::GOLD,
    TextFormat::BLUE,
    TextFormat::GREEN,
    TextFormat::DARK_GREEN,
    TextFormat::RED,
    TextFormat::YELLOW
  ];

  private int $rank;

  public function __construct(SwimCore $core, SwimPlayer $swimPlayer)
  {
    parent::__construct($core, $swimPlayer);
    $this->rank = $swimPlayer->hasPermission(DefaultPermissions::ROOT_OPERATOR) ? self::OWNER_RANK : 0;
  }

  // basically a string to rank level function
  public static function getRankLevelFromPackageName(string $packageName): int
  {
    return match ($packageName) {
      "VIP" => self::VIP,
      "MVP" => self::MVP,
      default => self::DEFAULT_RANK
    };
  }

  public static function attemptRankUpgrade(string $xuid, int $rankLevel): void
  {
    // Query to update the player rank if the current rank is less than the provided rank level
    $row = SwimDB::get("Ranks", $xuid);
    if ($row !== null && (int)($row["playerRank"] ?? 0) < $rankLevel) {
      SwimDB::upsert("Ranks", $xuid, ["playerRank" => $rankLevel]);
    }
  }

  public function getRankLevel(): int
  {
    return $this->rank;
  }

  public static function getRankColor(int $rank): string
  {
    return self::$rankColors[$rank] ?? TextFormat::RESET;
  }

  public static function getRankNameString(int $rank): string
  {
    return self::$ranks[$rank] ?? TextFormat::RESET;
  }

  public static function getRankAbbreviationString(int $rank): string
  {
    return self::$rankAbbreviations[$rank] ?? TextFormat::RESET;
  }

  public function load(): void
  {
    $xuid = $this->swimPlayer->getXuid();
    $name = $this->swimPlayer->getName();
    $data = SwimDB::get("Ranks", $xuid);

    // player must be connected to load data
    if ($this->swimPlayer->isConnected()) {
      if ($data !== null) {
        $rank = (int)($data['playerRank'] ?? self::DEFAULT_RANK);
        $this->rank = $this->swimPlayer->hasPermission(DefaultPermissions::ROOT_OPERATOR) ? self::OWNER_RANK : $rank;
        // echo("The rank of player with XUID $xuid is $rank \n");
      } else {
        // echo("No rank found for player with XUID $xuid \n");
        $this->rank = $this->swimPlayer->hasPermission(DefaultPermissions::ROOT_OPERATOR) ? self::OWNER_RANK : self::DEFAULT_RANK;
        self::insertUpdateRankInDatabase($xuid, $name, 0);
      }
      // letting us know a root admin logged in because that's pretty important to log for security reasons
      // if ($this->rank == self::OWNER_RANK) CordHook::sendEmbed($name . " logged in and has Owner Rank", "Owner Rank Join Alert");
      // remember to update perms
      $this->updatePerms();
    }
  }

  private function updatePerms(): void
  {
    $staff = $this->rank >= Rank::MOD_RANK;
    $this->swimPlayer->setBasePermission("use.staff", $staff);
  }

  // For setting the rank but not updating it in the database. We do this when someone buys a rank on tebex, and they are already online.
  // Tebex has already updated their rank in the database, and since they are online we can just set the rank directly in server game memory for their session.
  public function setTempRank(int $rank): void
  {
    $this->rank = $rank;
    if ($this->swimPlayer->isOnline()) {
      $this->swimPlayer->sendMessage(TextFormat::GREEN . "Your Rank has been Updated to " . self::getRankNameString($rank));
      $this->updatePerms();
    }
  }

  // runs the temp rank function to set the rank in game server memory, then hits the database
  public function setOnlinePlayerRank(int $rank): void
  {
    $this->setTempRank($rank);
    self::insertUpdateRankInDatabase($this->swimPlayer->getXuid(), $this->swimPlayer->getName(), $rank);
  }

  // update the rank (can be used if player is offline just insert the player name)
  public static function setRankInDatabase(string $name, int $playerRank): void
  {
    $found = SwimDB::findByName("Ranks", $name);
    if ($found !== null) SwimDB::upsert("Ranks", $found[0], ["playerRank" => $playerRank]);
  }

  // insert or update the rank (all info needed)
  public static function insertUpdateRankInDatabase(string $xuid, string $name, int $playerRank): void
  {
    SwimDB::upsert("Ranks", $xuid, ["name" => $name, "playerRank" => $playerRank]);
  }

  // set the player's score tag to be of their rank (none if nicked)
  public function rankScoreTag(): void
  {
    if ($this->rank > 0 && !$this->swimPlayer->getNicks()->isNicked()) {
      $rankStr = self::getRankNameString($this->rank);
      $this->swimPlayer->setScoreTag(TextFormat::GRAY . "(" . $rankStr . TextFormat::GRAY . ")");
    } else {
      $this->swimPlayer->setScoreTag(""); // no score tag is set if no rank
    }
  }

  // set the player's name tag
  public function rankNameTag(): void
  {
    $rankStr = self::getRankNameString($this->rank);
    $rankColor = self::getRankColor($this->rank);
    if ($this->rank > 0) {
      $this->swimPlayer->setNameTag(TextFormat::GRAY . "[" . $rankStr . TextFormat::GRAY . "] " . $rankColor . $this->swimPlayer->getName());
    } else {
      $this->swimPlayer->setNameTag(TextFormat::GRAY . $this->swimPlayer->getName());
    }
  }

  // send a message in the format from being sent by a player
  public function rankChatFormat(string $message): string
  {
    return $this->rankString() . $this->swimPlayer->getCosmetics()->formatTag() . TextFormat::GRAY . " » " . TextFormat::WHITE . $message;
  }

  // return the rank string of a player
  public function rankString(): string
  {
    if ($this->rank == 0 || $this->swimPlayer->getNicks()->isNicked()) {
      return TextFormat::GRAY . $this->swimPlayer->getNicks()->getNick();
    }
    $rankStr = TextFormat::GRAY . "(" . self::getRankNameString($this->rank) . TextFormat::GRAY . ")";
    // $rankStr = TextFormat::GRAY . "[" . self::getRankAbbreviationString($this->rank) . TextFormat::GRAY . "]";
    return $rankStr . $this->swimPlayer->getCosmetics()->getNameColor() . " " . $this->swimPlayer->getName(); // should have cosmetics getChatColor()
  }

}