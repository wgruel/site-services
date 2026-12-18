// Stores an approved workshop as workshops/<issue>-<slug>.json and rebuilds gallery.json.
// Runs in the GitHub Action (no dependencies). Input: the event in GITHUB_EVENT_PATH.
// Locally: node scripts/publish.mjs [event.json]   (without an issue event only gallery.json is rebuilt)
import { readFileSync, writeFileSync, readdirSync, mkdirSync, appendFileSync, existsSync, unlinkSync } from "node:fs";
import { join } from "node:path";

// Folder with gallery.json and workshops/: the repository root, or COMMUNITY_ROOT (variant "same repository",
// e.g. the folder community/ of a gh-pages checkout)
const ROOT = process.env.COMMUNITY_ROOT || new URL("..", import.meta.url).pathname;
const DIR = join(ROOT, "workshops");
const MARKER = "<!-- community-workshop:v1 -->";
const MAX = 60000;

const out = (k, v) => { if (process.env.GITHUB_OUTPUT) appendFileSync(process.env.GITHUB_OUTPUT, `${k}=${v}\n`); console.log(`${k}=${v}`); };
const fail = (m) => { console.error(m); process.exit(1); };
const text = (v, max) => (typeof v === "string" ? v.replace(/[\u0000-\u0008\u000B\u000C\u000E-\u001F\u007F]/g, "").trim().slice(0, max) : "");
const slug = (s) => s.toLowerCase().normalize("NFKD").replace(/[\u0300-\u036f]/g, "").replace(/ß/g, "ss").replace(/[^a-z0-9]+/g, "-").replace(/^-|-$/g, "").slice(0, 50) || "workshop";

/** Checks a workshop and returns it in a clean form, or throws. */
function check(w) {
  if (!w || typeof w !== "object" || Array.isArray(w)) throw new Error("Kein Workshop-Objekt.");
  if (w.format && w.format !== "teaching-unit") throw new Error("Unbekanntes Format.");
  if (!Array.isArray(w.lanes) || !w.lanes.length || w.lanes.length > 20) throw new Error("Keine gültigen Phasen.");
  let blocks = 0;
  for (const l of w.lanes) {
    if (!l || !Array.isArray(l.items)) throw new Error("Phase ohne Bausteine.");
    for (const i of l.items) {
      if (!i || typeof i.id !== "string" || !/^[A-Za-z0-9._-]{1,20}$/.test(i.id)) throw new Error("Ungültiger Baustein.");
      blocks++;
    }
  }
  if (!blocks) throw new Error("Workshop ohne Bausteine.");
  const c = w.community || {};
  const title = text(c.title, 120) || text(w.title, 120);
  if (title.length < 3) throw new Error("Titel fehlt.");
  const description = text(c.description, 1500);
  if (description.length < 20) throw new Error("Beschreibung fehlt oder ist zu kurz.");
  return { ...w, format: "teaching-unit", version: w.version || "1.0", title,
    community: { title, description, author: text(c.author, 80), license: "CC BY 4.0", submitted: text(c.submitted, 10),
      approved: text(c.approved, 10), issue: Number.isInteger(c.issue) ? c.issue : null } };
}

function fromIssue(issue) {
  const body = issue.body || "";
  const at = body.indexOf(MARKER);
  if (at < 0) fail("Kein Workshop-Block im Issue gefunden.");
  const m = body.slice(at).match(/```json\s*\n([\s\S]*?)\n```/);
  if (!m) fail("Kein JSON-Block nach der Markierung.");
  if (m[1].length > MAX) fail("JSON zu groß.");
  let w;
  try { w = JSON.parse(m[1]); } catch (e) { fail("JSON ist ungültig: " + e.message); }
  try { w = check(w); } catch (e) { fail(e.message); }
  w.community.issue = issue.number;
  w.community.approved = new Date().toISOString().slice(0, 10);
  mkdirSync(DIR, { recursive: true });
  // One file per issue: approving again (after edits) replaces the earlier file
  const file = `${issue.number}-${slug(w.title)}.json`;
  for (const f of readdirSync(DIR)) if (f.startsWith(`${issue.number}-`) && f !== file) unlinkSync(join(DIR, f));
  writeFileSync(join(DIR, file), JSON.stringify(w, null, 1) + "\n");
  return file;
}

function gallery() {
  const items = [];
  for (const f of existsSync(DIR) ? readdirSync(DIR).filter((n) => n.endsWith(".json")).sort() : []) {
    const raw = readFileSync(join(DIR, f), "utf-8");
    let w;
    try { w = check(JSON.parse(raw)); } catch (e) { console.warn(`Übersprungen: ${f}: ${e.message}`); continue; }
    const its = w.lanes.flatMap((l) => l.items);
    items.push({
      file: `workshops/${f}`, title: w.community.title, description: w.community.description, author: w.community.author,
      license: w.community.license, approved: w.community.approved || "", issue: w.community.issue || null,
      minutes: its.reduce((a, i) => a + (Number(i.min) || 0), 0), blocks: its.length,
      stories: [...new Set(its.map((i) => i.id))], phases: w.lanes.map((l) => text(l.name, 80)),
      audience: text((w.plan && !Array.isArray(w.plan) && w.plan.ziel) || "", 300),
    });
  }
  items.sort((a, b) => (b.approved || "").localeCompare(a.approved || "") || (b.issue || 0) - (a.issue || 0));
  writeFileSync(join(ROOT, "gallery.json"), JSON.stringify({ format: "community-gallery", version: "1.0", updated: new Date().toISOString().slice(0, 10), workshops: items }, null, 1) + "\n");
  return items.length;
}

const eventPath = process.argv[2] || process.env.GITHUB_EVENT_PATH;
const event = eventPath && existsSync(eventPath) ? JSON.parse(readFileSync(eventPath, "utf-8")) : {};
let file = "";
if (event.issue && event.label && event.label.name === "freigegeben") {
  if (event.issue.pull_request) fail("Das ist ein Pull Request, kein Workshop.");
  file = fromIssue(event.issue);
}
const n = gallery();
out("file", file ? `workshops/${file}` : "");
out("message", file ? `Publish workshop #${event.issue.number}` : "Rebuild gallery");
console.log(`gallery.json: ${n} workshops`);
