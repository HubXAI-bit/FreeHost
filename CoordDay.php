<?php
/**
 * @name CoordDay
 * @main CoordDay\Main
 * @version 1.1.0
 * @api 2.0.0
 */
namespace CoordDay;

use pocketmine\command\{Command, CommandSender, PluginCommand};

class Main extends \pocketmine\plugin\PluginBase{
	private $hide = [];
	public function onEnable(){
		$this->getServer()->getCommandMap()->register("coordday", new PluginCommand("coord", $this));
		$this->getServer()->getScheduler()->scheduleRepeatingTask(new Tick($this), 10);
		$this->getLogger()->info("CoordDay aktif");
	}
	public function onCommand(CommandSender $s, Command $c, $label, array $a){
		$n = strtolower($s->getName());
		if(isset($this->hide[$n])) unset($this->hide[$n]); else $this->hide[$n] = true;
		$s->sendMessage("Koordinat " . (isset($this->hide[$n]) ? "disembunyikan" : "ditampilkan"));
		return true;
	}
	public function show(){
		foreach($this->getServer()->getOnlinePlayers() as $p){
			if(isset($this->hide[strtolower($p->getName())]) || strpos($p->getLevel()->getFolderName(), "mg_") === 0) continue;
			$day = (int) floor($p->getLevel()->getTime() / 24000) + 1;
			$p->sendPopup("XYZ: " . (int) floor($p->x) . " " . (int) floor($p->y) . " " . (int) floor($p->z) . "  |  Hari " . $day);
		}
	}
}

class Tick extends \pocketmine\scheduler\PluginTask{
	public function onRun($t){ $this->owner->show(); }
}
