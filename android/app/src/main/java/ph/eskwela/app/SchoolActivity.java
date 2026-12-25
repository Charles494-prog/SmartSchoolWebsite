package ph.eskwela.app;

import android.Manifest;
import android.app.Activity;
import android.content.ActivityNotFoundException;
import android.content.Intent;
import android.content.pm.PackageManager;
import android.content.res.Configuration;
import android.graphics.Bitmap;
import android.graphics.Color;
import android.net.Uri;
import android.net.http.SslError;
import android.os.Build;
import android.os.Bundle;
import android.provider.Settings;
import android.view.MotionEvent;
import android.view.View;
import android.view.ViewGroup;
import android.webkit.CookieManager;
import android.webkit.PermissionRequest;
import android.webkit.RenderProcessGoneDetail;
import android.webkit.ServiceWorkerClient;
import android.webkit.ServiceWorkerController;
import android.webkit.SslErrorHandler;
import android.webkit.ValueCallback;
import android.webkit.WebChromeClient;
import android.webkit.WebResourceError;
import android.webkit.WebResourceRequest;
import android.webkit.WebResourceResponse;
import android.webkit.WebSettings;
import android.webkit.WebView;
import android.webkit.WebViewClient;
import android.widget.Button;
import android.widget.ProgressBar;
import android.widget.TextView;

import java.io.ByteArrayInputStream;
import java.lang.ref.WeakReference;
import java.util.Collections;
import java.util.Map;
import java.util.concurrent.ConcurrentHashMap;
import java.util.regex.Matcher;
import java.util.regex.Pattern;

public final class SchoolActivity extends Activity {
    private static final int ASK_PAGE_CAMERA = 21;
    private static final int ASK_STORAGE = 22;
    private static final long FRAME_WINDOW_MS = 20000;
    private static final Pattern RGB = Pattern.compile("rgb\\((\\d+), (\\d+), (\\d+)\\)");
    private static final String PAGE_SETUP = "(function(dark){try{"
        + "var d=document,r=d.documentElement,s=localStorage,w=dark?'dark':'light',t=s.getItem('theme'),"
        + "a=window.Alpine&&Alpine.store&&Alpine.store('theme');"
        + "if(!t||t===s.getItem('eskwela-app-theme')){s.setItem('theme',w);s.setItem('eskwela-app-theme',w);"
        + "if(a){a.dark=dark;r.classList.toggle('dark',dark)}}"
        + "var k=d.querySelector('form input[type=checkbox][name=remember]');"
        + "if(k&&!k.dataset.app){k.dataset.app='1';k.checked=true}"
        + "}catch(e){}})(%s)";
    private static final String PAGE_COLOR = "(function(){var e=document.body,c;while(e){"
        + "c=getComputedStyle(e).backgroundColor;if(c&&c.indexOf('rgb(')===0)return c;e=e.parentElement}return ''})()";

    private static WeakReference<SchoolActivity> current = new WeakReference<>(null);

    private SchoolStore store;
    private String origin;
    private View root;
    private ViewGroup holder;
    private ProgressBar progress;
    private MessagePanel message;
    private View notice;
    private TextView noticeText;
    private Button noticeAction;
    private WebView web;
    private FilePicker picker;
    private Downloads downloads;
    private PermissionRequest pageCamera;
    private Runnable afterStorage;
    private boolean failed;
    private boolean failedWhileSending;
    private boolean failedCertificate;
    private boolean retryOnReturn;
    private volatile String lastSentUrl;
    private final Map<String, Long> frameLoads = new ConcurrentHashMap<>();

    static void closeOpenPage() {
        SchoolActivity open = current.get();
        if (open == null) return;
        open.removeWeb();
        open.finish();
    }

