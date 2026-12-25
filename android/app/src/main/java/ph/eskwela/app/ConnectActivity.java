package ph.eskwela.app;

import android.app.Activity;
import android.content.ActivityNotFoundException;
import android.content.Intent;
import android.graphics.Bitmap;
import android.net.Uri;
import android.os.Build;
import android.os.Bundle;
import android.os.Handler;
import android.os.Looper;
import android.provider.MediaStore;
import android.provider.Settings;
import android.view.View;
import android.view.inputmethod.EditorInfo;
import android.view.inputmethod.InputMethodManager;
import android.widget.EditText;

import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;

public final class ConnectActivity extends Activity {
    static final String CHANGE_SCHOOL = "ph.eskwela.app.CHANGE_SCHOOL";
    private static final int SCAN = 1;
    private static final int PICTURE = 2;

    private enum Source { CAMERA, PICTURE, TYPED, LINK }

    private final ExecutorService worker = Executors.newCachedThreadPool();
    private final Handler main = new Handler(Looper.getMainLooper());
    private SchoolStore store;
    private MessagePanel message;
    private View startPanel;
    private View otherPanel;
    private EditText address;
    private String pendingOrigin;
    private String pendingName;
    private Bitmap pendingLogo;
    private Source source = Source.CAMERA;
    private SchoolAddress retryOnReturn;
    private int attempt;

    @Override
    protected void onCreate(Bundle state) {
        super.onCreate(state);
        store = new SchoolStore(this);
        boolean plainStart = !isDeepLink(getIntent()) && !isChange(getIntent());
        if (plainStart && store.origin() != null) {
            openSchool();
            return;
        }
        setContentView(R.layout.activity_connect);
        Screen.fit(this, findViewById(R.id.root));
        Screen.darkIcons(this, getResources().getBoolean(R.bool.light_page));
        startPanel = findViewById(R.id.start_panel);
        otherPanel = findViewById(R.id.other_panel);
        message = new MessagePanel(this, startPanel, otherPanel);
        address = findViewById(R.id.address);
        findViewById(R.id.scan).setOnClickListener(view -> scan());
        findViewById(R.id.cannot_scan).setOnClickListener(view -> showOther());
        findViewById(R.id.picture).setOnClickListener(view -> choosePicture());
        findViewById(R.id.other_back).setOnClickListener(view -> showStart());
        findViewById(R.id.connect).setOnClickListener(view -> checkTyped());
        address.setOnEditorActionListener((view, action, event) -> {
            if (action != EditorInfo.IME_ACTION_GO && event == null) return false;
            if (event == null || event.getAction() == android.view.KeyEvent.ACTION_DOWN) checkTyped();
            return true;
        });

        if (state == null) {
            handle(getIntent());
        } else if (state.getString("origin") != null) {
            pendingOrigin = state.getString("origin");
            pendingName = state.getString("name");
            pendingLogo = state.getParcelable("logo");
            source = Source.values()[state.getInt("source")];
            confirm();
        } else if (isChange(getIntent()) && store.origin() != null) {
            askToChange();
        } else if (state.getBoolean("other")) {
            showOther();
        }
    }

    @Override
    protected void onResume() {
        super.onResume();
        SchoolAddress target = retryOnReturn;
        retryOnReturn = null;
        if (target != null) check(target);
    }

    @Override
    protected void onNewIntent(Intent intent) {
        super.onNewIntent(intent);
        setIntent(intent);
        if (message != null) handle(intent);
    }

    @Override
    protected void onSaveInstanceState(Bundle state) {
        super.onSaveInstanceState(state);
        state.putString("origin", pendingOrigin);
        state.putString("name", pendingName);
        state.putParcelable("logo", pendingLogo);
        state.putInt("source", source.ordinal());
        state.putBoolean("other", otherPanel != null && otherPanel.getVisibility() == View.VISIBLE);
    }

    @Override
    protected void onDestroy() {
        attempt++;
        worker.shutdownNow();
        super.onDestroy();
    }

    @Override
    @SuppressWarnings("deprecation")
    public void onBackPressed() {
        if (message == null) {
            super.onBackPressed();
        } else if (message.isShown() && store.origin() == null) {
            goBack();
        } else if (!message.isShown() && otherPanel.getVisibility() == View.VISIBLE) {
            showStart();
        } else if (store.origin() != null) {
            openSchool();
        } else {
            super.onBackPressed();
        }
    }

    @Override
    protected void onActivityResult(int request, int result, Intent data) {
        super.onActivityResult(request, result, data);
        if (request == PICTURE) {
            if (result == RESULT_OK && data != null && data.getData() != null) readPicture(data.getData());
        } else if (request == SCAN) {
            onScan(result, data);
        }
    }

