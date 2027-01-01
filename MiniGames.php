<?php
/**
 * @name MiniGames
 * @main MiniGames\Main
 * @version 2.0.0
 * @api 2.0.0
 */
namespace MiniGames;

use pocketmine\Player;
use pocketmine\block\Block;
use pocketmine\item\Item;
use pocketmine\math\Vector3;
use pocketmine\entity\Human;
use pocketmine\tile\Tile;
use pocketmine\level\generator\Flat;
use pocketmine\command\{Command, CommandSender, PluginCommand};
use pocketmine\event\player\{PlayerQuitEvent, PlayerMoveEvent, PlayerDropItemEvent, PlayerCommandPreprocessEvent};
use pocketmine\event\block\{BlockBreakEvent, BlockPlaceEvent};
use pocketmine\event\entity\{EntityDamageEvent, EntityDamageByEntityEvent};
use pocketmine\nbt\tag\{CompoundTag, ListTag, DoubleTag, FloatTag, ByteTag, StringTag, IntTag};

class Main extends \pocketmine\plugin\PluginBase implements \pocketmine\event\Listener{
	const GAMES = ["bedwars" => 8, "skywars" => 8, "bridge" => 8]; // maksimal pemain
	private $a = [], $in = [], $last = [];

	public function onEnable(){
		foreach(self::GAMES as $g => $x) $this->a[$g] = ["ready" => false, "play" => false, "count" => 15, "players" => [], "placed" => [], "bed" => [], "score" => [], "t" => 0];
		foreach(["bedwars", "skywars", "bridge", "leave", "mg", "world", "worlds"] as $c) $this->getServer()->getCommandMap()->register("minigames", new PluginCommand($c, $this));
		$this->getServer()->getPluginManager()->registerEvents($this, $this);
		foreach(self::GAMES as $g => $x){
			$s = $this->getServer();
			if(!$s->isLevelGenerated("mg_$g")) $s->generateLevel("mg_$g", 1, Flat::class, ["preset" => "2;0;1;"]);
			$s->loadLevel("mg_$g");
		}
		$s->getScheduler()->scheduleRepeatingTask(new Tick($this), 20);
	}

	/* dipakai plugin lain */
	public function gameOf($n){ return $this->in[strtolower($n)] ?? null; }
	public function isPlaying($g){ return $this->a[$g]["play"]; }
	public function isReady($g){ return $this->a[$g]["ready"]; }
	public function info($g){ return $this->a[$g]; }
	private function hook($name, $key){ $p = $this->getServer()->getPluginManager()->getPlugin("MiniStats"); if($p) $p->add($name, $key); }
	public function onDisable(){ foreach($this->a as $g => $r) foreach($r["players"] as $d) $this->leave($d["p"]); }

	private function level($g){ return $this->getServer()->getLevelByName("mg_$g"); }

	/* ---------- map bawaan ---------- */
	private function set($l, $x, $y, $z, $id, $meta = 0){ $l->setBlock(new Vector3($x, $y, $z), Block::get($id, $meta), true, false); }
	private function island($l, $cx, $cz, $r, $id, $meta = 0){
		for($x = -$r; $x <= $r; $x++) for($z = -$r; $z <= $r; $z++){ $this->set($l, $cx + $x, 64, $cz + $z, $id, $meta); $this->set($l, $cx + $x, 63, $cz + $z, 1); }
	}
	private function chest($l, $x, $y, $z, array $items){
		$this->set($l, $x, $y, $z, 54);
		$old = $l->getTile(new Vector3($x, $y, $z)); if($old) $old->close();
		$nbt = new CompoundTag("", ["Items" => new ListTag("Items", []), "id" => new StringTag("id", "Chest"), "x" => new IntTag("x", $x), "y" => new IntTag("y", $y), "z" => new IntTag("z", $z)]);
		$c = Tile::createTile("Chest", $l->getChunk($x >> 4, $z >> 4, true), $nbt);
		foreach($items as $i => $it) $c->getInventory()->setItem($i * 3, Item::get($it[0], 0, $it[1]));
	}
	private function skyPos($i){ $p = [[22,0],[16,16],[0,22],[-16,16],[-22,0],[-16,-16],[0,-22],[16,-16]]; return $p[$i % 8]; }