    @Override
    protected void onCreate(Bundle state) {
        super.onCreate(state);
        store = new SchoolStore(this);
        origin = store.origin();
        if (origin == null) {
            startActivity(new Intent(this, ConnectActivity.class));
            finish();
            return;
        }
        setContentView(R.layout.activity_school);
        root = findViewById(R.id.root);
        holder = findViewById(R.id.web_holder);
        progress = findViewById(R.id.progress);
        notice = findViewById(R.id.notice);
        noticeText = findViewById(R.id.notice_text);
        noticeAction = findViewById(R.id.notice_action);
        message = new MessagePanel(this, holder);
        Screen.fit(this, root);
        paintEdges(getColor(R.color.page));

        picker = new FilePicker(this, text -> tell(text, R.string.settings, this::openSettings));
        if (state == null) picker.clearOldPhotos();
        downloads = new Downloads(this, new Downloads.Listener() {
            @Override
            public void started() {
                tell(R.string.download_started, 0, null);
            }

            @Override
            public void finished(Uri file, String type) {
                tell(R.string.download_done, R.string.open, () -> {
                    if (!downloads.open(file, type)) tell(R.string.no_viewer, 0, null);
                });
            }

            @Override
            public void failed() {
                tell(R.string.download_failed, 0, null);
            }
        });

        current = new WeakReference<>(this);
        blockServiceWorkers();
        createWeb();
        if (state == null || web.restoreState(state) == null) web.loadUrl(origin + getString(R.string.login_path));
    }

    @Override
    protected void onNewIntent(Intent intent) {
        super.onNewIntent(intent);
        String wanted = store.origin();
        if (origin != null && !origin.equals(wanted)) {
            startActivity(new Intent(this, ConnectActivity.class)
                .addFlags(Intent.FLAG_ACTIVITY_NEW_TASK | Intent.FLAG_ACTIVITY_CLEAR_TASK));
        }
    }

    @Override
    protected void onResume() {
        super.onResume();
        if (web == null) return;
        web.onResume();
        if (retryOnReturn && message.isShown()) retry();
        retryOnReturn = false;
    }

    @Override
    protected void onPause() {
        if (web != null) {
            web.onPause();
            CookieManager.getInstance().flush();
        }
        super.onPause();
    }

    @Override
    protected void onSaveInstanceState(Bundle state) {
        super.onSaveInstanceState(state);
        if (web != null) web.saveState(state);
    }

    @Override
    protected void onDestroy() {
        if (picker != null) picker.answer(null);
        if (downloads != null) downloads.close();
        removeWeb();
        super.onDestroy();
    }

    @Override
    @SuppressWarnings("deprecation")
    public void onBackPressed() {
        if (web != null && !message.isShown() && web.canGoBack()) web.goBack();
        else super.onBackPressed();
    }

    @Override
    public void onConfigurationChanged(Configuration changed) {
        super.onConfigurationChanged(changed);
        if (web == null) return;
        boolean shown = message.isShown();
        ViewGroup parent = (ViewGroup) root;
        View old = findViewById(R.id.message_panel);
        int place = parent.indexOfChild(old);
        parent.removeView(old);
        parent.addView(getLayoutInflater().inflate(R.layout.panel_message, parent, false), place);
        message = new MessagePanel(this, holder);
        web.setBackgroundColor(getColor(R.color.page));
        if (shown) showProblem(failedCertificate);
        else setUpPage(web);
    }

    @Override
    public boolean dispatchTouchEvent(MotionEvent event) {
        if (event.getActionMasked() == MotionEvent.ACTION_UP && web != null) {
            root.postDelayed(() -> matchEdges(web), 350);
        }
        return super.dispatchTouchEvent(event);
    }

    @Override
    protected void onActivityResult(int request, int result, Intent data) {
        super.onActivityResult(request, result, data);
        if (request == FilePicker.CHOOSE || request == FilePicker.CAPTURE) picker.onResult(request, result, data);
    }

