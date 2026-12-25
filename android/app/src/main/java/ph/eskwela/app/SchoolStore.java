package ph.eskwela.app;

import android.app.Activity;
import android.content.ActivityNotFoundException;
import android.content.Context;
import android.content.Intent;
import android.content.SharedPreferences;
import android.net.ConnectivityManager;
import android.net.NetworkCapabilities;
import android.os.Handler;
import android.os.Looper;
import android.provider.Settings;
import android.webkit.CookieManager;
import android.webkit.WebStorage;
import android.webkit.WebView;

final class SchoolStore {
    private static final String ORIGIN = "origin";
    private static final String NAME = "name";
    private static final long PAGE_CLOSE_MS = 400;

    private final SharedPreferences prefs;

    SchoolStore(Context context) {
        prefs = context.getSharedPreferences("school", Context.MODE_PRIVATE);
    }

    String origin() {
        String origin = prefs.getString(ORIGIN, null);
        return SchoolAddress.isAllowedOrigin(origin) ? origin : null;
    }

    String name() {
        return prefs.getString(NAME, "E-Skwela");
    }

    void save(String origin, String name) {
        prefs.edit().putString(ORIGIN, origin).putString(NAME, name).commit();
    }

    void forget(Context context, Runnable done) {
        prefs.edit().clear().commit();
        SchoolActivity.closeOpenPage();
        WebView cleaner = new WebView(context);
        cleaner.clearCache(true);
        cleaner.destroy();
        new Handler(Looper.getMainLooper()).postDelayed(() -> {
            WebStorage.getInstance().deleteAllData();
            CookieManager cookies = CookieManager.getInstance();
            cookies.removeAllCookies(removed -> {
                cookies.flush();
                done.run();
            });
        }, PAGE_CLOSE_MS);
    }

    static boolean isOnline(Context context) {
        ConnectivityManager manager = context.getSystemService(ConnectivityManager.class);
        return manager != null && manager.getActiveNetwork() != null;
    }

    static boolean isOnlyMobileData(Context context) {
        ConnectivityManager manager = context.getSystemService(ConnectivityManager.class);
        NetworkCapabilities network = manager == null ? null : manager.getNetworkCapabilities(manager.getActiveNetwork());
        return network != null
            && network.hasTransport(NetworkCapabilities.TRANSPORT_CELLULAR)
            && !network.hasTransport(NetworkCapabilities.TRANSPORT_WIFI)
            && !network.hasTransport(NetworkCapabilities.TRANSPORT_VPN);
    }

    static void openWifi(Activity activity) {
        try {
            activity.startActivity(new Intent(Settings.ACTION_WIFI_SETTINGS));
        } catch (ActivityNotFoundException e) {
            activity.startActivity(new Intent(Settings.ACTION_SETTINGS));
        }
    }
}
