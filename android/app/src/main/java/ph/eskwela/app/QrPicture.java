package ph.eskwela.app;

import android.content.ContentResolver;
import android.graphics.Bitmap;
import android.graphics.BitmapFactory;
import android.graphics.Canvas;
import android.graphics.Color;
import android.net.Uri;

import com.google.zxing.BarcodeFormat;
import com.google.zxing.BinaryBitmap;
import com.google.zxing.DecodeHintType;
import com.google.zxing.LuminanceSource;
import com.google.zxing.MultiFormatReader;
import com.google.zxing.NotFoundException;
import com.google.zxing.RGBLuminanceSource;
import com.google.zxing.common.GlobalHistogramBinarizer;
import com.google.zxing.common.HybridBinarizer;

import java.io.IOException;
import java.io.InputStream;
import java.util.Collections;
import java.util.EnumMap;
import java.util.Map;

final class QrPicture {
    private static final int[] SIZES = {1600, 800, 400};

    private QrPicture() {}

    static String read(ContentResolver resolver, Uri picture) {
        try {
            BitmapFactory.Options bounds = new BitmapFactory.Options();
            bounds.inJustDecodeBounds = true;
            decode(resolver, picture, bounds);
            BitmapFactory.Options options = new BitmapFactory.Options();
            options.inSampleSize = 1;
            while (Math.max(bounds.outWidth, bounds.outHeight) / options.inSampleSize > SIZES[0] * 2) options.inSampleSize *= 2;
            Bitmap bitmap = decode(resolver, picture, options);
            if (bitmap == null) return null;
            for (int size : SIZES) {
                String text = read(onWhite(bitmap, size));
                if (text != null) return text;
            }
            return null;
        } catch (IOException | RuntimeException | OutOfMemoryError e) {
            return null;
        }
    }

    static Bitmap logo(byte[] bytes) {
        if (bytes == null) return null;
        BitmapFactory.Options options = new BitmapFactory.Options();
        options.inJustDecodeBounds = true;
        BitmapFactory.decodeByteArray(bytes, 0, bytes.length, options);
        int longest = Math.max(options.outWidth, options.outHeight);
        if (longest <= 0) return null;
        options.inJustDecodeBounds = false;
        options.inSampleSize = 1;
        while (longest / options.inSampleSize > 800) options.inSampleSize *= 2;
        return BitmapFactory.decodeByteArray(bytes, 0, bytes.length, options);
    }

    static String read(LuminanceSource source) {
        Map<DecodeHintType, Object> hints = new EnumMap<>(DecodeHintType.class);
        hints.put(DecodeHintType.TRY_HARDER, Boolean.TRUE);
        hints.put(DecodeHintType.ALSO_INVERTED, Boolean.TRUE);
        hints.put(DecodeHintType.POSSIBLE_FORMATS, Collections.singletonList(BarcodeFormat.QR_CODE));
        MultiFormatReader reader = new MultiFormatReader();
        try {
            return reader.decode(new BinaryBitmap(new HybridBinarizer(source)), hints).getText();
        } catch (NotFoundException first) {
            try {
                return reader.decode(new BinaryBitmap(new GlobalHistogramBinarizer(source)), hints).getText();
            } catch (NotFoundException second) {
                return null;
            }
        }
    }

    private static Bitmap decode(ContentResolver resolver, Uri picture, BitmapFactory.Options options) throws IOException {
        try (InputStream in = resolver.openInputStream(picture)) {
            return BitmapFactory.decodeStream(in, null, options);
        }
    }

    private static LuminanceSource onWhite(Bitmap bitmap, int size) {
        float scale = Math.min(1f, (float) size / Math.max(bitmap.getWidth(), bitmap.getHeight()));
        int width = Math.max(1, Math.round(bitmap.getWidth() * scale));
        int height = Math.max(1, Math.round(bitmap.getHeight() * scale));
        int edge = Math.max(16, Math.max(width, height) / 12);
        Bitmap flat = Bitmap.createBitmap(width + edge * 2, height + edge * 2, Bitmap.Config.ARGB_8888);
        Canvas canvas = new Canvas(flat);
        canvas.drawColor(Color.WHITE);
        canvas.drawBitmap(Bitmap.createScaledBitmap(bitmap, width, height, true), edge, edge, null);
        int[] pixels = new int[flat.getWidth() * flat.getHeight()];
        flat.getPixels(pixels, 0, flat.getWidth(), 0, 0, flat.getWidth(), flat.getHeight());
        return new RGBLuminanceSource(flat.getWidth(), flat.getHeight(), pixels);
    }
}
