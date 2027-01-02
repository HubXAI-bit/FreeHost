<?php
/**
 * @name MiniStats
 * @main MiniStats\Main
 * @version 4.0.0
 * @api 2.0.0
 */
namespace MiniStats;

use pocketmine\command\{Command, CommandSender, PluginCommand};

class Main extends \pocketmine\plugin\PluginBase{
	private $db = [];
	public function onEnable(){
		@mkdir($this->getDataFolder(), 0777, true);
		$f = $this->getDataFolder() . "stats.json";
		$this->db = is_file($f) ? json_decode(file_get_contents($f), true) : [];
		foreach(["stats", "topwin"] as $c) $this->getServer()->getCommandMap()->register("ministats", new PluginCommand($c, $this));
		$this->getLogger()->info("MiniStats aktif");
	}
	public function add($name, $key, $money = 0){
		if(!$money) $money = ["kill" => 20, "kasur" => 50][$key] ?? 0;
		if($money) $this->pay($name, $money);
		$n = strtolower($name);
		if(!isset($this->db[$n])) $this->db[$n] = ["menang" => 0, "kill" => 0, "kasur" => 0];
		$this->db[$n][$key]++;
		file_put_contents($this->getDataFolder() . "stats.json", json_encode($this->db));
	}
	// tambah uang di data FreeHost (plugin bawaan)
	private function pay($name, $money){
		$fh = $this->getServer()->getPluginManager()->getPlugin("FreeHost"); if(!$fh) return;
		$r = new \ReflectionProperty($fh, "db"); $r->setAccessible(true); $db = $r->getValue($fh); $n = strtolower($name);
		if(!isset($db[$n])) return;
		$db[$n]["money"] += $money; $r->setValue($fh, $db);
		$m = new \ReflectionMethod($fh, "save"); $m->setAccessible(true); $m->invoke($fh);
		$p = $this->getServer()->getPlayerExact($name); if($p) $p->sendMessage("§a+$money uang");
	}
	public function onCommand(CommandSender $s, Command $c, $label, array $a){
		if($c->getName() === "stats"){
			$n = strtolower($a[0] ?? $s->getName()); $d = $this->db[$n] ?? ["menang" => 0, "kill" => 0, "kasur" => 0];
			$s->sendMessage("$n: menang {$d["menang"]}, kill {$d["kill"]}, kasur {$d["kasur"]}");
		}else{
			$w = []; foreach($this->db as $n => $d) $w[$n] = $d["menang"]; arsort($w);
			foreach(array_slice($w, 0, 5, true) as $n => $x) $s->sendMessage("$n: $x menang");
			if(!$w) $s->sendMessage("Belum ada data");
		}
		return true;
	}
}
