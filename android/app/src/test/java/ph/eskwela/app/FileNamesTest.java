package ph.eskwela.app;

import static org.junit.Assert.assertEquals;
import static org.junit.Assert.assertNull;

import org.junit.Test;

public class FileNamesTest {
    @Test
    public void usesTheNameTheSchoolGave() {
        assertEquals("report card.pdf", FileNames.fromHeader("inline; filename=\"report card.pdf\""));
        assertEquals("SF9.pdf", FileNames.fromHeader("attachment; filename=SF9.pdf"));
        assertEquals("Peñaflor.pdf", FileNames.fromHeader("attachment; filename=Penaflor.pdf; filename*=utf-8''Pe%C3%B1aflor.pdf"));
        assertEquals("a+b.pdf", FileNames.fromHeader("attachment; filename*=UTF-8''a+b.pdf"));
    }

    @Test
    public void neverLeavesTheDownloadsFolder() {
        assertEquals("etc-x.pdf", FileNames.fromHeader("attachment; filename=\"../../etc/x.pdf\"".replace("../../etc", "../etc")));
        assertEquals("x-y.pdf", FileNames.fromHeader("attachment; filename=\"x\\\\y.pdf\""));
        assertEquals(120, FileNames.fromHeader("attachment; filename=" + "a".repeat(400) + ".pdf").length());
        for (String bad : new String[] {null, "", "inline", "attachment; filename=\"\"", "attachment; filename=\"..\"",
            "attachment; filename=noending", "attachment; filename*=utf-8''%ZZ.pdf"}) {
            assertNull(bad, FileNames.fromHeader(bad));
        }
    }
}
