<?php
/**
 * @name FreeHost
 * @main FreeHost\Main
 * @version 1.0.0
 * @api 2.0.0
 */
namespace FreeHost;

use pocketmine\Player;
use pocketmine\plugin\PluginBase;
use pocketmine\command\{Command, CommandSender, PluginCommand};
use pocketmine\event\Listener;
use pocketmine\event\player\{PlayerJoinEvent, PlayerQuitEvent, PlayerMoveEvent, PlayerChatEvent, PlayerCommandPreprocessEvent, PlayerInteractEvent, PlayerDropItemEvent};
use pocketmine\event\block\{BlockBreakEvent, BlockPlaceEvent};
use pocketmine\event\entity\{EntityDamageEvent, EntityDamageByEntityEvent};
use pocketmine\scheduler\PluginTask;
use pocketmine\entity\Human;
use pocketmine\item\Item;
use pocketmine\level\Position;
use pocketmine\nbt\tag\{CompoundTag, ListTag, DoubleTag, FloatTag, ByteTag, StringTag};

class Main extends PluginBase implements Listener{
	const RANKS = [
		"Owner"=>["4",5000,"Developer server, akses penuh"], "Admin"=>["c",3000,"Di-OP oleh Owner, kelola server"],
		"Manager"=>["6",2000,"Staf pengelola (tanpa OP)"], "Moderator"=>["2",1800,"Staf penjaga chat (tanpa OP)"],
		"Helper"=>["a",1500,"Staf bantuan (tanpa OP)"], "Builder"=>["e",1400,"Pembangun map"],
		"YouTuber"=>["c",1300,"Kreator video"], "Partner"=>["d",1200,"Rekan server"],
		"Sultan"=>["6",1100,"Donatur tertinggi"], "Legend"=>["e",1000,"Pemain legendaris"],
		"Mythic"=>["5",900,"Pemain mitos"], "Hero"=>["9",800,"Pahlawan server"],
		"MVP+"=>["b",700,"MVP tingkat atas"], "MVP"=>["b",600,"Pemain terbaik"],
		"VIP+"=>["a",500,"VIP tingkat atas"], "VIP"=>["a",400,"Anggota VIP"],
		"Elite"=>["3",350,"Pemain elite"], "Warrior"=>["4",300,"Petarung"],
		"Miner"=>["8",250,"Penambang"], "Member"=>["7",200,"Pemain biasa"]];
	// nama => [id, jumlah, harga]
	const SHOP = [
		"blok"=>["batu"=>[1,16,40],"rumput"=>[2,16,30],"tanah"=>[3,16,16],"cobble"=>[4,16,32],"papan"=>[5,16,30],"pasir"=>[12,16,30],"kerikil"=>[13,16,30],"kayu"=>[17,16,60],"kaca"=>[20,16,60],"wool"=>[35,16,80],"bata"=>[45,16,120],"rakbuku"=>[47,4,100],"obsidian"=>[49,4,200],"obor"=>[50,16,40],"tangga"=>[65,16,40],"glowstone"=>[89,8,120]],
		"alat"=>["pickbatu"=>[274,1,50],"pickbesi"=>[257,1,200],"pickdiamond"=>[278,1,900],"kapakbesi"=>[258,1,200],"kapakdiamond"=>[279,1,900],"sekopbesi"=>[256,1,100],"cangkulbesi"=>[292,1,150],"gunting"=>[359,1,100],"pemantik"=>[259,1,80],"pancing"=>[346,1,80],"ember"=>[325,1,150],"kompas"=>[345,1,100],"jam"=>[347,1,150]],
		"senjata"=>["pedangbatu"=>[272,1,60],"pedangbesi"=>[267,1,200],"pedangdiamond"=>[276,1,700],"busur"=>[261,1,150],"panah"=>[262,16,60]],
		"armor"=>["helmkulit"=>[298,1,60],"bajukulit"=>[299,1,100],"celanakulit"=>[300,1,90],"sepatukulit"=>[301,1,50],"helmbesi"=>[306,1,250],"bajubesi"=>[307,1,400],"celanabesi"=>[308,1,350],"sepatubesi"=>[309,1,200],"helmdiamond"=>[310,1,1200],"bajudiamond"=>[311,1,2000],"celanadiamond"=>[312,1,1700],"sepatudiamond"=>[313,1,1000]],
		"makanan"=>["apel"=>[260,8,40],"roti"=>[297,8,40],"steak"=>[364,8,80],"babi"=>[320,8,80],"ayam"=>[366,8,70],"wortel"=>[391,8,30],"kentang"=>[393,8,40],"apelemas"=>[322,1,300],"kue"=>[354,1,100],"semangka"=>[360,16,30]],
		"material"=>["batubara"=>[263,8,80],"besi"=>[265,4,100],"emas"=>[266,4,160],"diamond"=>[264,1,250],"emerald"=>[388,1,300],"redstone"=>[331,16,80],"stik"=>[280,16,20],"benang"=>[287,8,60],"kulit"=>[334,8,80],"mesiu"=>[289,8,90]],
		"lainnya"=>["kasur"=>[355,1,100],"papantulis"=>[323,4,40],"perahu"=>[333,1,80],"minecart"=>[328,1,150],"rel"=>[66,16,100],"bibit"=>[6,4,40],"benih"=>[295,16,20],"pelana"=>[329,1,500],"tnt"=>[46,4,300]]];
	const PRICES = ["Miner"=>2000,"Warrior"=>5000,"Elite"=>10000,"VIP"=>20000,"VIP+"=>35000];
	const SELL = ["tanah","cobble","pasir","kerikil","kayu","batubara","besi","emas","diamond","emerald","benang","kulit","mesiu"];
	const COLORS = ["0"=>[0,0,0],"1"=>[0,0,170],"2"=>[0,170,0],"3"=>[0,170,170],"4"=>[170,0,0],"5"=>[170,0,170],"6"=>[255,170,0],"7"=>[170,170,170],"8"=>[85,85,85],"9"=>[85,85,255],"a"=>[85,255,85],"b"=>[85,255,255],"c"=>[255,85,85],"d"=>[255,85,255],"e"=>[255,255,85],"f"=>[255,255,255]];
	private $db = [], $in = [], $tpa = [], $hideBoard = [], $pending = [], $confirm = [], $tapped = [];

