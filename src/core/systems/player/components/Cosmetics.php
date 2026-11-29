<?php

namespace core\systems\player\components;

use core\custom\behaviors\player_event_behaviors\ParticleEmitter;
use core\database\SwimDB;
use core\SwimCore;
use core\systems\player\Component;
use core\systems\player\SwimPlayer;
use pocketmine\utils\TextFormat;

class Cosmetics extends Component
{

  private string $chatFormat = "";
  private string $killMessage = "{you} killed {other}";
  private string $tag = "";
  private string $hubParticleEffect = "";
  private string $selectedPet = "";
  private string $selectedHat = "";
  private string $selectedBackBling = "";

  private array $pets = array();
  private array $hats = array();
  private array $backBlings = array();

  public function refresh(): void
  {
    $this->setHubParticleEffect($this->hubParticleEffect); // this will recreate the particle emitter
  }

  public function formatTag(bool $space = true): string
  {
    if ($this->tag == "" || $this->swimPlayer->getNicks()->isNicked()) return "";

    $spacer = $space ? " " : "";
    return $spacer . TextFormat::GRAY . "[" . TextFormat::RESET . $this->tag . TextFormat::RESET . TextFormat::GRAY . "]";
  }

  // maybe name color shouldn't be bound to rank, but be a settable cosmetic
  public function getNameColor(): string
  {
    if ($this->swimPlayer->getNicks()->isNicked()) {
      return TextFormat::GRAY;
    }
    return Rank::getRankColor($this->swimPlayer->getRank()->getRankLevel());
  }

  public function tagNameTag(): void
  {
    if ($this->tag != "" && !$this->swimPlayer->getNicks()->isNicked()) {
      $this->swimPlayer->setNameTag(TextFormat::GRAY . "[" . TextFormat::RESET . $this->tag . TextFormat::RESET . TextFormat::GRAY . "] " . $this->getNameColor() . $this->swimPlayer->getName());
    } else {
      $this->swimPlayer->setNameTag($this->getNameColor() . $this->swimPlayer->getNicks()->getNick());
    }
  }

  public function killMessageLogic(SwimPlayer $killed): void
  {
    if ($this->shouldSendKillMessage()) {
      $this->core->getServer()->broadCastMessage($this->formatKillMessage($killed));
    }
  }

  public function formatKillMessage(SwimPlayer $killed): string
  {
    // Getting the color for the current player and the killed player.
    $color = $this->getNameColor();
    $killedColor = $killed->getCosmetics()->getNameColor();

    // Replacements - replacing placeholders with actual player names, prepended with their colors.
    $search = ["{you}", "{other}"];
    $replace = [TextFormat::RESET . $color . $this->swimPlayer->getName() . TextFormat::RESET, TextFormat::RESET . $killedColor . $killed->getNicks()->getNick() . TextFormat::RESET];

    // Returning the formatted kill message.
    return "» " . str_replace($search, $replace, $this->killMessage);
  }

  public function setTag(string $string): void
  {
    $this->tag = $string;
  }

  public function getTag(): string
  {
    return $this->tag;
  }

  public function shouldSendKillMessage(): bool
  {
    return !$this->swimPlayer->getNicks()?->isNicked() && $this->killMessage !== "{you} killed {other}";
  }

  public function getChatFormat(): string
  {
    return $this->chatFormat == "" ? "white" : $this->chatFormat;
  }

  public function setChatFormat(string $chatFormat): void
  {
    $this->chatFormat = $chatFormat;
  }

  public function setKillMessage(string $message): void
  {
    $this->killMessage = $message;
  }

  public function getKillMessage(): string
  {
    return $this->killMessage;
  }

  public function getHubParticleEffect(): string
  {
    return $this->hubParticleEffect;
  }

  public function setHubParticleEffect(string $effect): void
  {
    $this->hubParticleEffect = $effect;
    $manager = $this->swimPlayer->getEventBehaviorComponentManager();
    $manager->removeComponent("particleEmitter");
    // Only custom PocketMine fork has Protocol Particles for what we want
    if (SwimCore::$isNetherGames && $this->hubParticleEffect != "") {
      $manager->registerComponent(new ParticleEmitter($this->core, $this->swimPlayer));
    }
  }

  // Retrieves all the cosmetic data for this player
  public function load(): void
  {
    $data = SwimDB::get("Cosmetics", $this->swimPlayer->getXuid());
    if ($data === null || !$this->swimPlayer->isConnected()) return;
    $this->tag = (string)($data['tag'] ?? $this->tag);
    $this->chatFormat = (string)($data['chatFormat'] ?? $this->chatFormat);
    $this->killMessage = (string)($data['killMessage'] ?? $this->killMessage);
    $this->hubParticleEffect = (string)($data['hubParticleEffect'] ?? $this->hubParticleEffect);
    $this->selectedPet = (string)($data['selectedPet'] ?? $this->selectedPet);
    $this->selectedHat = (string)($data['selectedHat'] ?? $this->selectedHat);
    $this->selectedBackBling = (string)($data['selectedBackBling'] ?? $this->selectedBackBling);
    $this->pets = is_array($data['pets'] ?? null) ? $data['pets'] : $this->pets;
    $this->hats = is_array($data['hats'] ?? null) ? $data['hats'] : $this->hats;
    $this->backBlings = is_array($data['backBlings'] ?? null) ? $data['backBlings'] : $this->backBlings;
  }

  // Saves all the cosmetic data for this player
  public function saveData(): void
  {
    SwimDB::upsert("Cosmetics", $this->swimPlayer->getXuid(), [
      "name" => $this->swimPlayer->getName(),
      "chatFormat" => $this->chatFormat,
      "tag" => $this->tag,
      "killMessage" => $this->killMessage,
      "hubParticleEffect" => $this->hubParticleEffect,
      "selectedPet" => $this->selectedPet,
      "selectedHat" => $this->selectedHat,
      "selectedBackBling" => $this->selectedBackBling,
      "pets" => $this->pets,
      "hats" => $this->hats,
      "backBlings" => $this->backBlings,
    ]);
  }

}
