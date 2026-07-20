# TTHM Chat Agent — Technical Development Spec

**Client:** TTHM (Telephone Town Hall Meeting) — tthm.com **Stakeholders:** Ian Cerveny (Operations Director, review/approval), Allison (content review) **Developer:** Jason Ackerman **Repo slug:** `tthmagent` **Plugin slug:** `tthm-agent`

---

## 1\. What this is

A WordPress plugin that delivers two interfaces over one shared knowledge base:

1. **Public chat widget** — front-end of tthm.com. Engages inbound prospects, answers questions accurately from TTHM's approved content, qualifies against explicit triggers, captures contact info, hands off to sales by email.  
2. **Internal sales reference tool** — WP admin page. Sales/marketing reps query the same corpus. Different system prompt: answers a rep's question directly and completely, or drafts a suggested response to a prospect question the rep pastes in.

Same knowledge base, two system prompts, two interfaces. That's the whole architectural idea.

**API account:** TTHM owns it. Their key, their billing, their console.anthropic.com account. The plugin stores the key encrypted in WP options and proxies all calls server-side. The key is never exposed to the browser.

**No CRM.** Leads go out by email and land in a custom DB table with a lightweight admin inbox.

**No RAG / vector DB.** The knowledge base is small enough to fit in a system prompt assembled at runtime. If it outgrows that (roughly 50+ documents or \~100k tokens), retrofit retrieval later. Don't pre-build it.

---

## 2\. Environment

| Item | Value |
| :---- | :---- |
| Site | tthm.com — WordPress, fully custom Gutenberg block theme |
| Host | DigitalOcean VPS, managed via SpinupWP |
| Existing plugins | Yoast SEO, Hummingbird |
| PHP | Confirm current version on the SpinupWP site page; needs 8.1+ |
| WP | Confirm 6.4+ for the block editor APIs in use |
| Model | `claude-sonnet-4-6` |
| API | `https://api.anthropic.com/v1/messages` |

**Staging first.** Build against a staging site, not tthm.com. Create `stage.tthm.com` (or similar) in SpinupWP as a WordPress site. All seven build sessions target staging. Production deploy is a separate, deliberate step after QA sign-off.

---

## 3\. Deployment & development workflow

This follows the standard push-to-deploy setup (GitHub Actions → SSH → `git pull` on the SpinupWP server). The full reference doc is attached separately; what follows is the filled-in version for this project.

### Filled values

| Placeholder | Value |
| :---- | :---- |
| `GH_USER` | `jasonmonster` |
| `REPO` | `tthm-agent` |
| `SLUG` | `tthmagent` |
| `DOMAIN` | `stage.tthm.com` |
| `SERVER_IP` | *(from SpinupWP site page)* |
| `SITE_USER` | *(from SpinupWP site page)* |
| `DEPLOY_PATH` | `/sites/stage.tthm.com/files/wp-content/plugins/tthm-agent` |

### One-time setup (Session 0\)

1. **SpinupWP** — create `stage.tthm.com` as a WordPress site. Let SpinupWP create the DB. Record server IP and site system user. Enable HTTPS once DNS resolves. Set PHP to a currently-supported release. **Do not use SpinupWP's built-in Git deployment** — it has pulled into site root and clobbered core files before.  
2. **GitHub** — create `jasonmonster/tthm-agent`, private, empty (no README/license).  
3. **Local** — first commit and push:

```
git init && git branch -M main
git remote add origin git@github.com:jasonmonster/tthm-agent.git
git add -A && git commit -m "Initial commit"
git push -u origin main
```

   The first workflow run fails on the SSH step. Expected.

   

4. **Server — deploy key \+ alias \+ clone** (SSH in as the site user):

```
ssh-keygen -t ed25519 -f ~/.ssh/tthmagent_deploy -N "" -C "tthmagent deploy"
cat ~/.ssh/tthmagent_deploy.pub
# add on GitHub: repo -> Settings -> Deploy keys -> Add (no write access)

cat >> ~/.ssh/config <<'EOF'

Host github.com-tthmagent
  HostName github.com
  User git
  IdentityFile ~/.ssh/tthmagent_deploy
  IdentitiesOnly yes
  StrictHostKeyChecking accept-new
EOF
chmod 600 ~/.ssh/config

cd /sites/stage.tthm.com/files/wp-content/plugins
git clone git@github.com-tthmagent:jasonmonster/tthm-agent.git tthm-agent
```

