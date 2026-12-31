<?php
/**
 * @name NpcTest
 * @main NpcTest\Main
 * @version 1
 * @api 2.0.0
 */
namespace NpcTest;
class Main extends \pocketmine\plugin\PluginBase{
	public function onEnable(){ $this->getServer()->getScheduler()->scheduleDelayedTask(new Job($this), 40); }
	public function run(){
		$l = $this->getServer()->getDefaultLevel(); $s = $l->getSafeSpawn();
		$l->loadChunk($s->x >> 4, $s->z >> 4);
		$n = 0; foreach($l->getEntities() as $e) if(isset($e->namedtag->fhAct)){ $n++; $this->getLogger()->info("NPC-LOADED " . $e->namedtag["fhAct"] . " " . $e->getNameTag()); }
		if($n === 0){
			$this->getServer()->getPluginManager()->getPlugin("FreeHost")->makeNpc($l, $s->x, $s->y, $s->z, 0, 0, str_repeat("\xff", 8192), "Standard_Custom", "Toko", "shop|blok");
			$this->getLogger()->info("NPC-MADE");
		}
	}
}
class Job extends \pocketmine\scheduler\PluginTask{ public function onRun($t){ $this->owner->run(); } }
