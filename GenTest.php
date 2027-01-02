<?php
/**
 * @name GenTest
 * @main GenTest\Main
 * @version 1
 * @api 2.0.0
 */
namespace GenTest;
class Main extends \pocketmine\plugin\PluginBase{
	public function onEnable(){ $h = $this->getServer()->getScheduler(); $h->scheduleDelayedTask(new Job($this, "count"), 1400); $h->scheduleDelayedTask(new Job($this, "run"), 5000); }
	public function count(){
		$out = [];
		foreach(["freehost_lobby", "mg_lobby"] as $w){
			$l = $this->getServer()->getLevelByName($w); $n = 0;
			if($l){ for($x = -3; $x <= 6; $x++) for($z = -2; $z <= 1; $z++) $l->loadChunk($x, $z); foreach($l->getEntities() as $e) if(isset($e->namedtag->fhNpc)) $n++; }
			$out[] = $n;
		}
		$this->getLogger()->info("NPC-COUNT " . implode(" ", $out));
	}
	public function run(){
		$s = $this->getServer(); $c = new \pocketmine\command\ConsoleCommandSender(); $pm = $s->getPluginManager();
		$mg = $pm->getPlugin("MiniGames");
		$pm->getPlugin("MiniStats")->add("budi", "menang", 200);
		$m = new \ReflectionMethod($mg, "hud"); $m->setAccessible(true); $m->invoke($mg, "budi", true); $m->invoke($mg, "budi", false);
		$u = json_decode(file_get_contents($pm->getPlugin("FreeHost")->getDataFolder() . "users.json"), true);
		$this->getLogger()->info("UANG " . $u["budi"]["money"] . " GEN " . count($mg->gens("bedwars_1")) . " " . count($mg->gens("skywars_1")));
		$s->dispatchCommand($c, "autosetup"); $s->dispatchCommand($c, "minigame");
		$s->getScheduler()->scheduleDelayedTask(new Job($this, "count"), 200);
	}
}
class Job extends \pocketmine\scheduler\PluginTask{
	private $what;
	public function __construct($o, $what){ parent::__construct($o); $this->what = $what; }
	public function onRun($t){ $w = $this->what; $this->owner->$w(); }
}
