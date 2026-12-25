package ph.eskwela.app;

import static org.junit.Assert.assertEquals;
import static org.junit.Assert.assertFalse;
import static org.junit.Assert.assertNull;
import static org.junit.Assert.assertTrue;

import org.junit.Test;

import java.util.Arrays;
import java.util.Collections;

public class SchoolAddressTest {
    private static void typed(String input, String... origins) {
        SchoolAddress address = SchoolAddress.parse(input);
        assertEquals(input, SchoolAddress.Problem.NONE, address.problem);
        assertEquals(input, Arrays.asList(origins), address.origins);
    }

    private static void wrong(String input) {
        assertEquals(input, SchoolAddress.Problem.WRONG, SchoolAddress.parse(input).problem);
        assertEquals(input, Collections.emptyList(), SchoolAddress.parse(input).origins);
    }

    @Test
    public void reducesTypedAddressesToTheOrigin() {
        String[] same = {
            "http://192.168.1.10:8000", "http://192.168.1.10:8000/", "http://192.168.1.10:8000/app",
            "http://192.168.1.10:8000/app/", "http://192.168.1.10:8000/login", "http://192.168.1.10:8000/login?x=1#y",
            "HTTP://192.168.1.10:8000/APP", "  http://192.168.1.10:8000\n", "\u200Bhttp://192.168.1.10:8000\u00A0",
            "http://192.168.1.10:8000?next=/app", "http://192.168.1.10:8000#top", "http://192.168.1.10.:8000",
        };
        for (String input : same) typed(input, "http://192.168.1.10:8000");
        typed("https://school.example.ph/app", "https://school.example.ph");
        typed("HTTPS://School.Example.PH:443/login", "https://school.example.ph");
        typed("https://school.example.ph:8443", "https://school.example.ph:8443");
        typed("http://192.168.1.10:80/", "http://192.168.1.10");
        typed("https://parañaque.example.ph", "https://xn--paraaque-g3a.example.ph");
    }

    @Test
    public void withoutSchemeTriesHttpsFirstThenHttpOnlyWhenPrivate() {
        typed("192.168.1.10:8000", "https://192.168.1.10:8000", "http://192.168.1.10:8000");
        typed("192.168.1.10:8000/app", "https://192.168.1.10:8000", "http://192.168.1.10:8000");
        typed("192.168.1.10", "https://192.168.1.10", "http://192.168.1.10");
        typed("192.168.1.10:", "https://192.168.1.10", "http://192.168.1.10");
        typed("localhost:8000/login", "https://localhost:8000", "http://localhost:8000");
        typed("eskwela.local", "https://eskwela.local", "http://eskwela.local");
        typed("school.example.ph", "https://school.example.ph");
        typed("school.example.ph/login/", "https://school.example.ph");
        typed("8.8.8.8", "https://8.8.8.8");
        typed("school-pc:8000", "https://school-pc:8000");
    }

    @Test
    public void publicHttpIsRefused() {
        String[] unsafe = {
            "http://school.example.ph", "http://8.8.8.8:8000/app", "http://172.32.0.1", "http://172.15.0.1",
            "http://192.169.1.1", "http://100.63.0.1", "http://100.128.0.1", "http://11.0.0.1", "http://local",
            "http://192.168.1.10.example.com", "http://localhost.example.com", "http://notlocalhost",
            "http://10.0.0.1.nip.io", "http://0.0.0.0", "http://169.254.1.1",
        };
        for (String input : unsafe) {
            assertEquals(input, SchoolAddress.Problem.NEEDS_HTTPS, SchoolAddress.parse(input).problem);
        }
    }

    @Test
    public void knowsPrivateAddresses() {
        for (String host : new String[] {"10.0.0.1", "10.255.255.255", "10.0.2.2", "172.16.0.1", "172.31.255.255",
            "192.168.0.1", "100.64.0.1", "100.127.255.255", "localhost", "127.0.0.1", "server.local"}) {
            assertTrue(host, SchoolAddress.isPrivateHost(host));
        }
        for (String host : new String[] {"9.255.255.255", "11.0.0.0", "172.15.1.1", "172.32.1.1", "192.167.1.1",
            "100.63.1.1", "100.128.1.1", "8.8.8.8", "example.com", "10.com", "192.168.1.1.evil.com", "local"}) {
            assertFalse(host, SchoolAddress.isPrivateHost(host));
        }
    }

