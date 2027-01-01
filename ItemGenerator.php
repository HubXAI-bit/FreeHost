<?php
/**
 * @name ItemGenerator
 * @main ItemGenerator\Main
 * @version 2.0.0
 * @api 2.0.0
 */
namespace ItemGenerator;

use pocketmine\Player;
use pocketmine\item\Item;
use pocketmine\math\Vector3;
use pocketmine\command\{Command, CommandSender, PluginCommand};

class Main extends \pocketmine\plugin\PluginBase{
	const TYPES = ["besi" => [265, 2, 24], "emas" => [266, 8, 12], "diamond" => [264, 20, 6], "emerald" => [388, 30, 4]]; // id, detik, batas di tanah
	// generator bawaan arena BedWars: [jenis, x, y, z]
	const BEDWARS = [["besi", -23.5, 66, 2.5], ["besi", 24.5, 66, 2.5], ["emas", -23.5, 66, -1.5], ["emas", 24.5, 66, -1.5], ["diamond", 0.5, 66, 2.5], ["emerald", 0.5, 66, -1.5]];
	private $list = [], $t = 0;

	public function onEnable(){
		@mkdir($this->getDataFolder(), 0777, true);
		$f = $this->getDataFolder() . "gen.json";
		$this->list = is_file($f) ? json_decode(file_get_contents($f), true) : [];
		$this->getServer()->getCommandMap()->register("itemgen", new PluginCommand("gen", $this));
		$this->getServer()->getScheduler()->scheduleRepeatingTask(new Tick($this), 20);
		$this->getLogger()->info("ItemGenerator aktif");
	}
	private function save(){ file_put_contents($this->getDataFolder() . "gen.json", json_encode($this->list)); }

	private function drop($level, $type, $x, $y, $z){
		list($id, , $max) = self::TYPES[$type];
		if(!$level->isChunkLoaded((int) floor($x) >> 4, (int) floor($z) >> 4)) return;
		$n = 0;
		foreach($level->getEntities() as $e) if($e instanceof \pocketmine\entity\Item && abs($e->x - $x) < 2 && abs($e->z - $z) < 2 && $e->getItem()->getId() === $id) $n++;
		if($n < $max) $level->dropItem(new Vector3($x, $y, $z), Item::get($id), new Vector3(0, 0.1, 0));
	}

	public function tick(){
		$this->t++; $srv = $this->getServer();
		$mg = $srv->getPluginManager()->getPlugin("MiniGames");
		if($mg) foreach($mg->matches("bedwars") as $k)
			if($mg->isPlaying($k) && ($l = $srv->getLevelByName("mg_$k")))
				foreach(self::BEDWARS as $g) if($this->t % self::TYPES[$g[0]][1] === 0) $this->drop($l, $g[0], $g[1], $g[2], $g[3]);
		foreach($this->list as $g)
			if($this->t % $g["s"] === 0 && ($l = $srv->getLevelByName($g["w"])) && count($l->getPlayers()) > 0) $this->drop($l, $g["type"], $g["x"], $g["y"], $g["z"]);
	}

	public function onCommand(CommandSender $s, Command $c, $label, array $a){
		$act = $a[0] ?? "";
		if(!$s->isOp()) $s->sendMessage("Khusus OP");
		elseif($act === "list"){ $s->sendMessage(count($this->list) . " generator"); foreach($this->list as $i => $g) $s->sendMessage("$i. {$g["type"]} tiap {$g["s"]} dtk di {$g["w"]} " . (int) $g["x"] . " " . (int) $g["y"] . " " . (int) $g["z"]); }
		elseif($s instanceof Player && $act === "add" && isset(self::TYPES[$a[1] ?? ""])){
			$this->list[] = ["type" => $a[1], "s" => max(1, (int) ($a[2] ?? self::TYPES[$a[1]][1])), "w" => $s->getLevel()->getFolderName(), "x" => $s->x, "y" => $s->y + 1, "z" => $s->z];
			$this->save(); $s->sendMessage("Generator {$a[1]} dipasang di posisimu");
		}elseif($s instanceof Player && $act === "hapus"){
			$before = count($this->list); $w = $s->getLevel()->getFolderName();
			$this->list = array_values(array_filter($this->list, function($g) use ($s, $w){ return $g["w"] !== $w || abs($g["x"] - $s->x) > 3 || abs($g["z"] - $s->z) > 3; }));
			$this->save(); $s->sendMessage(($before - count($this->list)) . " generator dihapus");
		}else $s->sendMessage("/gen add <besi|emas|diamond|emerald> [detik] , /gen hapus , /gen list");
		return true;
	}
}

class Tick extends \pocketmine\scheduler\PluginTask{
	public function onRun($t){ $this->owner->tick(); }
}