5. **Server — action key:**

```
ssh-keygen -t ed25519 -f ~/.ssh/tthmagent_action -N "" -C "tthmagent gh-action"
cat ~/.ssh/tthmagent_action.pub >> ~/.ssh/authorized_keys
chmod 600 ~/.ssh/authorized_keys
cat ~/.ssh/tthmagent_action   # private key -> GitHub secret
```

6. **GitHub secrets** — `SSH_HOST` (server IP), `SSH_USER` (site user), `SSH_PRIVATE_KEY` (full contents of `tthmagent_action`, including BEGIN/END lines).  
7. **Workflow** — commit `.github/workflows/deploy.yml`:

```
name: Deploy

on:
  push:
    branches: [ main ]

jobs:
  deploy:
    runs-on: ubuntu-latest
    steps:
      - name: Deploy via SSH
        uses: appleboy/ssh-action@v1.0.3
        with:
          host: ${{ secrets.SSH_HOST }}
          username: ${{ secrets.SSH_USER }}
          key: ${{ secrets.SSH_PRIVATE_KEY }}
          script: |
            cd /sites/stage.tthm.com/files/wp-content/plugins/tthm-agent
            git pull origin main
```


8. **Activate** the plugin in WP admin on staging.

Push to `main` from then on. The `deploy` zsh function handles commit \+ push.

### Production deploy

Repeat steps 4–7 against the production site with its own deploy key (GitHub rejects key reuse across repos, but this is the same repo on a second server — generate a fresh key anyway and add it as a second deploy key). Deploy path becomes `/sites/tthm.com/files/wp-content/plugins/tthm-agent`. Either point the same `main` branch at both servers via a second workflow step, or cut a `production` branch and add a second workflow triggered on it. **Recommend the branch split** so staging pushes don't fire at production.

### Repo hygiene

`.gitignore` must exclude:

```
node_modules/
vendor/
.env
*.log
.DS_Store
```

No build step on the server. Whatever's committed is what runs. If the widget JS ever needs bundling, build locally and commit the output.

---

## 4\. Architecture

```
tthm-agent/
├── tthm-agent.php                  # bootstrap, constants, activation/deactivation hooks
├── uninstall.php                   # drop tables + options on uninstall
├── includes/
│   ├── class-tthm-agent.php        # main plugin class, hook registration
│   ├── class-activator.php         # dbDelta table creation, default options
│   ├── class-crypto.php            # API key encrypt/decrypt
│   ├── class-kb.php                # knowledge base CPT registration + retrieval
│   ├── class-prompt-builder.php    # assembles system prompts from KB at runtime
│   ├── class-anthropic-client.php  # API wrapper (wp_remote_post)
│   ├── class-rest-api.php          # REST route registration + handlers
│   ├── class-conversation.php      # conversation persistence + retrieval
│   ├── class-lead.php              # lead record, qualification, email handoff
│   └── class-rate-limiter.php      # transient-based throttling
├── admin/
│   ├── class-admin.php             # menu registration, asset enqueue
│   ├── views/
│   │   ├── settings.php            # API key, model, widget config
│   │   ├── prompts.php             # system prompt editors (public + internal)
│   │   ├── leads.php               # lead inbox table
│   │   ├── conversations.php       # conversation log viewer
│   │   └── sales-tool.php          # internal reference tool interface
│   ├── css/admin.css
│   └── js/
│       ├── admin.js
│       └── sales-tool.js
├── public/
│   ├── class-public.php            # widget injection, asset enqueue
│   ├── css/widget.css
│   └── js/widget.js
└── .github/workflows/deploy.yml
```

**Request flow (public widget):**

```
Browser widget
  → POST /wp-json/tthm-agent/v1/chat  (nonce + session token)
    → rate limiter check
    → load conversation history from DB
    → prompt builder assembles system prompt from KB
    → Anthropic client → api.anthropic.com
    → parse response, check for qualification signal
    → persist message pair to DB
    → if qualified: create lead record + fire email
  → JSON response to widget
```