    private void onScan(int result, Intent data) {
        if (result == ScanActivity.CANNOT_SCAN) {
            showOther();
        } else if (result == ScanActivity.CAMERA_OFF) {
            boolean askAgain = shouldShowRequestPermissionRationale(android.Manifest.permission.CAMERA);
            show(R.string.camera_off_title, R.string.camera_off_body)
                .secondary(R.string.other_ways, this::showOther);
            if (askAgain) message.primary(R.string.scan_again, this::scan);
            else message.primary(R.string.open_settings, this::openSettings);
        } else if (result == ScanActivity.CAMERA_BROKEN) {
            show(R.string.camera_broken_title, R.string.camera_broken_body)
                .primary(R.string.scan_again, this::scan)
                .secondary(R.string.other_ways, this::showOther);
        } else if (result == RESULT_OK && data != null) {
            source = Source.CAMERA;
            check(SchoolAddress.parseQr(data.getStringExtra(ScanActivity.TEXT)));
        }
    }

    private void choosePicture() {
        hideKeyboard();
        Intent anyPicture = new Intent(Intent.ACTION_GET_CONTENT).addCategory(Intent.CATEGORY_OPENABLE).setType("image/*");
        Intent picker = Build.VERSION.SDK_INT >= 33 ? new Intent(MediaStore.ACTION_PICK_IMAGES).setType("image/*") : anyPicture;
        try {
            startActivityForResult(picker, PICTURE);
        } catch (ActivityNotFoundException e) {
            try {
                startActivityForResult(anyPicture, PICTURE);
            } catch (ActivityNotFoundException none) {
                show(R.string.pick_failed, 0).primary(R.string.go_back, this::showOther);
            }
        }
    }

    private void readPicture(Uri picture) {
        source = Source.PICTURE;
        int mine = working(R.string.reading_title);
        worker.execute(() -> {
            String text = QrPicture.read(getContentResolver(), picture);
            main.post(() -> {
                if (mine != attempt) return;
                if (text != null) {
                    check(SchoolAddress.parseQr(text));
                } else {
                    show(R.string.picture_none_title, R.string.picture_none_body)
                        .primary(R.string.picture_again, this::choosePicture)
                        .secondary(R.string.scan_button, this::scan);
                }
            });
        });
    }

    private void handle(Intent intent) {
        if (isDeepLink(intent)) {
            source = Source.LINK;
            check(SchoolAddress.parse(intent.getDataString()));
        } else if (isChange(intent) && store.origin() != null) {
            askToChange();
        } else if (store.origin() != null) {
            openSchool();
        }
    }

    private static boolean isDeepLink(Intent intent) {
        return Intent.ACTION_VIEW.equals(intent.getAction()) && intent.getData() != null;
    }

    private static boolean isChange(Intent intent) {
        return CHANGE_SCHOOL.equals(intent.getAction());
    }

    private void scan() {
        startActivityForResult(new Intent(this, ScanActivity.class), SCAN);
    }

    private void checkTyped() {
        source = Source.TYPED;
        hideKeyboard();
        check(SchoolAddress.parse(address.getText().toString()));
    }

    private int working(int title) {
        int mine = ++attempt;
        pendingOrigin = null;
        pendingName = null;
        pendingLogo = null;
        message.show(0, getText(title), null).working().secondary(R.string.cancel, this::goBack);
        return mine;
    }

    private MessagePanel show(int title, int body) {
        attempt++;
        return message.show(R.drawable.ic_problem, getText(title), body == 0 ? null : getText(body));
    }

    private void check(SchoolAddress target) {
        int mine = working(R.string.checking_title);
        worker.execute(() -> {
            SchoolClient.Result result = SchoolClient.find(target);
            Bitmap logo = QrPicture.logo(result.logo);
            main.post(() -> {
                if (mine == attempt) finishCheck(target, result, logo);
            });
        });
    }

    private void finishCheck(SchoolAddress target, SchoolClient.Result result, Bitmap logo) {
        boolean typed = source == Source.TYPED;
        switch (result.status) {
            case FOUND:
                pendingOrigin = result.origin;
                pendingName = result.name;
                pendingLogo = logo;
                confirm();
                break;
            case WRONG_ADDRESS:
                if (typed) another(R.string.wrong_title, R.string.wrong_body);
                else another(R.string.scan_wrong_title, R.string.scan_wrong_body);
                break;
            case NEEDS_HTTPS:
                another(R.string.https_title, typed ? R.string.https_body : R.string.https_qr_body);
                break;
            case NOT_ESKWELA:
                another(R.string.other_title, R.string.other_body);
                break;
            case PHONES_OFF:
                attempt++;
                message.show(R.drawable.ic_problem, getText(R.string.phones_off_title), getString(R.string.phones_off_body, result.name))
                    .primary(R.string.scan_another, this::scan)
                    .secondary(backLabel(), this::goBack);
                break;
            case BAD_CERTIFICATE:
                retry(R.string.cert_title, R.string.cert_body, target);
                break;
            case BUSY:
                retry(R.string.busy_title, R.string.busy_body, target);
                break;
            default:
                unreachable(target, result.status);
        }
    }

