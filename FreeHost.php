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
use pocketmine\nbt\tag\{CompoundTag, ListTag, DoubleTag, FloatTag, ByteTag};

class Main extends PluginBase implements Listener{
	const RANKS = ["Member", "VIP", "MVP", "Admin"];
	const SHOP = ["roti" => [297, 8, 40], "besi" => [265, 4, 100], "diamond" => [264, 1, 250], "kayu" => [17, 16, 30]];
	private $db = [], $in = [], $tpa = [], $hideBoard = [];

	public function onEnable(){
		@mkdir($this->getDataFolder(), 0777, true);
		$f = $this->getDataFolder() . "users.json";
		$this->db = is_file($f) ? json_decode(file_get_contents($f), true) : [];
		foreach(["register","login","facelogin","money","pay","top","daily","shop","buy","rank","setrank","setmoney","tpa","tpahere","tpaccept","tpdeny","sethome","home","lobby","npc","heal","board","menu","pluginlist"] as $c){
			$this->getServer()->getCommandMap()->register("freehost", new PluginCommand($c, $this));
		}
		$this->getServer()->getPluginManager()->registerEvents($this, $this);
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
		if($c === "menu"){ $s->sendMessage("Member: /register /login /facelogin /money /pay /top /daily /shop /buy /rank /tpa /tpahere /tpaccept /tpdeny /sethome /home /lobby /board /pluginlist\nAdmin: /setrank /setmoney /npc /heal /gamemode /give /kill /kick /ban /op"); return true; }
		if($c === "pluginlist"){ $s->sendMessage("Plugin: " . implode(", ", array_keys($this->getServer()->getPluginManager()->getPlugins()))); return true; }
		if($c === "setrank" || $c === "setmoney"){
			if(!$s->isOp()) $s->sendMessage("Khusus admin");
			elseif(count($a) < 2 || !isset($this->db[$n = strtolower($a[0])])) $s->sendMessage("/$c <pemain terdaftar> <nilai>");
			elseif($c === "setrank" && !in_array($a[1], self::RANKS)) $s->sendMessage("Rank: " . implode(", ", self::RANKS));
			else{ $this->db[$n][$c === "setrank" ? "rank" : "money"] = $c === "setrank" ? $a[1] : max(0, (int) $a[1]); $this->save(); $s->sendMessage("Tersimpan"); }
			return true;
		}
		if(!($s instanceof Player)){ $s->sendMessage("Perintah ini untuk pemain"); return true; }
		$n = $this->key($s);
		if($c === "register"){
			if(isset($this->db[$n])) $s->sendMessage("Sudah terdaftar, pakai /login");
			elseif(!isset($a[0]) || strlen($a[0]) < 6) $s->sendMessage("/register <sandi minimal 6 huruf>");
			else{ $this->db[$n] = ["pw" => password_hash($a[0], PASSWORD_DEFAULT), "money" => 500, "rank" => "Member", "face" => "", "daily" => 0, "home" => null]; $this->save(); $this->in[$n] = true; $s->sendMessage("Terdaftar. Aktifkan /facelogin kalau mau masuk otomatis."); }
			return true;
		}
		if($c === "login"){
			if(isset($this->db[$n], $a[0]) && password_verify($a[0], $this->db[$n]["pw"])){ $this->in[$n] = true; $s->sendMessage("Login berhasil"); }
			else $s->sendMessage("Sandi salah atau belum /register");
			return true;
		}
		if(!isset($this->in[$n])){ $s->sendMessage("Login dulu"); return true; }
		$u = &$this->db[$n];
		$t = isset($a[0]) ? $this->getServer()->getPlayer($a[0]) : null;
		switch($c){
			case "facelogin": $u["face"] = $u["face"] === "" ? $this->face($s) : ""; $s->sendMessage("Face login " . ($u["face"] === "" ? "mati" : "aktif")); break;
			case "money": $s->sendMessage("Uang: " . $u["money"]); break;
			case "rank": $s->sendMessage("Rank: " . $u["rank"]); break;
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
				else{ $u["daily"] = time(); $u["money"] += 200; $s->sendMessage("+200"); }
				break;
			case "shop": foreach(self::SHOP as $k => $v) $s->sendMessage("/buy $k : {$v[1]} buah, harga {$v[2]}"); break;
			case "buy":
				$v = self::SHOP[$a[0] ?? ""] ?? null;
				if(!$v || $u["money"] < $v[2]) $s->sendMessage("Barang tidak ada atau uang kurang");
				else{ $u["money"] -= $v[2]; $s->getInventory()->addItem(Item::get($v[0], 0, $v[1])); $s->sendMessage("Dibeli"); }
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
			case "heal": if($s->isOp()) $s->setHealth($s->getMaxHealth()); else $s->sendMessage("Khusus admin"); break;
			case "npc": $s->isOp() ? $this->npc($s, implode(" ", $a)) : $s->sendMessage("Khusus admin"); break;
		}
		$this->save();
		return true;
	}