	public function onEnable(){
		@mkdir($this->getDataFolder(), 0777, true);
		$f = $this->getDataFolder() . "users.json";
		$this->db = is_file($f) ? json_decode(file_get_contents($f), true) : [];
		foreach(["register","login","facelogin","money","pay","top","daily","shop","buy","rank","setrank","setmoney","tpa","tpahere","tpaccept","tpdeny","sethome","home","lobby","npc","heal","fly","ranks","sell","buyrank","setwarp","board","menu","pluginlist"] as $c){
			$this->getServer()->getCommandMap()->register("freehost", new PluginCommand($c, $this));
		}
		$this->getServer()->getPluginManager()->registerEvents($this, $this);
		// tunnel memakai port publik berbeda; tanpa ini RakLib menolak pemain
		foreach($this->getServer()->getNetwork()->getInterfaces() as $i) if($i instanceof \pocketmine\network\RakLibInterface) $i->setPortCheck(false);
		$this->getServer()->getScheduler()->scheduleRepeatingTask(new Board($this), 20);
	}

	private function save(){ file_put_contents($this->getDataFolder() . "users.json", json_encode($this->db)); }
	private function key(Player $p){ return strtolower($p->getName()); }
	private function face(Player $p){
		$s = $p->getSkinData(); $f = "";
		for($y = 8; $y < 16; $y++) $f .= substr($s, ($y * 64 + 8) * 4, 32);
		return hash("sha256", $f . "|" . $p->getClientId());
	}

