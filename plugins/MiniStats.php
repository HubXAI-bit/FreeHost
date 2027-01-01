<?php
/**
 * @name MiniStats
 * @main MiniStats\Main
 * @version 3.0.0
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
		$this->getServer()->getScheduler()->scheduleRepeatingTask(new Tick($this), 20);
		$this->getLogger()->info("MiniStats aktif");
	}
	public function add($name, $key){
		$n = strtolower($name);
		if(!isset($this->db[$n])) $this->db[$n] = ["menang" => 0, "kill" => 0, "kasur" => 0];
		$this->db[$n][$key]++;
		file_put_contents($this->getDataFolder() . "stats.json", json_encode($this->db));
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
	// HUD arena
	public function tick(){
		$mg = $this->getServer()->getPluginManager()->getPlugin("MiniGames"); if(!$mg) return;
		foreach(["bedwars", "skywars", "bridge", "pvp"] as $g) foreach($mg->matches($g) as $k){
			$r = $mg->info($k);
			foreach($r["players"] as $d){
				if(!$r["play"]) $text = "Menunggu pemain: " . count($r["players"]);
				elseif($g === "bedwars"){
					$names = ["Merah", "Biru", "Hijau", "Kuning"]; $alive = []; foreach($r["players"] as $q) $alive[$q["team"]] = true;
					$text = "Kamu: " . $names[$d["team"]] . " | Kasur:";
					foreach($names as $t => $x) if(isset($alive[$t])) $text .= " " . ($r["bed"][$t] ? "§a" : "§c") . $x . "§f";
				}
				elseif($g === "bridge") $text = "{$r["colors"][0]} {$r["score"][0]} - {$r["score"][1]} {$r["colors"][1]} (ke 5)";
				else $text = "Pemain tersisa: " . count($r["players"]);
				$d["p"]->sendPopup($text);
			}
		}
	}
}

class Tick extends \pocketmine\scheduler\PluginTask{
	public function onRun($t){ $this->owner->tick(); }
}
