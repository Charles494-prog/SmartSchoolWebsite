package ph.eskwela.app;

import java.util.Locale;

final class LinkPolicy {
    enum Where { INSIDE, BROWSER, OTHER_APP, CONNECT, CHANGE_SCHOOL, BLOCKED }

    static final String CHANGE_SCHOOL = "eskwela://change-school";
    static final String AGENT = "ESkwelaApp/";

    private LinkPolicy() {}

    static Where decide(String schoolOrigin, String url) {
        if (url == null) return Where.BLOCKED;
        int colon = url.indexOf(':');
        if (colon < 1) return Where.BLOCKED;
        switch (url.substring(0, colon).toLowerCase(Locale.ROOT)) {
            case "http":
            case "https":
                String origin = webOrigin(url);
                if (origin == null) return Where.BLOCKED;
                return origin.equals(schoolOrigin) ? Where.INSIDE : Where.BROWSER;
            case "tel":
            case "mailto":
            case "sms":
                return Where.OTHER_APP;
            case "eskwela":
                return url.equalsIgnoreCase(CHANGE_SCHOOL) ? Where.CHANGE_SCHOOL : Where.CONNECT;
            default:
                return Where.BLOCKED;
        }
    }

    static boolean mayFetch(String schoolOrigin, String url, boolean mainFrame) {
        String lower = url.toLowerCase(Locale.ROOT);
        if (lower.startsWith("data:") || lower.startsWith("blob:")) return !mainFrame;
        if (!lower.startsWith("http://") && !lower.startsWith("https://")) return false;
        String origin = webOrigin(url);
        if (origin == null) return false;
        if (origin.equals(schoolOrigin)) return true;
        return !mainFrame && origin.startsWith("https://");
    }

    private static String webOrigin(String url) {
        int end = url.indexOf("://") + 3;
        if (end < 3) return null;
        while (end < url.length() && "/?#".indexOf(url.charAt(end)) < 0) end++;
        return SchoolAddress.originOf(url.substring(0, end));
    }
}
