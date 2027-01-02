<?php
/**
 * @name AdminTools
 * @main AdminTools\Main
 * @version 1.0.0
 * @api 2.0.0
 */
namespace AdminTools;

use pocketmine\Player;
use pocketmine\command\{Command, CommandSender, ConsoleCommandSender, PluginCommand};
use pocketmine\event\player\PlayerCommandPreprocessEvent;
use pocketmine\nbt\tag\StringTag;

class Main extends \pocketmine\plugin\PluginBase implements \pocketmine\event\Listener{
	private $gone = [];
	public function onEnable(){
		foreach(["eat", "poop", "npcname", "giverank", "takerank", "vanish", "unvanish", "minigame"] as $c) $this->getServer()->getCommandMap()->register("admintools", new PluginCommand($c, $this));
		$this->getServer()->getPluginManager()->registerEvents($this, $this);
		$this->getLogger()->info("AdminTools aktif");
	}
	// rank dibaca dari data plugin bawaan FreeHost
	private function users(){
		$fh = $this->getServer()->getPluginManager()->getPlugin("FreeHost");
		$f = $fh ? $fh->getDataFolder() . "users.json" : "";
		return is_file($f) ? json_decode(file_get_contents($f), true) : [];
	}
	private function rank($name){ return $this->users()[strtolower($name)]["rank"] ?? "Member"; }

	private function extra(Player $p, $c){
		if(!in_array($this->rank($p->getName()), ["Owner", "Admin"])){ $p->sendMessage("§cKhusus Owner dan Admin"); return; }
		if($c === "heal"){ $p->setHealth($p->getMaxHealth()); $p->sendMessage("Nyawa penuh"); }
		elseif($c === "eat"){ $p->setFood(20); $p->sendMessage("Kenyang"); }
		elseif($p->getGamemode() !== 0) $p->sendMessage("Fly hanya perlu di Survival");
		else{ $p->setAllowFlight(!$p->getAllowFlight()); $p->sendMessage("Fly " . ($p->getAllowFlight() ? "aktif, lompat dua kali" : "mati")); }
	}

	public function onJoin(\pocketmine\event\player\PlayerJoinEvent $e){
		foreach($this->getServer()->getOnlinePlayers() as $o) if(isset($this->gone[strtolower($o->getName())])) $e->getPlayer()->hidePlayer($o);
	}
	public function onQuit(\pocketmine\event\player\PlayerQuitEvent $e){ unset($this->gone[strtolower($e->getPlayer()->getName())]); }

	/** @priority HIGH */
	public function onPre(PlayerCommandPreprocessEvent $e){ // menggantikan /fly dan /heal bawaan (dulu semua OP bisa)
		if($e->isCancelled() || !preg_match('#^/(fly|heal)( |$)#i', $e->getMessage(), $m)) return;
		$e->setCancelled(true); $this->extra($e->getPlayer(), strtolower($m[1]));
	}

	public function onCommand(CommandSender $s, Command $c, $label, array $a){
		$isP = $s instanceof Player; $name = $c->getName();
		$rank = $isP ? $this->rank($s->getName()) : "Owner"; // console = owner
		if($name === "minigame"){
			$s->sendMessage("§eMinigame:§f /bedwars /skywars /bridge /pvp /sumo /tnttag /cv /parkour\n/leave untuk keluar. Hadiah menang: uang");
		}elseif($name === "vanish" || $name === "unvanish"){
			if(!$isP || !in_array($rank, ["Owner", "Admin"])){ $s->sendMessage("§cKhusus Owner dan Admin"); return true; }
			if($name === "vanish") $this->gone[strtolower($s->getName())] = true; else unset($this->gone[strtolower($s->getName())]);
			foreach($this->getServer()->getOnlinePlayers() as $o) if($o !== $s) $name === "vanish" ? $o->hidePlayer($s) : $o->showPlayer($s);
			$s->sendMessage($name === "vanish" ? "Kamu sekarang tidak terlihat" : "Kamu terlihat lagi");
		}elseif($name === "giverank" || $name === "takerank"){
			$new = $name === "giverank" ? array_pop($a) : "Member"; $target = implode(" ", $a);
			if(!in_array($rank, ["Owner", "Admin"])) $s->sendMessage("§cKhusus Owner dan Admin");
			elseif(!isset($this->users()[strtolower($target)])) $s->sendMessage($name === "giverank" ? "/giverank <pemain> <rank>" : "/takerank <pemain>");
			elseif(in_array($this->rank($target), ["Owner", "Admin"]) || in_array(strtolower((string) $new), ["owner", "admin"])) $s->sendMessage("§cRank Owner/Admin tidak bisa diatur lewat perintah ini");
			else{ $this->getServer()->dispatchCommand(new ConsoleCommandSender(), "setrank $target $new"); $s->sendMessage("Perintah dikirim: $target -> $new"); }
		}elseif($name === "eat"){ $isP ? $this->extra($s, "eat") : $s->sendMessage("Untuk pemain"); }
		elseif($name === "poop"){
			$target = implode(" ", $a);
			if($rank !== "Owner") $s->sendMessage("§cKhusus Owner");
			elseif(!isset($this->users()[strtolower($target)])) $s->sendMessage("/poop <pemain yang sudah register>");
			elseif($this->rank($target) === "Owner") $s->sendMessage("Dia sudah Owner");
			else{
				$this->getServer()->dispatchCommand(new ConsoleCommandSender(), "setrank $target Admin");
				$s->sendMessage("$target sekarang Admin dan OP");
			}
		}elseif($name === "npcname"){
			if(!$isP || !in_array($rank, ["Owner", "Admin"])){ $s->sendMessage("§cKhusus Owner dan Admin (di dalam game)"); return true; }
			$best = null;
			foreach($s->getLevel()->getEntities() as $e) if(isset($e->namedtag->fhNpc) && $e->distance($s) < 4 && (!$best || $e->distance($s) < $best->distance($s))) $best = $e;
			if(!$best || !$a) $s->sendMessage("Berdiri dekat NPC lalu /npcname <nama> (pakai | untuk baris baru)");
			else{
				$text = str_replace(["|", "&"], ["\n", "§"], implode(" ", $a));
				$best->setNameTag($text); $best->namedtag->NameTag = new StringTag("NameTag", $text);
				$s->sendMessage("Nama NPC diganti");
			}
		}
		return true;
	}
}