	public function onCommand(CommandSender $s, Command $cmd, $label, array $a){
		$c = $cmd->getName();
		if($c === "menu"){ $s->sendMessage("Member: /register /login /facelogin /money /pay /top /daily /shop /buy /sell /rank /ranks /buyrank /tpa /tpahere /tpaccept /tpdeny /sethome /home /lobby /board /pluginlist\nOwner/Admin: /setrank <pemain> <rank> /fly /setmoney /setwarp <nama> /npc <teleport|shop|buy|sell|rank|hapus> /heal /gamemode /give /kill /kick /ban /op"); return true; }
		if($c === "pluginlist"){ $s->sendMessage("Plugin: " . implode(", ", array_keys($this->getServer()->getPluginManager()->getPlugins()))); return true; }
		if($c === "ranks"){ foreach(self::RANKS as $k => $v) $s->sendMessage("§{$v[0]}$k §f- {$v[2]} (harian {$v[1]})"); return true; }
		if($c === "setrank"){ $this->setRank($s, $a); return true; }
		if($c === "setmoney"){
			if(!$s->isOp()) $s->sendMessage("Khusus Owner/Admin");
			elseif(count($a) < 2 || !isset($this->db[$n = strtolower($a[0])])) $s->sendMessage("/setmoney <pemain terdaftar> <jumlah>");
			else{ $this->db[$n]["money"] = max(0, (int) $a[1]); $this->save(); $s->sendMessage("Tersimpan"); }
			return true;
		}
		if(!($s instanceof Player)){ $s->sendMessage("Perintah ini untuk pemain"); return true; }
		$n = $this->key($s);
		if($c === "register"){
			if(isset($this->db[$n])) $s->sendMessage("Sudah terdaftar, pakai /login");
			elseif(!isset($a[0]) || strlen($a[0]) < 6) $s->sendMessage("/register <sandi minimal 6 huruf>");
			else{ $this->db[$n] = ["pw" => password_hash($a[0], PASSWORD_DEFAULT), "money" => 500, "rank" => "Member", "face" => $this->face($s), "daily" => 0, "home" => null]; $this->save(); $this->in[$n] = true; $s->sendMessage("Terdaftar. Face login aktif untuk perangkat ini."); }
			return true;
		}
		if($c === "login"){
			if(isset($this->db[$n], $a[0]) && password_verify($a[0], $this->db[$n]["pw"])){ $this->in[$n] = true; $this->db[$n]["face"] = $this->face($s); $this->save(); $s->sendMessage("Login berhasil"); }
			else $s->sendMessage("Sandi salah atau belum /register");
			return true;
		}
		if(!isset($this->in[$n])){ $s->sendMessage("Login dulu"); return true; }
		$u = &$this->db[$n];
		$t = isset($a[0]) ? $this->getServer()->getPlayer($a[0]) : null;
		switch($c){
			case "facelogin": $u["nofl"] = empty($u["nofl"]); $s->sendMessage("Face login " . ($u["nofl"] ? "mati" : "aktif")); break;
			case "money": $s->sendMessage("Uang: " . $u["money"]); break;
			case "rank": $r = $this->rankOf($n); $s->sendMessage("Rank: $r - " . self::RANKS[$r][2]); break;
			case "pay":
				$x = (int) ($a[1] ?? 0);
				if(!$t || $t === $s || !isset($this->db[$this->key($t)]) || $x < 1 || $x > $u["money"]) $s->sendMessage("/pay <pemain online> <jumlah>");
				else{ $u["money"] -= $x; $this->db[$this->key($t)]["money"] += $x; $t->sendMessage($s->getName() . " mengirim $x"); $s->sendMessage("Terkirim"); }
				break;
			case "top":
				$m = array_map(function($d){ return $d["money"]; }, $this->db); arsort($m);
				foreach(array_slice($m, 0, 5, true) as $k => $v) $s->sendMessage("$k: $v");
				break;
			case "daily":
				if(time() - $u["daily"] < 86400) $s->sendMessage("Hadiah harian sudah diambil");
				else{ $u["daily"] = time(); $v = self::RANKS[$this->rankOf($n)][1]; $u["money"] += $v; $s->sendMessage("+$v"); }
				break;
			case "shop": $this->showShop($s, strtolower($a[0] ?? "")); break;
			case "buy": $this->buy($s, strtolower($a[0] ?? ""), (int) ($a[1] ?? 1)); return true;
			case "sell": $this->sell($s, strtolower($a[0] ?? ""), isset($a[1]) ? (int) $a[1] : null); return true;
			case "buyrank": $this->buyRank($s, $a[0] ?? ""); return true;
			case "setwarp":
				if(!$s->isOp() || !isset($a[0])) $s->sendMessage("/setwarp <nama> (khusus OP)");
				else{ $w = $this->warps(); $w[strtolower($a[0])] = [$s->x, $s->y, $s->z, $s->getLevel()->getFolderName()]; file_put_contents($this->getDataFolder() . "warps.json", json_encode($w)); $s->sendMessage("Warp disimpan"); }
				break;
			case "tpa": case "tpahere":
				if(!$t || $t === $s) $s->sendMessage("/$c <pemain>");
				else{ $this->tpa[$this->key($t)] = [$s->getName(), $c, time()]; $t->sendMessage($s->getName() . ($c === "tpa" ? " ingin teleport ke kamu" : " mengajak kamu teleport") . ". /tpaccept atau /tpdeny"); $s->sendMessage("Permintaan dikirim"); }
				break;
			case "tpaccept": case "tpdeny":
				$r = $this->tpa[$n] ?? null; unset($this->tpa[$n]);
				$o = $r ? $this->getServer()->getPlayerExact($r[0]) : null;
				if(!$o || time() - $r[2] > 60) $s->sendMessage("Tidak ada permintaan aktif");
				elseif($c === "tpdeny") $o->sendMessage("TPA ditolak");
				elseif($r[1] === "tpa") $o->teleport($s);
				else $s->teleport($o);
				break;
			case "sethome": $u["home"] = [$s->x, $s->y, $s->z, $s->getLevel()->getFolderName()]; $s->sendMessage("Home disimpan"); break;
			case "home":
				$h = $u["home"]; $l = $h ? $this->getServer()->getLevelByName($h[3]) : null;
				$l ? $s->teleport(new Position($h[0], $h[1], $h[2], $l)) : $s->sendMessage("Belum ada /sethome");
				break;
			case "lobby": $s->teleport($this->getServer()->getDefaultLevel()->getSafeSpawn()); break;
			case "board": if(isset($this->hideBoard[$n])) unset($this->hideBoard[$n]); else $this->hideBoard[$n] = true; break;
			case "fly":
				if(!$s->isOp()) $s->sendMessage("Khusus OP (Owner/Admin)");
				elseif($s->getGamemode() !== 0) $s->sendMessage("Fly hanya perlu di Survival");
				else{ $s->setAllowFlight(!$s->getAllowFlight()); $s->sendMessage("Fly " . ($s->getAllowFlight() ? "aktif, tekan lompat dua kali" : "mati")); }
				break;
			case "heal": if($s->isOp()) $s->setHealth($s->getMaxHealth()); else $s->sendMessage("Khusus admin"); break;
			case "npc": $s->isOp() ? $this->npc($s, array_map("strtolower", $a)) : $s->sendMessage("Khusus admin"); break;
		}
		$this->save();
		return true;
	}

