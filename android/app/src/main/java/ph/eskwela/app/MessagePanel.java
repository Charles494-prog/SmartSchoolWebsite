package ph.eskwela.app;

import android.app.Activity;
import android.graphics.Bitmap;
import android.view.View;
import android.view.ViewGroup;
import android.widget.Button;
import android.widget.ImageView;
import android.widget.ProgressBar;
import android.widget.TextView;

final class MessagePanel {
    private final View panel;
    private final View[] behind;
    private final ImageView icon;
    private final ProgressBar busy;
    private final TextView title;
    private final View card;
    private final TextView school;
    private final TextView address;
    private final TextView body;
    private final Button primary;
    private final Button secondary;
    private final Button link;

    MessagePanel(Activity activity, View... behind) {
        this.behind = behind;
        panel = activity.findViewById(R.id.message_panel);
        icon = activity.findViewById(R.id.message_icon);
        busy = activity.findViewById(R.id.message_busy);
        title = activity.findViewById(R.id.message_title);
        card = activity.findViewById(R.id.message_card);
        school = activity.findViewById(R.id.message_school);
        address = activity.findViewById(R.id.message_address);
        body = activity.findViewById(R.id.message_body);
        primary = activity.findViewById(R.id.message_primary);
        secondary = activity.findViewById(R.id.message_secondary);
        link = activity.findViewById(R.id.message_link);
    }

    MessagePanel show(int image, CharSequence heading, CharSequence text) {
        icon.setVisibility(image == 0 ? View.GONE : View.VISIBLE);
        if (image != 0) icon.setImageResource(image);
        resizeIcon(56);
        busy.setVisibility(View.GONE);
        card.setVisibility(View.GONE);
        title.setText(heading);
        body.setText(text);
        body.setVisibility(text == null ? View.GONE : View.VISIBLE);
        primary.setVisibility(View.GONE);
        primary.setEnabled(true);
        secondary.setVisibility(View.GONE);
        link.setVisibility(View.GONE);
        panel.setVisibility(View.VISIBLE);
        for (View view : behind) view.setImportantForAccessibility(View.IMPORTANT_FOR_ACCESSIBILITY_NO_HIDE_DESCENDANTS);
        panel.scrollTo(0, 0);
        return this;
    }

    MessagePanel working() {
        busy.setVisibility(View.VISIBLE);
        return this;
    }

    MessagePanel card(CharSequence name, CharSequence place) {
        school.setText(name);
        address.setText(place);
        card.setVisibility(View.VISIBLE);
        return this;
    }

    MessagePanel primary(int label, Runnable action) {
        return wire(primary, label, action);
    }

    MessagePanel secondary(int label, Runnable action) {
        return wire(secondary, label, action);
    }

    MessagePanel link(int label, Runnable action) {
        return wire(link, label, action);
    }

    MessagePanel logo(Bitmap image) {
        if (image == null) return this;
        icon.setImageBitmap(image);
        resizeIcon(96);
        return this;
    }

    private void resizeIcon(int dp) {
        int size = Math.round(dp * panel.getResources().getDisplayMetrics().density);
        ViewGroup.LayoutParams params = icon.getLayoutParams();
        params.width = size;
        params.height = size;
        icon.setLayoutParams(params);
    }

    void waiting(int label) {
        primary.setText(label);
        primary.setEnabled(false);
    }

    void hide() {
        panel.setVisibility(View.GONE);
        for (View view : behind) view.setImportantForAccessibility(View.IMPORTANT_FOR_ACCESSIBILITY_AUTO);
    }

    boolean isShown() {
        return panel.getVisibility() == View.VISIBLE;
    }

    private MessagePanel wire(Button button, int label, Runnable action) {
        button.setText(label);
        button.setOnClickListener(view -> action.run());
        button.setVisibility(View.VISIBLE);
        return this;
    }
}