The plugin never does AI work itself. It manages config, assembles context, proxies, persists, and notifies.

---

## 5\. Data model

### Custom post type: `tthm_kb`

Knowledge base entries. Registered non-public, `show_ui` true, admin-only.

- `post_title` — entry name (e.g. "Telephone Town Hall — Core Service")  
- `post_content` — the content body  
- Taxonomy `tthm_kb_category` — hierarchical. Terms: `service`, `vertical`, `objection`, `faq`, `company`, `qualification`, `boundary`  
- Meta `_tthm_kb_order` (int) — sort order within category  
- Meta `_tthm_kb_scope` (enum: `both` | `public` | `internal`) — some content is internal-only (competitive positioning, objection handling) and must never reach the public widget  
- Meta `_tthm_kb_approved` (bool) — Ian/Allison sign-off flag. Unapproved entries are excluded from assembled prompts by default.

Using a CPT rather than options means Ian's team edits content in a familiar editor without touching code, and revisions come free.

### Table: `{prefix}tthm_conversations`

| Column | Type | Notes |
| :---- | :---- | :---- |
| `id` | BIGINT UNSIGNED AUTO\_INCREMENT | PK |
| `session_token` | CHAR(64) | indexed, unique |
| `interface` | VARCHAR(20) | `public` | `internal` |
| `user_id` | BIGINT UNSIGNED NULL | set for internal tool |
| `ip_hash` | CHAR(64) | hashed, not raw IP |
| `started_at` | DATETIME |  |
| `last_activity` | DATETIME | indexed |
| `message_count` | INT |  |
| `qualified` | TINYINT(1) | indexed |
| `lead_id` | BIGINT UNSIGNED NULL | FK to leads |

### Table: `{prefix}tthm_messages`

| Column | Type | Notes |
| :---- | :---- | :---- |
| `id` | BIGINT UNSIGNED AUTO\_INCREMENT | PK |
| `conversation_id` | BIGINT UNSIGNED | indexed, FK |
| `role` | VARCHAR(10) | `user` | `assistant` |
| `content` | LONGTEXT |  |
| `input_tokens` | INT NULL | from API response |
| `output_tokens` | INT NULL | from API response |
| `created_at` | DATETIME | indexed |

Token columns let you show real cost in admin rather than guessing.

### Table: `{prefix}tthm_leads`

| Column | Type | Notes |
| :---- | :---- | :---- |
| `id` | BIGINT UNSIGNED AUTO\_INCREMENT | PK |
| `conversation_id` | BIGINT UNSIGNED | indexed |
| `name` | VARCHAR(200) NULL |  |
| `email` | VARCHAR(200) | indexed |
| `phone` | VARCHAR(50) NULL |  |
| `organization` | VARCHAR(200) NULL |  |
| `vertical` | VARCHAR(100) NULL | matched against known verticals |
| `trigger_type` | VARCHAR(50) | which explicit trigger fired |
| `summary` | TEXT | model-generated conversation summary |
| `status` | VARCHAR(20) | `new` | `contacted` | `closed` — default `new` |
| `notified_at` | DATETIME NULL | null \= email failed/pending |
| `created_at` | DATETIME | indexed |

All tables via `dbDelta()` in the activator, with a `tthm_agent_db_version` option for future migrations.

---

## 6\. Knowledge base content plan

This is the critical path. Everything else is plumbing. Content must be sourced from real tthm.com material and approved by Ian/Allison before the agent quotes it.

Entries to produce, by category:

**`company`**

- What TTHM is, founded/operating since 2010, distributed US-based team  
- The fully-staffed model — every event produced by TTHM's own team, not self-serve software  
- HQ: 958 Coneflower Drive, Golden, CO 80401\. Phone 303.813.0800

**`service`** (one entry each)

- Teletownhalls  
- Branded MMS Text Alerts (P2P)  
- Gabby Graphic Texts  
- Direct to Voicemail  
- Voice Broadcasts  
- Public Relations Tools  
- Print & Mailing Services  
- Event add-ons: Data Collection, Language Simulcasting, Mobile Direct Dialing, PatchThroughs, Web Registration, Web Simulcast, Webinar Integration