	private function rankOf($n){ $r = $this->db[$n]["rank"] ?? "Member"; return isset(self::RANKS[$r]) ? $r : "Member"; }

	private function setRank(CommandSender $s, array $a){
		$want = array_pop($a); $rank = null;
		foreach(self::RANKS as $k => $v) if(strcasecmp($k, (string) $want) === 0) $rank = $k;
		$n = strtolower(implode(" ", $a));
		$me = $s instanceof Player ? $this->key($s) : null;
		$owner = $me === null || (isset($this->in[$me]) && $this->rankOf($me) === "Owner");
		$staff = ["Owner", "Admin"];
		if(!$owner && !$s->isOp()){ $s->sendMessage("Khusus Owner/Admin"); return; }
		if($rank === null || !isset($this->db[$n])){ $s->sendMessage("/setrank <pemain yang sudah register> <rank>, daftar: /ranks"); return; }
		$old = $this->rankOf($n);
		if(!$owner && (in_array($rank, $staff) || in_array($old, $staff))){ $s->sendMessage("Hanya Owner yang bisa mengatur Owner/Admin"); return; }
		$this->db[$n]["rank"] = $rank; $this->save();
		$t = $this->getServer()->getPlayerExact($n);
		if(in_array($rank, $staff)) $this->getServer()->addOp($n);
		elseif(in_array($old, $staff)){
			$this->getServer()->removeOp($n);
			if($t && $t->getGamemode() === 0) $t->setAllowFlight(false);
		}
		if($t) $t->sendMessage("Rank kamu sekarang $rank");
		$s->sendMessage("Rank $n: $rank");
	}

