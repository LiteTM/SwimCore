<?php

namespace core\forms;

use dktapps\pmforms\FormIcon;
use dktapps\pmforms\MenuForm;
use dktapps\pmforms\MenuOption;
use pocketmine\form\Form;
use pocketmine\player\Player;

// Builder kept call-compatible with the old jojoe77777 SimpleForm so the 50+ call sites stay as they are; the form itself is a dktapps pmforms MenuForm.
// Callback gets (Player, ?mixed): the button's label if one was given, else its index, null when closed.
class SimpleForm implements Form
{

  private string $title = "";
  private string $content = "";
  /** @var MenuOption[] */
  private array $options = [];
  private array $labels = [];
  private ?MenuForm $built = null;

  public function __construct(private readonly ?\Closure $callback = null)
  {
  }

  public function setTitle(string $title): void
  {
    $this->title = $title;
  }

  public function setContent(string $content): void
  {
    $this->content = $content;
  }

  public function addButton(string $text, int $imageType = -1, string $imagePath = "", ?string $label = null): void
  {
    $icon = ($imageType !== -1 && $imagePath !== "") ? new FormIcon($imagePath, $imageType === 0 ? FormIcon::IMAGE_TYPE_PATH : FormIcon::IMAGE_TYPE_URL) : null;
    $this->labels[] = $label ?? count($this->options);
    $this->options[] = new MenuOption($text, $icon);
    $this->built = null;
  }

  private function build(): MenuForm
  {
    return $this->built ??= new MenuForm(
      $this->title,
      $this->content,
      $this->options,
      function (Player $player, int $selected): void {
        if ($this->callback !== null && array_key_exists($selected, $this->labels)) ($this->callback)($player, $this->labels[$selected]);
      },
      function (Player $player): void {
        if ($this->callback !== null && self::acceptsNull($this->callback)) ($this->callback)($player, null);
      }
    );
  }

  // some callbacks type their data as int/array, closing the form must not TypeError them
  public static function acceptsNull(\Closure $cb): bool
  {
    $param = (new \ReflectionFunction($cb))->getParameters()[1] ?? null;
    return $param === null || $param->allowsNull();
  }

  public function handleResponse(Player $player, $data): void
  {
    $this->build()->handleResponse($player, $data);
  }

  public function jsonSerialize(): mixed
  {
    return $this->build()->jsonSerialize();
  }

}
