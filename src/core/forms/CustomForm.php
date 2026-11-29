<?php

namespace core\forms;

use dktapps\pmforms\CustomForm as PmCustomForm;
use dktapps\pmforms\CustomFormResponse;
use dktapps\pmforms\element\CustomFormElement;
use dktapps\pmforms\element\Dropdown;
use dktapps\pmforms\element\Input;
use dktapps\pmforms\element\Label;
use dktapps\pmforms\element\Slider;
use dktapps\pmforms\element\Toggle;
use pocketmine\form\Form;
use pocketmine\player\Player;

// Builder kept call-compatible with the old jojoe77777 CustomForm; the form itself is a dktapps pmforms CustomForm.
// Callback gets (Player, ?array): values keyed by element label if given, else element index (labels give null), null when closed.
class CustomForm implements Form
{

  private string $title = "";
  /** @var CustomFormElement[] */
  private array $elements = [];
  private array $keys = [];
  private ?PmCustomForm $built = null;

  public function __construct(private readonly ?\Closure $callback = null)
  {
  }

  public function setTitle(string $title): void
  {
    $this->title = $title;
  }

  private function add(CustomFormElement $element, ?string $label): void
  {
    $this->keys[] = $label ?? count($this->elements);
    $this->elements[] = $element;
    $this->built = null;
  }

  private function name(): string
  {
    return (string)count($this->elements);
  }

  public function addLabel(string $text, ?string $label = null): void
  {
    $this->add(new Label($this->name(), $text), $label);
  }

  public function addToggle(string $text, ?bool $default = null, ?string $label = null): void
  {
    $this->add(new Toggle($this->name(), $text, (bool)$default), $label);
  }

  public function addSlider(string $text, int $min, int $max, int $step = -1, int $default = -1, ?string $label = null): void
  {
    if ($max < $min) [$min, $max] = [$max, $min];
    $default = ($default < $min || $default > $max) ? $min : $default; // pmforms throws on out-of-range defaults
    $this->add(new Slider($this->name(), $text, $min, $max, $step > 0 ? $step : 1, $default), $label);
  }

  public function addDropdown(string $text, array $options, ?int $default = null, ?string $label = null): void
  {
    $options = array_values(array_map('strval', $options));
    if ($options === []) $options = ["-"]; // pmforms throws on empty dropdowns
    $default = isset($options[(int)$default]) ? (int)$default : 0;
    $this->add(new Dropdown($this->name(), $text, $options, $default), $label);
  }

  public function addInput(string $text, string $placeholder = "", ?string $default = null, ?string $label = null): void
  {
    $this->add(new Input($this->name(), $text, $placeholder, (string)$default), $label);
  }

  private function build(): PmCustomForm
  {
    return $this->built ??= new PmCustomForm(
      $this->title,
      $this->elements,
      function (Player $player, CustomFormResponse $response): void {
        if ($this->callback === null) return;
        $all = $response->getAll();
        $data = [];
        foreach ($this->elements as $i => $element) {
          $data[$this->keys[$i]] = $element instanceof Label ? null : ($all[$element->getName()] ?? null);
        }
        ($this->callback)($player, $data);
      },
      function (Player $player): void {
        if ($this->callback !== null && SimpleForm::acceptsNull($this->callback)) ($this->callback)($player, null);
      }
    );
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
