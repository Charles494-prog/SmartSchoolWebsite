package ph.eskwela.app;

import java.net.URLDecoder;
import java.util.regex.Matcher;
import java.util.regex.Pattern;

final class FileNames {
    private static final Pattern ENCODED = Pattern.compile("filename\\*\\s*=\\s*(?:utf-8|iso-8859-1)'[^']*'([^;]+)", Pattern.CASE_INSENSITIVE);
    private static final Pattern QUOTED = Pattern.compile("filename\\s*=\\s*\"((?:[^\"\\\\]|\\\\.)*)\"", Pattern.CASE_INSENSITIVE);
    private static final Pattern PLAIN = Pattern.compile("filename\\s*=\\s*([^\";]+)", Pattern.CASE_INSENSITIVE);
    private static final int MAX = 120;

    private FileNames() {}

    static String fromHeader(String disposition) {
        if (disposition == null) return null;
        Matcher encoded = ENCODED.matcher(disposition);
        if (encoded.find()) {
            try {
                String name = safe(URLDecoder.decode(encoded.group(1).trim().replace("+", "%2B"), "UTF-8"));
                if (name != null) return name;
            } catch (Exception e) {
                return null;
            }
        }
        Matcher quoted = QUOTED.matcher(disposition);
        if (quoted.find()) return safe(quoted.group(1).replaceAll("\\\\(.)", "$1"));
        Matcher plain = PLAIN.matcher(disposition);
        return plain.find() ? safe(plain.group(1)) : null;
    }

    private static String safe(String raw) {
        String name = raw.replaceAll("[\\p{Cntrl}\\p{Cf}]", "").replaceAll("[/\\\\:*?\"<>|]+", "-").replaceAll("^[.\\s-]+|[.\\s]+$", "");
        if (name.isEmpty() || name.lastIndexOf('.') < 1) return null;
        if (name.length() <= MAX) return name;
        String ending = name.substring(name.lastIndexOf('.'));
        return ending.length() > 12 ? null : name.substring(0, MAX - ending.length()) + ending;
    }
}
