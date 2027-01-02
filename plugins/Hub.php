<?php
/**
 * @name Hub
 * @main Hub\Main
 * @version 2.0.0
 * @api 2.0.0
 */
namespace Hub;

use pocketmine\Player;
use pocketmine\block\Block;
use pocketmine\math\Vector3;
use pocketmine\entity\Human;
use pocketmine\level\Position;
use pocketmine\level\generator\Flat;
use pocketmine\command\{Command, CommandSender, PluginCommand};
use pocketmine\event\player\PlayerMoveEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\event\block\{BlockBreakEvent, BlockPlaceEvent};
use pocketmine\nbt\tag\{CompoundTag, ListTag, DoubleTag, FloatTag, ByteTag, StringTag};

class Main extends \pocketmine\plugin\PluginBase implements \pocketmine\event\Listener{
	const WORLD = "freehost_lobby";
	// [x, z, arah hadap, nama, tag, nilai]
	const NPCS = [ // [x, z, arah, nama, tag, nilai]
		[-21,18,180,"§c§lBedWars","mgGame","bedwars"], [-15,18,180,"§b§lSkyWars","mgGame","skywars"], [-9,18,180,"§e§lTheBridge","mgGame","bridge"], [-3,18,180,"§4§lPvP","mgGame","pvp"],
		[3,18,180,"§6§lSumo","mgGame","sumo"], [9,18,180,"§c§lTNT Tag","mgGame","tnttag"], [15,18,180,"§d§lColorVanish","mgGame","cv"], [21,18,180,"§a§lParkour","mgGame","parkour"],
		[-10,-18,0,"§aShop","fhAct","shop|"], [-6,-18,0,"§eRank Miner","fhAct","rank|Miner"], [-2,-18,0,"§eRank Warrior","fhAct","rank|Warrior"],
		[2,-18,0,"§eRank Elite","fhAct","rank|Elite"], [6,-18,0,"§eRank VIP","fhAct","rank|VIP"], [10,-18,0,"§eRank VIP+","fhAct","rank|VIP+"]];
	private $pending = null, $skin = null;

	public function onEnable(){
		$this->getServer()->getCommandMap()->register("hub", new PluginCommand("autosetup", $this));
		$this->getServer()->getPluginManager()->registerEvents($this, $this);
		$this->getServer()->getScheduler()->scheduleRepeatingTask(new Tick($this), 40);
		$this->getLogger()->info("Hub aktif");
		// lobby dipulihkan setiap server menyala supaya tidak hilang
		if(is_file($this->getDataFolder() . "setup")){
			$s = $this->getServer();
			if(!$s->isLevelGenerated(self::WORLD)) $s->generateLevel(self::WORLD, 1, Flat::class, ["preset" => "2;0;1;"]);
			$s->loadLevel(self::WORLD); $s->setDefaultLevel($s->getLevelByName(self::WORLD));
			$this->skin = [str_repeat("\x3c\x8c\xc8\xff", 2048), "Standard_Custom"]; $this->pending = true;
		}
	}

	public function onCommand(CommandSender $s, Command $c, $label, array $a){
		if(!$s->isOp()){ $s->sendMessage("Khusus OP"); return true; }
		$srv = $this->getServer();
		if(!$srv->isLevelGenerated(self::WORLD)) $srv->generateLevel(self::WORLD, 1, Flat::class, ["preset" => "2;0;1;"]);
		$srv->loadLevel(self::WORLD);
		$this->pending = $s;
		$this->skin = $s instanceof Player ? [$s->getSkinData(), method_exists($s, "getSkinId") ? $s->getSkinId() : $s->getSkinName()] : [str_repeat("\x3c\x8c\xc8\xff", 2048), "Standard_Custom"];
		$s->sendMessage("Menyiapkan lobby...");
		return true;
	}

