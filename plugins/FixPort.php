<?php
/**
 * @name FixPort
 * @main FixPort\Main
 * @version 1.0.0
 * @api 2.0.0
 */
namespace FixPort;

class Main extends \pocketmine\plugin\PluginBase{
	public function onEnable(){
		// izinkan pemain masuk lewat tunnel yang port publiknya berbeda
		foreach($this->getServer()->getNetwork()->getInterfaces() as $i){
			if($i instanceof \pocketmine\network\RakLibInterface){ $i->setPortCheck(false); $this->getLogger()->info("FixPort aktif"); }
		}
	}
}
