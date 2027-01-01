<?php
/**
 * @name Hub
 * @main Hub\Main
 * @version 1.0.0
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
	const NPCS = [
		[-9, 10, 180, "§bBedWars", "mgGame", "bedwars"], [-3, 10, 180, "§bSkyWars", "mgGame", "skywars"],
		[3, 10, 180, "§bTheBridge", "mgGame", "bridge"], [9, 10, 180, "§bPvP", "mgGame", "pvp"],
		[-10, -10, 0, "§aShop", "fhAct", "shop|"], [-6, -10, 0, "§eRank Miner", "fhAct", "rank|Miner"],
		[-2, -10, 0, "§eRank Warrior", "fhAct", "rank|Warrior"], [2, -10, 0, "§eRank Elite", "fhAct", "rank|Elite"],
		[6, -10, 0, "§eRank VIP", "fhAct", "rank|VIP"], [10, -10, 0, "§eRank VIP+", "fhAct", "rank|VIP+"]];
	private $pending = null, $skin = null;

	public function onEnable(){
		$this->getServer()->getCommandMap()->register("hub", new PluginCommand("autosetup", $this));
		$this->getServer()->getPluginManager()->registerEvents($this, $this);
		$this->getServer()->getScheduler()->scheduleRepeatingTask(new Tick($this), 40);
		$this->getLogger()->info("Hub aktif");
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
		for($x = -2; $x <= 1; $x++) for($z = -2; $z <= 1; $z++) if(!$l->isChunkPopulated($x, $z)){ $l->loadChunk($x, $z); $l->populateChunk($x, $z, true); $ready = false; }
		if(!$ready) return;
		for($x = -14; $x <= 14; $x++) for($z = -14; $z <= 14; $z++){
			$edge = abs($x) === 14 || abs($z) === 14;
			$l->setBlock(new Vector3($x, 64, $z), Block::get($edge ? 89 : 155), true, false);
			if($edge) $l->setBlock(new Vector3($x, 65, $z), Block::get(20), true, false);
		}
		foreach($l->getEntities() as $e) if(isset($e->namedtag->fhNpc)) $e->close();
		foreach(self::NPCS as $n){
			$nbt = new CompoundTag("", [
				"Pos" => new ListTag("Pos", [new DoubleTag("", $n[0] + 0.5), new DoubleTag("", 65), new DoubleTag("", $n[1] + 0.5)]),
				"Motion" => new ListTag("Motion", [new DoubleTag("", 0), new DoubleTag("", 0), new DoubleTag("", 0)]),
				"Rotation" => new ListTag("Rotation", [new FloatTag("", $n[2]), new FloatTag("", 0)]),
				"Skin" => new CompoundTag("Skin", ["Data" => new StringTag("Data", $this->skin[0]), "Name" => new StringTag("Name", $this->skin[1])]),
				"NameTag" => new StringTag("NameTag", $n[3] . "\n§fPukul NPC"),
				"fhNpc" => new ByteTag("fhNpc", 1), $n[4] => new StringTag($n[4], $n[5])
			]);
			$e = new Human($l->getChunk($n[0] >> 4, $n[1] >> 4, true), $nbt); $e->setNameTagVisible(true); $e->spawnToAll();
		}
		$l->setSpawnLocation(new Vector3(0, 65, 0)); $l->setTime(6000); $l->stopTime();
		$srv->setDefaultLevel($l); $srv->setConfigString("level-name", self::WORLD);
		foreach($srv->getOnlinePlayers() as $p) if(substr($p->getLevel()->getFolderName(), 0, 3) !== "mg_") $p->teleport(new Position(0.5, 66, 0.5, $l));
		$this->pending->sendMessage("Lobby selesai: " . count(self::NPCS) . " NPC. Sekarang jadi spawn utama.");
		$this->getLogger()->info("LOBBY-SIAP " . count(self::NPCS));
		$this->pending = null;
	}

	public function tick(){
		if($this->pending) $this->build();
		// NPC dihapus dari daftar pemain (dikirim berulang karena paket core bisa datang terbalik)
		foreach($this->getServer()->getLevels() as $l){
			$players = $l->getPlayers(); if(!$players) continue;
			foreach($l->getEntities() as $e) if($e instanceof Human && !($e instanceof Player)) $this->getServer()->removePlayerListData($e->getUniqueId(), $players);
		}
	}

	private function inHub($level){ return $level->getFolderName() === self::WORLD; }
	public function onMove(PlayerMoveEvent $e){
		$p = $e->getPlayer();
		if($e->getTo()->y < 50 && $this->inHub($p->getLevel())) $p->teleport(new Position(0.5, 66, 0.5, $p->getLevel()));
	}
	public function onDamage(EntityDamageEvent $e){ if($this->inHub($e->getEntity()->getLevel())) $e->setCancelled(true); }
	public function onBreak(BlockBreakEvent $e){ if($this->inHub($e->getBlock()->getLevel()) && !$e->getPlayer()->isOp()) $e->setCancelled(true); }
	public function onPlace(BlockPlaceEvent $e){ if($this->inHub($e->getBlock()->getLevel()) && !$e->getPlayer()->isOp()) $e->setCancelled(true); }
}

class Tick extends \pocketmine\scheduler\PluginTask{
	public function onRun($t){ $this->owner->tick(); }
}
