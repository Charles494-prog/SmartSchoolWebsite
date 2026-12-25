package ph.eskwela.app;

import java.net.IDN;
import java.net.URLDecoder;
import java.util.ArrayList;
import java.util.Collections;
import java.util.List;
import java.util.Locale;
import java.util.regex.Matcher;
import java.util.regex.Pattern;

final class SchoolAddress {
    enum Problem { NONE, WRONG, NEEDS_HTTPS }

    private static final int MAX_LENGTH = 300;
    private static final Pattern WITH_SCHEME = Pattern.compile("^([A-Za-z][A-Za-z0-9+.-]*)://(.*)$");
    private static final Pattern LABEL = Pattern.compile("[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?");
    private static final Pattern NUMBER = Pattern.compile("[0-9]+|0x[0-9a-f]*");
    private static final Pattern IPV4_PART = Pattern.compile("0|[1-9][0-9]{0,2}");
    private static final Pattern QR_PATH = Pattern.compile("(/|/app/?|/login/?)?");

    final Problem problem;
    final String host;
    final int port;
    final List<String> origins;

    private SchoolAddress(Problem problem, String host, int port, List<String> origins) {
        this.problem = problem;
        this.host = host;
        this.port = port;
        this.origins = Collections.unmodifiableList(origins);
    }

    static SchoolAddress parse(String input) {
        String text = clean(input);
        if (text == null) return wrong();
        if (isDeepLink(text)) {
            text = clean(serverFromDeepLink(text));
            if (text == null || isDeepLink(text)) return wrong();
        }
        Parts parts = split(text);
        if (parts == null) return wrong();

        boolean isPrivate = isPrivateHost(parts.host);
        List<String> origins = new ArrayList<>();
        if (!"http".equals(parts.scheme)) origins.add(origin("https", parts.host, parts.port));
        if (!"https".equals(parts.scheme) && isPrivate) origins.add(origin("http", parts.host, parts.port));
        Problem problem = origins.isEmpty() ? Problem.NEEDS_HTTPS : Problem.NONE;
        return new SchoolAddress(problem, parts.host, parts.port, origins);
    }

    static SchoolAddress parseQr(String input) {
        String text = clean(input);
        if (text == null) return wrong();
        if (isDeepLink(text)) return parse(text);
        Parts parts = split(text);
        if (parts == null || parts.scheme == null || !QR_PATH.matcher(parts.rest).matches()) return wrong();
        return parse(text);
    }

    static String originOf(String url) {
        String text = clean(url);
        Parts parts = text == null ? null : split(text);
        return parts == null || parts.scheme == null ? null : origin(parts.scheme, parts.host, parts.port);
    }

    static boolean isAllowedOrigin(String origin) {
        SchoolAddress address = origin == null ? wrong() : parse(origin);
        return address.problem == Problem.NONE && address.origins.size() == 1 && address.origins.get(0).equals(origin);
    }

    static boolean isPrivateOrigin(String origin) {
        Parts parts = origin == null ? null : split(origin);
        return parts != null && isPrivateHost(parts.host);
    }

    static boolean isPrivateHost(String host) {
        if (host.equals("localhost") || host.equals("127.0.0.1")) return true;
        if (host.endsWith(".local")) return true;
        int[] ip = ipv4(host);
        if (ip == null) return false;
        return ip[0] == 10
            || (ip[0] == 172 && ip[1] >= 16 && ip[1] <= 31)
            || (ip[0] == 192 && ip[1] == 168)
            || (ip[0] == 100 && ip[1] >= 64 && ip[1] <= 127);
    }

    private static SchoolAddress wrong() {
        return new SchoolAddress(Problem.WRONG, null, -1, Collections.emptyList());
    }

