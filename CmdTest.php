<?php
/**
 * @name CmdTest
 * @main CmdTest\Main
 * @version 1
 * @api 2.0.0
 */
namespace CmdTest;
class Main extends \pocketmine\plugin\PluginBase{
	public function onEnable(){ $this->getServer()->getScheduler()->scheduleDelayedTask(new Job($this), 3400); }
	public function run(){
		$s = $this->getServer(); $c = new \pocketmine\command\ConsoleCommandSender();
		$s->dispatchCommand($c, "autosetup");
		$l = $s->getDefaultLevel(); $l->loadChunk(0, 0);
		$s->dispatchCommand($c, "setblock 3 80 3 diamond_block");
		$s->dispatchCommand($c, "fill 4 80 4 6 80 6 planks");
		$this->getLogger()->info("CMD " . $l->getBlockIdAt(3, 80, 3) . " " . $l->getBlockIdAt(5, 80, 5));
		$s->dispatchCommand($c, "give tidakada diamond 1");
	}
}
class Job extends \pocketmine\scheduler\PluginTask{ public function onRun($t){ $this->owner->run(); } }
