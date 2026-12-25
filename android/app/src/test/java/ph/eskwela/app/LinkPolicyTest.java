package ph.eskwela.app;

import static org.junit.Assert.assertEquals;
import static org.junit.Assert.assertFalse;
import static org.junit.Assert.assertTrue;

import org.junit.Test;

public class LinkPolicyTest {
    private static final String SCHOOL = "http://192.168.1.10:8000";

    private static void goes(LinkPolicy.Where where, String... urls) {
        for (String url : urls) assertEquals(url, where, LinkPolicy.decide(SCHOOL, url));
    }

    @Test
    public void onlyTheSchoolOpensInside() {
        goes(LinkPolicy.Where.INSIDE, SCHOOL, SCHOOL + "/", SCHOOL + "/grades?x=a%20b#c", "HTTP://192.168.1.10:8000/x",
            SCHOOL + "/search?q=" + "a".repeat(4000));
        goes(LinkPolicy.Where.BROWSER, "http://192.168.1.10/", "https://192.168.1.10:8000/",
            "https://accounts.google.com/o/oauth2", "http://192.168.1.10.evil.com:8000/", "https://evil.com/?u=" + SCHOOL);
    }

    @Test
    public void dangerousLinksAreBlocked() {
        goes(LinkPolicy.Where.BLOCKED, null, "", "x", "file:///sdcard/x", "content://a/b", "javascript:alert(1)",
            "JaVaScRiPt:alert(1)", "intent://x#Intent;scheme=http;end", "data:text/html,x", "blob:" + SCHOOL + "/1",
            "market://details?id=x", "about:blank", "http://192.168.1.10:8000@evil.com/", "http://");
        goes(LinkPolicy.Where.OTHER_APP, "tel:0917", "mailto:a@b.ph", "sms:0917");
        goes(LinkPolicy.Where.CONNECT, "eskwela://connect?server=x", "eskwela://change-school/x", "eskwela://other");
        goes(LinkPolicy.Where.CHANGE_SCHOOL, "eskwela://change-school", "ESKWELA://Change-School");
    }

    @Test
    public void limitsWhatPagesMayFetch() {
        assertTrue(LinkPolicy.mayFetch(SCHOOL, SCHOOL + "/a.css", false));
        assertTrue(LinkPolicy.mayFetch(SCHOOL, SCHOOL + "/", true));
        assertTrue(LinkPolicy.mayFetch(SCHOOL, "https://fonts.bunny.net/css?family=a|b", false));
        assertFalse(LinkPolicy.mayFetch(SCHOOL, "https://fonts.bunny.net/css", true));
        assertFalse(LinkPolicy.mayFetch(SCHOOL, "http://evil.com/a.js", false));
        assertFalse(LinkPolicy.mayFetch(SCHOOL, "http://192.168.1.1/admin", false));
        assertFalse(LinkPolicy.mayFetch(SCHOOL, "file:///etc/hosts", false));
        assertFalse(LinkPolicy.mayFetch(SCHOOL, "content://x/y", false));
    }
}