	private function welcome(Player $p){
		$n = $this->key($p); $skin = $p->getSkinData();
		$info = [1 => "§fSelamat datang", 2 => "§e" . $p->getName(), 4 => "§fRank : " . $this->rankOf($n),
			6 => isset($this->in[$n]) ? "§aFace login berhasil" : (isset($this->db[$n]) ? "§cKetik /login <sandi>" : "§cKetik /register <sandi>")];
		for($y = 0; $y < 8; $y++){
			$line = "";
			for($x = 0; $x < 8 && strlen($skin) >= 8192; $x++){
				$o = ((8 + $y) * 64 + 8 + $x) * 4; $hat = $o + 128;
				if(ord($skin[$hat + 3]) > 127) $o = $hat;
				$best = "f"; $min = PHP_INT_MAX;
				foreach(self::COLORS as $code => $c){
					$d = pow(ord($skin[$o]) - $c[0], 2) + pow(ord($skin[$o + 1]) - $c[1], 2) + pow(ord($skin[$o + 2]) - $c[2], 2);
					if($d < $min){ $min = $d; $best = $code; }
				}
				$line .= "§" . $best . "█";
			}
			$p->sendMessage($line . "  " . ($info[$y] ?? ""));
		}
	}

	private function warps(){ $f = $this->getDataFolder() . "warps.json"; return is_file($f) ? json_decode(file_get_contents($f), true) : []; }

	private function showShop(Player $p, $k){
		if(!isset(self::SHOP[$k])){ $p->sendMessage("Kategori: " . implode(", ", array_keys(self::SHOP)) . "\nKetik /shop <kategori>"); return; }
		$list = []; foreach(self::SHOP[$k] as $i => $v) $list[] = "$i x{$v[1]} \${$v[2]}";
		$p->sendMessage(implode(" | ", $list) . "\n/buy <nama> [paket] , /sell <nama> [jumlah]");
	}

	private function item($k){ foreach(self::SHOP as $items) if(isset($items[$k])) return $items[$k]; return null; }

	private function buy(Player $p, $k, $q){
		$v = $this->item($k); $n = $this->key($p);
		if(!$v){ $p->sendMessage("Barang tidak ada, lihat /shop"); return; }
		if($p->getGamemode() !== 0){ $p->sendMessage("Shop hanya untuk mode Survival"); return; }
		$q = max(1, min(10, $q)); $item = Item::get($v[0], 0, $v[1] * $q);
		if($this->db[$n]["money"] < $v[2] * $q) $p->sendMessage("Uang kurang");
		elseif(!$p->getInventory()->canAddItem($item)) $p->sendMessage("Inventory penuh");
		else{ $this->db[$n]["money"] -= $v[2] * $q; $p->getInventory()->addItem($item); $this->save(); $p->sendMessage("Dibeli: $k x" . $v[1] * $q); }
	}

	private function sell(Player $p, $k, $q = null){
		if(!in_array($k, self::SELL)){ $p->sendMessage("Bisa dijual: " . implode(", ", self::SELL)); return; }
		if($p->getGamemode() !== 0){ $p->sendMessage("Shop hanya untuk mode Survival"); return; }
		$v = $this->item($k); $inv = $p->getInventory(); $have = 0;
		foreach($inv->getContents() as $i) if($i->getId() === $v[0] && $i->getDamage() === 0) $have += $i->getCount();
		$q = $q === null ? $have : min($have, max(0, $q));
		$gain = (int) floor($q * $v[2] / $v[1] / 2);
		if($gain < 1){ $p->sendMessage("Barang kurang: $k"); return; }
		$inv->removeItem(Item::get($v[0], 0, $q)); $this->db[$this->key($p)]["money"] += $gain; $this->save(); $p->sendMessage("Terjual $k x$q, +$gain");
	}

	private function buyRank(Player $p, $want){
		$n = $this->key($p); $rank = null; $cur = $this->rankOf($n); $list = [];
		foreach(self::PRICES as $r => $price){ $list[] = "$r \$$price"; if(strcasecmp($r, $want) === 0) $rank = $r; }
		$order = array_keys(self::RANKS);
		if($rank === null) $p->sendMessage("Rank dijual: " . implode(" | ", $list) . "\nKetik /buyrank <rank>");
		elseif(array_search($cur, $order) <= array_search($rank, $order)) $p->sendMessage("Rank kamu ($cur) sudah setara atau lebih tinggi");
		elseif($this->db[$n]["money"] < self::PRICES[$rank]) $p->sendMessage("Uang kurang, harga \$" . self::PRICES[$rank]);
		else{ $this->db[$n]["money"] -= self::PRICES[$rank]; $this->db[$n]["rank"] = $rank; $this->save(); $p->sendMessage("Selamat, rank kamu sekarang $rank"); }
	}

