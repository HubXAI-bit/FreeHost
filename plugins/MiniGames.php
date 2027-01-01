<?php
/**
 * @name MiniGames
 * @main MiniGames\Main
 * @version 4.0.0
 * @api 2.0.0
 */
namespace MiniGames;

use pocketmine\Player;
use pocketmine\block\Block;
use pocketmine\item\Item;
use pocketmine\math\Vector3;
use pocketmine\level\Position;
use pocketmine\entity\Human;
use pocketmine\tile\Tile;
use pocketmine\utils\Color;
use pocketmine\level\generator\Flat;
use pocketmine\command\{Command, CommandSender, PluginCommand};
use pocketmine\event\player\{PlayerQuitEvent, PlayerMoveEvent, PlayerDropItemEvent, PlayerCommandPreprocessEvent, PlayerInteractEvent};
use pocketmine\event\block\{BlockBreakEvent, BlockPlaceEvent};
use pocketmine\event\entity\{EntityDamageEvent, EntityDamageByEntityEvent};
use pocketmine\nbt\tag\{CompoundTag, ListTag, DoubleTag, FloatTag, ByteTag, StringTag, IntTag};

class Main extends \pocketmine\plugin\PluginBase implements \pocketmine\event\Listener{
	const TYPES = ["bedwars", "skywars", "bridge", "pvp"];
	const COLORS = ["merah"=>[14,200,30,30], "biru"=>[11,40,60,200], "hijau"=>[13,40,130,40], "kuning"=>[4,240,210,40], "ungu"=>[10,130,40,170], "jingga"=>[1,240,130,20], "putih"=>[0,240,240,240], "hitam"=>[15,25,25,25]];
	const MODES = ["bedwars" => ["solo" => 1, "duo" => 2, "team" => 4], "skywars" => ["solo" => 1, "duo" => 2], "bridge" => ["solo" => 1, "duo" => 2], "pvp" => ["solo" => 1]];
	const TEAMS = ["bedwars" => 4, "skywars" => 8, "bridge" => 2, "pvp" => 8];
	const LOBBY = ["bridge" => 0, "bedwars" => 48, "skywars" => 96];
	const BW = ["merah", "biru", "hijau", "kuning"];
	// markas BedWars: [x, z, arahX, arahZ, meta kasur]
	const BASE = [[-32,0,-1,0,1], [32,0,1,0,3], [0,-32,0,-1,2], [0,32,0,1,0]];
	const SKY = [[28,0],[-28,0],[0,28],[0,-28],[20,20],[-20,-20],[-20,20],[20,-20]];
	private $m = [], $in = [], $saved = [], $lobby = [], $last = [], $tap = [], $lobbyReady = false;

	public function onEnable(){
		$s = $this->getServer(); $levels = ["mg_lobby"];
		foreach(self::TYPES as $t) foreach([1, 2] as $i){
			$this->m["{$t}_$i"] = $this->fresh($t); $levels[] = "mg_{$t}_$i";
		}
		foreach($levels as $n){
			if(!$s->isLevelGenerated($n)) $s->generateLevel($n, 1, Flat::class, ["preset" => "2;0;1;"]);
			$s->loadLevel($n);
		}
		foreach(["bedwars", "skywars", "bridge", "pvp", "leave", "mg", "solo", "duo", "team", "warna", "world", "worlds"] as $c) $s->getCommandMap()->register("minigames", new PluginCommand($c, $this));
		$s->getPluginManager()->registerEvents($this, $this);
		$s->getScheduler()->scheduleRepeatingTask(new Tick($this), 20);
	}
	private function fresh($t){ return ["type" => $t, "ready" => false, "play" => false, "count" => 0, "players" => [], "placed" => [], "bed" => [], "score" => [0, 0], "colors" => [null, null], "mode" => null, "up" => []]; }
	public function onDisable(){ foreach($this->getServer()->getOnlinePlayers() as $p) $this->leave($p); }