    private static String clean(String input) {
        if (input == null || input.length() > MAX_LENGTH * 4) return null;
        String text = input.replaceAll("^[\\s\\u00A0\\u200B-\\u200D\\u2060\\uFEFF]+|[\\s\\u00A0\\u200B-\\u200D\\u2060\\uFEFF]+$", "");
        if (text.isEmpty() || text.length() > MAX_LENGTH * 3) return null;
        for (int i = 0; i < text.length(); i++) {
            char c = text.charAt(i);
            if (Character.isWhitespace(c) || Character.isISOControl(c) || c == '\\') return null;
        }
        return text;
    }

    private static boolean isDeepLink(String text) {
        return text.toLowerCase(Locale.ROOT).startsWith("eskwela:");
    }

    private static String serverFromDeepLink(String link) {
        Matcher matcher = WITH_SCHEME.matcher(link);
        if (!matcher.matches()) return null;
        String rest = matcher.group(2);
        int hash = rest.indexOf('#');
        if (hash >= 0) rest = rest.substring(0, hash);
        int query = rest.indexOf('?');
        if (query < 0) return null;
        String target = rest.substring(0, query).toLowerCase(Locale.ROOT);
        if (!target.equals("connect") && !target.equals("connect/")) return null;
        String server = null;
        for (String pair : rest.substring(query + 1).split("&")) {
            if (!pair.startsWith("server=")) continue;
            if (server != null) return null;
            try {
                server = URLDecoder.decode(pair.substring(7), "UTF-8");
            } catch (Exception e) {
                return null;
            }
        }
        return server;
    }

    private static Parts split(String text) {
        String scheme = null;
        String rest = text;
        Matcher matcher = WITH_SCHEME.matcher(text);
        if (matcher.matches()) {
            scheme = matcher.group(1).toLowerCase(Locale.ROOT);
            rest = matcher.group(2);
            if (!scheme.equals("http") && !scheme.equals("https")) return null;
        }
        int end = 0;
        while (end < rest.length() && "/?#".indexOf(rest.charAt(end)) < 0) end++;
        String authority = rest.substring(0, end);
        if (authority.indexOf('@') >= 0) return null;

        int port = -1;
        int colon = authority.indexOf(':');
        String host = colon < 0 ? authority : authority.substring(0, colon);
        if (colon >= 0 && colon < authority.length() - 1) {
            String digits = authority.substring(colon + 1);
            if (!digits.matches("[0-9]{1,5}")) return null;
            port = Integer.parseInt(digits);
            if (port < 1 || port > 65535) return null;
        }
        host = cleanHost(host);
        return host == null ? null : new Parts(scheme, host, port, rest.substring(end));
    }

    private static String cleanHost(String raw) {
        String host;
        try {
            host = IDN.toASCII(raw, IDN.USE_STD3_ASCII_RULES).toLowerCase(Locale.ROOT);
        } catch (RuntimeException e) {
            return null;
        }
        if (host.endsWith(".")) host = host.substring(0, host.length() - 1);
        if (host.isEmpty() || host.length() > 253) return null;
        String[] labels = host.split("\\.", -1);
        for (String label : labels) {
            if (!LABEL.matcher(label).matches()) return null;
        }
        boolean numeric = NUMBER.matcher(labels[labels.length - 1]).matches();
        return numeric && ipv4(host) == null ? null : host;
    }

    private static int[] ipv4(String host) {
        String[] parts = host.split("\\.", -1);
        if (parts.length != 4) return null;
        int[] ip = new int[4];
        for (int i = 0; i < 4; i++) {
            if (!IPV4_PART.matcher(parts[i]).matches()) return null;
            ip[i] = Integer.parseInt(parts[i]);
            if (ip[i] > 255) return null;
        }
        return ip;
    }

    private static String origin(String scheme, String host, int port) {
        boolean usual = port < 0 || port == (scheme.equals("https") ? 443 : 80);
        return scheme + "://" + host + (usual ? "" : ":" + port);
    }

    private static final class Parts {
        final String scheme;
        final String host;
        final int port;
        final String rest;

        Parts(String scheme, String host, int port, String rest) {
            this.scheme = scheme;
            this.host = host;
            this.port = port;
            this.rest = rest;
        }
    }
}