	private function npc(Player $p, array $a){
		$type = array_shift($a);
		if($type === "buy" && ($a[0] ?? "") === "rank"){ $type = "rank"; array_shift($a); }
		if($type === "buyrank") $type = "rank";
		$arg = $a[0] ?? "";
		if($type === "hapus"){
			foreach($p->getLevel()->getEntities() as $e) if(isset($e->namedtag->fhNpc) && $e->distance($p) < 3) $e->close();
			return;
		}
		$labels = ["teleport" => "Teleport", "shop" => "Shop", "buy" => "Beli", "sell" => "Jual", "rank" => "Beli Rank"];
		if(!isset($labels[$type])){ $p->sendMessage("/npc teleport [warp] | shop [kategori] | buy <barang> | sell [barang] | rank [nama] | hapus"); return; }
		if($type === "teleport" && $arg !== "" && !isset($this->warps()[$arg])){ $p->sendMessage("Warp belum ada. Berdiri di tujuan lalu /setwarp $arg"); return; }
		if($type === "buy" && !$this->item($arg)){ $p->sendMessage("/npc buy <barang>, nama barang lihat /shop"); return; }
		if($type === "sell" && $arg !== "" && !in_array($arg, self::SELL)){ $p->sendMessage("Bisa dijual: " . implode(", ", self::SELL)); return; }
		if($type === "rank" && $arg !== ""){
			$found = ""; foreach(self::PRICES as $r => $x) if(strcasecmp($r, $arg) === 0) $found = $r;
			if($found === ""){ $p->sendMessage("Hanya: " . implode(", ", array_keys(self::PRICES))); return; }
			$arg = $found;
		}
		$this->makeNpc($p->getLevel(), $p->x, $p->y, $p->z, $p->yaw, $p->pitch, $p->getSkinData(),
			method_exists($p, "getSkinId") ? $p->getSkinId() : $p->getSkinName(), "§a" . $labels[$type] . ($arg === "" ? "" : "\n§f$arg"), "$type|$arg");
		$p->sendMessage("NPC dibuat. Pukul/tap NPC untuk memakai.");
	}

	public function makeNpc($level, $x, $y, $z, $yaw, $pitch, $skin, $skinName, $name, $act){
		$nbt = new CompoundTag("", [
			"Pos" => new ListTag("Pos", [new DoubleTag("", $x), new DoubleTag("", $y), new DoubleTag("", $z)]),
			"Motion" => new ListTag("Motion", [new DoubleTag("", 0), new DoubleTag("", 0), new DoubleTag("", 0)]),
			"Rotation" => new ListTag("Rotation", [new FloatTag("", $yaw), new FloatTag("", $pitch)]),
			"Skin" => new CompoundTag("Skin", ["Data" => new StringTag("Data", $skin), "Name" => new StringTag("Name", $skinName)]),
			"NameTag" => new StringTag("NameTag", $name),
			"fhNpc" => new ByteTag("fhNpc", 1),
			"fhAct" => new StringTag("fhAct", $act)
		]);
		$e = new Human($level->getChunk($x >> 4, $z >> 4, true), $nbt);
		$e->setNameTagVisible(true);
		$e->spawnToAll();
		return $e;
	}

	private function useNpc(Player $p, $act){
		$n = $this->key($p);
		if(!isset($this->in[$n]) || microtime(true) - ($this->tapped[$n] ?? 0) < 1) return;
		$this->tapped[$n] = microtime(true);
		list($type, $arg) = explode("|", $act . "|");
		if($type === "shop") $this->showShop($p, $arg);
		elseif($type === "buy") $this->buy($p, $arg, 1);
		elseif($type === "sell"){
			if($arg !== "") $this->sell($p, $arg);
			else{
				$held = []; foreach($p->getInventory()->getContents() as $i) if($i->getDamage() === 0) $held[$i->getId()] = true;
				$any = false; foreach(self::SELL as $k) if(isset($held[$this->item($k)[0]])){ $this->sell($p, $k); $any = true; }
				if(!$any) $p->sendMessage("Tidak ada barang yang bisa dijual");
			}
		}elseif($type === "rank"){
			if($arg === "") $this->buyRank($p, "");
			elseif(($this->confirm[$n][0] ?? "") === $arg && time() - $this->confirm[$n][1] <= 5){ unset($this->confirm[$n]); $this->buyRank($p, $arg); }
			else{ $this->confirm[$n] = [$arg, time()]; $p->sendMessage("Rank $arg harga \$" . self::PRICES[$arg] . ". Tap sekali lagi untuk membeli."); }
		}elseif($type === "teleport"){
			$w = $this->warps()[$arg] ?? null; $l = $w ? $this->getServer()->getLevelByName($w[3]) : null;
			$p->teleport($l ? new Position($w[0], $w[1], $w[2], $l) : $this->getServer()->getDefaultLevel()->getSafeSpawn());
		}
	}

