package ph.eskwela.app;

import android.app.Activity;
import android.app.DownloadManager;
import android.content.ActivityNotFoundException;
import android.content.BroadcastReceiver;
import android.content.Context;
import android.content.Intent;
import android.content.IntentFilter;
import android.database.Cursor;
import android.net.Uri;
import android.os.Environment;
import android.webkit.CookieManager;
import android.webkit.URLUtil;

import androidx.core.content.ContextCompat;

import java.util.HashSet;
import java.util.Set;

final class Downloads {
    interface Listener {
        void started();
        void finished(Uri file, String type);
        void failed();
    }

    private final Activity activity;
    private final DownloadManager manager;
    private final Listener listener;
    private final Set<Long> running = new HashSet<>();
    private final BroadcastReceiver receiver = new BroadcastReceiver() {
        @Override
        public void onReceive(Context context, Intent intent) {
            long id = intent.getLongExtra(DownloadManager.EXTRA_DOWNLOAD_ID, -1);
            if (running.remove(id)) report(id);
        }
    };

    Downloads(Activity activity, Listener listener) {
        this.activity = activity;
        this.listener = listener;
        manager = activity.getSystemService(DownloadManager.class);
        ContextCompat.registerReceiver(activity, receiver,
            new IntentFilter(DownloadManager.ACTION_DOWNLOAD_COMPLETE), ContextCompat.RECEIVER_EXPORTED);
    }

    void close() {
        activity.unregisterReceiver(receiver);
    }

    void save(String origin, String url, String agent, String disposition, String type) {
        if (!origin.equals(SchoolAddress.originOf(originPart(url)))) {
            listener.failed();
            return;
        }
        String given = FileNames.fromHeader(disposition);
        String name = given != null ? given : URLUtil.guessFileName(url, disposition, type);
        try {
            DownloadManager.Request request = new DownloadManager.Request(Uri.parse(url));
            String cookies = CookieManager.getInstance().getCookie(url);
            if (cookies != null) request.addRequestHeader("Cookie", cookies);
            if (agent != null) request.addRequestHeader("User-Agent", agent);
            request.setTitle(name);
            if (type != null && !type.isEmpty()) request.setMimeType(type);
            request.setNotificationVisibility(DownloadManager.Request.VISIBILITY_VISIBLE_NOTIFY_COMPLETED);
            request.setDestinationInExternalPublicDir(Environment.DIRECTORY_DOWNLOADS, name);
            running.add(manager.enqueue(request));
            listener.started();
        } catch (RuntimeException e) {
            listener.failed();
        }
    }

    boolean open(Uri file, String type) {
        try {
            activity.startActivity(new Intent(Intent.ACTION_VIEW)
                .setDataAndType(file, type)
                .addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION));
            return true;
        } catch (ActivityNotFoundException | SecurityException e) {
            return false;
        }
    }

    private void report(long id) {
        try (Cursor row = manager.query(new DownloadManager.Query().setFilterById(id))) {
            if (row != null && row.moveToFirst()) {
                int status = row.getInt(row.getColumnIndexOrThrow(DownloadManager.COLUMN_STATUS));
                Uri file = manager.getUriForDownloadedFile(id);
                if (status == DownloadManager.STATUS_SUCCESSFUL && file != null) {
                    listener.finished(file, manager.getMimeTypeForDownloadedFile(id));
                    return;
                }
            }
        }
        listener.failed();
    }

    private static String originPart(String url) {
        int end = url.indexOf("://") + 3;
        while (end < url.length() && "/?#".indexOf(url.charAt(end)) < 0) end++;
        return url.substring(0, end);
    }
}