	/* ---------- dipakai plugin lain ---------- */
	public function matches($type){ return ["{$type}_1", "{$type}_2"]; }
	public function matchOf($n){ return $this->in[strtolower($n)] ?? null; }
	public function gameOf($n){ $k = $this->matchOf($n); return $k ? $this->m[$k]["type"] : null; }
	public function info($k){ return $this->m[$k]; }
	public function isReady($k){ return $this->m[$k]["ready"]; }
	public function isPlaying($k){ return $this->m[$k]["play"]; }
	public function gens($k){
		$g = $this->m[$k]["type"]; $out = [];
		if($g === "bedwars"){
			foreach(self::BASE as $b){ list($x, $z, $dx, $dz) = $b; $px = abs($dz); $pz = abs($dx);
				$out[] = ["besi", $x + 3 * $px + $dx + 0.5, 66, $z + 3 * $pz + $dz + 0.5];
				$out[] = ["emas", $x - 3 * $px + $dx + 0.5, 66, $z - 3 * $pz + $dz + 0.5]; }
			foreach([[18,18],[-18,18],[18,-18],[-18,-18]] as $d) $out[] = ["diamond", $d[0] + 0.5, 66, $d[1] + 0.5];
			$out[] = ["emerald", 0.5, 66, 0.5];
		}elseif($g === "skywars"){
			foreach(self::SKY as $p) $out[] = ["besi", $p[0] - 1.5, 66, $p[1] - 1.5];
			$out[] = ["diamond", 0.5, 66, 0.5];
		}elseif($g === "bridge") $out = [["apel", -39.5, 66, 0.5], ["apel", 39.5, 66, 0.5]];
		else foreach([[-8,-8],[8,8],[-8,8],[8,-8]] as $d) $out[] = ["apel", $d[0] + 0.5, 66, $d[1] + 0.5];
		return $out;
	}
	public function shops(){ $out = []; foreach(self::BASE as $b){ list($x, $z, $dx, $dz) = $b; $out[] = [$x + 3 * abs($dz) - 2 * $dx + 0.5, 65, $z + 3 * abs($dx) - 2 * $dz + 0.5]; } return $out; }
	public function setUpgrade($n, $type, $level){
		$k = $this->in[$n]; $t = $this->m[$k]["players"][$n]["team"]; $this->m[$k]["up"][$t][$type] = $level;
		foreach($this->m[$k]["players"] as $d) if($d["team"] === $t){ if($type === "nyawa") $this->health($d["p"], $k, $t); $d["p"]->sendMessage("§aUpgrade tim: $type level $level"); }
	}
	public function setArmor($n, $tier){ $k = $this->in[$n]; $this->m[$k]["players"][$n]["armor"] = $tier; $this->armor($this->m[$k]["players"][$n]["p"], $k, $this->m[$k]["players"][$n]); }
	private function up($k, $team, $type){ return $this->m[$k]["up"][$team][$type] ?? 0; }
	private function hook($name, $key){ $p = $this->getServer()->getPluginManager()->getPlugin("MiniStats"); if($p) $p->add($name, $key); }
	private function level($k){ return $this->getServer()->getLevelByName("mg_$k"); }

	/* ---------- map bawaan ---------- */
	private function set($l, $x, $y, $z, $id, $meta = 0){ $l->setBlock(new Vector3($x, $y, $z), Block::get($id, $meta), true, false); }
	// pulau melayang bulat: atas, tanah, lalu batu meruncing
	private function island($l, $cx, $cz, $r, $top = 2, $rim = null){
		for($d = 0; $d <= $r; $d++){
			$rr = $r - max(0, $d - 1);
			for($x = -$rr; $x <= $rr; $x++) for($z = -$rr; $z <= $rr; $z++){
				$q = $x * $x + $z * $z;
				if($q > $rr * $rr + $rr) continue;
				if($d === 0 && $rim !== null && $q > ($rr - 1) * ($rr - 1) + $rr - 1) $this->set($l, $cx + $x, 64, $cz + $z, 35, $rim);
				else $this->set($l, $cx + $x, 64 - $d, $cz + $z, $d === 0 ? $top : ($d === 1 ? 3 : 1));
			}
		}
	}
	private function tree($l, $x, $z){
		for($a = -2; $a <= 2; $a++) for($b = -2; $b <= 2; $b++) foreach([68, 69] as $y) if(abs($a) + abs($b) <= ($y === 68 ? 3 : 1)) $this->set($l, $x + $a, $y, $z + $b, 18, 4);
		for($y = 65; $y <= 68; $y++) $this->set($l, $x, $y, $z, 17);
	}
	private function chest($l, $x, $y, $z, array $items){
		$this->set($l, $x, $y, $z, 54);
		$old = $l->getTile(new Vector3($x, $y, $z)); if($old) $old->close();
		$nbt = new CompoundTag("", ["Items" => new ListTag("Items", []), "id" => new StringTag("id", "Chest"), "x" => new IntTag("x", $x), "y" => new IntTag("y", $y), "z" => new IntTag("z", $z)]);
		$c = Tile::createTile("Chest", $l->getChunk($x >> 4, $z >> 4, true), $nbt);
		foreach($items as $i => $it) $c->getInventory()->setItem($i * 3, Item::get($it[0], 0, $it[1]));
	}