	private function build($g){
		$l = $this->level($g);
		if($g === "bedwars"){
			foreach([-24 => 14, 24 => 11] as $x => $color){
				$this->island($l, $x, 0, 4, 35, $color);
				$bx = $x < 0 ? $x - 3 : $x + 2;
				$this->set($l, $bx, 65, 0, 26, 3); $this->set($l, $bx + 1, 65, 0, 26, 11);
			}
			$this->island($l, 0, 0, 3, 2); $this->set($l, 0, 64, 0, 41);
		}elseif($g === "skywars"){
			$this->island($l, 0, 0, 4, 2);
			$this->chest($l, 0, 65, 0, [[276,1],[311,1],[322,2],[261,1],[262,16]]);
			for($i = 0; $i < 8; $i++){
				list($x, $z) = $this->skyPos($i); $this->island($l, $x, $z, 2, 2);
				$this->chest($l, $x + 1, 65, $z + 1, [[272,1],[5,48],[297,8],[306,1],[307,1],[274,1]]);
			}
		}else{
			for($x = -13; $x <= 13; $x++) for($z = -1; $z <= 1; $z++) $this->set($l, $x, 64, $z, 5);
			foreach([-1 => 14, 1 => 11] as $side => $color){
				for($x = 14; $x <= 22; $x++) for($z = -4; $z <= 4; $z++){
					$goal = $x >= 18 && $x <= 20 && abs($z) <= 1;
					if(!$goal) $this->set($l, $side * $x, 64, $z, 159, $color);
					$this->set($l, $side * $x, 60, $z, 0);
				}
			}
		}
		$l->setSpawnLocation(new Vector3(1000, 70, 1000)); // jauhkan spawn protection dari arena
		$l->setTime(6000); $l->stopTime();
	}

	private function ensure($g){
		if($this->a[$g]["ready"]) return;
		$l = $this->level($g); $all = true;
		for($x = -2; $x <= 2; $x++) for($z = -2; $z <= 2; $z++) if(!$l->isChunkPopulated($x, $z)){ $l->loadChunk($x, $z); $l->populateChunk($x, $z, true); $all = false; }
		if($all){ $this->build($g); $this->a[$g]["ready"] = true; $this->getLogger()->info("Arena $g siap"); }
	}

	/* ---------- alur game ---------- */
	private function team($g, $i){ // 0 = merah, 1 = biru
		if($g === "skywars") return $i;
		$c = [0, 0]; foreach($this->a[$g]["players"] as $d) $c[$d["team"]]++;
		return $c[0] <= $c[1] ? 0 : 1;
	}
	private function teams($g){ $t = []; foreach($this->a[$g]["players"] as $d) $t[$d["team"]][] = $d["p"]->getName(); return $t; }
	private function home($g, $team){
		if($g === "skywars"){ list($x, $z) = $this->skyPos($team); return [$x - 0.5, 66, $z - 0.5]; }
		return [($team === 0 ? -1 : 1) * ($g === "bedwars" ? 24 : 16) + 0.5, 66, 0.5];
	}
	private function send(Player $p, $g, $team){ list($x, $y, $z) = $this->home($g, $team); $p->teleport(new \pocketmine\level\Position($x, $y, $z, $this->level($g))); $p->setHealth($p->getMaxHealth()); }
	private function say($g, $m){ foreach($this->a[$g]["players"] as $d) $d["p"]->sendMessage("§e[$g] §f$m"); }

	private function join(Player $p, $g){
		$n = strtolower($p->getName()); $r = $this->a[$g];
		if(isset($this->in[$n])) return $p->sendMessage("Ketik /leave dulu");
		if(!$r["ready"] || $r["play"] || count($r["players"]) >= self::GAMES[$g]) return $p->sendMessage("Arena belum siap, penuh, atau sedang main");
		$used = []; foreach($r["players"] as $d) $used[] = $d["i"];
		for($i = 0; in_array($i, $used); $i++);
		$inv = $p->getInventory();
		$this->in[$n] = $g; $team = $this->team($g, $i);
		$this->a[$g]["players"][$n] = ["p" => $p, "i" => $i, "team" => $team, "inv" => $inv->getContents(), "armor" => $inv->getArmorContents(), "gm" => $p->getGamemode()];
		$p->setGamemode(0); $inv->clearAll();
		$this->send($p, $g, $team);
		$this->say($g, $p->getName() . " bergabung (" . count($this->a[$g]["players"]) . "). Mulai jika minimal 2 pemain.");
	}

