package ph.eskwela.app;

import android.Manifest;
import android.app.Activity;
import android.content.Intent;
import android.content.pm.PackageManager;
import android.os.Bundle;

import com.google.zxing.BarcodeFormat;
import com.google.zxing.ResultPoint;
import com.journeyapps.barcodescanner.BarcodeCallback;
import com.journeyapps.barcodescanner.BarcodeResult;
import com.journeyapps.barcodescanner.BarcodeView;
import com.journeyapps.barcodescanner.CameraPreview;
import com.journeyapps.barcodescanner.DefaultDecoderFactory;

import java.util.Collections;
import java.util.List;

public final class ScanActivity extends Activity {
    static final int CANNOT_SCAN = RESULT_FIRST_USER;
    static final int CAMERA_OFF = RESULT_FIRST_USER + 1;
    static final int CAMERA_BROKEN = RESULT_FIRST_USER + 2;
    static final String TEXT = "text";
    private static final int ASK_CAMERA = 1;

    private BarcodeView camera;
    private boolean asked;

    @Override
    protected void onCreate(Bundle state) {
        super.onCreate(state);
        setContentView(R.layout.activity_scan);
        Screen.fit(this, findViewById(R.id.root));
        Screen.darkIcons(this, false);
        asked = state != null && state.getBoolean("asked");
        camera = findViewById(R.id.camera);
        camera.setDecoderFactory(new DefaultDecoderFactory(Collections.singletonList(BarcodeFormat.QR_CODE)));
        camera.addStateListener(new CameraPreview.StateListener() {
            @Override public void previewSized() {}
            @Override public void previewStarted() {}
            @Override public void previewStopped() {}
            @Override public void cameraClosed() {}
            @Override public void cameraError(Exception error) {
                leave(CAMERA_BROKEN, null);
            }
        });
        camera.decodeContinuous(new BarcodeCallback() {
            @Override
            public void barcodeResult(BarcodeResult result) {
                if (result.getText() == null || isFinishing()) return;
                camera.stopDecoding();
                leave(RESULT_OK, new Intent().putExtra(TEXT, result.getText()));
            }

            @Override
            public void possibleResultPoints(List<ResultPoint> points) {}
        });
        findViewById(R.id.scan_type).setOnClickListener(view -> leave(CANNOT_SCAN, null));
    }

    @Override
    protected void onResume() {
        super.onResume();
        if (checkSelfPermission(Manifest.permission.CAMERA) == PackageManager.PERMISSION_GRANTED) {
            camera.resume();
        } else if (!asked) {
            asked = true;
            requestPermissions(new String[] {Manifest.permission.CAMERA}, ASK_CAMERA);
        }
    }

    @Override
    protected void onPause() {
        camera.pause();
        super.onPause();
    }

    @Override
    protected void onSaveInstanceState(Bundle state) {
        super.onSaveInstanceState(state);
        state.putBoolean("asked", asked);
    }

    @Override
    public void onRequestPermissionsResult(int request, String[] permissions, int[] results) {
        super.onRequestPermissionsResult(request, permissions, results);
        if (results.length == 0) {
            asked = false;
        } else if (results[0] != PackageManager.PERMISSION_GRANTED) {
            leave(CAMERA_OFF, null);
        }
    }

    private void leave(int result, Intent data) {
        setResult(result, data);
        finish();
    }
}
