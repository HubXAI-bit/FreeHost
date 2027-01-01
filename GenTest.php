<?php
/**
 * @name GenTest
 * @main GenTest\Main
 * @version 1
 * @api 2.0.0
 */
namespace GenTest;
class Main extends \pocketmine\plugin\PluginBase{
	public function onEnable(){ $this->getServer()->getScheduler()->scheduleDelayedTask(new Job($this), 2800); }
	public function run(){
		$s = $this->getServer(); $c = new \pocketmine\command\ConsoleCommandSender(); $pm = $s->getPluginManager();
		$g = $pm->getPlugin("ItemGenerator"); $mg = $pm->getPlugin("MiniGames");
		$l = $s->getLevelByName("mg_bedwars_1"); $n = 0;
		$m = new \ReflectionMethod($g, "drop"); $m->setAccessible(true);
		foreach($mg->gens("bedwars_1") as $x){ $l->loadChunk(((int) floor($x[1])) >> 4, ((int) floor($x[3])) >> 4); $m->invoke($g, $l, $x[0], $x[1], $x[2], $x[3]); }
		foreach($l->getEntities() as $e) if($e instanceof \pocketmine\entity\Item){ $n++; $e->close(); }
		foreach([298,299,300,301] as $id){ $it = \pocketmine\item\Item::get($id); $it->setCustomColor(\pocketmine\utils\Color::getRGB(200,30,30)); }
		$this->getLogger()->info("GEN-JUMLAH $n");
		$s->dispatchCommand($c, "poop budi");
		$s->dispatchCommand($c, "autosetup");
	}
}
class Job extends \pocketmine\scheduler\PluginTask{ public function onRun($t){ $this->owner->run(); } }
