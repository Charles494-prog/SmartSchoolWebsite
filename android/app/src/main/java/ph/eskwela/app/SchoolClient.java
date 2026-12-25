package ph.eskwela.app;

import org.json.JSONException;
import org.json.JSONObject;

import java.io.ByteArrayOutputStream;
import java.io.IOException;
import java.io.InputStream;
import java.net.HttpURLConnection;
import java.net.InetSocketAddress;
import java.net.Socket;
import java.net.URL;
import java.net.UnknownHostException;
import java.nio.charset.StandardCharsets;
import java.security.cert.CertificateException;

final class SchoolClient {
    enum Status { FOUND, WRONG_ADDRESS, NEEDS_HTTPS, UNKNOWN_HOST, NOT_ANSWERING, NOT_ESKWELA, BAD_CERTIFICATE, BUSY, PHONES_OFF }

    static final String INFO_PATH = "/api/v1/public/school-info";
    private static final int CONNECT_MS = 6000;
    private static final int READ_MS = 8000;
    private static final int MAX_BYTES = 64 * 1024;
    private static final int MAX_LOGO_BYTES = 2 * 1024 * 1024;
    private static final int LOGO_MS = 3000;
    private static final int MAX_REDIRECTS = 3;

    static final class Result {
        final Status status;
        final String origin;
        final String name;
        final byte[] logo;

        Result(Status status, String origin, String name) {
            this(status, origin, name, null);
        }

        Result(Status status, String origin, String name, byte[] logo) {
            this.status = status;
            this.origin = origin;
            this.name = name;
            this.logo = logo;
        }
    }

    private SchoolClient() {}

    static Result find(SchoolAddress address) {
        if (address.problem == SchoolAddress.Problem.WRONG) return new Result(Status.WRONG_ADDRESS, null, null);
        if (address.problem == SchoolAddress.Problem.NEEDS_HTTPS) return new Result(Status.NEEDS_HTTPS, null, null);
        if (address.port > 0) {
            Status unreachable = probe(address.host, address.port);
            if (unreachable != null) return new Result(unreachable, address.origins.get(0), null);
        }
        Result best = null;
        for (String origin : address.origins) {
            Result result = ask(origin);
            if (result.status == Status.FOUND || result.status == Status.PHONES_OFF || result.status == Status.BAD_CERTIFICATE) return result;
            if (best == null || result.status != Status.NOT_ANSWERING) best = result;
        }
        return best;
    }

    static String nameFrom(String body) {
        try {
            JSONObject json = new JSONObject(body);
            Object name = json.opt("name");
            Object version = json.opt("api_version");
            if (!(name instanceof String) || version == null || version == JSONObject.NULL) return null;
            String text = ((String) name).replaceAll("[\\p{Cntrl}\\p{Cf}\\s]+", " ").trim();
            if (text.isEmpty() || version.toString().trim().isEmpty()) return null;
            return text.length() > 120 ? text.substring(0, 119) + "…" : text;
        } catch (JSONException e) {
            return null;
        }
    }

    static boolean allowsPhones(String body) {
        try {
            JSONObject features = new JSONObject(body).optJSONObject("features");
            return features == null || !Boolean.FALSE.equals(features.opt("mobile_app"));
        } catch (JSONException e) {
            return true;
        }
    }

    private static Status probe(String host, int port) {
        try (Socket socket = new Socket()) {
            socket.connect(new InetSocketAddress(java.net.InetAddress.getByName(host), port), CONNECT_MS);
            return null;
        } catch (UnknownHostException e) {
            return Status.UNKNOWN_HOST;
        } catch (IOException e) {
            return Status.NOT_ANSWERING;
        }
    }

    private static Result ask(String startOrigin) {
        String origin = startOrigin;
        try {
            for (int hop = 0; hop <= MAX_REDIRECTS; hop++) {
                HttpURLConnection http = (HttpURLConnection) new URL(origin + INFO_PATH).openConnection();
                try {
                    http.setInstanceFollowRedirects(false);
                    http.setConnectTimeout(CONNECT_MS);
                    http.setReadTimeout(READ_MS);
                    http.setUseCaches(false);
                    http.setRequestProperty("Accept", "application/json");
                    int code = http.getResponseCode();
                    if (code >= 300 && code < 400) {
                        String next = redirectOrigin(origin, http.getHeaderField("Location"));
                        if (next == null) return new Result(Status.NOT_ESKWELA, origin, null);
                        origin = next;
                        continue;
                    }
                    if (code == 429 || code >= 500) return new Result(Status.BUSY, origin, null);
                    byte[] bytes = code == 200 ? read(http.getInputStream(), MAX_BYTES) : null;
                    String body = bytes == null ? "" : new String(bytes, StandardCharsets.UTF_8);
                    String name = nameFrom(body);
                    if (name == null) return new Result(Status.NOT_ESKWELA, origin, null);
                    if (!allowsPhones(body)) return new Result(Status.PHONES_OFF, origin, name);
                    return new Result(Status.FOUND, origin, name, logo(origin, logoPathFrom(body)));
                } finally {
                    http.disconnect();
                }
            }
            return new Result(Status.NOT_ESKWELA, origin, null);
        } catch (UnknownHostException e) {
            return new Result(Status.UNKNOWN_HOST, origin, null);
        } catch (IOException e) {
            return new Result(isCertificateProblem(e) ? Status.BAD_CERTIFICATE : Status.NOT_ANSWERING, origin, null);
        }
    }

    static String redirectOrigin(String from, String location) {
        if (location == null || !location.endsWith(INFO_PATH)) return null;
        String next = SchoolAddress.originOf(location);
        if (next == null || next.equals(from) || !SchoolAddress.isAllowedOrigin(next)) return null;
        return from.startsWith("https://") && !next.startsWith("https://") ? null : next;
    }

    private static boolean isCertificateProblem(Throwable error) {
        for (Throwable cause = error; cause != null; cause = cause.getCause()) {
            if (cause instanceof CertificateException || cause instanceof javax.net.ssl.SSLPeerUnverifiedException) return true;
        }
        return false;
    }

    static String logoPathFrom(String body) {
        String url;
        try {
            url = new JSONObject(body).optString("logo_url", "");
        } catch (JSONException e) {
            return null;
        }
        if (SchoolAddress.originOf(url) == null) return null;
        int slash = url.indexOf('/', url.indexOf("://") + 3);
        return slash < 0 ? null : url.substring(slash);
    }

    private static byte[] logo(String origin, String path) {
        if (path == null) return null;
        try {
            HttpURLConnection http = (HttpURLConnection) new URL(origin + path).openConnection();
            try {
                http.setInstanceFollowRedirects(false);
                http.setConnectTimeout(LOGO_MS);
                http.setReadTimeout(LOGO_MS);
                String type = http.getContentType();
                if (http.getResponseCode() != 200 || type == null || !type.startsWith("image/")) return null;
                return read(http.getInputStream(), MAX_LOGO_BYTES);
            } finally {
                http.disconnect();
            }
        } catch (IOException e) {
            return null;
        }
    }

    private static byte[] read(InputStream in, int limit) throws IOException {
        ByteArrayOutputStream out = new ByteArrayOutputStream();
        byte[] buffer = new byte[4096];
        int count;
        while ((count = in.read(buffer)) > 0) {
            out.write(buffer, 0, count);
            if (out.size() > limit) return null;
        }
        return out.toByteArray();
    }
}