	private function build($k){
		$l = $this->level($k); $g = $this->m[$k]["type"];
		list($rx, $rz) = ["bedwars" => [41, 41], "skywars" => [36, 36], "bridge" => [46, 9], "pvp" => [14, 14]][$g];
		for($x = -$rx; $x <= $rx; $x++) for($z = -$rz; $z <= $rz; $z++) for($y = 50; $y <= 90; $y++)
			if($l->getBlockIdAt($x, $y, $z) !== 0) $this->set($l, $x, $y, $z, 0);
		$this->m[$k]["placed"] = [];
		foreach($l->getEntities() as $e) if($e instanceof \pocketmine\entity\Item) $e->close();
		if($g === "bedwars"){
			foreach(self::BASE as $team => $b){
				list($x, $z, $dx, $dz, $meta) = $b;
				$this->island($l, $x, $z, 7, 2, self::COLORS[self::BW[$team]][0]);
				$this->set($l, $x + 2 * $dx, 65, $z + 2 * $dz, 26, $meta); $this->set($l, $x + 3 * $dx, 65, $z + 3 * $dz, 26, $meta | 8);
				foreach([-1, 1] as $s){ $px = $x + 5 * $dx + 3 * $s * abs($dz); $pz = $z + 5 * $dz + 3 * $s * abs($dx); $this->set($l, $px, 65, $pz, 85); $this->set($l, $px, 66, $pz, 89); }
			}
			foreach([[18,18],[-18,18],[18,-18],[-18,-18]] as $d) $this->island($l, $d[0], $d[1], 3, 98);
			$this->island($l, 0, 0, 6, 98);
			foreach($this->gens($k) as $n) $this->set($l, (int) floor($n[1]), 64, (int) floor($n[3]), ["besi" => 42, "emas" => 41, "diamond" => 57, "emerald" => 133][$n[0]]);
		}elseif($g === "skywars"){
			$this->island($l, 0, 0, 8, 2);
			foreach([[-4,-4],[4,4]] as $t) $this->tree($l, $t[0], $t[1]);
			foreach([[4,-3],[-4,3]] as $c) $this->chest($l, $c[0], 65, $c[1], [[276,1],[311,1],[322,2],[261,1],[262,16],[5,32]]);
			$this->set($l, 0, 64, 0, 57);
			foreach(self::SKY as $p){
				$this->island($l, $p[0], $p[1], 4, 2);
				$this->chest($l, $p[0] + 2, 65, $p[1] + 1, [[272,1],[5,64],[297,8],[306,1],[307,1],[274,1],[261,1],[262,8]]);
				$this->tree($l, $p[0] - 2, $p[1] + 2);
				$this->set($l, $p[0] - 2, 64, $p[1] - 2, 42);
			}
		}elseif($g === "pvp"){
			$this->island($l, 0, 0, 12, 98);
			for($x = -13; $x <= 13; $x++) for($z = -13; $z <= 13; $z++){ $q = $x * $x + $z * $z; if($q > 156 && $q <= 182) foreach([64, 65, 66, 67] as $y) $this->set($l, $x, $y, $z, $y === 64 ? 98 : 20); }
			foreach([[-5,-5],[5,5],[-5,5],[5,-5]] as $p){ foreach([65,66,67] as $y) $this->set($l, $p[0], $y, $p[1], 98); $this->set($l, $p[0], 68, $p[1], 89); }
		}else{ // jembatan 1 blok, panjang 60 (x -30..29)
			for($x = -30; $x <= 29; $x++) $this->set($l, $x, 64, 0, 5);
			foreach([0, 1] as $team){
				$c = self::COLORS[$this->m[$k]["colors"][$team] ?? ($team ? "biru" : "merah")][0];
				for($i = 0; $i <= 12; $i++){
					$x = $team ? 30 + $i : -31 - $i; $w = $i < 2 || $i > 10 ? 4 : 5;
					for($z = -$w; $z <= $w; $z++){
						if($i >= 4 && $i <= 6 && abs($z) <= 1) continue; // lubang gol
						$rim = abs($z) === $w || $i === 0 || $i === 12 || ($i >= 3 && $i <= 7 && abs($z) <= 2);
						$this->set($l, $x, 64, $z, $rim ? 35 : 159, $c);
						if(abs($z) < $w - 1) $this->set($l, $x, 63, $z, 98);
						if(abs($z) < $w - 3 && $i > 7) $this->set($l, $x, 62, $z, 1);
					}
				}
				$back = $team ? 42 : -43;
				for($z = -4; $z <= 4; $z++){ $tall = abs($z) % 4 === 0 ? 4 : 2; for($y = 65; $y < 65 + $tall; $y++) $this->set($l, $back, $y, $z, $tall === 4 ? 98 : 35, $tall === 4 ? 0 : $c); if($tall === 4) $this->set($l, $back, 69, $z, 89); }
			}
		}
		$l->setSpawnLocation(new Vector3(1000, 70, 1000)); $l->setTime(6000); $l->stopTime();
	}

