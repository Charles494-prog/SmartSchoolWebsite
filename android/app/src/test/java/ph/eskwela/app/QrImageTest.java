package ph.eskwela.app;

import static org.junit.Assert.assertEquals;

import com.google.zxing.BarcodeFormat;
import com.google.zxing.BinaryBitmap;
import com.google.zxing.PlanarYUVLuminanceSource;
import com.google.zxing.common.BitMatrix;
import com.google.zxing.common.HybridBinarizer;
import com.google.zxing.qrcode.QRCodeReader;
import com.google.zxing.qrcode.QRCodeWriter;

import org.junit.Test;

public class QrImageTest {
    private static String throughCamera(String text) throws Exception {
        int width = 640;
        int height = 480;
        BitMatrix code = new QRCodeWriter().encode(text, BarcodeFormat.QR_CODE, 300, 300);
        byte[] frame = new byte[width * height * 3 / 2];
        for (int y = 0; y < height; y++) {
            for (int x = 0; x < width; x++) {
                boolean inside = x >= 170 && x < 470 && y >= 90 && y < 390;
                boolean dark = inside && code.get(x - 170, y - 90);
                frame[y * width + x] = (byte) ((dark ? 60 : 190) + (x * 7 + y * 13) % 20);
            }
        }
        PlanarYUVLuminanceSource source = new PlanarYUVLuminanceSource(frame, width, height, 0, 0, width, height, false);
        return new QRCodeReader().decode(new BinaryBitmap(new HybridBinarizer(source))).getText();
    }

    @Test
    public void schoolCodeSurvivesACameraFrame() throws Exception {
        for (String server : new String[] {"http://192.168.1.10:8000", "https://school.example.ph"}) {
            assertEquals(server, SchoolAddress.parseQr(throughCamera(server + "/app")).origins.get(0));
        }
        assertEquals(SchoolAddress.Problem.WRONG, SchoolAddress.parseQr(throughCamera("STUDENT-2026-001")).problem);
    }
}