>   
> Voice Broadcasts, Public Relations Tools, and Print & Mailing Services are thin on the public site — one-liners only. These need real descriptions written and approved before the agent can speak about them credibly. Same gap the crawled-not-indexed finding surfaced in the AI optimization work. Worth expanding on-site regardless.

**`vertical`** (one entry each)

- Campaigns & Legislators, Emergency Management, Health Care & Retirees, Labor Unions, Municipalities, School Districts, Transit Authorities, Utility Cooperatives, Advocacy Organizations  
- Each should carry a named outcome where one exists: Rochester NY (municipality), AFSCME DC 37 (labor), PRECorp (utility co-op), Every Texan (advocacy)

**`faq`**

- Event size range (1,000–350,000 dials; recommend under 75,000 for manageable live Q\&A)  
- Pricing model — per successful connection, not flat rate per dial  
- 10DLC compliance and carrier trust  
- Safe Harbor privacy policy / Do Not Contact handling  
- Language support (Spanish standard; Korean and Vietnamese available)  
- Zoom / web integration  
- Post-event deliverables — recording, participation stats, questions, opt-ins, voicemails

**`objection`** — scope `internal` only

- Competitive positioning, price objections, "we can do this ourselves" responses. Written with the sales team, not sourced from the public site.

**`qualification`** — scope `internal`

- Definition of each explicit trigger, what a good-fit prospect looks like, what to escalate immediately.

**`boundary`** — scope `both`

- Explicit list of what TTHM does **not** do and what the agent must never claim. Anything about pricing specifics, contract terms, guaranteed outcomes, or capabilities not in the approved corpus → defer to a human.

**Review gate:** No entry gets `_tthm_kb_approved` until Ian or Allison signs off. Package the full corpus for one combined review rather than dripping asks at them.

---

## 7\. Qualification triggers

Lock these with Ian and whoever owns sales **before writing agent logic**. The system prompt language flows directly from this list. Proposed set — explicit only, no fuzzy "expressed interest":

| Trigger | Fires when |
| :---- | :---- |
| `demo_request` | Prospect explicitly asks for a demo, call, or to speak with someone |
| `contact_provided` | Prospect volunteers name \+ email (or email \+ org) |
| `pricing_request` | Prospect asks for a quote or specific pricing |
| `rfp_signal` | Prospect mentions an RFP, procurement process, or budget cycle |

Detection: the model returns a structured signal alongside its prose. Instruct it to emit a JSON block on a dedicated line when a trigger fires:

```
[[TTHM_QUALIFY]]{"trigger":"demo_request","name":"...","email":"...","organization":"...","vertical":"..."}[[/TTHM_QUALIFY]]
```

The plugin strips this marker from the text shown to the user, parses it, creates the lead record, and fires the email. Fields may be null; `trigger` is required. Parse defensively — if JSON parsing fails, log it and still flag the conversation for review rather than silently dropping a lead.

---

## 8\. System prompts

Two prompts, both assembled at runtime by `class-prompt-builder.php` from approved KB entries. Both editable in admin (the framing/persona text; the KB content injects automatically).

### Public agent

Persona: knowledgeable, direct, helpful. Not a salesperson. Answers accurately from the corpus, admits what it doesn't know, moves toward a human handoff when the prospect signals real interest.

Assembly:

```
[persona + behavior rules from admin]
[boundary entries — what never to claim]
[company entries]
[service entries where scope in (both, public)]
[vertical entries]
[faq entries]
[qualification trigger instructions + JSON marker format]
```

Hard rules to bake in:

- Never invent pricing, timelines, or capabilities. If it's not in the corpus, say so and offer to connect them with the team.  
- Never claim a capability, client, or outcome not present in the approved entries.  
- Don't oversell. TTHM's differentiator is that it's a staffed, produced service — say that plainly.  
- Keep responses short. This is a chat widget, not an essay.

### Internal sales tool

Persona: a reference desk for the sales team. Complete, specific, cites which KB entry an answer came from so a rep can verify.

Assembly: same as above, plus `objection` and `qualification` entries, minus the JSON trigger instructions (no lead capture from internal use).