	private function leave(Player $p){
		$n = strtolower($p->getName());
		if(!isset($this->in[$n])) return;
		$g = $this->in[$n]; $d = $this->a[$g]["players"][$n];
		unset($this->in[$n], $this->a[$g]["players"][$n]);
		$p->teleport($this->getServer()->getDefaultLevel()->getSafeSpawn());
		$inv = $p->getInventory(); $inv->clearAll(); $inv->setContents($d["inv"]); $inv->setArmorContents($d["armor"]);
		$p->setGamemode($d["gm"]); $p->setHealth($p->getMaxHealth());
	}

	private function kit(Player $p, $g, $team){
		$inv = $p->getInventory(); $inv->clearAll(); $clay = $team === 0 ? 14 : 11;
		if($g === "bedwars") $inv->addItem(Item::get(268), Item::get(35, $clay, 16));
		elseif($g === "bridge") $inv->addItem(Item::get(267), Item::get(261), Item::get(262, 0, 8), Item::get(278), Item::get(159, $clay, 64), Item::get(322, 0, 3));
	}

	private function start($g){
		$this->a[$g]["play"] = true; $this->a[$g]["bed"] = [0 => true, 1 => true]; $this->a[$g]["score"] = [0, 0];
		foreach($this->a[$g]["players"] as $d){ $this->send($d["p"], $g, $d["team"]); $this->kit($d["p"], $g, $d["team"]); }
		$this->say($g, $g === "bedwars" ? "Mulai! Hancurkan kasur lawan. Beli: /bw" : ($g === "bridge" ? "Mulai! Masuk lubang lawan 5 kali." : "Mulai! Buka peti, jadilah yang terakhir."));
	}

	private function finish($g, $winner){
		$this->getServer()->broadcastMessage("§a[$g] Pemenang: $winner");
		foreach($this->a[$g]["players"] as $d) $this->leave($d["p"]);
		$l = $this->level($g);
		foreach($this->a[$g]["placed"] as $pos) $this->set($l, $pos[0], $pos[1], $pos[2], 0);
		foreach($l->getEntities() as $e) if($e instanceof \pocketmine\entity\Item) $e->close();
		$this->a[$g]["placed"] = []; $this->a[$g]["play"] = false; $this->a[$g]["count"] = 15;
		$this->build($g);
	}

	private function check($g){
		if(!$this->a[$g]["play"]) return;
		$teams = $this->teams($g);
		if(count($teams) > 1) return;
		if(!$teams) return $this->finish($g, "-");
		$t = key($teams);
		foreach($teams[$t] as $name) $this->hook($name, "menang");
		$this->finish($g, $g === "skywars" ? $teams[$t][0] : ($t === 0 ? "Tim Merah" : "Tim Biru"));
	}

	private function die_(Player $p){
		$n = strtolower($p->getName()); $g = $this->in[$n]; $d = $this->a[$g]["players"][$n];
		if(!$this->a[$g]["play"]){ $this->send($p, $g, $d["team"]); return; }
		$hit = $this->last[$n] ?? null; unset($this->last[$n]);
		if($hit && time() - $hit[1] <= 8){ $this->hook($hit[0], "kill"); $this->say($g, $p->getName() . " dikalahkan " . $hit[0]); }
		if($g === "bridge" || ($g === "bedwars" && $this->a[$g]["bed"][$d["team"]])){ $this->send($p, $g, $d["team"]); $this->kit($p, $g, $d["team"]); return; }
		$this->say($g, $p->getName() . " tersingkir");
		$this->leave($p); $this->check($g);
	}

	public function tick(){
		foreach(self::GAMES as $g => $max){
			$this->ensure($g);
			$r = &$this->a[$g];
			if(!$r["play"]){
				if(count($this->teams($g)) >= 2){
					if(--$r["count"] <= 0) $this->start($g);
					elseif($r["count"] % 5 === 0 || $r["count"] <= 3) $this->say($g, "Mulai dalam " . $r["count"]);
				}else $r["count"] = 15;
			}else foreach($r["players"] as $d) if($d["p"]->getLevel()->getFolderName() !== "mg_$g"){ $this->leave($d["p"]); $this->check($g); }
			unset($r);
		}
	}

