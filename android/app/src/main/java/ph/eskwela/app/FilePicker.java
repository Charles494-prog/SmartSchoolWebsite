package ph.eskwela.app;

import android.Manifest;
import android.app.Activity;
import android.app.AlertDialog;
import android.content.ActivityNotFoundException;
import android.content.Intent;
import android.content.pm.PackageManager;
import android.net.Uri;
import android.provider.MediaStore;
import android.webkit.MimeTypeMap;
import android.webkit.ValueCallback;
import android.webkit.WebChromeClient;

import androidx.core.content.FileProvider;

import java.io.File;
import java.util.LinkedHashSet;
import java.util.Locale;
import java.util.Set;

final class FilePicker {
    static final int CHOOSE = 11;
    static final int CAPTURE = 12;
    static final int ASK_CAMERA = 13;

    interface Notice {
        void say(int text);
    }

    private final Activity activity;
    private final Notice notice;
    private final File folder;
    private ValueCallback<Uri[]> waiting;
    private File photo;

    FilePicker(Activity activity, Notice notice) {
        this.activity = activity;
        this.notice = notice;
        folder = new File(activity.getCacheDir(), "photos");
    }

    void clearOldPhotos() {
        File[] files = folder.listFiles();
        if (files == null) return;
        for (File file : files) file.delete();
    }

    void open(ValueCallback<Uri[]> callback, WebChromeClient.FileChooserParams params) {
        answer(null);
        waiting = callback;
        Set<String> types = mimeTypes(params.getAcceptTypes());
        boolean many = params.getMode() == WebChromeClient.FileChooserParams.MODE_OPEN_MULTIPLE;
        boolean hasCamera = activity.getPackageManager().hasSystemFeature(PackageManager.FEATURE_CAMERA_ANY);
        if (!hasCamera || !takesPhotos(types)) {
            choose(types, many);
            return;
        }
        if (params.isCaptureEnabled()) {
            capture();
            return;
        }
        CharSequence[] choices = {activity.getText(R.string.pick_photo), activity.getText(R.string.pick_file)};
        new AlertDialog.Builder(activity)
            .setTitle(R.string.pick_title)
            .setItems(choices, (dialog, which) -> {
                if (which == 0) capture();
                else choose(types, many);
            })
            .setNegativeButton(R.string.cancel, (dialog, which) -> answer(null))
            .setOnCancelListener(dialog -> answer(null))
            .show();
    }

    void onPermission(boolean granted) {
        if (waiting == null) return;
        if (granted) {
            capture();
        } else {
            answer(null);
            notice.say(R.string.photo_no_camera);
        }
    }

    void onResult(int request, int result, Intent data) {
        if (request == CAPTURE) {
            boolean taken = result == Activity.RESULT_OK && photo != null && photo.length() > 0;
            answer(taken ? new Uri[] {uriFor(photo)} : null);
        } else {
            answer(result == Activity.RESULT_OK ? picked(data) : null);
        }
    }

    void answer(Uri[] files) {
        ValueCallback<Uri[]> callback = waiting;
        waiting = null;
        if (callback != null) callback.onReceiveValue(files);
    }

    private void choose(Set<String> types, boolean many) {
        Intent intent = new Intent(Intent.ACTION_GET_CONTENT);
        intent.addCategory(Intent.CATEGORY_OPENABLE);
        intent.setType(types.size() == 1 ? types.iterator().next() : "*/*");
        if (types.size() > 1) intent.putExtra(Intent.EXTRA_MIME_TYPES, types.toArray(new String[0]));
        intent.putExtra(Intent.EXTRA_ALLOW_MULTIPLE, many);
        start(intent, CHOOSE);
    }

    private void capture() {
        if (activity.checkSelfPermission(Manifest.permission.CAMERA) != PackageManager.PERMISSION_GRANTED) {
            activity.requestPermissions(new String[] {Manifest.permission.CAMERA}, ASK_CAMERA);
            return;
        }
        folder.mkdirs();
        photo = new File(folder, "photo-" + System.currentTimeMillis() + ".jpg");
        Intent intent = new Intent(MediaStore.ACTION_IMAGE_CAPTURE);
        intent.putExtra(MediaStore.EXTRA_OUTPUT, uriFor(photo));
        intent.addFlags(Intent.FLAG_GRANT_WRITE_URI_PERMISSION | Intent.FLAG_GRANT_READ_URI_PERMISSION);
        start(intent, CAPTURE);
    }

    private void start(Intent intent, int request) {
        try {
            activity.startActivityForResult(intent, request);
        } catch (ActivityNotFoundException | SecurityException e) {
            answer(null);
            notice.say(R.string.pick_failed);
        }
    }

    private Uri uriFor(File file) {
        return FileProvider.getUriForFile(activity, activity.getPackageName() + ".files", file);
    }

    private static Uri[] picked(Intent data) {
        if (data == null) return null;
        if (data.getClipData() != null && data.getClipData().getItemCount() > 0) {
            Uri[] files = new Uri[data.getClipData().getItemCount()];
            for (int i = 0; i < files.length; i++) {
                files[i] = data.getClipData().getItemAt(i).getUri();
                if (!isShared(files[i])) return null;
            }
            return files;
        }
        return isShared(data.getData()) ? new Uri[] {data.getData()} : null;
    }

    private static boolean isShared(Uri uri) {
        return uri != null && "content".equals(uri.getScheme());
    }

    private static boolean takesPhotos(Set<String> types) {
        return types.isEmpty() || types.contains("*/*") || types.contains("image/*") || types.contains("image/jpeg");
    }

    private static Set<String> mimeTypes(String[] accept) {
        Set<String> types = new LinkedHashSet<>();
        if (accept == null) return types;
        for (String group : accept) {
            for (String item : group.split(",")) {
                String type = item.trim().toLowerCase(Locale.ROOT);
                if (type.isEmpty()) continue;
                if (type.startsWith(".")) type = MimeTypeMap.getSingleton().getMimeTypeFromExtension(type.substring(1));
                if (type == null || type.equals("*/*")) return new LinkedHashSet<>();
                types.add(type);
                if (type.equals("text/csv")) types.add("text/comma-separated-values");
            }
        }
        return types;
    }
}
