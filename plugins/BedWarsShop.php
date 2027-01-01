<?php
/**
 * @name BedWarsShop
 * @main BedWarsShop\Main
 * @version 3.0.0
 * @api 2.0.0
 */
namespace BedWarsShop;

use pocketmine\Player;
use pocketmine\item\Item;
use pocketmine\entity\Human;
use pocketmine\command\{Command, CommandSender, PluginCommand};
use pocketmine\event\entity\{EntityDamageEvent, EntityDamageByEntityEvent};
use pocketmine\nbt\tag\{CompoundTag, ListTag, DoubleTag, FloatTag, ByteTag, StringTag};

class Main extends \pocketmine\plugin\PluginBase implements \pocketmine\event\Listener{
	// nama => [mata uang, harga, id, jumlah]
	const SHOP = ["wool" => [265, 4, 35, 16], "papan" => [266, 4, 5, 16], "endstone" => [265, 24, 121, 12], "tangga" => [265, 4, 65, 8],
		"pedangbatu" => [265, 10, 272, 1], "pedangbesi" => [266, 7, 267, 1], "busur" => [266, 12, 261, 1], "panah" => [266, 2, 262, 8],
		"pickaxe" => [265, 10, 274, 1], "kapak" => [265, 10, 258, 1], "gunting" => [265, 20, 359, 1], "apelemas" => [266, 3, 322, 1],
		// barang spesial (emerald)
		"pedangsakti" => [388, 6, 276, 1], "tongkat" => [388, 3, 280, 1], "obsidian" => [388, 2, 49, 4], "apelsuper" => [388, 2, 322, 5]];
	const ARMOR = ["armorbesi" => [266, 12, 1], "armordiamond" => [388, 6, 2]];
	const UPGRADE = ["tajam", "lindung", "nyawa"]; // dibayar diamond
	const COST = [1, 3, 5];
	const COIN = [265 => "besi", 266 => "emas", 264 => "diamond", 388 => "emerald"];
	private $npcDone = [];

	public function onEnable(){
		foreach(["bws", "bw"] as $c) $this->getServer()->getCommandMap()->register("bwshop", new PluginCommand($c, $this));
		$this->getServer()->getPluginManager()->registerEvents($this, $this);
		$this->getServer()->getScheduler()->scheduleRepeatingTask(new Tick($this), 20);
		$this->getLogger()->info("BedWarsShop aktif");
	}
	private function mg(){ return $this->getServer()->getPluginManager()->getPlugin("MiniGames"); }

	public function tick(){
		$mg = $this->mg(); if(!$mg) return;
		foreach($mg->matches("bedwars") as $k) if($mg->isReady($k) && !isset($this->npcDone[$k])) $this->spawnShops($k);
	}

	private function spawnShops($k){
		$l = $this->getServer()->getLevelByName("mg_$k");
		foreach($this->mg()->shops() as $pos){
			list($x, $y, $z) = $pos; $cx = (int) floor($x) >> 4; $cz = (int) floor($z) >> 4;
			$l->loadChunk($cx, $cz);
			foreach($l->getEntities() as $e) if(isset($e->namedtag->bwShop) && abs($e->x - $x) < 2 && abs($e->z - $z) < 2) continue 2;
			$nbt = new CompoundTag("", [
				"Pos" => new ListTag("Pos", [new DoubleTag("", $x), new DoubleTag("", $y), new DoubleTag("", $z)]),
				"Motion" => new ListTag("Motion", [new DoubleTag("", 0), new DoubleTag("", 0), new DoubleTag("", 0)]),
				"Rotation" => new ListTag("Rotation", [new FloatTag("", 0), new FloatTag("", 0)]),
				"Skin" => new CompoundTag("Skin", ["Data" => new StringTag("Data", str_repeat("\x3c\x8c\x3c\xff", 2048)), "Name" => new StringTag("Name", "Standard_Custom")]),
				"NameTag" => new StringTag("NameTag", "§aShop BedWars\n§fPukul untuk membeli"),
				"fhNpc" => new ByteTag("fhNpc", 1), "bwShop" => new ByteTag("bwShop", 1)
			]);
			$e = new Human($l->getChunk($cx, $cz, true), $nbt); $e->setNameTagVisible(true); $e->spawnToAll();
			$this->getLogger()->info("NPC shop dibuat di $x $z");
		}
		$this->npcDone[$k] = true;
	}

	private function menu(Player $p){
		$a = []; $b = [];
		foreach(self::SHOP as $k => $v){ $t = "$k x{$v[3]}={$v[1]} " . self::COIN[$v[0]]; if($v[0] === 388) $b[] = $t; else $a[] = $t; }
		foreach(self::ARMOR as $k => $v) $a[] = "$k={$v[1]} " . self::COIN[$v[0]];
		$p->sendMessage("§aShop: §f" . implode(" | ", $a));
		$p->sendMessage("§2Spesial: §f" . implode(" | ", $b));
		$p->sendMessage("§bUpgrade tim: §ftajam, lindung, nyawa. Level 1/2/3 = 1/3/5 diamond\nBeli: /bw <nama>");
	}

	public function buy(Player $p, $k){
		$mg = $this->mg(); $n = strtolower($p->getName());
		if(!$mg || $mg->gameOf($n) !== "bedwars" || !$mg->isPlaying($mg->matchOf($n))) return $p->sendMessage("Shop hanya saat BedWars berlangsung");
		$r = $mg->info($mg->matchOf($n)); $d = $r["players"][$n]; $inv = $p->getInventory();
		$isUp = in_array($k, self::UPGRADE);
		if($isUp){
			$level = $r["up"][$d["team"]][$k] ?? 0;
			if($level >= 3) return $p->sendMessage("$k sudah level maksimal");
			$v = [264, self::COST[$level]];
		}else $v = self::SHOP[$k] ?? self::ARMOR[$k] ?? null;
		if(!$v) return $this->menu($p);
		if(isset(self::ARMOR[$k]) && $d["armor"] >= $v[2]) return $p->sendMessage("Armor kamu sudah setara atau lebih baik");
		$have = 0; foreach($inv->getContents() as $i) if($i->getId() === $v[0]) $have += $i->getCount();
		if($have < $v[1]) return $p->sendMessage("Kurang " . ($v[1] - $have) . " " . self::COIN[$v[0]]);
		if($isUp){ $inv->removeItem(Item::get($v[0], 0, $v[1])); $mg->setUpgrade($n, $k, $level + 1); }
		elseif(isset(self::ARMOR[$k])){ $inv->removeItem(Item::get($v[0], 0, $v[1])); $mg->setArmor($n, $v[2]); }
		else{
			$meta = $v[2] === 35 ? [14, 11, 13, 4][$d["team"]] : 0;
			$item = Item::get($v[2], $meta, $v[3]);
			if(!$inv->canAddItem($item)) return $p->sendMessage("Inventory penuh");
			$inv->removeItem(Item::get($v[0], 0, $v[1])); $inv->addItem($item);
		}
		$p->sendMessage("Dibeli: $k");
	}

	public function onCommand(CommandSender $s, Command $c, $label, array $a){
		if($s instanceof Player) $this->buy($s, strtolower($a[0] ?? ""));
		return true;
	}
	public function onDamage(EntityDamageEvent $e){
		if(!isset($e->getEntity()->namedtag->bwShop)) return;
		$e->setCancelled(true);
		if($e instanceof EntityDamageByEntityEvent && $e->getDamager() instanceof Player) $this->menu($e->getDamager());
	}
}

class Tick extends \pocketmine\scheduler\PluginTask{
	public function onRun($t){ $this->owner->tick(); }
}