	/* ---------- perintah ---------- */
	public function onCommand(CommandSender $s, Command $cmd, $label, array $a){
		$c = $cmd->getName(); $isP = $s instanceof Player;
		if($c === "world" || $c === "worlds"){
			if(!$s->isOp()) $s->sendMessage("Khusus OP");
			else $this->world($s, $c === "world" ? implode(" ", $a) : "");
			return true;
		}
		if($c === "mg"){
			if(($a[0] ?? "") === "npc" && $isP && $s->isOp() && isset(self::GAMES[$a[1] ?? ""])) $this->npc($s, $a[1]);
			elseif(($a[0] ?? "") === "hapus" && $isP && $s->isOp()){ foreach($s->getLevel()->getEntities() as $e) if(isset($e->namedtag->mgGame) && $e->distance($s) < 3) $e->close(); }
			else{
				$out = []; foreach($this->a as $g => $r) $out[] = "$g " . ($r["ready"] ? "siap" : "disiapkan") . " (" . count($r["players"]) . ")";
				$s->sendMessage(implode(", ", $out) . "\n/mg npc <bedwars|skywars|bridge> , /mg hapus");
			}
			return true;
		}
		if(!$isP){ $s->sendMessage("Perintah untuk pemain"); return true; }
		if(isset(self::GAMES[$c])) $this->join($s, $c);
		elseif($c === "leave"){ $g = $this->in[strtolower($s->getName())] ?? null; $this->leave($s); if($g) $this->check($g); }
		return true;
	}

	private function world(CommandSender $s, $name){
		$srv = $this->getServer(); $root = $srv->getDataPath() . "worlds/";
		if($name === "" || !is_dir($root . $name) || $name === "." || $name === ".."){
			$s->sendMessage("World: " . implode(", ", array_diff(scandir($root), [".", ".."])) . "\nGanti map utama: /world <nama>"); return;
		}
		$d = "$root$name/";
		if(!is_file($d . "level.dat")) return $s->sendMessage("Gagal: level.dat tidak ada");
		if(!is_dir($d . "db")){
			$files = is_dir($d . "region") ? array_diff(scandir($d . "region"), [".", ".."]) : [];
			if(!$files) return $s->sendMessage("Gagal: folder region kosong atau tidak ada");
			$mca = preg_grep('/\.mca$/', $files);
			if($mca) foreach(preg_grep('/\.mcr$/', $files) as $f) unlink($d . "region/" . $f);
		}
		if(!$srv->loadLevel($name)) return $s->sendMessage("Gagal: core tidak bisa membaca map ini (lihat Console)");
		$l = $srv->getLevelByName($name);
		$srv->setDefaultLevel($l); $srv->setConfigString("level-name", $name);
		foreach($srv->getOnlinePlayers() as $p) if(!isset($this->in[strtolower($p->getName())])) $p->teleport($l->getSafeSpawn());
		$s->sendMessage("Map utama: $name");
	}

	private function npc(Player $p, $g){
		$nbt = new CompoundTag("", [
			"Pos" => new ListTag("Pos", [new DoubleTag("", $p->x), new DoubleTag("", $p->y), new DoubleTag("", $p->z)]),
			"Motion" => new ListTag("Motion", [new DoubleTag("", 0), new DoubleTag("", 0), new DoubleTag("", 0)]),
			"Rotation" => new ListTag("Rotation", [new FloatTag("", $p->yaw), new FloatTag("", $p->pitch)]),
			"Skin" => new CompoundTag("Skin", ["Data" => new StringTag("Data", $p->getSkinData()), "Name" => new StringTag("Name", method_exists($p, "getSkinId") ? $p->getSkinId() : $p->getSkinName())]),
			"NameTag" => new StringTag("NameTag", "§b" . ucfirst($g) . "\n§fPukul untuk main"),
			"fhNpc" => new ByteTag("fhNpc", 1), "mgGame" => new StringTag("mgGame", $g)
		]);
		$e = new Human($p->chunk, $nbt); $e->setNameTagVisible(true); $e->spawnToAll();
	}

