package id.freehost.panel;

import android.app.*;
import android.content.*;
import android.net.Uri;
import android.os.Bundle;
import android.text.InputType;
import android.webkit.*;
import android.widget.EditText;

public class Main extends Activity {
    private WebView web;
    private ValueCallback<Uri[]> picker;
    private AlertDialog dialog;

    @Override public void onCreate(Bundle b) {
        super.onCreate(b);
        web = new WebView(this);
        setContentView(web);
        web.getSettings().setJavaScriptEnabled(true);
        web.getSettings().setDomStorageEnabled(true);
        web.setWebViewClient(new WebViewClient() {
            @Override public boolean shouldOverrideUrlLoading(WebView v, WebResourceRequest r) {
                String host = r.getUrl().getHost();
                if (host == null || !host.endsWith("playit.gg")) return false;
                startActivity(new Intent(Intent.ACTION_VIEW, r.getUrl()));
                return true;
            }
            @Override public void onReceivedHttpAuthRequest(WebView v, final HttpAuthHandler h, String host, String realm) {
                if (local() && host.equals("127.0.0.1") && h.useHttpAuthUsernamePassword()) { h.proceed("admin", Server.password(Main.this)); return; }
                ask("Sandi panel", "", true, new Answer() {
                    public void ok(String s) { h.proceed("admin", s); }
                    public void cancel() { h.cancel(); address(); }
                });
            }
            @Override public void onReceivedError(WebView v, WebResourceRequest r, WebResourceError e) {
                if (r.isForMainFrame() && !local()) address();
            }
        });
        web.setWebChromeClient(new WebChromeClient() {
            @Override public boolean onShowFileChooser(WebView v, ValueCallback<Uri[]> cb, FileChooserParams p) {
                if (picker != null) picker.onReceiveValue(null);
                picker = cb;
                Intent i = new Intent(Intent.ACTION_GET_CONTENT).addCategory(Intent.CATEGORY_OPENABLE).setType("*/*");
                startActivityForResult(i, 1);
                return true;
            }
        });
        String url = getPreferences(0).getString("url", "");
        if (local()) startLocal(); else if (url.isEmpty()) choose(); else web.loadUrl(url);
    }

    interface Answer { void ok(String s); void cancel(); }

    private void ask(String title, String value, boolean secret, final Answer a) {
        if (dialog != null && dialog.isShowing()) dialog.cancel();
        final EditText in = new EditText(this);
        in.setSingleLine();
        in.setInputType(InputType.TYPE_CLASS_TEXT | (secret ? InputType.TYPE_TEXT_VARIATION_PASSWORD : InputType.TYPE_TEXT_VARIATION_URI));
        in.setText(value);
        dialog = new AlertDialog.Builder(this).setTitle(title).setView(in)
            .setPositiveButton("Lanjut", (d, w) -> a.ok(in.getText().toString().trim()))
            .setNegativeButton("Batal", (d, w) -> a.cancel())
            .setOnCancelListener(d -> a.cancel()).show();
    }

    private void address() {
        ask("Alamat panel (contoh 192.168.1.5:8080)", getPreferences(0).getString("url", ""), false, new Answer() {
            public void ok(String s) {
                if (s.isEmpty()) return;
                if (!s.startsWith("http")) s = "http://" + s;
                stopService(new Intent(Main.this, Server.class));
                getPreferences(0).edit().putString("url", s).putBoolean("local", false).apply();
                web.loadUrl(s);
            }
            public void cancel() { }
        });
    }

    @Override protected void onActivityResult(int code, int result, Intent data) {
        if (code != 1 || picker == null) return;
        picker.onReceiveValue(result == RESULT_OK && data != null && data.getData() != null ? new Uri[]{data.getData()} : null);
        picker = null;
    }

    private boolean local() { return getPreferences(0).getBoolean("local", false); }

    private void choose() {
        new AlertDialog.Builder(this).setTitle("Server berjalan di mana?")
            .setItems(new String[]{"Di HP ini (unduh data sekali, pakai Wi-Fi)", "Server sendiri (isi alamat)"}, (d, w) -> {
                if (w == 1) { address(); return; }
                getPreferences(0).edit().putBoolean("local", true).apply();
                startLocal();
            }).show();
    }

    private void startLocal() {
        startForegroundService(new Intent(this, Server.class));
        web.postDelayed(new Runnable() {
            public void run() {
                if (!local()) return;
                new Thread(() -> {
                    boolean up;
                    try (java.net.Socket s = new java.net.Socket("127.0.0.1", 8080)) { up = true; } catch (Exception e) { up = false; }
                    final boolean ready = up;
                    web.post(() -> {
                        if (ready) web.loadUrl("http://127.0.0.1:8080");
                        else { web.loadData("<h2>FreeHost</h2><p>" + Uri.encode(Server.status) + "</p>", "text/html", null); web.postDelayed(this, 2000); }
                    });
                }).start();
            }
        }, 500);
    }

    @Override public void onBackPressed() {
        new AlertDialog.Builder(this).setItems(new String[]{"Muat ulang", "Ganti mode server", "Matikan server HP", "Keluar"}, (d, w) -> {
            if (w == 0) { if (local()) startLocal(); else web.reload(); }
            else if (w == 1) choose();
            else { if (w == 2) stopService(new Intent(this, Server.class)); finish(); }
        }).show();
    }
}
