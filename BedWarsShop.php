<?php
/**
 * @name BedWarsShop
 * @main BedWarsShop\Main
 * @version 2.0.0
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
	// nama => [mata uang, harga, id, jumlah]  (wool: warna mengikuti tim)
	const SHOP = ["wool" => [265, 4, 35, 16], "papan" => [266, 4, 5, 16], "endstone" => [265, 24, 121, 12], "obsidian" => [388, 4, 49, 4], "tangga" => [265, 4, 65, 8],
		"pedangbatu" => [265, 10, 272, 1], "pedangbesi" => [266, 7, 267, 1], "pedangdiamond" => [388, 4, 276, 1], "busur" => [266, 12, 261, 1], "panah" => [266, 2, 262, 8],
		"pickaxe" => [265, 10, 274, 1], "kapak" => [265, 10, 258, 1], "gunting" => [265, 20, 359, 1], "apelemas" => [266, 3, 322, 1]];
	const ARMOR = ["armorkulit" => [265, 10, [298, 299, 300, 301]], "armorbesi" => [266, 12, [306, 307, 308, 309]], "armordiamond" => [388, 6, [310, 311, 312, 313]]];
	const COIN = [265 => "besi", 266 => "emas", 388 => "emerald"];
	private $armor = [], $npcDone = [];

	public function onEnable(){
		foreach(["bws", "bw"] as $c) $this->getServer()->getCommandMap()->register("bwshop", new PluginCommand($c, $this));
		$this->getServer()->getPluginManager()->registerEvents($this, $this);
		$this->getServer()->getScheduler()->scheduleRepeatingTask(new Tick($this), 20);
		$this->getLogger()->info("BedWarsShop aktif");
	}
	private function mg(){ return $this->getServer()->getPluginManager()->getPlugin("MiniGames"); }

	public function tick(){
		$mg = $this->mg(); if(!$mg) return;
		foreach($mg->matches("bedwars") as $k){
			if(!$mg->isReady($k)) continue;
			if(!isset($this->npcDone[$k])) $this->spawnShops($k);
			$players = $mg->info($k)["players"];
			if(!$mg->isPlaying($k)){ foreach($players as $n => $d) unset($this->armor[$n]); continue; }
			foreach($players as $n => $d) // armor tetap ada setelah respawn
				if(isset($this->armor[$n]) && $d["p"]->getInventory()->getHelmet()->getId() === 0) $this->wear($d["p"], $this->armor[$n]);
		}
	}

	private function spawnShops($k){
		$l = $this->getServer()->getLevelByName("mg_$k");
		foreach([-23.5, 24.5] as $x){
			$l->loadChunk((int) floor($x) >> 4, -1);
			foreach($l->getEntities() as $e) if(isset($e->namedtag->bwShop) && abs($e->x - $x) < 2) continue 2;
			$nbt = new CompoundTag("", [
				"Pos" => new ListTag("Pos", [new DoubleTag("", $x), new DoubleTag("", 65), new DoubleTag("", -2.5)]),
				"Motion" => new ListTag("Motion", [new DoubleTag("", 0), new DoubleTag("", 0), new DoubleTag("", 0)]),
				"Rotation" => new ListTag("Rotation", [new FloatTag("", 0), new FloatTag("", 0)]),
				"Skin" => new CompoundTag("Skin", ["Data" => new StringTag("Data", str_repeat("\x3c\x8c\x3c\xff", 2048)), "Name" => new StringTag("Name", "Standard_Custom")]),
				"NameTag" => new StringTag("NameTag", "§aShop BedWars\n§fPukul untuk membeli"),
				"fhNpc" => new ByteTag("fhNpc", 1), "bwShop" => new ByteTag("bwShop", 1)
			]);
			$e = new Human($l->getChunk((int) floor($x) >> 4, -1, true), $nbt); $e->setNameTagVisible(true); $e->spawnToAll();
			$this->getLogger()->info("NPC shop dibuat di x=$x");
		}
		$this->npcDone[$k] = true;
	}

	private function menu(Player $p){
		$out = [];
		foreach(self::SHOP as $k => $v) $out[] = "$k x{$v[3]} = {$v[1]} " . self::COIN[$v[0]];
		foreach(self::ARMOR as $k => $v) $out[] = "$k = {$v[1]} " . self::COIN[$v[0]];
		$p->sendMessage("§aShop: §f" . implode(" | ", $out) . "\nBeli: /bw <nama>");
	}

	private function wear(Player $p, $k){
		$i = $p->getInventory(); $ids = self::ARMOR[$k][2];
		$i->setHelmet(Item::get($ids[0])); $i->setChestplate(Item::get($ids[1])); $i->setLeggings(Item::get($ids[2])); $i->setBoots(Item::get($ids[3]));
		$i->sendArmorContents($p);
	}

	public function buy(Player $p, $k){
		$mg = $this->mg(); $n = strtolower($p->getName());
		if(!$mg || $mg->gameOf($n) !== "bedwars" || !$mg->isPlaying($mg->matchOf($n))) return $p->sendMessage("Shop hanya saat BedWars berlangsung");
		$v = self::SHOP[$k] ?? self::ARMOR[$k] ?? null;
		if(!$v) return $this->menu($p);
		$inv = $p->getInventory(); $have = 0;
		foreach($inv->getContents() as $i) if($i->getId() === $v[0]) $have += $i->getCount();
		if($have < $v[1]) return $p->sendMessage("Kurang " . ($v[1] - $have) . " " . self::COIN[$v[0]]);
		if(isset(self::ARMOR[$k])){
			$rank = array_keys(self::ARMOR);
			if(isset($this->armor[$n]) && array_search($this->armor[$n], $rank) >= array_search($k, $rank)) return $p->sendMessage("Armor kamu sudah setara atau lebih baik");
			$inv->removeItem(Item::get($v[0], 0, $v[1])); $this->armor[$n] = $k; $this->wear($p, $k);
		}else{
			$meta = $v[2] === 35 ? ($mg->info($mg->matchOf($n))["players"][$n]["team"] === 0 ? 14 : 11) : 0;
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
