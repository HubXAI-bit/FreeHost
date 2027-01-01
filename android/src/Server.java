package id.freehost.panel;

import android.app.*;
import android.content.*;
import android.os.*;
import java.io.*;
import java.net.URL;
import java.security.MessageDigest;
import java.util.*;

public class Server extends Service {
    static volatile String status = "Menyiapkan server...";
    private static final String URL_ROOTFS = "https://github.com/HubXAI-bit/FreeHost/releases/download/v1.9-beta/FreeHost-rootfs-arm64.tar.gz";
    private java.lang.Process proc;
    private Thread worker;
    private PowerManager.WakeLock lock;

    static String password(Context c) {
        SharedPreferences p = c.getSharedPreferences("server", 0);
        String s = p.getString("pw", null);
        if (s == null) { s = UUID.randomUUID().toString(); p.edit().putString("pw", s).apply(); }
        return s;
    }

    @Override public IBinder onBind(Intent i) { return null; }

    @Override public int onStartCommand(Intent i, int flags, int id) {
        NotificationManager nm = getSystemService(NotificationManager.class);
        nm.createNotificationChannel(new NotificationChannel("s", "Server", NotificationManager.IMPORTANCE_LOW));
        startForeground(1, new Notification.Builder(this, "s").setSmallIcon(R.drawable.icon).setContentTitle("FreeHost aktif")
            .setContentIntent(PendingIntent.getActivity(this, 0, new Intent(this, Main.class), 0)).build());
        if (lock == null) { lock = getSystemService(PowerManager.class).newWakeLock(PowerManager.PARTIAL_WAKE_LOCK, "freehost:server"); lock.acquire(); }
        if (worker == null || !worker.isAlive()) { worker = new Thread(this::run); worker.start(); }
        return START_STICKY;
    }

    private void run() {
        try {
            if (!Arrays.asList(Build.SUPPORTED_ABIS).contains("arm64-v8a")) throw new IOException("HP ini bukan arm64");
            File root = getFilesDir(), fs = new File(root, "rootfs"), bin = new File(root, "bin");
            bin.mkdirs(); new File(root, "tmp").mkdirs(); new File(root, "data").mkdirs();
            for (String n : new String[]{"proot", "loader", "libtalloc.so.2", "libandroid-shmem.so"}) {
                File out = new File(bin, n);
                try (InputStream in = getAssets().open("bin/" + n); OutputStream o = new FileOutputStream(out)) { copy(in, o, null); }
                out.setExecutable(true);
            }
            File ok = new File(fs, ".ok");
            String want, have = "";
            try (BufferedReader r = new BufferedReader(new InputStreamReader(getAssets().open("rootfs.sha256")))) { want = r.readLine().trim(); }
            if (ok.exists()) try (BufferedReader r = new BufferedReader(new FileReader(ok))) { have = String.valueOf(r.readLine()); }
            if (!want.equals(have)) {
                new ProcessBuilder("/system/bin/rm", "-rf", fs.getPath()).start().waitFor();
                File tar = new File(root, "rootfs.tar.gz");
                MessageDigest md = MessageDigest.getInstance("SHA-256");
                status = "Mengunduh data server...";
                try (InputStream in = new URL(URL_ROOTFS).openStream(); OutputStream o = new FileOutputStream(tar)) { copy(in, o, md); }
                StringBuilder hex = new StringBuilder();
                for (byte b : md.digest()) hex.append(String.format("%02x", b));
                if (!want.contentEquals(hex)) throw new IOException("unduhan rusak, coba lagi");
                status = "Memasang data server, tunggu beberapa menit...";
                fs.mkdirs();
                if (new ProcessBuilder("/system/bin/tar", "-xzf", tar.getPath(), "-C", fs.getPath()).redirectErrorStream(true)
                        .redirectOutput(new File(root, "panel.log")).start().waitFor() != 0) throw new IOException("gagal memasang");
                tar.delete(); try (Writer w = new FileWriter(ok)) { w.write(want); }
            }
            status = "Menyalakan panel...";
            try (Writer w = new FileWriter(new File(root, "resolv.conf"))) { w.write("nameserver 8.8.8.8\nnameserver 1.1.1.1\n"); }
            ProcessBuilder pb = new ProcessBuilder(bin + "/proot", "--kill-on-exit", "--link2symlink", "-r", fs.getPath(),
                "-b", "/dev", "-b", "/proc", "-b", "/sys", "-b", root + "/data:/data", "-b", root + "/resolv.conf:/etc/resolv.conf", "-w", "/app",
                "/usr/bin/env", "-i", "PATH=/usr/local/bin:/usr/bin:/bin", "HOME=/tmp", "LANG=C.UTF-8", "PANEL_BIND=127.0.0.1", "FREEHOST_STDIN=1",
                "PANEL_PASSWORD=" + password(this), "/usr/bin/python3", "-u", "/app/panel.py");
            pb.environment().put("PROOT_LOADER", bin + "/loader");
            pb.environment().put("PROOT_TMP_DIR", root + "/tmp");
            pb.environment().put("PROOT_NO_SECCOMP", "1");
            pb.environment().put("LD_LIBRARY_PATH", bin.getPath());
            pb.environment().remove("LD_PRELOAD");
            File log = new File(root, "panel.log");
            proc = pb.redirectErrorStream(true).redirectOutput(log).start();
            int code = proc.waitFor();
            String last = "", line;
            try (BufferedReader r = new BufferedReader(new FileReader(log))) { while ((line = r.readLine()) != null) last = line; }
            status = "Panel berhenti (" + code + "): " + last;
        } catch (Exception e) { status = "Gagal: " + e.getMessage(); }
    }

    private static void copy(InputStream in, OutputStream out, MessageDigest md) throws IOException {
        byte[] b = new byte[65536]; long total = 0; int n;
        while ((n = in.read(b)) > 0) {
            out.write(b, 0, n); total += n;
            if (md != null) { md.update(b, 0, n); status = "Mengunduh data server: " + total / 1048576 + " MB"; }
        }
    }

    @Override public void onDestroy() {
        final java.lang.Process p = proc;
        if (p != null) new Thread(() -> {
            try { p.getOutputStream().close(); p.waitFor(40, java.util.concurrent.TimeUnit.SECONDS); } catch (Exception e) { }
            p.destroy();
        }).start();
        if (lock != null) lock.release();
        status = "Menyiapkan server...";
    }
}
