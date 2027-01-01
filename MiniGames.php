<?php
/**
 * @name MiniGames
 * @main MiniGames\Main
 * @version 3.1.0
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
	// nama => [meta clay/wool, r, g, b]
	const COLORS = ["merah"=>[14,200,30,30], "biru"=>[11,40,60,200], "hijau"=>[13,40,130,40], "kuning"=>[4,240,210,40], "ungu"=>[10,130,40,170], "jingga"=>[1,240,130,20], "putih"=>[0,240,240,240], "hitam"=>[15,25,25,25]];
	private $m = [], $in = [], $saved = [], $lobby = [], $last = [], $tap = [], $lobbyReady = false;

	public function onEnable(){
		$s = $this->getServer();
		$levels = ["mg_lobby"];
		foreach(self::TYPES as $t) foreach([1, 2] as $i){ // 2 arena per game: yang baru tidak menunggu yang lama
			$this->m["{$t}_$i"] = ["type" => $t, "ready" => false, "play" => false, "count" => 5, "players" => [], "placed" => [], "bed" => [], "score" => [0, 0], "colors" => [null, null], "mode" => null, "t" => 0];
			$levels[] = "mg_{$t}_$i";
		}
		foreach($levels as $n){
			if(!$s->isLevelGenerated($n)) $s->generateLevel($n, 1, Flat::class, ["preset" => "2;0;1;"]);
			$s->loadLevel($n);
		}
		foreach(["bedwars", "skywars", "bridge", "pvp", "leave", "mg", "solo", "team", "warna", "world", "worlds"] as $c) $s->getCommandMap()->register("minigames", new PluginCommand($c, $this));
		$s->getPluginManager()->registerEvents($this, $this);
		$s->getScheduler()->scheduleRepeatingTask(new Tick($this), 20);
	}
	public function onDisable(){ foreach($this->getServer()->getOnlinePlayers() as $p) $this->leave($p); }

	/* dipakai plugin lain */
	public function matches($type){ return ["{$type}_1", "{$type}_2"]; }
	public function matchOf($n){ return $this->in[strtolower($n)] ?? null; }
	public function gameOf($n){ $k = $this->matchOf($n); return $k ? $this->m[$k]["type"] : null; }
	public function info($k){ return $this->m[$k]; }
	public function isReady($k){ return $this->m[$k]["ready"]; }
	public function isPlaying($k){ return $this->m[$k]["play"]; }
	private function hook($name, $key){ $p = $this->getServer()->getPluginManager()->getPlugin("MiniStats"); if($p) $p->add($name, $key); }
	private function level($k){ return $this->getServer()->getLevelByName("mg_$k"); }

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


	private function build($k){
		$l = $this->level($k); $g = $this->m[$k]["type"];
		// hapus SEMUA blok di area arena, jadi sisa pertandingan lama (termasuk setelah server mati mendadak) ikut bersih
		list($rx, $rz) = ["bedwars" => [34, 15], "skywars" => [28, 28], "bridge" => [41, 10], "pvp" => [12, 12]][$g];
		for($x = -$rx; $x <= $rx; $x++) for($z = -$rz; $z <= $rz; $z++) for($y = 40; $y <= 95; $y++)
			if($l->getBlockIdAt($x, $y, $z) !== 0) $this->set($l, $x, $y, $z, 0);
		$this->m[$k]["placed"] = [];
		foreach($l->getEntities() as $e) if($e instanceof \pocketmine\entity\Item) $e->close();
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
		}elseif($g === "pvp"){
			$this->island($l, 0, 0, 10, 98);
			for($i = -10; $i <= 10; $i++) foreach([65, 66, 67] as $y){ foreach([-10, 10] as $e){ $this->set($l, $i, $y, $e, 20); $this->set($l, $e, $y, $i, 20); } }
		}else{ // bridge: jembatan 1 blok, panjang 60 (x -30..29)
			for($x = -30; $x <= 29; $x++) $this->set($l, $x, 64, 0, 5);
			foreach([0, 1] as $team){
				$meta = self::COLORS[$this->m[$k]["colors"][$team] ?? ($team ? "biru" : "merah")][0];
				for($i = 0; $i <= 8; $i++) for($z = -3; $z <= 3; $z++){
					$x = $team ? 30 + $i : -31 - $i;
					$this->set($l, $x, 64, $z, ($i >= 4 && $i <= 6 && abs($z) <= 1) ? 0 : 159, ($i >= 4 && $i <= 6 && abs($z) <= 1) ? 0 : $meta);
				}
			}
		}
		$l->setSpawnLocation(new Vector3(1000, 70, 1000)); // jauhkan spawn protection dari arena
		$l->setTime(6000); $l->stopTime();
	}

	private function buildLobby(){
		$l = $this->level("lobby");
		for($x = -8; $x <= 8; $x++) for($z = -8; $z <= 8; $z++) $this->set($l, $x, 64, $z, 20);
		$this->set($l, -2, 65, 5, 42); $this->set($l, 2, 65, 5, 41);
		$x = -7; foreach(self::COLORS as $c){ $this->set($l, $x, 65, -5, 35, $c[0]); $x += 2; }
		$l->setSpawnLocation(new Vector3(1000, 70, 1000)); $l->setTime(6000); $l->stopTime();
	}

	private function loaded($name, $cx){
		$l = $this->level($name); $all = true;
		for($x = -$cx; $x <= $cx; $x++) for($z = -2; $z <= 2; $z++) if(!$l->isChunkPopulated($x, $z)){ $l->loadChunk($x, $z); $l->populateChunk($x, $z, true); $all = false; }
		return $all;
	}
	private function ensure(){
		if(!$this->lobbyReady && $this->loaded("lobby", 1)){ $this->buildLobby(); $this->lobbyReady = true; $this->getLogger()->info("Lobby bridge siap"); }
		foreach($this->m as $k => $r) if(!$r["ready"] && $this->loaded($k, 3)){ $this->build($k); $this->m[$k]["ready"] = true; $this->getLogger()->info("Arena $k siap"); }
	}

	/* ---------- alur game ---------- */
	private function save(Player $p){
		$n = strtolower($p->getName()); $inv = $p->getInventory();
		if(!isset($this->saved[$n])) $this->saved[$n] = [$inv->getContents(), $inv->getArmorContents(), $p->getGamemode()];
		$p->setGamemode(0); $inv->clearAll(); $inv->sendArmorContents($p);
	}
	private function tp(Player $p, $name, $x, $y, $z){ $p->teleport(new Position($x, $y, $z, $this->level($name))); $p->setHealth($p->getMaxHealth()); }
	private function home($k, $d){
		$g = $this->m[$k]["type"];
		if($g === "skywars"){ list($x, $z) = $this->skyPos($d["team"]); return [$x - 0.5, 66, $z - 0.5]; }
		if($g === "pvp"){ list($x, $z) = $this->skyPos($d["team"]); return [$x / 3 + 0.5, 66, $z / 3 + 0.5]; }
		if($g === "bedwars") return [$d["team"] ? 24.5 : -23.5, 66, 0.5];
		return [$d["team"] ? 31.5 : -31.5, 66, 0.5];
	}
	private function send(Player $p, $k, $d){ list($x, $y, $z) = $this->home($k, $d); $this->tp($p, $k, $x, $y, $z); }
	private function say($k, $m){ foreach($this->m[$k]["players"] as $d) $d["p"]->sendMessage("§e[{$this->m[$k]["type"]}] §f$m"); }
	private function teams($k){ $t = []; foreach($this->m[$k]["players"] as $d) $t[$d["team"]][] = $d["p"]->getName(); return $t; }
	private function size($k){ return $this->m[$k]["type"] === "bridge" ? ($this->m[$k]["mode"] === "team" ? 4 : 2) : 8; }

	private function enter(Player $p, $k, $team){
		$n = strtolower($p->getName()); $this->save($p); unset($this->lobby[$n]);
		if(!$this->m[$k]["players"] && $this->m[$k]["type"] !== "bridge") $this->build($k); // pemain pertama selalu dapat map baru
		$used = []; foreach($this->m[$k]["players"] as $d) $used[] = $d["i"];
		for($i = 0; in_array($i, $used); $i++);
		$d = ["p" => $p, "i" => $i, "team" => $team ?? $i];
		$this->in[$n] = $k; $this->m[$k]["players"][$n] = $d;
		$this->send($p, $k, $d);
		$this->say($k, $p->getName() . " bergabung (" . count($this->m[$k]["players"]) . ")");
	}

	public function join(Player $p, $g){
		$n = strtolower($p->getName());
		if(isset($this->in[$n]) || isset($this->lobby[$n])) return $p->sendMessage("Ketik /leave dulu");
		if($g === "bridge"){
			if(!$this->lobbyReady) return $p->sendMessage("Lobby belum siap");
			$this->save($p); $this->lobby[$n] = ["p" => $p, "mode" => null];
			$this->tp($p, "lobby", 0.5, 66, 0.5);
			return $p->sendMessage("Lobby Bridge: tap blok BESI (solo) atau EMAS (team), lalu tap wol warna.\nAtau ketik /solo, /team, /warna <" . implode("|", array_keys(self::COLORS)) . ">");
		}
		foreach($this->matches($g) as $k){
			$r = $this->m[$k];
			if(!$r["ready"] || $r["play"] || count($r["players"]) >= 8) continue;
			$c = [0, 0]; foreach($r["players"] as $d) $c[$d["team"] ? 1 : 0]++;
			return $this->enter($p, $k, $g === "bedwars" ? ($c[0] <= $c[1] ? 0 : 1) : null);
		}
		$p->sendMessage("Semua arena sedang main, coba lagi sebentar");
	}

	private function mode(Player $p, $mode){
		$n = strtolower($p->getName());
		if(!isset($this->lobby[$n])) return $p->sendMessage("Masuk lobby dulu: /bridge");
		$this->lobby[$n]["mode"] = $mode;
		$p->sendMessage("Mode " . ($mode === "team" ? "team (2 lawan 2)" : "solo (1 lawan 1)") . ". Sekarang pilih warna.");
	}
	private function color(Player $p, $c){
		$n = strtolower($p->getName()); $mode = $this->lobby[$n]["mode"] ?? null;
		if(!isset($this->lobby[$n])) return $p->sendMessage("Masuk lobby dulu: /bridge");
		if(!$mode) return $p->sendMessage("Pilih solo atau team dulu");
		if(!isset(self::COLORS[$c])) return $p->sendMessage("Warna: " . implode(", ", array_keys(self::COLORS)));
		$per = $mode === "team" ? 2 : 1;
		// dahulukan arena yang sudah ada pemain
		$keys = $this->matches("bridge"); usort($keys, function($a, $b){ return count($this->m[$b]["players"]) - count($this->m[$a]["players"]); });
		foreach($keys as $k){
			$r = $this->m[$k];
			if(!$r["ready"] || $r["play"] || ($r["mode"] && $r["mode"] !== $mode)) continue;
			$count = [0, 0]; foreach($r["players"] as $d) $count[$d["team"]]++;
			$team = array_search($c, $r["colors"], true);
			if($team === false) $team = array_search(null, $r["colors"], true);
			if($team === false || $count[$team] >= $per) continue;
			$this->m[$k]["mode"] = $mode; $this->m[$k]["colors"][$team] = $c; $this->build($k);
			return $this->enter($p, $k, $team);
		}
		$taken = []; foreach($this->matches("bridge") as $k) foreach($this->m[$k]["colors"] as $x) if($x) $taken[] = $x;
		$p->sendMessage("Warna itu tidak tersedia." . ($taken ? " Warna tim yang menunggu: " . implode(", ", $taken) : ""));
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
		$p->teleport($this->getServer()->getDefaultLevel()->getSafeSpawn());
		$inv = $p->getInventory(); $inv->clearAll(); $inv->setContents($items); $inv->setArmorContents($armor); $inv->sendArmorContents($p);
		$p->setGamemode($gm); $p->setHealth($p->getMaxHealth());
	}
	private function quit(Player $p){ $k = $this->in[strtolower($p->getName())] ?? null; $this->leave($p); if($k) $this->check($k); }

	private function kit(Player $p, $k, $d){
		$inv = $p->getInventory(); $inv->clearAll(); $g = $this->m[$k]["type"]; $armor = null; $color = null;
		if($g === "bedwars") $inv->addItem(Item::get(268), Item::get(35, $d["team"] ? 11 : 14, 16));
		elseif($g === "pvp"){ $inv->addItem(Item::get(267), Item::get(261), Item::get(262, 0, 16), Item::get(364, 0, 5), Item::get(322)); $armor = [306, 307, 308, 309]; }
		elseif($g === "bridge"){
			$c = self::COLORS[$this->m[$k]["colors"][$d["team"]]];
			$inv->addItem(Item::get(267), Item::get(159, $c[0], 64), Item::get(159, $c[0], 64), Item::get(322, 0, 2), Item::get(364, 0, 5));
			$armor = [298, 299, 300, 301]; $color = Color::getRGB($c[1], $c[2], $c[3]);
		}
		if($armor){
			$a = []; foreach($armor as $id){ $item = Item::get($id); if($color) $item->setCustomColor($color); $a[] = $item; }
			$inv->setHelmet($a[0]); $inv->setChestplate($a[1]); $inv->setLeggings($a[2]); $inv->setBoots($a[3]);
		}
		$inv->sendArmorContents($p);
	}

	private function start($k){
		$this->build($k); // setiap pertandingan mulai dari map bersih
		$this->m[$k]["play"] = true; $this->m[$k]["bed"] = [0 => true, 1 => true]; $this->m[$k]["score"] = [0, 0];
		foreach($this->m[$k]["players"] as $d){ $this->send($d["p"], $k, $d); $this->kit($d["p"], $k, $d); }
		$tip = ["bedwars" => "Hancurkan kasur lawan. Shop: pukul NPC", "bridge" => "Masuk lubang lawan 5 kali", "skywars" => "Buka peti, jadilah yang terakhir", "pvp" => "Bertahan sampai terakhir"];
		$this->say($k, "Mulai! " . $tip[$this->m[$k]["type"]]);
	}

	private function finish($k, array $winners){
		$g = $this->m[$k]["type"];
		foreach($winners as $w) $this->hook($w, "menang");
		$this->getServer()->broadcastMessage("§a[$g] Pemenang: " . ($winners ? implode(", ", $winners) : "-"));
		$this->m[$k]["play"] = false;
		foreach($this->m[$k]["players"] as $d) $this->leave($d["p"]);
		$this->m[$k]["colors"] = [null, null]; $this->m[$k]["mode"] = null; $this->m[$k]["count"] = 5;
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
				$need = $r["type"] === "bridge" ? count($r["players"]) >= $this->size($k) : count($this->teams($k)) >= 2;
				if(!$need){ $this->m[$k]["count"] = 5; continue; }
				if($r["count"] <= 0) $this->start($k);
				else{ $this->say($k, "Mulai dalam " . $r["count"]); $this->m[$k]["count"]--; }
			}else foreach($r["players"] as $d) if($d["p"]->getLevel()->getFolderName() !== "mg_$k"){ $this->leave($d["p"]); $this->check($k); }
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
		elseif($c === "solo" || $c === "team") $this->mode($s, $c);
		elseif($c === "warna") $this->color($s, strtolower($a[0] ?? ""));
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
			$e->setCancelled(false); // PvP arena tetap jalan walau dibatalkan aturan dunia utama
		}
		if($e->getFinalDamage() >= $t->getHealth()){ $e->setCancelled(true); $this->die_($t); }
	}
	public function onMove(PlayerMoveEvent $e){
		$p = $e->getPlayer(); $n = strtolower($p->getName()); $to = $e->getTo();
		if(!isset($this->saved[$n])) return;
		$k = $this->in[$n] ?? null;
		if(!$k){ if($to->y < 50 && isset($this->lobby[$n])) $this->tp($p, "lobby", 0.5, 66, 0.5); return; }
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
		if($to->y < 50) $this->die_($p);
	}
	public function onTap(PlayerInteractEvent $e){
		$p = $e->getPlayer(); $n = strtolower($p->getName()); $b = $e->getBlock();
		if($b->getLevel()->getFolderName() !== "mg_lobby" || !isset($this->lobby[$n])) return;
		$e->setCancelled(true);
		if(microtime(true) - ($this->tap[$n] ?? 0) < 1) return;
		$this->tap[$n] = microtime(true);
		if($b->getId() === 42) $this->mode($p, "solo");
		elseif($b->getId() === 41) $this->mode($p, "team");
		elseif($b->getId() === 35) foreach(self::COLORS as $name => $c) if($c[0] === $b->getDamage()) $this->color($p, $name);
	}
	public function onBreak(BlockBreakEvent $e){
		$p = $e->getPlayer(); $b = $e->getBlock(); $f = $b->getLevel()->getFolderName();
		if(substr($f, 0, 3) !== "mg_") return;
		$k = substr($f, 3); $n = strtolower($p->getName()); $key = "$b->x:$b->y:$b->z";
		if(($this->in[$n] ?? "") !== $k || !$this->m[$k]["play"]) return $e->setCancelled(true);
		if($this->m[$k]["type"] === "bedwars" && $b->getId() === 26){
			$team = $b->x < 0 ? 0 : 1;
			if($team === $this->m[$k]["players"][$n]["team"]) return $e->setCancelled(true);
			if($this->m[$k]["bed"][$team]) $this->hook($p->getName(), "kasur");
			$this->m[$k]["bed"][$team] = false; $e->setDrops([]);
			return $this->say($k, "Kasur Tim " . ($team ? "Biru" : "Merah") . " hancur!");
		}
		if(!isset($this->m[$k]["placed"][$key])) $e->setCancelled(true);
		else unset($this->m[$k]["placed"][$key]);
	}
	public function onPlace(BlockPlaceEvent $e){
		$b = $e->getBlock(); $f = $b->getLevel()->getFolderName();
		if(substr($f, 0, 3) !== "mg_") return;
		$k = substr($f, 3); $n = strtolower($e->getPlayer()->getName());
		if(($this->in[$n] ?? "") !== $k || !$this->m[$k]["play"] || $b->y > 90 || ($this->m[$k]["type"] === "bridge" && ($b->x < -30 || $b->x > 29))) return $e->setCancelled(true);
		$this->m[$k]["placed"]["$b->x:$b->y:$b->z"] = [$b->x, $b->y, $b->z];
	}
	public function onCommandUse(PlayerCommandPreprocessEvent $e){
		$m = $e->getMessage();
		if(!isset($this->saved[strtolower($e->getPlayer()->getName())]) || substr($m, 0, 1) !== "/") return;
		if(!preg_match('#^/(leave|solo|team|warna|bw|bws|login|stats|topwin|coord|menu)( |$)#i', $m)){ $e->setCancelled(true); $e->getPlayer()->sendMessage("Perintah dimatikan di minigame. /leave untuk keluar."); }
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