Two modes in the UI:

- **Ask** — rep asks a question, gets an answer.  
- **Draft a reply** — rep pastes a prospect's question, gets a suggested response they can edit and send.

---

## 9\. REST API

Namespace: `tthm-agent/v1`

| Route | Method | Auth | Purpose |
| :---- | :---- | :---- | :---- |
| `/chat` | POST | nonce \+ session token | Public widget message |
| `/session` | POST | nonce | Issue a new session token |
| `/internal/query` | POST | `current_user_can('edit_posts')` \+ nonce | Internal tool query |
| `/leads` | GET | `manage_options` | Lead inbox data |
| `/leads/(?P<id>\d+)` | PATCH | `manage_options` | Update lead status |

Every handler: verify nonce, `sanitize_text_field()` / `wp_kses_post()` on input, `$wpdb->prepare()` on every query, capability check before anything else.

**Rate limiting** (`class-rate-limiter.php`, transient-backed):

- 10 messages per session per 5 minutes  
- 30 messages per IP hash per hour  
- 60 conversations per IP hash per day  
- Hard cap on conversation length: 20 message pairs, then the agent politely wraps up and offers a handoff

This protects TTHM's API bill from a bot hammering the endpoint. Non-negotiable before production.

---

## 10\. Anthropic client

`wp_remote_post()` to `https://api.anthropic.com/v1/messages`.

Headers:

```
x-api-key: {decrypted key}
anthropic-version: 2023-06-01
content-type: application/json
```

Body:

```json
{
  "model": "claude-sonnet-4-6",
  "max_tokens": 1024,
  "system": "{assembled system prompt}",
  "messages": [ ...full conversation history... ]
}
```

Handle:

- Non-200 responses — log, return a graceful message to the user ("I'm having trouble connecting right now, please try again or reach us at 303.813.0800"). Never surface a raw API error to a prospect.  
- 429 / overloaded — one retry with backoff, then fail gracefully.  
- Timeout — set `timeout` to 30s in `wp_remote_post` args; WP defaults to 5s and will cut off valid responses.  
- Record `usage.input_tokens` / `usage.output_tokens` from the response into the messages table.

**API key storage** (`class-crypto.php`): encrypt with `openssl_encrypt` using AES-256-CBC, keyed off `AUTH_KEY`/`SECURE_AUTH_KEY` from `wp-config.php`. Store the ciphertext in the `tthm_agent_api_key` option. Decrypt only at call time, never echo it, never send it to the front-end. The admin settings field shows a masked placeholder once a key is saved, not the key itself.

---

## 11\. Lead handoff

On qualification:

1. Insert the lead record.  
2. Generate a summary — a second, cheap API call asking the model to summarize the conversation in 2–3 sentences: what they asked about, what vertical they're in, what they want next. Store in `leads.summary`.  
3. Send email via `wp_mail()` to the recipient list from settings (Ian designates; support multiple addresses). Subject: `New TTHM lead — {organization or name}`. Body: contact fields, trigger type, summary, full transcript, link to the admin lead record.  
4. Stamp `notified_at`. If `wp_mail` returns false, leave it null and surface an unnotified count in the admin inbox so nothing goes silently missing.

**Deliverability note:** tthm.com's SPF/DKIM/DMARC work from the Smartlead engagement matters here. These are transactional notifications to internal addresses, so risk is low, but if `wp_mail` proves unreliable on the SpinupWP box, route through the existing Mailgun relay rather than fighting PHP mail.

**Admin lead inbox:** `WP_List_Table` — columns for date, name, org, vertical, trigger, status, and a link to the full conversation. Filter by status. Bulk status update. CSV export (they'll want it eventually, and it's cheap to add now).

---

## 12\. Public widget

Vanilla JS. No React, no build step. It's a chat bubble; it doesn't need a framework, and a build step complicates the deploy.