	/* ---------- event ---------- */
	public function onDamage(EntityDamageEvent $e){
		$t = $e->getEntity(); $by = $e instanceof EntityDamageByEntityEvent ? $e->getDamager() : null;
		if(isset($t->namedtag->mgGame)){
			$e->setCancelled(true);
			if($by instanceof Player) $this->join($by, $t->namedtag["mgGame"]);
			return;
		}
		if(!($t instanceof Player) || !isset($this->in[$n = strtolower($t->getName())])) return;
		$g = $this->in[$n];
		if($by instanceof Player){
			$bn = strtolower($by->getName());
			if(!$this->a[$g]["play"] || ($this->in[$bn] ?? "") !== $g || $this->a[$g]["players"][$bn]["team"] === $this->a[$g]["players"][$n]["team"]) return $e->setCancelled(true);
			$this->last[$n] = [$by->getName(), time()];
		}
		if(!$this->a[$g]["play"] || $e->getFinalDamage() >= $t->getHealth()){
			$e->setCancelled(true);
			if($this->a[$g]["play"]) $this->die_($t);
		}
	}
	public function onMove(PlayerMoveEvent $e){
		$p = $e->getPlayer(); $n = strtolower($p->getName()); $to = $e->getTo();
		if(!isset($this->in[$n])) return;
		$g = $this->in[$n];
		if($p->getLevel()->getFolderName() !== "mg_$g"){ return; }
		if($g === "bridge" && $this->a[$g]["play"] && $to->y < 63 && abs($to->z) <= 2 && abs($to->x) >= 18 && abs($to->x) <= 21.5){
			$team = $this->a[$g]["players"][$n]["team"];
			if(($to->x > 0 ? 1 : 0) !== $team){
				$score = ++$this->a[$g]["score"][$team];
				$this->say($g, $p->getName() . " mencetak gol! Merah " . $this->a[$g]["score"][0] . " - " . $this->a[$g]["score"][1] . " Biru");
				if($score >= 5){ foreach($this->teams($g)[$team] as $name) $this->hook($name, "menang"); return $this->finish($g, $team === 0 ? "Tim Merah" : "Tim Biru"); }
				foreach($this->a[$g]["players"] as $d){ $this->send($d["p"], $g, $d["team"]); $this->kit($d["p"], $g, $d["team"]); }
				return;
			}
		}
		if($to->y < 50) $this->die_($p);
	}
	public function onBreak(BlockBreakEvent $e){
		$p = $e->getPlayer(); $b = $e->getBlock(); $g = substr($b->getLevel()->getFolderName(), 3);
		if(substr($b->getLevel()->getFolderName(), 0, 3) !== "mg_") return;
		$n = strtolower($p->getName()); $k = "$b->x:$b->y:$b->z";
		if(($this->in[$n] ?? "") !== $g || !$this->a[$g]["play"]) return $e->setCancelled(true);
		if($g === "bedwars" && $b->getId() === 26){
			$team = $b->x < 0 ? 0 : 1;
			if($team === $this->a[$g]["players"][$n]["team"]) return $e->setCancelled(true);
			if($this->a[$g]["bed"][$team]) $this->hook($p->getName(), "kasur");
			$this->a[$g]["bed"][$team] = false; $e->setDrops([]);
			return $this->say($g, "Kasur Tim " . ($team ? "Biru" : "Merah") . " hancur!");
		}
		if(!isset($this->a[$g]["placed"][$k])) $e->setCancelled(true);
		else unset($this->a[$g]["placed"][$k]);
	}
	public function onPlace(BlockPlaceEvent $e){
		$b = $e->getBlock(); $f = $b->getLevel()->getFolderName();
		if(substr($f, 0, 3) !== "mg_") return;
		$g = substr($f, 3); $n = strtolower($e->getPlayer()->getName());
		if(($this->in[$n] ?? "") !== $g || !$this->a[$g]["play"] || $b->y > 90 || ($g === "bridge" && abs($b->x) >= 17)) return $e->setCancelled(true);
		$this->a[$g]["placed"]["$b->x:$b->y:$b->z"] = [$b->x, $b->y, $b->z];
	}
	// perintah ekonomi/teleport diblokir di arena supaya barang arena tidak bisa dijual atau dibawa keluar
	public function onCommandUse(PlayerCommandPreprocessEvent $e){
		$m = $e->getMessage();
		if(!isset($this->in[strtolower($e->getPlayer()->getName())]) || substr($m, 0, 1) !== "/") return;
		if(!preg_match('#^/(leave|bw|bws|login|stats|topwin|coord|menu)( |$)#i', $m)){ $e->setCancelled(true); $e->getPlayer()->sendMessage("Perintah dimatikan di arena. /leave untuk keluar."); }
	}
	public function onDrop(PlayerDropItemEvent $e){ $n = strtolower($e->getPlayer()->getName()); if(isset($this->in[$n]) && !$this->a[$this->in[$n]]["play"]) $e->setCancelled(true); }
	public function onQuit(PlayerQuitEvent $e){
		$n = strtolower($e->getPlayer()->getName());
		if(isset($this->in[$n])){ $g = $this->in[$n]; $this->leave($e->getPlayer()); $this->check($g); }
	}
}

class Tick extends \pocketmine\scheduler\PluginTask{
	public function onRun($t){ $this->owner->tick(); }
}