	private function buildLobby(){
		$l = $this->level("lobby");
		foreach(self::LOBBY as $g => $ox){
			$rim = ["bridge" => 11, "bedwars" => 14, "skywars" => 3][$g];
			for($x = -8; $x <= 8; $x++) for($z = -8; $z <= 8; $z++){
				$edge = max(abs($x), abs($z)) === 8;
				$this->set($l, $ox + $x, 64, $z, $edge ? 35 : 155, $edge ? $rim : 0);
				if($edge) $this->set($l, $ox + $x, 65, $z, 20);
			}
			$this->set($l, $ox - 3, 65, 5, 42); $this->set($l, $ox + 3, 65, 5, 41);
			if($g === "bedwars") $this->set($l, $ox, 65, 5, 57);
			if($g === "bridge"){ $x = -7; foreach(self::COLORS as $c){ $this->set($l, $ox + $x, 65, -5, 35, $c[0]); $x += 2; } }
		}
		$l->setSpawnLocation(new Vector3(1000, 70, 1000)); $l->setTime(6000); $l->stopTime();
	}
	private function loaded($name, $x1, $x2, $r){
		$l = $this->level($name); $all = true;
		for($x = $x1; $x <= $x2; $x++) for($z = -$r; $z <= $r; $z++) if(!$l->isChunkPopulated($x, $z)){ $l->loadChunk($x, $z); $l->populateChunk($x, $z, true); $all = false; }
		return $all;
	}
	private function ensure(){
		if(!$this->lobbyReady && $this->loaded("lobby", -1, 6, 1)){ $this->buildLobby(); $this->lobbyReady = true; $this->getLogger()->info("Lobby minigame siap"); }
		foreach($this->m as $k => $r) if(!$r["ready"] && $this->loaded($k, -3, 2, 3)){ $this->build($k); $this->m[$k]["ready"] = true; $this->getLogger()->info("Arena $k siap"); return; }
	}

	/* ---------- alur game ---------- */
	private function save(Player $p){
		$n = strtolower($p->getName()); $inv = $p->getInventory();
		if(!isset($this->saved[$n])) $this->saved[$n] = [$inv->getContents(), $inv->getArmorContents(), $p->getGamemode()];
		$p->setGamemode(0); $p->setAllowFlight(false); $inv->clearAll(); $inv->sendArmorContents($p);
	}
	private function tp(Player $p, $name, $x, $y, $z){ $p->teleport(new Position($x, $y, $z, $this->level($name))); $p->setHealth($p->getMaxHealth()); }
	private function home($k, $d){
		$g = $this->m[$k]["type"]; $t = $d["team"];
		if($g === "bedwars") return [self::BASE[$t][0] + 0.5, 66, self::BASE[$t][1] + 0.5];
		if($g === "skywars") return [self::SKY[$t][0] + 0.5 + ($d["i"] % 2), 66, self::SKY[$t][1] - 0.5];
		if($g === "pvp") return [self::SKY[$t][0] / 3 + 0.5, 66, self::SKY[$t][1] / 3 + 0.5];
		return [$t ? 31.5 : -31.5, 66, 0.5];
	}
	private function send(Player $p, $k, $d){ list($x, $y, $z) = $this->home($k, $d); $this->tp($p, $k, $x, $y, $z); }
	private function say($k, $m){ foreach($this->m[$k]["players"] as $d) $d["p"]->sendMessage("§e[{$this->m[$k]["type"]}] §f$m"); }
	private function teams($k){ $t = []; foreach($this->m[$k]["players"] as $d) $t[$d["team"]][] = $d["p"]->getName(); return $t; }
	private function per($k){ return self::MODES[$this->m[$k]["type"]][$this->m[$k]["mode"] ?? "solo"]; }
	private function full($k){ $n = 0; foreach($this->teams($k) as $t) if(count($t) >= $this->per($k)) $n++; return $n; }

	private function enter(Player $p, $k, $team){
		$n = strtolower($p->getName()); $this->save($p); unset($this->lobby[$n]);
		if(!$this->m[$k]["players"] && $this->m[$k]["type"] !== "bridge") $this->build($k);
		$used = []; foreach($this->m[$k]["players"] as $d) $used[] = $d["i"];
		for($i = 0; in_array($i, $used); $i++);
		$d = ["p" => $p, "i" => $i, "team" => $team, "armor" => 0];
		$this->in[$n] = $k; $this->m[$k]["players"][$n] = $d;
		$this->send($p, $k, $d);
		$this->say($k, $p->getName() . " bergabung (" . count($this->m[$k]["players"]) . ", mode " . $this->m[$k]["mode"] . ")");
	}

