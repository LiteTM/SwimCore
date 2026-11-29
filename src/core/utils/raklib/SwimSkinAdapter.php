<?php

namespace core\utils\raklib;

use core\utils\SteveSkin;
use pocketmine\entity\Skin;
use pocketmine\network\mcpe\convert\LegacySkinAdapter;
use pocketmine\network\mcpe\protocol\types\skin\SkinData;

// Only difference from PocketMine's adapter: persona skins become Steve. Everything else uses PocketMine's own
// conversion, so it keeps up with protocol changes (the old copies here broke on renamed SkinData methods).
class SwimSkinAdapter extends LegacySkinAdapter
{

  public function fromSkinData(SkinData $data): Skin
  {
    if ($data->isPersona()) {
      return SteveSkin::getInstance()->getSkin();
    }
    return parent::fromSkinData($data);
  }

}
