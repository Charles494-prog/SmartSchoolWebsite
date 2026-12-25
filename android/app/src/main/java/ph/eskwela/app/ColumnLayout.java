package ph.eskwela.app;

import android.content.Context;
import android.util.AttributeSet;
import android.widget.LinearLayout;

public final class ColumnLayout extends LinearLayout {
    private static final int MAX_WIDTH_DP = 520;

    public ColumnLayout(Context context, AttributeSet attrs) {
        super(context, attrs);
    }

    @Override
    protected void onMeasure(int widthSpec, int heightSpec) {
        int width = MeasureSpec.getSize(widthSpec);
        int max = Math.round(MAX_WIDTH_DP * getResources().getDisplayMetrics().density);
        int side = Math.round(24 * getResources().getDisplayMetrics().density);
        int extra = Math.max(0, (width - max) / 2);
        setPadding(side + extra, side, side + extra, side);
        super.onMeasure(widthSpec, heightSpec);
    }
}