    @Override
    public void onRequestPermissionsResult(int request, String[] permissions, int[] results) {
        super.onRequestPermissionsResult(request, permissions, results);
        boolean granted = results.length > 0 && results[0] == PackageManager.PERMISSION_GRANTED;
        if (request == FilePicker.ASK_CAMERA) {
            picker.onPermission(granted);
        } else if (request == ASK_PAGE_CAMERA && pageCamera != null) {
            answerPageCamera(granted);
        } else if (request == ASK_STORAGE && afterStorage != null) {
            Runnable next = afterStorage;
            afterStorage = null;
            if (granted) next.run();
            else tell(R.string.download_no_permission, R.string.settings, this::openSettings);
        }
    }

    private void createWeb() {
        web = new WebView(this);
        web.setBackgroundColor(getColor(R.color.page));
        holder.addView(web, new ViewGroup.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.MATCH_PARENT));

        WebSettings settings = web.getSettings();
        settings.setJavaScriptEnabled(true);
        settings.setDomStorageEnabled(true);
        settings.setAllowFileAccess(false);
        settings.setAllowContentAccess(false);
        settings.setGeolocationEnabled(false);
        settings.setMixedContentMode(WebSettings.MIXED_CONTENT_NEVER_ALLOW);
        settings.setSupportMultipleWindows(false);
        settings.setUserAgentString(settings.getUserAgentString() + " " + LinkPolicy.AGENT + BuildConfig.VERSION_NAME);
        settings.setJavaScriptCanOpenWindowsAutomatically(false);
        settings.setUseWideViewPort(true);
        settings.setBuiltInZoomControls(true);
        settings.setDisplayZoomControls(false);
        CookieManager.getInstance().setAcceptCookie(true);
        CookieManager.getInstance().setAcceptThirdPartyCookies(web, false);

