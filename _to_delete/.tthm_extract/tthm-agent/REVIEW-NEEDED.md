# TTHM Agent — Review Needed Before Go-Live

This build is a complete first pass of the plugin (spec sessions 1–6). The code is production-shaped and self-tested, but several things are deliberately placeholder or unverified and need your input, Ian's, or Allison's before this goes anywhere near tthm.com. Nothing here blocks testing on staging — it blocks *launch*.

## 1. Knowledge base content is all placeholder

On activation the plugin seeds the full category structure from spec section 6 as **unapproved placeholder entries**, each flagged `[PLACEHOLDER — NEEDS REAL, APPROVED CONTENT]`. They exist so the plumbing works end to end. The agent will not quote any of them until they are marked **Approved** (they're excluded from prompts while unapproved).

What needs to happen, per entry, under **TTHM Knowledge** in wp-admin:

- Replace the placeholder body with real copy sourced from tthm.com.
- Confirm scope (`both` / `public` / `internal`) is right. Objection and qualification entries are seeded `internal` and must stay that way.
- Check the box **Approved for use** once Ian or Allison signs off.

Entries that need net-new copy written (thin or absent on the public site, per the spec): **Voice Broadcasts, Public Relations Tools, Print & Mailing Services**, and one clear description per **event add-on**.

Named client outcomes to fold in once approved: Rochester NY (municipality), AFSCME DC 37 (labor), PRECorp (utility co-op), Every Texan (advocacy).

Facts pulled from the spec that are pre-filled but still need verification: HQ address (958 Coneflower Drive, Golden, CO 80401), phone (303.813.0800), event size range (1,000–350,000 dials; recommend <75,000), pricing model (per successful connection), languages (Spanish standard; Korean & Vietnamese available), post-event deliverables.

## 2. System prompt persona text is placeholder framing

**TTHM Agent → System Prompts** has two editable persona blocks (public + internal). They ship with reasonable default framing, but I did not write these to a finished standard — review both with Ian before launch. The KB content and qualification/marker instructions are appended automatically; you only edit the persona/behavior framing.

## 3. Model identifier

Default is `claude-sonnet-4-6` (from the spec). Confirm the exact model string against TTHM's account at console.anthropic.com and set it under **Settings → Model**. If it's wrong, every call fails gracefully with the "trouble connecting" message.

## 4. Decisions still open from spec section 14

- **Qualification triggers** (section 7) need sign-off from Ian and the sales owner. They're implemented as proposed (`demo_request`, `contact_provided`, `pricing_request`, `rfp_signal`); changing them means editing `TTHM_Agent_Prompt_Builder::triggers()`.
- **Notification recipients** — set the lead-email addresses under **Settings → Notification recipients**. Defaults to the site admin email.
- **Internal tool access** — the minimum capability defaults to `edit_posts`. Confirm the sales team has WP accounts and set the right capability under **Settings → Internal tool**.
- **API account** — TTHM creates the key at console.anthropic.com, loads credits, sets a usage alert, and gives you a staging key. Paste it under **Settings → Anthropic API key** (stored encrypted).

## 5. Things I intentionally did NOT touch (you said repo setup is done)

- No `.github/workflows/deploy.yml` was created — deployment/CI is the Session 0 work you said is handled. If the workflow isn't actually in the repo yet, say so and I'll add it.
- I added a standard `.gitignore` (node_modules, vendor, .env, *.log, .DS_Store) since none was present and it's harmless. Remove it if you already track one elsewhere.

## 6. Testing gates skipped this pass (per your instructions)

Every "Done when" gate that requires a live key, a running server, or Ian's content turnaround was assumed to pass. Nothing was exercised against the real Anthropic API. The two most logic-heavy, WP-independent pieces (API-key crypto round-trip and qualification-marker parsing) were unit-tested in isolation and pass 24/24. Everything else needs a real staging run.

## 7. Behavior worth knowing before you test

- The API key is encrypted with your wp-config auth salts. **If those salts are rotated, the stored key can no longer be decrypted** — you'll need to re-enter it. The settings screen warns if the salts look like defaults.
- KB editing is currently available to any user with `edit_posts` (Contributor and up). If you want it restricted to Editors/Admins, say so and I'll switch the CPT to custom capabilities.
- The widget only renders on the front-end once (a) it's enabled in Settings and (b) an API key is stored.
