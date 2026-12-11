import java.io.IOException;
import java.io.PrintWriter;
import java.util.concurrent.atomic.AtomicInteger;
import javax.servlet.ServletException;
import javax.servlet.http.HttpServlet;
import javax.servlet.http.HttpServletRequest;
import javax.servlet.http.HttpServletResponse;

/**
 * FloodServlet — Simple single-file Java Servlet (Zero Maven, zero external JARs).
 * Demonstrates doGet() and doPost() by computing Malaysia flood risk tiers & advisories.
 *
 * URL (XAMPP Tomcat): http://localhost:8080/banjirwatch-servlet/flood
 */
public class FloodServlet extends HttpServlet {

    private final AtomicInteger visitCount = new AtomicInteger(0);

    @Override
    protected void doGet(HttpServletRequest req, HttpServletResponse resp)
            throws ServletException, IOException {

        int visits = visitCount.incrementAndGet();
        int depth = clampInt(req.getParameter("depth"), 45, 0, 500);
        int rain  = clampInt(req.getParameter("rain"), 25, 0, 400);

        String tier = computeTier(depth, rain);
        String advice = computeAdvice(tier);

        if ("json".equalsIgnoreCase(req.getParameter("format"))) {
            resp.setContentType("application/json; charset=UTF-8");
            resp.setHeader("Access-Control-Allow-Origin", "*");
            try (PrintWriter out = resp.getWriter()) {
                out.printf(
                    "{\"ok\":true,\"servlet\":\"FloodServlet\",\"visits\":%d,\"depth_cm\":%d,\"rain_mm\":%d,\"risk_tier\":\"%s\",\"advice\":\"%s\"}",
                    visits, depth, rain, tier, advice
                );
            }
            return;
        }

        renderHtml(resp, visits, depth, rain, tier, advice, req.getParameter("area"));
    }

    @Override
    protected void doPost(HttpServletRequest req, HttpServletResponse resp)
            throws ServletException, IOException {

        int visits = visitCount.incrementAndGet();
        int depth = clampInt(req.getParameter("depth"), 45, 0, 500);
        int rain  = clampInt(req.getParameter("rain"), 25, 0, 400);

        String tier = computeTier(depth, rain);
        String advice = computeAdvice(tier);

        renderHtml(resp, visits, depth, rain, tier, advice, req.getParameter("area"));
    }

    private static String computeTier(int depthCm, int rainMm) {
        if (depthCm >= 70 || rainMm >= 80) return "HIGH ALERT";
        if (depthCm >= 35 || rainMm >= 40) return "WARNING";
        if (depthCm >= 15 || rainMm >= 15) return "WATCH";
        return "LOW";
    }

    private static String computeAdvice(String tier) {
        switch (tier) {
            case "HIGH ALERT":
                return "Impassable for normal vehicles. Move to nearest PPS shelter and contact rescue teams.";
            case "WARNING":
                return "Heavy vehicles only. Move cars to higher ground and prepare emergency essentials.";
            case "WATCH":
                return "Low-lying roads may pool water. Drive slowly and monitor MetMalaysia updates.";
            default:
                return "Normal drainage conditions. Stay alert during monsoon evenings.";
        }
    }

    private void renderHtml(HttpServletResponse resp, int visits, int depth, int rain, String tier, String advice, String area)
            throws IOException {
        resp.setContentType("text/html; charset=UTF-8");
        PrintWriter out = resp.getWriter();

        String safeArea = (area == null || area.trim().isEmpty())
                ? "Kuantan, Pahang"
                : area.replace("&", "&amp;").replace("<", "&lt;").replace(">", "&gt;");

        out.println("<!DOCTYPE html><html lang='en'><head><meta charset='UTF-8'>");
        out.println("<meta name='viewport' content='width=device-width,initial-scale=1'>");
        out.println("<title>BanjirWatch Java Servlet — Flood Risk Estimator</title>");
        out.println("<style>");
        out.println("body{font-family:system-ui,sans-serif;background:#F2F7FC;color:#0F2942;margin:0;padding:48px 16px;}");
        out.println(".card{max-width:460px;margin:0 auto;background:#fff;border:1px solid #D4E4F2;border-radius:16px;padding:28px;box-shadow:0 10px 28px rgba(12,74,110,.09);}");
        out.println("h2{margin:0 0 6px;color:#0369A1;} p.sub{color:#3F5B73;font-size:13px;margin:0 0 20px;}");
        out.println(".result{background:#E0F2FE;border:1px solid #BAE6FD;border-radius:12px;padding:16px;margin-bottom:20px;line-height:1.6;}");
        out.println("label{display:block;font-size:13px;font-weight:600;color:#3F5B73;margin:10px 0 4px;}");
        out.println("input{width:100%;box-sizing:border-box;padding:9px 12px;border:1px solid #A9CBE6;border-radius:8px;font-size:14px;}");
        out.println("button{margin-top:14px;width:100%;padding:10px;border:none;border-radius:999px;background:#0284C7;color:#fff;font-weight:700;cursor:pointer;}");
        out.println("a{display:inline-block;margin-top:16px;font-size:13px;color:#0369A1;text-decoration:none;font-weight:600;}");
        out.println("</style></head><body><div class='card'>");
        out.println("<h2>Flood Risk Estimator</h2>");
        out.println("<p class='sub'>Java HttpServlet (Tomcat) &middot; Live Check #" + visits + "</p>");

        out.println("<div class='result'>");
        out.println("<strong>" + safeArea + "</strong> &rarr; <strong>" + tier + "</strong><br>");
        out.println("Water depth: " + depth + " cm &middot; Rainfall: " + rain + " mm<br>");
        out.println("<span style='font-size:13px;color:#334155;'>" + advice + "</span>");
        out.println("</div>");

        out.println("<form method='POST' action='flood'>");
        out.println("<label for='area'>Location / District</label>");
        out.println("<input id='area' name='area' type='text' value='" + safeArea + "'>");
        out.println("<label for='depth'>Water Depth (cm)</label>");
        out.println("<input id='depth' name='depth' type='number' min='0' max='500' value='" + depth + "' required>");
        out.println("<label for='rain'>Rainfall (mm)</label>");
        out.println("<input id='rain' name='rain' type='number' min='0' max='400' value='" + rain + "' required>");
        out.println("<button type='submit'>Evaluate via Java Servlet</button>");
        out.println("</form>");

        out.println("<a href='http://localhost/banjirwatch/'>&larr; Back to BanjirWatch</a>");
        out.println("</div></body></html>");
    }

    private static int clampInt(String raw, int fallback, int min, int max) {
        try {
            return Math.max(min, Math.min(max, Integer.parseInt(raw)));
        } catch (Exception e) {
            return fallback;
        }
    }
}
