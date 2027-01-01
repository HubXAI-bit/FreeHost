<?php
/**
 * @name GenTest
 * @main GenTest\Main
 * @version 1
 * @api 2.0.0
 */
namespace GenTest;
class Main extends \pocketmine\plugin\PluginBase{
	public function onEnable(){ $this->getServer()->getScheduler()->scheduleDelayedTask(new Job($this), 900); }
	public function run(){
		$g = $this->getServer()->getPluginManager()->getPlugin("ItemGenerator");
		$l = $this->getServer()->getLevelByName("mg_bedwars"); $l->loadChunk(-2, 0);
		$m = new \ReflectionMethod($g, "drop"); $m->setAccessible(true);
		for($i = 0; $i < 30; $i++) $m->invoke($g, $l, "besi", -23.5, 66, 2.5);
		$n = 0; foreach($l->getEntities() as $e) if($e instanceof \pocketmine\entity\Item){ $n++; $e->close(); }
		$this->getLogger()->info("GEN-JUMLAH $n");
	}
}
class Job extends \pocketmine\scheduler\PluginTask{ public function onRun($t){ $this->owner->run(); } }