	public function join(Player $p, $g){
		$n = strtolower($p->getName());
		if(isset($this->in[$n]) || isset($this->lobby[$n])) return $p->sendMessage("Ketik /leave dulu");
		if($g === "pvp") return $this->assign($p, "pvp", "solo");
		if(!$this->lobbyReady) return $p->sendMessage("Lobby belum siap");
		$this->save($p); $this->lobby[$n] = ["p" => $p, "type" => $g, "mode" => null];
		$this->tp($p, "lobby", self::LOBBY[$g] + 0.5, 66, 0.5);
		$p->sendMessage("§eLobby " . ucfirst($g) . "§f: tap blok BESI = solo 1v1, EMAS = duo 2v2" . ($g === "bedwars" ? ", DIAMOND = team 4v4" : "") . ($g === "bridge" ? ", lalu tap wol warna" : "") . "\nAtau /solo /duo" . ($g === "bedwars" ? " /team" : ""));
	}
	private function mode(Player $p, $mode){
		$n = strtolower($p->getName());
		if(!isset($this->lobby[$n])) return $p->sendMessage("Masuk lobby minigame dulu");
		$g = $this->lobby[$n]["type"];
		if($g === "bridge" && $mode === "team") $mode = "duo";
		if(!isset(self::MODES[$g][$mode])) return $p->sendMessage("Mode: " . implode(", ", array_keys(self::MODES[$g])));
		if($g !== "bridge") return $this->assign($p, $g, $mode);
		$this->lobby[$n]["mode"] = $mode; $p->sendMessage("Mode $mode. Sekarang pilih warna (tap wol atau /warna <nama>).");
	}
	private function color(Player $p, $c){
		$n = strtolower($p->getName()); $l = $this->lobby[$n] ?? null;
		if(!$l || $l["type"] !== "bridge" || !$l["mode"]) return $p->sendMessage("Di lobby Bridge, pilih solo atau duo dulu");
		if(!isset(self::COLORS[$c])) return $p->sendMessage("Warna: " . implode(", ", array_keys(self::COLORS)));
		$this->assign($p, "bridge", $l["mode"], $c);
	}
	private function assign(Player $p, $g, $mode, $color = null){
		$keys = $this->matches($g); usort($keys, function($a, $b){ return count($this->m[$b]["players"]) - count($this->m[$a]["players"]); });
		$per = self::MODES[$g][$mode];
		foreach($keys as $k){
			$r = $this->m[$k];
			if(!$r["ready"] || $r["play"] || ($r["mode"] && $r["mode"] !== $mode)) continue;
			$count = array_fill(0, self::TEAMS[$g], 0); foreach($r["players"] as $d) $count[$d["team"]]++;
			$team = null;
			if($g === "bridge"){
				$team = array_search($color, $r["colors"], true);
				if($team === false) $team = array_search(null, $r["colors"], true);
				if($team === false || $count[$team] >= $per) continue;
				$this->m[$k]["colors"][$team] = $color;
			}else{
				foreach($count as $t => $c) if($c > 0 && $c < $per){ $team = $t; break; }
				if($team === null) foreach($count as $t => $c) if($c === 0){ $team = $t; break; }
				if($team === null) continue;
			}
			$this->m[$k]["mode"] = $mode;
			if($g === "bridge") $this->build($k);
			return $this->enter($p, $k, $team);
		}
		$p->sendMessage("Arena penuh, sedang main, atau warna sudah dipakai. Coba lagi.");
	}

	private function leave(Player $p){
		$n = strtolower($p->getName());
		if(!isset($this->saved[$n])) return;
		$k = $this->in[$n] ?? null;
		if($k){
			unset($this->in[$n], $this->m[$k]["players"][$n]);
			if(!$this->m[$k]["play"]){
				$teams = $this->teams($k);
				foreach([0, 1] as $t) if(!isset($teams[$t])) $this->m[$k]["colors"][$t] = null;
				if(!$teams) $this->m[$k]["mode"] = null;
			}
		}
		unset($this->lobby[$n]);
		list($items, $armor, $gm) = $this->saved[$n]; unset($this->saved[$n]);
		$p->setMaxHealth(20);
		$p->teleport($this->getServer()->getDefaultLevel()->getSafeSpawn());
		$inv = $p->getInventory(); $inv->clearAll(); $inv->setContents($items); $inv->setArmorContents($armor); $inv->sendArmorContents($p);
		$p->setGamemode($gm); $p->setHealth(20);
	}
	private function quit(Player $p){ $k = $this->in[strtolower($p->getName())] ?? null; $this->leave($p); if($k) $this->check($k); }