    private void unreachable(SchoolAddress target, SchoolClient.Status status) {
        boolean atSchool = SchoolAddress.isPrivateHost(target.host);
        if (!SchoolStore.isOnline(this)) {
            wifi(R.string.offline_title, atSchool ? R.string.not_wifi_body : R.string.offline_body, target);
        } else if (atSchool && SchoolStore.isOnlyMobileData(this)) {
            wifi(R.string.not_wifi_title, R.string.not_wifi_body, target);
        } else if (atSchool) {
            show(R.string.silent_title, R.string.silent_body)
                .primary(R.string.try_again, () -> check(target))
                .secondary(R.string.wifi_button, () -> openWifi(target))
                .link(backLabel(), this::goBack);
        } else if (status == SchoolClient.Status.UNKNOWN_HOST) {
            retry(R.string.unknown_title, R.string.unknown_body, target);
        } else {
            retry(R.string.silent_title, R.string.silent_public_body, target);
        }
    }

    private void wifi(int title, int body, SchoolAddress target) {
        show(title, body)
            .primary(R.string.wifi_button, () -> openWifi(target))
            .secondary(R.string.try_again, () -> check(target))
            .link(backLabel(), this::goBack);
    }

    private void retry(int title, int body, SchoolAddress target) {
        show(title, body)
            .primary(R.string.try_again, () -> check(target))
            .secondary(backLabel(), this::goBack);
    }

    private void another(int title, int body) {
        show(title, body);
        if (source == Source.TYPED) {
            message.primary(R.string.change_address, this::showOther).secondary(R.string.scan_button, this::scan);
        } else if (source == Source.PICTURE) {
            message.primary(R.string.picture_again, this::choosePicture).secondary(R.string.scan_button, this::scan);
        } else {
            message.primary(source == Source.CAMERA ? R.string.scan_again : R.string.scan_button, this::scan)
                .secondary(R.string.other_ways, this::showOther);
        }
    }

    private int backLabel() {
        return source == Source.TYPED ? R.string.change_address : R.string.go_back;
    }

    private void openWifi(SchoolAddress target) {
        retryOnReturn = target;
        SchoolStore.openWifi(this);
    }

    private void confirm() {
        String current = store.origin();
        CharSequence body = getText(R.string.confirm_body);
        if (current != null && !current.equals(pendingOrigin)) {
            body = getString(R.string.confirm_replace, store.name()) + "\n\n" + body;
        }
        message.show(R.drawable.ic_logo, getText(R.string.confirm_title), body)
            .logo(pendingLogo)
            .card(pendingName, pendingOrigin)
            .primary(R.string.confirm_yes, this::connect)
            .secondary(R.string.not_my_school, this::goBack);
    }

    private void connect() {
        String origin = pendingOrigin;
        String name = pendingName;
        if (origin == null) return;
        pendingOrigin = null;
        if (origin.equals(store.origin())) {
            store.save(origin, name);
            openSchool();
            return;
        }
        message.waiting(R.string.trying);
        store.forget(this, () -> {
            store.save(origin, name);
            openSchool();
        });
    }

    private void goBack() {
        if (store.origin() != null) openSchool();
        else if (source == Source.TYPED || source == Source.PICTURE) showOther();
        else showStart();
    }

    private void askToChange() {
        message.show(R.drawable.ic_logo, getText(R.string.change_title), getString(R.string.change_body, store.name()))
            .primary(R.string.change_school, this::leaveSchool)
            .secondary(R.string.keep_school, this::openSchool);
    }

    private void leaveSchool() {
        message.waiting(R.string.change_school);
        store.forget(this, () -> startActivity(new Intent(this, ConnectActivity.class)
            .addFlags(Intent.FLAG_ACTIVITY_NEW_TASK | Intent.FLAG_ACTIVITY_CLEAR_TASK)));
    }

    private void showStart() {
        showPanel(startPanel, otherPanel);
        hideKeyboard();
    }

    private void showOther() {
        showPanel(otherPanel, startPanel);
    }

    private void showPanel(View shown, View hidden) {
        attempt++;
        pendingOrigin = null;
        pendingName = null;
        pendingLogo = null;
        message.hide();
        hidden.setVisibility(View.GONE);
        shown.setVisibility(View.VISIBLE);
    }

    private void hideKeyboard() {
        getSystemService(InputMethodManager.class).hideSoftInputFromWindow(address.getWindowToken(), 0);
    }

    private void openSettings() {
        startActivity(new Intent(Settings.ACTION_APPLICATION_DETAILS_SETTINGS, Uri.fromParts("package", getPackageName(), null)));
    }

    private void openSchool() {
        startActivity(new Intent(this, SchoolActivity.class));
        finish();
        overridePendingTransition(0, 0);
    }
}
