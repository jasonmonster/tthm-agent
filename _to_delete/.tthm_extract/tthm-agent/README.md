# TTHM Agent

A WordPress plugin that runs two chat interfaces over one shared, approved knowledge base:

1. **Public chat widget** on the front-end of tthm.com. It answers prospect questions from TTHM's approved content, qualifies against four explicit triggers, captures contact info, and hands off to sales by email.
2. **Internal sales reference tool** in wp-admin. Reps query the same corpus with a different system prompt: it answers their question directly, or drafts a reply to a prospect question they paste in.

Same knowledge base, two system prompts, two interfaces. Every Anthropic API call is proxied server-side; the API key is encrypted at rest and never reaches the browser. No CRM, no vector database — the corpus is small enough to assemble into a system prompt at runtime.

## Requirements

- WordPress 6.4+
- PHP 8.1+
- An Anthropic API key (TTHM's own account and billing)

## How it fits together

The plugin never does AI work itself. It manages configuration, assembles context from the knowledge base, proxies requests to the Anthropic Messages API, persists conversations, and notifies sales when a lead qualifies.

```
Browser widget
  → POST /wp-json/tthm-agent/v1/chat  (REST nonce + session token)
    → rate limiter
    → load conversation history
    → prompt builder assembles the system prompt from approved KB entries
    → Anthropic client → api.anthropic.com
    → strip + parse the qualification marker
    → persist the message pair
    → if qualified: create lead, summarize, email sales
  → JSON reply back to the widget
```

### File layout

```
tthm-agent/
├── tthm-agent.php              bootstrap, constants, activation hooks
├── uninstall.php               drops tables + options + KB on delete
├── includes/
│   ├── class-tthm-agent.php    loader + hook registration
│   ├── class-settings.php      option keys, defaults, typed getters
│   ├── class-activator.php     dbDelta tables, seed options, upgrades
│   ├── class-crypto.php        AES-256-CBC key encrypt/decrypt
│   ├── class-kb.php            tthm_kb CPT, taxonomy, meta, retrieval
│   ├── class-kb-seeder.php     one-time placeholder content seeder
│   ├── class-prompt-builder.php assembles system prompts from KB
│   ├── class-anthropic-client.php  API wrapper (retry, timeout, tokens)
│   ├── class-rate-limiter.php  transient-backed throttling
│   ├── class-conversation.php  conversation + message persistence
│   ├── class-lead.php          marker parsing, lead records, email handoff
│   └── class-rest-api.php      route registration + handlers
├── admin/
│   ├── class-admin.php         menus, settings saves, enqueue
│   ├── class-leads-list-table.php  lead inbox (WP_List_Table)
│   ├── views/                  settings, prompts, leads, conversations, sales-tool
│   ├── css/admin.css
│   └── js/{admin.js,sales-tool.js}
└── public/
    ├── class-public.php        conditional enqueue + widget root
    ├── css/widget.css
    └── js/widget.js            vanilla-JS chat widget
```

## Data model

Three custom tables, created via `dbDelta()` with a `tthm_agent_db_version` option for future migrations:

- `{prefix}tthm_conversations` — one row per chat session (public or internal), with session token, hashed IP, activity timestamps, qualified flag, and lead link.
- `{prefix}tthm_messages` — every user/assistant turn, with per-message input/output token counts so admin shows real cost.
- `{prefix}tthm_leads` — qualified leads with contact fields, trigger type, model-generated summary, status, and notification timestamp.

The knowledge base is a non-public custom post type, `tthm_kb`, with a hierarchical `tthm_kb_category` taxonomy (`company`, `service`, `vertical`, `faq`, `objection`, `qualification`, `boundary`) and three meta fields: sort order, scope (`both` / `public` / `internal`), and an approved flag. Only approved entries are injected into prompts; internal-scoped entries never reach the public widget.

## Admin guide

Everything lives under two top-level menus.

**TTHM Knowledge** is where Ian's team writes and approves content. Each entry has a scope and an "Approved for use" checkbox. Nothing reaches the agent until it's approved.

**TTHM Agent** has five pages:

- **Sales Tool** — the internal reference desk. Ask a question, or switch to "Draft a reply" and paste a prospect's question to get a suggested response. Available to any user meeting the configured minimum capability.
- **Leads** — the inbox. Filter by status, change status in bulk, open a lead to see its full transcript and summary, and export everything to CSV. A badge flags any lead whose notification email failed.
- **Conversations** — a read-only log of every chat, public and internal, with token counts.
- **System Prompts** — the editable persona/behavior framing for each interface. KB content and qualification instructions are appended automatically.
- **Settings** — API key (stored encrypted), model, max tokens, lead-notification recipients, widget enable/position/color/placement, and the internal-tool capability.

## Configuration

1. Under **Settings**, paste the Anthropic API key. It's encrypted immediately; the field only ever shows a masked placeholder afterward.
2. Confirm the **model** string against the Anthropic console. Default is `claude-sonnet-4-6`.
3. Set **notification recipients** for lead emails.
4. Write and **approve** the real KB entries (see `REVIEW-NEEDED.md`).
5. Enable the widget and pick where it shows (all pages, an allowlist, or a denylist of page IDs).

## Security

- API key encrypted with AES-256-CBC, keyed off the site's `AUTH_KEY`/`AUTH_SALT`/`SECURE_AUTH_KEY`. Decrypted only at call time, never sent to the browser. Rotating those salts invalidates the stored key — you'd re-enter it.
- Every REST route is permission-gated; state-changing routes verify a nonce. Admin form posts use `check_admin_referer`.
- All input is sanitized; all database access with user input uses `$wpdb->prepare()`; all output is escaped.
- Rate limiting protects the API bill: 10 messages/session/5 min, 30 messages/IP/hour, 60 conversations/IP/day, and a hard cap of 20 message pairs per conversation before the agent wraps up and offers a handoff. IPs are hashed, never stored raw.

## Qualification

The model emits a machine-readable marker on its own line when a trigger fires:

```
[[TTHM_QUALIFY]]{"trigger":"demo_request","name":null,"email":null,"phone":null,"organization":null,"vertical":null}[[/TTHM_QUALIFY]]
```

The plugin strips it from the visible reply, parses it defensively, creates the lead, generates a short summary with a second cheap API call, and emails sales. A marker that's present but unparseable still creates a lead flagged for manual review rather than dropping it silently.

## Extending

A few filters are exposed: `tthm_agent_system_prompt` (final assembled prompt), `tthm_agent_rate_limits`, `tthm_agent_max_message_pairs`, `tthm_agent_should_display_widget`, and `tthm_agent_lead_email`.

## Deployment

No build step. Whatever's committed is what runs. The widget JS is plain vanilla JS with no bundling. Deployment (GitHub Actions → SSH → `git pull`) is handled outside this plugin per the project's Session 0 setup.