	private function build(){
		$srv = $this->getServer(); $l = $srv->getLevelByName(self::WORLD);
		$ready = true;
		for($x = -2; $x <= 1; $x++) for($z = -2; $z <= 1; $z++) { $l->loadChunk($x, $z); if(!$l->isChunkPopulated($x, $z)){ $l->populateChunk($x, $z, true); $ready = false; } }
		if(!$ready) return;
		$set = function($x, $y, $z, $id, $m = 0) use ($l){ $l->setBlock(new Vector3($x, $y, $z), Block::get($id, $m), true, false); };
		if($this->pending !== true) // perintah manual: buang sisa lobby lama
			for($x = -31; $x <= 31; $x++) for($z = -31; $z <= 31; $z++) for($y = 65; $y <= 72; $y++) if($l->getBlockIdAt($x, $y, $z) !== 0) $set($x, $y, $z, 0);
		for($x = -31; $x <= 31; $x++) for($z = -31; $z <= 31; $z++){
			$q = $x * $x + $z * $z; if($q > 961) continue;
			$path = abs($x) <= 2 || abs($z) <= 2; $plaza = $q <= 81;
			$set($x, 64, $z, $q > 841 ? 98 : ($plaza ? 155 : ($path ? 98 : (abs($z) >= 15 && abs($z) <= 21 && abs($x) <= 24 ? 5 : 2))));
			$set($x, 63, $z, 1); if($q < 625) $set($x, 62, $z, 1); if($q < 324) $set($x, 61, $z, 48);
			if($q > 900) $set($x, 65, $z, 20);
			elseif(!$path && !$plaza && abs($z) < 13 && ($x * 7 + $z * 13) % 17 === 0) $set($x, 65, $z, ($x + $z) % 2 ? 38 : 37);
		}
		// air mancur
		for($x = -3; $x <= 3; $x++) for($z = -3; $z <= 3; $z++){ if(max(abs($x), abs($z)) === 3) $set($x, 65, $z, 155); else $set($x, 64, $z, 35, 3); }
		foreach([65,66,67,68] as $y) $set(0, $y, 0, 155); $set(0, 69, 0, 89);
		// pohon dan lampu
		foreach([[-18,-8],[18,-8],[-18,8],[18,8],[-24,0],[24,0]] as $t){
			for($a = -2; $a <= 2; $a++) for($b = -2; $b <= 2; $b++) foreach([68, 69] as $y) if(abs($a) + abs($b) <= ($y === 68 ? 3 : 1)) $set($t[0] + $a, $y, $t[1] + $b, 18, 4);
			foreach([65,66,67,68] as $y) $set($t[0], $y, $t[1], 17);
		}
		foreach([[-9,-9],[9,9],[-9,9],[9,-9]] as $p){ foreach([65,66,67] as $y) $set($p[0], $y, $p[1], 85); $set($p[0], 68, $p[1], 89); }
		// atap stan NPC
		foreach(self::NPCS as $i => $n){
			$back = $n[1] > 0 ? $n[1] + 2 : $n[1] - 2;
			foreach([-2, 2] as $a) foreach([65,66,67] as $y) $set($n[0] + $a, $y, $back, 17);
			for($a = -2; $a <= 2; $a++) for($b = 0; $b <= 2; $b++) $set($n[0] + $a, 68, $n[1] > 0 ? $back - $b : $back + $b, 35, [14,3,4,12,1,14,2,5][$i % 8]);
		}
		$names = []; // nama kustom (/npcname) dipertahankan
		foreach($l->getEntities() as $e) if(isset($e->namedtag->fhNpc)){ $names[(int) floor($e->x) . ":" . (int) floor($e->z)] = $e->getNameTag(); $e->close(); }
		foreach(self::NPCS as $n){
			$nbt = new CompoundTag("", [
				"Pos" => new ListTag("Pos", [new DoubleTag("", $n[0] + 0.5), new DoubleTag("", 65), new DoubleTag("", $n[1] + 0.5)]),
				"Motion" => new ListTag("Motion", [new DoubleTag("", 0), new DoubleTag("", 0), new DoubleTag("", 0)]),
				"Rotation" => new ListTag("Rotation", [new FloatTag("", $n[2]), new FloatTag("", 0)]),
				"Skin" => new CompoundTag("Skin", ["Data" => new StringTag("Data", $this->skin[0]), "Name" => new StringTag("Name", $this->skin[1])]),
				"NameTag" => new StringTag("NameTag", $names["{$n[0]}:{$n[1]}"] ?? $n[3] . "\n§fPukul NPC"),
				"fhNpc" => new ByteTag("fhNpc", 1), $n[4] => new StringTag($n[4], $n[5])
			]);
			$e = new Human($l->getChunk($n[0] >> 4, $n[1] >> 4, true), $nbt); $e->setNameTagVisible(true); $e->spawnToAll();
		}
		$l->setSpawnLocation(new Vector3(0, 65, 8)); $l->setTime(6000); $l->stopTime();
		$srv->setDefaultLevel($l); $srv->setConfigString("level-name", self::WORLD);
		@mkdir($this->getDataFolder(), 0777, true); file_put_contents($this->getDataFolder() . "setup", "1");
		foreach($srv->getOnlinePlayers() as $p) if(substr($p->getLevel()->getFolderName(), 0, 3) !== "mg_") { $p->teleport(new Position(0.5, 66, 8.5, $l)); $p->setGamemode(2); }
		if($this->pending !== true) $this->pending->sendMessage("Lobby selesai: " . count(self::NPCS) . " NPC. Sekarang jadi spawn utama.");
		$this->getLogger()->info("LOBBY-SIAP " . count(self::NPCS));
		$this->pending = null;
	}

	public function tick(){
		if($this->pending) $this->build();
		$l = $this->getServer()->getLevelByName(self::WORLD);
		if($l) foreach($this->join as $p) if($p->isOnline()){ $p->teleport(new Position(0.5, 66, 8.5, $l)); $p->setGamemode(2); }
		$this->join = [];
		// NPC dihapus dari daftar pemain (dikirim berulang karena paket core bisa datang terbalik)
		foreach($this->getServer()->getLevels() as $l){
			$players = $l->getPlayers(); if(!$players) continue;
			foreach($l->getEntities() as $e) if($e instanceof Human && !($e instanceof Player)) $this->getServer()->removePlayerListData($e->getUniqueId(), $players);
		}
	}

	private $join = [];
	public function onJoin(\pocketmine\event\player\PlayerJoinEvent $e){ if(is_file($this->getDataFolder() . "setup")) $this->join[] = $e->getPlayer(); }
	private function inHub($level){ return $level->getFolderName() === self::WORLD; }
	public function onMove(PlayerMoveEvent $e){
		$p = $e->getPlayer();
		if($e->getTo()->y < 50 && $this->inHub($p->getLevel())) $p->teleport(new Position(0.5, 66, 8.5, $p->getLevel()));
	}
	public function onDamage(EntityDamageEvent $e){ if($this->inHub($e->getEntity()->getLevel())) $e->setCancelled(true); }
	public function onBreak(BlockBreakEvent $e){ if($this->inHub($e->getBlock()->getLevel()) && !$e->getPlayer()->isOp()) $e->setCancelled(true); }
	public function onPlace(BlockPlaceEvent $e){ if($this->inHub($e->getBlock()->getLevel()) && !$e->getPlayer()->isOp()) $e->setCancelled(true); }
}

class Tick extends \pocketmine\scheduler\PluginTask{
	public function onRun($t){ $this->owner->tick(); }
}