	private function health(Player $p, $k, $team){ $max = 20 + 4 * $this->up($k, $team, "nyawa"); $p->setMaxHealth($max); $p->setHealth($max); }
	private function armor(Player $p, $k, $d){
		$g = $this->m[$k]["type"]; $tier = $d["armor"]; $color = null;
		if($g === "skywars") return;
		$ids = $g === "pvp" ? [306,307,308,309] : [[298,299,300,301], [306,307,308,309], [310,311,312,313]][$tier];
		if($ids[0] === 298){ $c = self::COLORS[$g === "bridge" ? $this->m[$k]["colors"][$d["team"]] : self::BW[$d["team"]]]; $color = Color::getRGB($c[1], $c[2], $c[3]); }
		$a = []; foreach($ids as $id){ $item = Item::get($id); if($color) $item->setCustomColor($color); $a[] = $item; }
		$inv = $p->getInventory(); $inv->setHelmet($a[0]); $inv->setChestplate($a[1]); $inv->setLeggings($a[2]); $inv->setBoots($a[3]); $inv->sendArmorContents($p);
	}
	private function kit(Player $p, $k, $d){
		$inv = $p->getInventory(); $inv->clearAll(); $g = $this->m[$k]["type"];
		if($g === "bedwars") $inv->addItem(Item::get(268), Item::get(35, self::COLORS[self::BW[$d["team"]]][0], 16));
		elseif($g === "pvp") $inv->addItem(Item::get(267), Item::get(261), Item::get(262, 0, 32), Item::get(364, 0, 5), Item::get(322, 0, 2));
		elseif($g === "bridge"){
			$meta = self::COLORS[$this->m[$k]["colors"][$d["team"]]][0];
			$inv->addItem(Item::get(267), Item::get(261), Item::get(278), Item::get(159, $meta, 64), Item::get(159, $meta, 64), Item::get(262, 0, 64), Item::get(322, 0, 2), Item::get(364, 0, 5));
		}
		$this->armor($p, $k, $d); $this->health($p, $k, $d["team"]);
	}

	private function start($k){
		$this->build($k);
		$this->m[$k]["play"] = true; $this->m[$k]["bed"] = [true, true, true, true]; $this->m[$k]["score"] = [0, 0]; $this->m[$k]["up"] = [];
		foreach($this->m[$k]["players"] as $d){ $this->send($d["p"], $k, $d); $this->kit($d["p"], $k, $d); }
		$tip = ["bedwars" => "Hancurkan kasur lawan. Shop: pukul NPC di markas", "bridge" => "Masuk lubang lawan 5 kali", "skywars" => "Buka peti, jatuh = kalah", "pvp" => "Bertahan sampai terakhir"];
		$this->say($k, "Mulai! " . $tip[$this->m[$k]["type"]]);
	}
	private function finish($k, array $winners){
		$g = $this->m[$k]["type"];
		foreach($winners as $w) $this->hook($w, "menang");
		$this->getServer()->broadcastMessage("§a[$g] Pemenang: " . ($winners ? implode(", ", $winners) : "-"));
		foreach($this->m[$k]["players"] as $d) $this->leave($d["p"]);
		$this->m[$k] = ["ready" => true] + $this->fresh($g);
		$this->build($k);
	}
	private function check($k){
		if(!$this->m[$k]["play"]) return;
		$teams = $this->teams($k);
		if(count($teams) <= 1) $this->finish($k, $teams ? reset($teams) : []);
	}
	private function die_(Player $p){
		$n = strtolower($p->getName()); $k = $this->in[$n]; $d = $this->m[$k]["players"][$n]; $g = $this->m[$k]["type"];
		if(!$this->m[$k]["play"]){ $this->send($p, $k, $d); return; }
		$hit = $this->last[$n] ?? null; unset($this->last[$n]);
		if($hit && time() - $hit[1] <= 8){ $this->hook($hit[0], "kill"); $this->say($k, $p->getName() . " dikalahkan " . $hit[0]); }
		if($g === "bridge" || ($g === "bedwars" && $this->m[$k]["bed"][$d["team"]])){ $this->send($p, $k, $d); $this->kit($p, $k, $d); return; }
		$this->say($k, $p->getName() . " tersingkir");
		$this->leave($p); $this->check($k);
	}

	public function tick(){
		$this->ensure();
		foreach(array_keys($this->m) as $k){
			$r = $this->m[$k];
			if(!$r["play"]){
				if($this->full($k) < 2){ $this->m[$k]["count"] = 0; continue; }
				$left = ($r["type"] === "pvp" || $r["type"] === "bridge" ? 5 : 10) - $r["count"];
				if($left <= 0) $this->start($k);
				else{ $this->m[$k]["count"]++; if($left % 5 === 0 || $left <= 3) $this->say($k, "Mulai dalam $left"); }
				continue;
			}
			foreach($r["players"] as $d){
				if($d["p"]->getLevel()->getFolderName() !== "mg_$k"){ $this->leave($d["p"]); $this->check($k); continue; }
				if($r["type"] !== "bridge") continue; // panah bridge selalu 64
				$have = 0; foreach($d["p"]->getInventory()->getContents() as $i) if($i->getId() === 262) $have += $i->getCount();
				if($have < 64) $d["p"]->getInventory()->addItem(Item::get(262, 0, 64 - $have));
			}
		}
	}

