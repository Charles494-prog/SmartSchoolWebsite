package ph.eskwela.app;

import static org.junit.Assert.assertEquals;
import static org.junit.Assert.assertNull;

import org.junit.After;
import org.junit.Before;
import org.junit.Test;

import java.io.BufferedReader;
import java.io.IOException;
import java.io.InputStreamReader;
import java.net.ServerSocket;
import java.net.Socket;
import java.nio.charset.StandardCharsets;

public class SchoolClientTest {
    private ServerSocket server;
    private volatile int code = 200;
    private volatile String body = "{\"name\":\"Sample School\",\"api_version\":\"1.1\"}";
    private volatile String location;

    @Before
    public void start() throws Exception {
        server = new ServerSocket(0);
        ServerSocket mine = server;
        Thread thread = new Thread(() -> {
            while (!mine.isClosed()) {
                try (Socket client = mine.accept()) {
                    answer(client);
                } catch (IOException e) {
                    continue;
                }
            }
        });
        thread.setDaemon(true);
        thread.start();
    }

    @After
    public void stop() throws Exception {
        server.close();
    }

    private void answer(Socket client) throws IOException {
        client.setSoTimeout(2000);
        BufferedReader in = new BufferedReader(new InputStreamReader(client.getInputStream(), StandardCharsets.ISO_8859_1));
        String first = in.readLine();
        if (first == null || !first.startsWith("GET ")) return;
        for (String line = in.readLine(); line != null && !line.isEmpty(); line = in.readLine());
        boolean info = first.equals("GET " + SchoolClient.INFO_PATH + " HTTP/1.1");
        byte[] bytes = (info ? body : "missing").getBytes(StandardCharsets.UTF_8);
        String head = "HTTP/1.1 " + (info ? code : 404) + " X\r\nContent-Length: " + bytes.length + "\r\nConnection: close\r\n"
            + (location == null ? "" : "Location: " + location + "\r\n") + "\r\n";
        client.getOutputStream().write(head.getBytes(StandardCharsets.US_ASCII));
        client.getOutputStream().write(bytes);
        client.getOutputStream().flush();
    }

    private SchoolClient.Result find(String prefix) {
        return SchoolClient.find(SchoolAddress.parse(prefix + "127.0.0.1:" + server.getLocalPort() + "/app"));
    }

    @Test
    public void findsASchoolWithAndWithoutScheme() {
        for (String prefix : new String[] {"http://", ""}) {
            SchoolClient.Result result = find(prefix);
            assertEquals(SchoolClient.Status.FOUND, result.status);
            assertEquals("Sample School", result.name);
            assertEquals("http://127.0.0.1:" + server.getLocalPort(), result.origin);
        }
    }

    @Test
    public void explainsWhatWentWrong() throws Exception {
        body = "<html>router</html>";
        assertEquals(SchoolClient.Status.NOT_ESKWELA, find("http://").status);
        code = 404;
        assertEquals(SchoolClient.Status.NOT_ESKWELA, find("http://").status);
        code = 429;
        assertEquals(SchoolClient.Status.BUSY, find("http://").status);
        code = 503;
        assertEquals(SchoolClient.Status.BUSY, find("http://").status);
        code = 302;
        location = "http://evil.example.com" + SchoolClient.INFO_PATH;
        assertEquals(SchoolClient.Status.NOT_ESKWELA, find("http://").status);
        int closed;
        try (ServerSocket socket = new ServerSocket(0)) {
            closed = socket.getLocalPort();
        }
        assertEquals(SchoolClient.Status.NOT_ANSWERING, SchoolClient.find(SchoolAddress.parse("127.0.0.1:" + closed)).status);
        assertEquals(SchoolClient.Status.WRONG_ADDRESS, SchoolClient.find(SchoolAddress.parse("not a school")).status);
        assertEquals(SchoolClient.Status.NEEDS_HTTPS, SchoolClient.find(SchoolAddress.parse("http://example.ph")).status);
    }

    @Test
    public void readsOnlyRealSchoolInfo() {
        assertEquals("A B", SchoolClient.nameFrom("{\"name\":\" A\\n\\u202eB \",\"api_version\":\"1\"}"));
        assertEquals(120, SchoolClient.nameFrom("{\"name\":\"" + "x".repeat(500) + "\",\"api_version\":\"1\"}").length());
        for (String bad : new String[] {"", "[]", "{}", "{\"name\":\"A\"}", "{\"name\":\"\",\"api_version\":\"1\"}",
            "{\"name\":null,\"api_version\":\"1\"}", "{\"name\":5,\"api_version\":\"1\"}", "{\"name\":\"A\",\"api_version\":null}"}) {
            assertNull(bad, SchoolClient.nameFrom(bad));
        }
    }

    @Test
    public void followsOnlySafeRedirects() {
        String path = SchoolClient.INFO_PATH;
        assertEquals("https://www.school.ph", SchoolClient.redirectOrigin("https://school.ph", "https://www.school.ph" + path));
        assertEquals("https://10.0.0.5", SchoolClient.redirectOrigin("http://10.0.0.5", "https://10.0.0.5" + path));
        assertNull(SchoolClient.redirectOrigin("https://10.0.0.5", "http://10.0.0.5" + path));
        assertNull(SchoolClient.redirectOrigin("https://school.ph", "https://school.ph/login"));
        assertNull(SchoolClient.redirectOrigin("https://school.ph", null));
    }

    @Test
    public void logoComesFromTheConfirmedSchoolOnly() {
        assertEquals("/school-logo?v=1", SchoolClient.logoPathFrom("{\"logo_url\":\"http://192.168.1.10:8000/school-logo?v=1\"}"));
        for (String bad : new String[] {"", "{}", "{\"logo_url\":null}", "{\"logo_url\":\"file:///etc/x\"}",
            "{\"logo_url\":\"https://a.ph\"}", "{\"logo_url\":\"http://x@y.ph/a\"}"}) {
            assertNull(bad, SchoolClient.logoPathFrom(bad));
        }
    }

    @Test
    public void respectsSchoolsWithoutPhoneAccess() {
        String start = "{\"name\":\"Sample School\",\"api_version\":\"1.1\"";
        body = start + ",\"features\":{\"mobile_app\":false}}";
        for (String prefix : new String[] {"http://", ""}) {
            assertEquals(SchoolClient.Status.PHONES_OFF, find(prefix).status);
            assertEquals("Sample School", find(prefix).name);
        }
        for (String features : new String[] {"", ",\"features\":{}", ",\"features\":{\"finance\":false}",
            ",\"features\":{\"mobile_app\":true}", ",\"features\":{\"mobile_app\":null}", ",\"features\":[]"}) {
            body = start + features + "}";
            assertEquals(features, SchoolClient.Status.FOUND, find("http://").status);
        }
    }
}
