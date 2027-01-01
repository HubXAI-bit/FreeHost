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
	public function onEnable(){
		foreach(["eat", "poop", "npcname"] as $c) $this->getServer()->getCommandMap()->register("admintools", new PluginCommand($c, $this));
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

	/** @priority HIGH */
	public function onPre(PlayerCommandPreprocessEvent $e){ // menggantikan /fly dan /heal bawaan (dulu semua OP bisa)
		if($e->isCancelled() || !preg_match('#^/(fly|heal)( |$)#i', $e->getMessage(), $m)) return;
		$e->setCancelled(true); $this->extra($e->getPlayer(), strtolower($m[1]));
	}

	public function onCommand(CommandSender $s, Command $c, $label, array $a){
		$isP = $s instanceof Player; $name = $c->getName();
		$rank = $isP ? $this->rank($s->getName()) : "Owner"; // console = owner
		if($name === "eat"){ $isP ? $this->extra($s, "eat") : $s->sendMessage("Untuk pemain"); }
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