        web.setWebViewClient(new Pages());
        web.setWebChromeClient(new Chrome());
        web.setDownloadListener((url, agent, disposition, type, size) -> download(url, agent, disposition, type));
    }

    private void removeWeb() {
        if (web == null) return;
        web.stopLoading();
        holder.removeView(web);
        web.destroy();
        web = null;
    }

    private void blockServiceWorkers() {
        ServiceWorkerController controller = ServiceWorkerController.getInstance();
        controller.getServiceWorkerWebSettings().setAllowFileAccess(false);
        controller.getServiceWorkerWebSettings().setAllowContentAccess(false);
        controller.setServiceWorkerClient(new ServiceWorkerClient() {
            @Override
            public WebResourceResponse shouldInterceptRequest(WebResourceRequest request) {
                return refuse();
            }
        });
    }

    private void download(String url, String agent, String disposition, String type) {
        Long frameLoad = frameLoads.remove(url);
        if (frameLoad != null && System.currentTimeMillis() - frameLoad < FRAME_WINDOW_MS) return;
        progress.setVisibility(View.GONE);
        if (url.equals(lastSentUrl) || !url.toLowerCase(java.util.Locale.ROOT).startsWith("http")) {
            tell(R.string.download_unsupported, 0, null);
            return;
        }
        Runnable save = () -> downloads.save(origin, url, agent, disposition, type);
        if (Build.VERSION.SDK_INT <= 28
            && checkSelfPermission(Manifest.permission.WRITE_EXTERNAL_STORAGE) != PackageManager.PERMISSION_GRANTED) {
            afterStorage = save;
            requestPermissions(new String[] {Manifest.permission.WRITE_EXTERNAL_STORAGE}, ASK_STORAGE);
        } else {
            save.run();
        }
    }

    private void openOutside(Uri uri, String action) {
        try {
            startActivity(new Intent(action, uri).addCategory(Intent.CATEGORY_BROWSABLE));
        } catch (ActivityNotFoundException | SecurityException e) {
            tell(R.string.pick_failed, 0, null);
        }
    }

    private void openSettings() {
        startActivity(new Intent(Settings.ACTION_APPLICATION_DETAILS_SETTINGS, Uri.fromParts("package", getPackageName(), null)));
    }

    private void tell(int text, int action, Runnable run) {
        noticeText.setText(text);
        noticeAction.setText(action == 0 ? android.R.string.ok : action);
        noticeAction.setOnClickListener(view -> {
            notice.setVisibility(View.GONE);
            if (run != null) run.run();
        });
        notice.setVisibility(View.VISIBLE);
        notice.removeCallbacks(hideNotice);
        notice.postDelayed(hideNotice, 12000);
    }

    private final Runnable hideNotice = () -> notice.setVisibility(View.GONE);

    private void showProblem(boolean certificate) {
        failedCertificate = certificate;
        boolean atSchool = SchoolAddress.isPrivateOrigin(origin);
        boolean offline = !SchoolStore.isOnline(this);
        boolean notWifi = !offline && atSchool && SchoolStore.isOnlyMobileData(this);
        int title = notWifi ? R.string.not_wifi_title : offline ? R.string.offline_title : R.string.lost_title;
        int body = notWifi || (offline && atSchool) ? R.string.not_wifi_body
            : offline ? R.string.offline_body
            : atSchool ? R.string.silent_body : R.string.silent_public_body;
        if (certificate) {
            title = R.string.cert_title;
            body = R.string.cert_body;
        }
        CharSequence text = getText(body);
        if (failedWhileSending) text = text + "\n\n" + getText(R.string.lost_send_note);
        message.show(R.drawable.ic_problem, getText(title), text)
            .primary(R.string.try_again, this::retry)
            .link(R.string.change_school, this::changeSchool);
        if (!certificate && (atSchool || offline)) {
            message.secondary(R.string.wifi_button, () -> {
                retryOnReturn = true;
                SchoolStore.openWifi(this);
            });
        }
        paintEdges(getColor(R.color.page));
    }

    private void changeSchool() {
        startActivity(new Intent(this, ConnectActivity.class).setAction(ConnectActivity.CHANGE_SCHOOL));
    }

    private void retry() {
        message.waiting(R.string.trying);
        if (web.getUrl() == null) web.loadUrl(origin + getString(R.string.login_path));
        else if (failedWhileSending && web.canGoBack()) web.goBack();
        else web.reload();
    }

    private void setUpPage(WebView view) {
        if (LinkPolicy.decide(origin, view.getUrl()) != LinkPolicy.Where.INSIDE) return;
        int night = getResources().getConfiguration().uiMode & Configuration.UI_MODE_NIGHT_MASK;
        String script = String.format(PAGE_SETUP, night == Configuration.UI_MODE_NIGHT_YES);
        view.evaluateJavascript(script, done -> matchEdges(view));
    }

    private void matchEdges(WebView view) {
        if (view == null || view != web || message.isShown()) return;
        view.evaluateJavascript(PAGE_COLOR, value -> {
            Matcher rgb = RGB.matcher(value == null ? "" : value);
            if (web == null || message.isShown() || !rgb.find()) return;
            paintEdges(Color.rgb(Integer.parseInt(rgb.group(1)), Integer.parseInt(rgb.group(2)), Integer.parseInt(rgb.group(3))));
        });
    }

    private void paintEdges(int color) {
        root.setBackgroundColor(color);
        Screen.darkIcons(this, Screen.isLight(color));
    }

    private void answerPageCamera(boolean granted) {
        PermissionRequest request = pageCamera;
        pageCamera = null;
        if (granted) {
            request.grant(new String[] {PermissionRequest.RESOURCE_VIDEO_CAPTURE});
        } else {
            request.deny();
            tell(R.string.page_no_camera, R.string.settings, this::openSettings);
        }
    }

    private static WebResourceResponse refuse() {
        return new WebResourceResponse("text/plain", "utf-8", 403, "Blocked", Collections.emptyMap(),
            new ByteArrayInputStream(new byte[0]));
    }

    private final class Pages extends WebViewClient {
        @Override
        public boolean shouldOverrideUrlLoading(WebView view, WebResourceRequest request) {
            Uri uri = request.getUrl();
            LinkPolicy.Where where = LinkPolicy.decide(origin, uri.toString());
            if (where == LinkPolicy.Where.INSIDE) return false;
            if (!request.isForMainFrame() && !request.hasGesture()) return true;
            switch (where) {
                case BROWSER:
                    openOutside(uri, Intent.ACTION_VIEW);
                    break;
                case OTHER_APP:
                    openOutside(uri, "tel".equalsIgnoreCase(uri.getScheme()) ? Intent.ACTION_DIAL : Intent.ACTION_VIEW);
                    break;
                case CHANGE_SCHOOL:
                    if (request.hasGesture()) changeSchool();
                    break;
                case CONNECT:
                    startActivity(new Intent(SchoolActivity.this, ConnectActivity.class).setAction(Intent.ACTION_VIEW).setData(uri));
                    break;
                default:
                    tell(R.string.link_blocked, 0, null);
            }
            return true;
        }

        @Override
        public WebResourceResponse shouldInterceptRequest(WebView view, WebResourceRequest request) {
            String url = request.getUrl().toString();
            if (!LinkPolicy.mayFetch(origin, url, request.isForMainFrame())) return refuse();
            if (request.isForMainFrame()) {
                boolean sending = !"GET".equalsIgnoreCase(request.getMethod());
                lastSentUrl = sending ? url : null;
                frameLoads.clear();
            } else {
                String accept = request.getRequestHeaders().get("Accept");
                if (accept != null && accept.startsWith("text/html")) frameLoads.put(url, System.currentTimeMillis());
            }
            return null;
        }

        @Override
        public void onPageStarted(WebView view, String url, Bitmap icon) {
            failed = false;
        }

        @Override
        public void onPageCommitVisible(WebView view, String url) {
            if (!failed) setUpPage(view);
        }

        @Override
        public void onPageFinished(WebView view, String url) {
            progress.setVisibility(View.GONE);
            if (failed) return;
            message.hide();
            setUpPage(view);
        }

        @Override
        public void onReceivedError(WebView view, WebResourceRequest request, WebResourceError error) {
            if (!request.isForMainFrame()) return;
            failed = true;
            failedWhileSending = !"GET".equalsIgnoreCase(request.getMethod());
            showProblem(error.getErrorCode() == ERROR_FAILED_SSL_HANDSHAKE);
        }

        @Override
        public void onReceivedSslError(WebView view, SslErrorHandler handler, SslError error) {
            handler.cancel();
            String broken = SchoolAddress.originOf(error.getUrl());
            if (!origin.equals(broken)) return;
            failed = true;
            failedWhileSending = false;
            showProblem(true);
        }

        @Override
        public boolean onRenderProcessGone(WebView view, RenderProcessGoneDetail detail) {
            if (view != web) return true;
            removeWeb();
            createWeb();
            web.loadUrl(origin + getString(R.string.login_path));
            return true;
        }
    }

    private final class Chrome extends WebChromeClient {
        @Override
        public void onProgressChanged(WebView view, int value) {
            progress.setProgress(value);
            progress.setVisibility(value < 100 && !message.isShown() ? View.VISIBLE : View.GONE);
        }

        @Override
        public boolean onShowFileChooser(WebView view, ValueCallback<Uri[]> callback, FileChooserParams params) {
            picker.open(callback, params);
            return true;
        }

        @Override
        public void onPermissionRequest(PermissionRequest request) {
            boolean fromSchool = origin.equals(SchoolAddress.originOf(request.getOrigin().toString()));
            boolean cameraOnly = request.getResources().length == 1
                && PermissionRequest.RESOURCE_VIDEO_CAPTURE.equals(request.getResources()[0]);
            if (!fromSchool || !cameraOnly) {
                request.deny();
                return;
            }
            if (pageCamera != null) pageCamera.deny();
            pageCamera = request;
            if (checkSelfPermission(Manifest.permission.CAMERA) == PackageManager.PERMISSION_GRANTED) answerPageCamera(true);
            else requestPermissions(new String[] {Manifest.permission.CAMERA}, ASK_PAGE_CAMERA);
        }

        @Override
        public void onPermissionRequestCanceled(PermissionRequest request) {
            if (pageCamera == request) pageCamera = null;
        }
    }
}
