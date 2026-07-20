=== TTHM Agent ===
Contributors: overtimeagency
Requires at least: 6.4
Tested up to: 6.6
Requires PHP: 8.1
Stable tag: 1.0.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Knowledge-grounded chat agent for TTHM: a public lead-qualifying widget and an internal sales reference tool over one approved knowledge base.

== Description ==

TTHM Agent delivers two interfaces over one shared knowledge base:

* A public front-end chat widget that answers prospect questions from approved TTHM content, qualifies against explicit triggers, and hands off to sales by email.
* An internal sales reference tool in wp-admin that answers a rep's question or drafts a reply to a prospect question.

All Anthropic API calls are proxied server-side. The API key is stored encrypted and never reaches the browser. No CRM and no vector database — the knowledge base is assembled into the system prompt at runtime.

== Installation ==

1. Upload the `tthm-agent` folder to `/wp-content/plugins/`.
2. Activate the plugin. This creates the database tables and seeds placeholder knowledge base content (unapproved).
3. Go to TTHM Agent → Settings and add the Anthropic API key.
4. Write and approve real knowledge base entries under TTHM Knowledge (see REVIEW-NEEDED.md).
5. Enable the widget under Settings.

== Changelog ==

= 1.0.0 =
* First full build: foundation, knowledge base CPT, encrypted key storage, prompt builder, Anthropic client, rate limiting, REST API, conversation persistence, qualification + lead handoff with email and CSV export, public chat widget, and internal sales tool.
