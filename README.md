# FreeHost V1 beta
Panel hosting server MCPE **0.14.3** dan **0.15.10** (core: Genisys), maksimal 5 server.

## Pasang (VPS Linux atau PC yang menyala terus)
    git clone https://github.com/HubXAI-bit/FreeHost && cd FreeHost
    PANEL_PASSWORD='ganti-sandi-ini' docker compose up -d --build

Buka `http://IP-SERVER:8080`, user `admin`. Buka port TCP 8080 dan UDP 19132-19136.

## 24/7
Server yang mati otomatis dinyalakan lagi, dan container hidup lagi setelah reboot. FreeHost **tidak menyediakan mesin**: online 24/7 hanya kalau mesinmu menyala 24/7.

## Batasan beta
- Panel memakai HTTP; untuk internet publik, pasang HTTPS (reverse proxy).
- Face login = cocokkan wajah skin + ID perangkat, bukan kamera.
- Scoreboard berupa teks di layar (client lama tidak punya scoreboard).
- Map LevelDB dari HP dan mod .js/.mcpack tidak didukung.
- Plugin yang diunggah bisa menjalankan kode apa pun: pasang hanya dari sumber tepercaya.

## HTTPS (butuh domain yang mengarah ke server, port 80 dan 443 terbuka)
    DOMAIN=panel.domainmu.com PANEL_BIND=127.0.0.1 PANEL_PASSWORD='sandi-kuat' docker compose --profile https up -d --build

## Aplikasi Android
Unduh `FreeHost-v1-beta.apk` di halaman Releases, lalu isi alamat panel (pakai `https://...` jika HTTPS aktif). Tombol kembali membuka menu ganti alamat.

## V1.1: server di HP (tanpa VPS)
Android 8+ arm64. Pasang APK, pilih "Di HP ini". Data server diunduh sekali. Teman di Wi-Fi yang sama masuk lewat `IP-HP:19132`.
Memakai [proot Termux](https://github.com/termux/proot) (GPL-2.0).

## V1.3
Set Owner pertama: pemain `/register`, lalu di Console panel ketik `setrank NamaPemain Owner`. Owner bisa `/setrank <pemain> Admin` (otomatis OP). Daftar rank: `/ranks`. OP: `/fly`.

## V1.4: supaya HP lain bisa join
- Satu Wi-Fi/hotspot: pakai alamat di Dashboard.
- Beda jaringan: tekan "Aktifkan join dari internet", setujui di playit.gg (akun gratis), pakai alamat yang muncul. Memakai [playit-agent](https://github.com/playit-cloud/playit-agent) (BSD-2). Lalu lintas lewat server playit; gratis maksimal 4 tunnel UDP.

## V1.5
- NPC (OP): `/npc teleport [warp]`, `/npc shop [kategori]`, `/npc buy <barang>`, `/npc sell [barang]`, `/npc rank [nama]`, `/npc hapus`. Warp dibuat dengan `/setwarp <nama>`.
- Mod `.js`/`.modpkg`: pemain mengunduh dari port 8081 lalu memasang di BlockLauncher.

## V1.6: join dari internet
Setujui agen, lalu di playit.gg: Add Tunnel > Minecraft Bedrock, local port 19132 (server ke-2 19133, dst). Alamatnya muncul di Dashboard.

## V1.7
Map HP (LevelDB, .mcworld/zip) bisa diimpor. File selain map/plugin disimpan untuk diunduh pemain di port 8081.

## V1.9
Map yang diimpor menjadi map utama setelah Restart. Plugin CoordDay: koordinat dan hari, `/coord` untuk sembunyikan.

## Minigame (plugins/MiniGames.php)
Unggah lewat tab Map/Plugin/Mod lalu Restart. OP: `/mg npc bedwars|skywars|bridge`, `/world <nama>`. Pemain: `/bedwars`, `/skywars`, `/bridge`, `/leave`, `/bw`. Pelengkap: ItemGenerator (`/gen`), BedWarsShop, MiniStats (`/stats`, `/topwin`).
