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
            @Override public void onReceivedHttpAuthRequest(WebView v, final HttpAuthHandler h, String host, String realm) {
                ask("Sandi panel", "", true, new Answer() {
                    public void ok(String s) { h.proceed("admin", s); }
                    public void cancel() { h.cancel(); address(); }
                });
            }
            @Override public void onReceivedError(WebView v, WebResourceRequest r, WebResourceError e) {
                if (r.isForMainFrame()) address();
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
        if (url.isEmpty()) address(); else web.loadUrl(url);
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
                getPreferences(0).edit().putString("url", s).apply();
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

    @Override public void onBackPressed() {
        new AlertDialog.Builder(this).setItems(new String[]{"Muat ulang", "Ganti alamat", "Keluar"}, (d, w) -> {
            if (w == 0) web.reload(); else if (w == 1) address(); else finish();
        }).show();
    }
}