- Launcher bubble, bottom-right, configurable position/color in settings  
- Panel: header with TTHM branding, scrollable message list, input, send button  
- Session token in `sessionStorage` — conversation persists across page navigation, resets on tab close  
- Typing indicator while awaiting the API  
- Mobile: full-screen panel below 640px  
- Accessibility: real focus management, `aria-live` on the message list, keyboard-operable throughout, escape closes  
- Enqueue only where enabled (settings: all pages, or a page allowlist)  
- CSS scoped under a `.tthm-agent-` prefix — the theme is fully custom, so no assumptions about resets or inherited styles

Styling should match the existing block theme. Pull the palette from the live site rather than inventing one.

---

## 13\. Build sessions

Each session is scoped to end at a working, committable state.

### Session 0 — Environment

Staging site in SpinupWP. GitHub repo. Both keypairs, three secrets, one-time clone, `deploy.yml`. Plugin bootstrap file that activates cleanly and does nothing else. Verify a push goes green and lands on the server. **Done when:** `deploy` from local updates the plugin file on staging.

### Session 1 — Foundation

Activator with all three tables via `dbDelta`. `tthm_kb` CPT \+ taxonomy \+ meta fields. Crypto class. Settings page: API key field (encrypted save, masked display), model selector, notification recipients, widget enable/position. `uninstall.php`. **Done when:** tables exist, KB entries can be created in admin, a key saves encrypted and decrypts back correctly.

### Session 2 — Knowledge base content

Write every entry from section 6\. Source from tthm.com; flag anything unsourced rather than inventing it. Set scope and order on each. Package the corpus for Ian/Allison review — one combined ask, not a drip. **Done when:** full corpus is in staging, unapproved, and sent for review. *(This session gates on their turnaround. Sessions 3–4 can proceed in parallel while waiting.)*

### Session 3 — AI integration

Prompt builder (assembly from approved KB, scope filtering). Anthropic client with error handling, retry, timeout, token capture. Rate limiter. REST routes `/session` and `/chat`. Conversation and message persistence. No UI yet — test via a REST client. **Done when:** a POST to `/chat` returns a grounded answer and persists correctly.

### Session 4 — Qualification \+ lead handoff

JSON marker parsing and stripping. Lead record creation. Summary generation call. `wp_mail` notification with fallback handling. Lead inbox `WP_List_Table` with filters, status updates, CSV export. Conversation log viewer. **Done when:** a qualifying conversation produces a lead row, an email, and an inbox entry.

### Session 5 — Public widget

Vanilla JS widget, CSS matched to the block theme, session handling, typing indicator, mobile layout, accessibility pass. Conditional enqueue. **Done when:** the widget works end-to-end on staging on desktop and mobile.

### Session 6 — Internal sales tool

Admin page with Ask and Draft-a-reply modes. Internal prompt assembly including `objection` and `qualification` entries. `/internal/query` route with capability check. Source attribution in responses. **Done when:** a rep-role user can query it and get a cited answer.

### Session 7 — QA, hardening, production

Prompt tuning against real questions from the sales team. Rate limit verification. Nonce/capability audit on every route. Confirm the key never reaches the browser. Cost check against real token data. Production deploy key \+ secrets \+ clone \+ branch split. Launch. 30-day monitoring pass. **Done when:** live on tthm.com with a usage alert configured on TTHM's Anthropic account.

---

## 14\. Open items before Session 3

1. **Qualification triggers signed off** by Ian and the sales owner. Section 7 is a proposal, not a decision.  
2. **Notification recipients** — who gets lead emails.  
3. **Thin service descriptions** — Voice Broadcasts, PR Tools, Print & Mailing need real copy from Ian.  
4. **Internal tool access** — which WP roles. `edit_posts` is the proposed floor; confirm the sales team has accounts at all, or whether roles need creating.  
5. **API account** — TTHM creates it at console.anthropic.com, loads $25–50 in credits, sets a $20/month usage alert, generates a key for staging (separate key for production).  
6. **Staging domain** — confirm with Ian before creating DNS.

---

## 15\. Cost

**API (TTHM pays):** roughly $0.05–0.12 per conversation at \~30–100 conversations/month. Call it $5–12/month to start. Internal tool adds marginally. Under $100/month even at 10x volume. Load $25–50, alert at $20.

**Nothing else recurring.** No subscription, no per-seat cost, no vendor. Worth stating plainly to Ian — the operational cost after launch is close to nothing.  