	private function npc(Player $p, $name){
		if($name === "hapus"){
			foreach($p->getLevel()->getEntities() as $e) if(isset($e->namedtag->fhNpc) && $e->distance($p) < 3) $e->close();
			return;
		}
		$nbt = new CompoundTag("", [
			"Pos" => new ListTag("Pos", [new DoubleTag("", $p->x), new DoubleTag("", $p->y), new DoubleTag("", $p->z)]),
			"Motion" => new ListTag("Motion", [new DoubleTag("", 0), new DoubleTag("", 0), new DoubleTag("", 0)]),
			"Rotation" => new ListTag("Rotation", [new FloatTag("", $p->yaw), new FloatTag("", $p->pitch)]),
			"fhNpc" => new ByteTag("fhNpc", 1)
		]);
		$e = new Human($p->chunk, $nbt);
		$e->setSkin($p->getSkinData(), method_exists($p, "getSkinId") ? $p->getSkinId() : $p->getSkinName());
		$e->setNameTag($name === "" ? "NPC" : $name);
		$e->setNameTagVisible(true);
		$e->spawnToAll();
	}

	public function tickBoard(){
		foreach($this->getServer()->getOnlinePlayers() as $p){
			$n = $this->key($p);
			if(!isset($this->in[$n])) $p->sendPopup(isset($this->db[$n]) ? "/login <sandi>" : "/register <sandi>");
			elseif(!isset($this->hideBoard[$n])) $p->sendTip(str_repeat(" ", 40) . "FreeHost\n" . str_repeat(" ", 40) . $this->db[$n]["rank"] . " | $" . $this->db[$n]["money"] . "\n" . str_repeat(" ", 40) . "Online " . count($this->getServer()->getOnlinePlayers()));
		}
	}

	public function onJoin(PlayerJoinEvent $e){
		$p = $e->getPlayer(); $n = $this->key($p);
		unset($this->in[$n]);
		if(isset($this->db[$n]) && $this->db[$n]["face"] !== "" && $this->db[$n]["face"] === $this->face($p)){ $this->in[$n] = true; $p->sendMessage("Face login berhasil"); }
		else $p->sendMessage("Ketik /register atau /login. Daftar perintah: /menu");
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
	}
	public function onChat(PlayerChatEvent $e){
		$p = $e->getPlayer(); $this->guard($e, $p);
		if(!$e->isCancelled()) $e->setFormat("[" . $this->db[$this->key($p)]["rank"] . "] " . $p->getName() . ": " . $e->getMessage());
	}
	public function onDamage(EntityDamageEvent $e){
		if(isset($e->getEntity()->namedtag->fhNpc)) $e->setCancelled(true);
		if($e->getEntity() instanceof Player) $this->guard($e, $e->getEntity());
		if($e instanceof EntityDamageByEntityEvent && $e->getDamager() instanceof Player) $this->guard($e, $e->getDamager());
	}
}

class Board extends PluginTask{
	public function onRun($tick){ $this->owner->tickBoard(); }
}