    @Test
    public void rejectsOddInput() {
        String[] bad = {
            null, "", "   ", "http://", "https:///app", "://x", "my school", "192.168.1.10 :8000", "192.168.1",
            "192.168.1.256", "192.168.1.1.1", "1.2.3", "3232235786", "0x7f.0.0.1", "127.1", "0xC0A8010A", "192.168.01.46",
            "192.168.1.10:0", "192.168.1.10:65536", "192.168.1.10:80a", "192.168.1.10:8000:1", "192.168.1.10:-1",
            "http://192.168.1.10@evil.com", "http://user:pw@192.168.1.10", "http:\\\\192.168.1.10", "http://a\\@b.com",
            "javascript:alert(1)", "javascript://192.168.1.10/%0aalert(1)", "file:///etc/passwd", "ftp://192.168.1.10",
            "content://x/y", "intent://x#Intent;end", "http://[::1]:8000", "-bad.com", "bad-.com", "a..b", ".local",
            "http://%31%39%32.168.1.46", "exa_mple.com", "http://a b.com", "http://x\u0000y.com",
            "eskwela://connect", "eskwela://connect?server=", "eskwela://other?server=http%3A%2F%2F10.0.0.1",
            "eskwela://connect?server=file%3A%2F%2F%2Fetc", "eskwela://connect?server=javascript%3Aalert(1)",
            "eskwela://connect?server=http://10.0.0.1&server=http://10.0.0.2", "eskwela://connect?server=%ZZ",
            "eskwela://connect?server=eskwela%3A%2F%2Fconnect%3Fserver%3Dhttp%3A%2F%2F10.0.0.1",
        };
        for (String input : bad) wrong(input);
        wrong("a".repeat(5000));
        wrong("http://" + "a".repeat(64) + ".com");
    }

    @Test
    public void readsDeepLinks() {
        typed("eskwela://connect?server=http%3A%2F%2F192.168.1.10%3A8000", "http://192.168.1.10:8000");
        typed("eskwela://connect?server=http://192.168.1.10:8000/app", "http://192.168.1.10:8000");
        typed("ESKWELA://Connect/?from=page&server=https%3A%2F%2Fschool.example.ph#x", "https://school.example.ph");
        assertEquals(SchoolAddress.Problem.NEEDS_HTTPS,
            SchoolAddress.parse("eskwela://connect?server=http%3A%2F%2Fschool.example.ph").problem);
    }

    @Test
    public void readsOnlySchoolQrCodes() {
        for (String good : new String[] {"http://192.168.1.10:8000/app", "http://192.168.1.10:8000/app/",
            "http://192.168.1.10:8000", "http://192.168.1.10:8000/login",
            "eskwela://connect?server=http%3A%2F%2F192.168.1.10%3A8000"}) {
            assertEquals(good, Collections.singletonList("http://192.168.1.10:8000"), SchoolAddress.parseQr(good).origins);
        }
        for (String bad : new String[] {null, "", "2026-00123", "192.168.1.10:8000", "https://facebook.com/page",
            "http://192.168.1.10:8000/apple", "http://192.168.1.10:8000/app?token=1", "WIFI:S:School;T:WPA;P:x;;",
            "https://evil.com/http://192.168.1.10:8000/app", "BEGIN:VCARD", "tel:0917"}) {
            assertEquals(bad, SchoolAddress.Problem.WRONG, SchoolAddress.parseQr(bad).problem);
        }
        assertEquals(SchoolAddress.Problem.NEEDS_HTTPS, SchoolAddress.parseQr("http://school.example.ph/app").problem);
    }

    @Test
    public void onlyExactSafeOriginsCanBeStored() {
        assertTrue(SchoolAddress.isAllowedOrigin("http://192.168.1.10:8000"));
        assertTrue(SchoolAddress.isAllowedOrigin("https://school.example.ph"));
        for (String bad : new String[] {null, "", "http://school.example.ph", "192.168.1.10", "https://school.example.ph/",
            "https://school.example.ph:443", "file:///x"}) {
            assertFalse(bad, SchoolAddress.isAllowedOrigin(bad));
        }
        assertNull(SchoolAddress.originOf("192.168.1.10"));
    }
}