	public function onCommand(CommandSender $s, Command $cmd, $label, array $a){
		$c = $cmd->getName(); $isP = $s instanceof Player;
		if($c === "world" || $c === "worlds"){
			if(!$s->isOp()) $s->sendMessage("Khusus OP"); else $this->world($s, $c === "world" ? implode(" ", $a) : "");
			return true;
		}
		if($c === "mg"){
			if(($a[0] ?? "") === "npc" && $isP && $s->isOp() && in_array($a[1] ?? "", self::TYPES)) $this->npc($s, $a[1]);
			elseif(($a[0] ?? "") === "hapus" && $isP && $s->isOp()){ foreach($s->getLevel()->getEntities() as $e) if(isset($e->namedtag->mgGame) && $e->distance($s) < 3) $e->close(); }
			else{
				$out = []; foreach($this->m as $k => $r) $out[] = "$k " . ($r["ready"] ? ($r["play"] ? "main" : "siap") : "disiapkan") . " (" . count($r["players"]) . ")";
				$s->sendMessage(implode(", ", $out) . "\n/mg npc <bedwars|skywars|bridge|pvp> , /mg hapus");
			}
			return true;
		}
		if(!$isP){ $s->sendMessage("Perintah untuk pemain"); return true; }
		if(in_array($c, self::TYPES)) $this->join($s, $c);
		elseif($c === "leave") $this->quit($s);
		elseif($c === "warna") $this->color($s, strtolower($a[0] ?? ""));
		else $this->mode($s, $c);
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
			"NameTag" => new StringTag("NameTag", "§b" . ($g === "pvp" ? "PvP" : ucfirst($g)) . "\n§fPukul untuk main"),
			"fhNpc" => new ByteTag("fhNpc", 1), "mgGame" => new StringTag("mgGame", $g)
		]);
		$e = new Human($p->chunk, $nbt); $e->setNameTagVisible(true); $e->spawnToAll();
	}

	/* ---------- event ---------- */
	public function onDamage(EntityDamageEvent $e){
		$t = $e->getEntity(); $by = $e instanceof EntityDamageByEntityEvent ? $e->getDamager() : null;
		if(isset($t->namedtag->mgGame)){ // NPC bukan pemain: tidak bisa dilukai, hanya membuka game
			$e->setCancelled(true);
			if($by instanceof Player && !isset($this->saved[strtolower($by->getName())])) $this->join($by, $t->namedtag["mgGame"]);
			return;
		}
		if(!($t instanceof Player) || !isset($this->saved[$n = strtolower($t->getName())])) return;
		$k = $this->in[$n] ?? null;
		if(!$k || !$this->m[$k]["play"]) return $e->setCancelled(true);
		if($by instanceof Player){
			$bn = strtolower($by->getName());
			if(($this->in[$bn] ?? "") !== $k || $this->m[$k]["players"][$bn]["team"] === $this->m[$k]["players"][$n]["team"]) return $e->setCancelled(true);
			$this->last[$n] = [$by->getName(), time()];
			$e->setCancelled(false);
			if($this->m[$k]["type"] === "bedwars"){ // upgrade tim + tongkat pendorong
				$at = $this->m[$k]["players"][$bn]["team"]; $vt = $this->m[$k]["players"][$n]["team"];
				$dmg = $e->getDamage();
				if(!($e instanceof \pocketmine\event\entity\EntityDamageByChildEntityEvent)){
					$dmg += 1.25 * $this->up($k, $at, "tajam");
					if($by->getInventory()->getItemInHand()->getId() === 280) $e->setKnockBack(1.0);
				}
				$e->setDamage(max(0.5, $dmg * (1 - 0.1 * $this->up($k, $vt, "lindung"))));
			}
		}
		if($e->getFinalDamage() >= $t->getHealth()){ $e->setCancelled(true); $this->die_($t); }
	}
	public function onMove(PlayerMoveEvent $e){
		$p = $e->getPlayer(); $n = strtolower($p->getName()); $to = $e->getTo();
		if(!isset($this->saved[$n])) return;
		$k = $this->in[$n] ?? null;
		if(!$k){ if($to->y < 55 && isset($this->lobby[$n])) $this->tp($p, "lobby", self::LOBBY[$this->lobby[$n]["type"]] + 0.5, 66, 0.5); return; }
		if($p->getLevel()->getFolderName() !== "mg_$k") return;
		$r = $this->m[$k];
		if($r["type"] === "bridge" && $r["play"] && $to->y < 63 && abs($to->z) <= 2){
			$team = $r["players"][$n]["team"];
			$goal = $team ? ($to->x <= -34 && $to->x >= -37) : ($to->x >= 34 && $to->x <= 37);
			if($goal){
				$score = ++$this->m[$k]["score"][$team];
				$this->say($k, $p->getName() . " mencetak gol! " . $r["colors"][0] . " " . $this->m[$k]["score"][0] . " - " . $this->m[$k]["score"][1] . " " . $r["colors"][1]);
				if($score >= 5) return $this->finish($k, $this->teams($k)[$team]);
				foreach($this->m[$k]["players"] as $d){ $this->send($d["p"], $k, $d); $this->kit($d["p"], $k, $d); }
				return;
			}
		}
		if($to->y < 48) $this->die_($p);
	}
	public function onTap(PlayerInteractEvent $e){
		$p = $e->getPlayer(); $n = strtolower($p->getName()); $b = $e->getBlock();
		if($b->getLevel()->getFolderName() !== "mg_lobby" || !isset($this->lobby[$n])) return;
		$e->setCancelled(true);
		if(microtime(true) - ($this->tap[$n] ?? 0) < 1) return;
		$this->tap[$n] = microtime(true);
		if($b->getId() === 42) $this->mode($p, "solo");
		elseif($b->getId() === 41) $this->mode($p, "duo");
		elseif($b->getId() === 57) $this->mode($p, "team");
		elseif($b->getId() === 35) foreach(self::COLORS as $name => $c) if($c[0] === $b->getDamage()) $this->color($p, $name);
	}
	public function onBreak(BlockBreakEvent $e){
		$p = $e->getPlayer(); $b = $e->getBlock(); $f = $b->getLevel()->getFolderName();
		if(substr($f, 0, 3) !== "mg_") return;
		$k = substr($f, 3); $n = strtolower($p->getName()); $key = "$b->x:$b->y:$b->z";
		if(($this->in[$n] ?? "") !== $k || !$this->m[$k]["play"]) return $e->setCancelled(true);
		if($this->m[$k]["type"] === "bedwars" && $b->getId() === 26){
			$team = abs($b->x) > abs($b->z) ? ($b->x < 0 ? 0 : 1) : ($b->z < 0 ? 2 : 3);
			if($team === $this->m[$k]["players"][$n]["team"]) return $e->setCancelled(true);
			if($this->m[$k]["bed"][$team]) $this->hook($p->getName(), "kasur");
			$this->m[$k]["bed"][$team] = false; $e->setDrops([]);
			return $this->say($k, "Kasur Tim " . self::BW[$team] . " hancur!");
		}
		if(!isset($this->m[$k]["placed"][$key])) $e->setCancelled(true);
		else unset($this->m[$k]["placed"][$key]);
	}
	public function onPlace(BlockPlaceEvent $e){
		$b = $e->getBlock(); $f = $b->getLevel()->getFolderName();
		if(substr($f, 0, 3) !== "mg_") return;
		$k = substr($f, 3); $n = strtolower($e->getPlayer()->getName());
		if(($this->in[$n] ?? "") !== $k || !$this->m[$k]["play"] || $b->y > 85 || ($this->m[$k]["type"] === "bridge" && ($b->x < -30 || $b->x > 29))) return $e->setCancelled(true);
		$this->m[$k]["placed"]["$b->x:$b->y:$b->z"] = [$b->x, $b->y, $b->z];
	}
	public function onCommandUse(PlayerCommandPreprocessEvent $e){
		$m = $e->getMessage();
		if(!isset($this->saved[strtolower($e->getPlayer()->getName())]) || substr($m, 0, 1) !== "/") return;
		if(!preg_match('#^/(leave|solo|duo|team|warna|bw|bws|login|stats|topwin|coord|menu)( |$)#i', $m)){ $e->setCancelled(true); $e->getPlayer()->sendMessage("Perintah dimatikan di minigame. /leave untuk keluar."); }
	}
	public function onDrop(PlayerDropItemEvent $e){
		$n = strtolower($e->getPlayer()->getName());
		if(isset($this->saved[$n]) && (!isset($this->in[$n]) || !$this->m[$this->in[$n]]["play"])) $e->setCancelled(true);
	}
	public function onQuit(PlayerQuitEvent $e){ $this->quit($e->getPlayer()); }
}

class Tick extends \pocketmine\scheduler\PluginTask{
	public function onRun($t){ $this->owner->tick(); }
}