	public function tickBoard(){
		$pad = "\n" . str_repeat(" ", 40); $srv = $this->getServer();
		foreach($srv->getOnlinePlayers() as $p){
			$n = $this->key($p);
			if(isset($this->pending[$n]) && --$this->pending[$n] <= 0){ unset($this->pending[$n]); $this->welcome($p); }
			if(!isset($this->in[$n])) $p->sendPopup(isset($this->db[$n]) ? "/login <sandi>" : "/register <sandi>");
			elseif(!isset($this->hideBoard[$n])) $p->sendTip(ltrim($pad, "\n") . "Name : " . $p->getName() . $pad . "Money : " . $this->db[$n]["money"] . $pad . "Rank : " . $this->rankOf($n) . $pad . "Online : " . count($srv->getOnlinePlayers()) . "/" . $srv->getMaxPlayers());
		}
	}

	public function onJoin(PlayerJoinEvent $e){
		$p = $e->getPlayer(); $n = $this->key($p);
		unset($this->in[$n]);
		if(isset($this->db[$n]) && empty($this->db[$n]["nofl"]) && $this->db[$n]["face"] === $this->face($p)) $this->in[$n] = true;
		$this->pending[$n] = 2;
	}
	public function onQuit(PlayerQuitEvent $e){ unset($this->in[$this->key($e->getPlayer())]); }
	private function guard($e, Player $p){ if(!isset($this->in[$this->key($p)])) $e->setCancelled(true); }
	public function onMove(PlayerMoveEvent $e){ if($e->getFrom()->distance($e->getTo()) > 0.1) $this->guard($e, $e->getPlayer()); }
	public function onBreak(BlockBreakEvent $e){ $this->guard($e, $e->getPlayer()); }
	public function onPlace(BlockPlaceEvent $e){ $this->guard($e, $e->getPlayer()); }
	public function onTouch(PlayerInteractEvent $e){ $this->guard($e, $e->getPlayer()); }
	public function onDrop(PlayerDropItemEvent $e){ $this->guard($e, $e->getPlayer()); }
	public function onCmd(PlayerCommandPreprocessEvent $e){
		$m = strtolower($e->getMessage());
		if(substr($m, 0, 1) === "/" && !preg_match('#^/(register|login)( |$)#', $m)) $this->guard($e, $e->getPlayer());
		if(preg_match('#^/(pocketmine:)?(op|deop|stop)( |$)#', $m) && $this->rankOf($this->key($e->getPlayer())) !== "Owner") $e->setCancelled(true);
	}
	public function onChat(PlayerChatEvent $e){
		$p = $e->getPlayer(); $this->guard($e, $p);
		if(!$e->isCancelled()) $r = $this->rankOf($this->key($p)); if(!$e->isCancelled()) $e->setFormat("§" . self::RANKS[$r][0] . "[$r]§f " . $p->getName() . ": " . $e->getMessage());
	}
	public function onDamage(EntityDamageEvent $e){
		$t = $e->getEntity();
		if(isset($t->namedtag->fhNpc)){
			$e->setCancelled(true);
			if($e instanceof EntityDamageByEntityEvent && $e->getDamager() instanceof Player && isset($t->namedtag->fhAct)) $this->useNpc($e->getDamager(), $t->namedtag["fhAct"]);
			return;
		}
		if($e->getEntity() instanceof Player) $this->guard($e, $e->getEntity());
		if($e instanceof EntityDamageByEntityEvent && $e->getDamager() instanceof Player) $this->guard($e, $e->getDamager());
	}
}

class Board extends PluginTask{
	public function onRun($tick){ $this->owner->tickBoard(); }
}
