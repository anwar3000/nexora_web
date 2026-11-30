/**
 * NEXORA contact form — Cloudflare Pages Function (POST /api/contact)
 *
 * Sends each enquiry by e-mail with Cloudflare Email Service.
 * Set these in Cloudflare › Workers & Pages › nexora_web › Settings › Variables and Secrets:
 *   CF_ACCOUNT_ID   (text)    your Cloudflare account ID
 *   CF_EMAIL_TOKEN  (secret)  API token with "Email Sending: Edit" permission
 *   MAIL_FROM       (text)    sender on a domain onboarded to Email Service, e.g. website@nexoracctv.com
 *   MAIL_TO         (text)    comma-separated recipients (optional, default below)
 * If these are not set, the form answers {ok:false} and the page offers WhatsApp instead.
 */
const DEFAULT_TO = "info@llct.net, anwar@llct.net, shafi@llct.net";

const json = (obj, status = 200) =>
  new Response(JSON.stringify(obj), { status, headers: { "content-type": "application/json; charset=utf-8" } });

const clip = (v, n) => String(v ?? "").replace(/\0/g, "").trim().slice(0, n);
const line = (v, n) => clip(v, n).replace(/[\r\n]+/g, " ");

export async function onRequestPost({ request, env }) {
  let f;
  try { f = await request.formData(); } catch { return json({ ok: false, error: "bad request" }, 400); }

  // spam traps: honeypot, filled in under 3 seconds, too many links
  if (clip(f.get("website"), 200)) return json({ ok: true });
  const ts = parseInt(f.get("ts") || "0", 10);
  if (ts && Date.now() / 1000 - ts < 3) return json({ ok: true });

  const d = {
    name: line(f.get("name"), 100), company: line(f.get("company"), 120), phone: line(f.get("phone"), 40),
    email: line(f.get("email"), 120), interest: line(f.get("interest"), 60), sites: line(f.get("sites"), 30),
    message: clip(f.get("message"), 3000),
  };
  if (!d.name || !d.phone) return json({ ok: false, error: "Please enter your name and phone." }, 422);
  if (d.email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(d.email)) return json({ ok: false, error: "Please check the e-mail address." }, 422);
  if ((d.message.match(/https?:\/\//gi) || []).length > 3) return json({ ok: true });

  if (!env.CF_ACCOUNT_ID || !env.CF_EMAIL_TOKEN || !env.MAIL_FROM) return json({ ok: false, error: "mail not configured" }, 503);

  const ip = request.headers.get("cf-connecting-ip") || "";
  const country = request.cf?.country || "";
  const text =
    `New enquiry from nexoracctv.com\n\n` +
    `Name:      ${d.name}\nCompany:   ${d.company}\nPhone:     ${d.phone}\nE-mail:    ${d.email}\n` +
    `Interest:  ${d.interest}\nSites:     ${d.sites}\n\nMessage:\n${d.message}\n\n` +
    `--\nIP: ${ip} ${country}\nTime: ${new Date().toISOString()}\n`;

  const to = (env.MAIL_TO || DEFAULT_TO).split(",").map((s) => s.trim()).filter(Boolean);
  try {
    const r = await fetch(`https://api.cloudflare.com/client/v4/accounts/${env.CF_ACCOUNT_ID}/email/sending/send`, {
      method: "POST",
      headers: { "Authorization": `Bearer ${env.CF_EMAIL_TOKEN}`, "Content-Type": "application/json" },
      body: JSON.stringify({
        from: { address: env.MAIL_FROM, name: "NEXORA Website" },
        to,
        subject: `NEXORA enquiry: ${d.interest} — ${d.name}`,
        text,
      }),
    });
    const j = await r.json().catch(() => ({}));
    if (!r.ok || j.success === false) {
      console.log("email send failed", r.status, JSON.stringify(j.errors || j));
      return json({ ok: false, error: "mail" }, 502);
    }
    return json({ ok: true });
  } catch (e) {
    console.log("email send error", String(e));
    return json({ ok: false, error: "mail" }, 502);
  }
}

export const onRequest = () => json({ ok: false, error: "method" }, 405);
