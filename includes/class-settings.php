<?php
/**
 * Central settings registry: option keys, defaults, typed getters.
 *
 * Every other class reads configuration through this class so option key
 * strings live in exactly one place.
 *
 * @package TTHM_Agent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings accessor. Static by design: configuration is global to the site.
 */
class TTHM_Agent_Settings {

	/** Option holding the encrypted API key ciphertext. */
	const OPT_API_KEY = 'tthm_agent_api_key';

	/** Option holding the main settings array. */
	const OPT_SETTINGS = 'tthm_agent_options';

	/** Option holding the public-agent persona / framing text. */
	const OPT_PUBLIC_PERSONA = 'tthm_agent_public_persona';

	/** Option holding the internal-tool persona / framing text. */
	const OPT_INTERNAL_PERSONA = 'tthm_agent_internal_persona';

	/** Option holding the installed database schema version. */
	const OPT_DB_VERSION = 'tthm_agent_db_version';

	/** Option flag: has the placeholder KB corpus been seeded already. */
	const OPT_SEEDED = 'tthm_agent_kb_seeded';

	/** Option holding the unix timestamp the current API key was stored. */
	const OPT_KEY_SET_AT = 'tthm_agent_api_key_set_at';

	/** Option recording that the API returned an authentication error. */
	const OPT_KEY_REJECTED = 'tthm_agent_api_key_rejected';

	/** Days of warning before the key's recorded expiry. */
	const KEY_WARN_DAYS = 7;

	/**
	 * Default values for the main settings array.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults() {
		return array(
			'model'              => TTHM_AGENT_DEFAULT_MODEL,
			'max_tokens'         => 1024,
			'notify_recipients'  => get_option( 'admin_email' ),
			'widget_enabled'     => 0,
			'widget_display'     => 'all', // all | allowlist | denylist.
			'widget_pages'       => array(),
			'widget_position'    => 'bottom-right', // bottom-right | bottom-left.
			'widget_accent'      => '#0b5cad',
			'widget_title'       => 'Chat with TTHM',
			'widget_greeting'    => 'Hi! Ask me anything about TTHM\'s telephone town halls, text alerts, and outreach services.',
			'internal_min_cap'   => 'edit_posts',

			// "Learn more" page directory, one "Label | URL" per line.
			'page_directory'     => self::default_page_directory(),

			// Engagement nudge: offer a handoff after sustained back-and-forth.
			'nudge_enabled'      => 1,
			'nudge_turns'        => 5,

			/*
			 * Budget. Rates are US dollars per million tokens and have to be kept
			 * in step with the configured model, since the plugin cannot know what
			 * a given model id costs. Defaults are Claude Sonnet list pricing at
			 * the time of writing: $3 in, $15 out, cache writes at 1.25x input,
			 * cache reads at 0.1x input.
			 */
			'rate_input'         => 3.00,
			'rate_output'        => 15.00,
			'rate_cache_write'   => 3.75,
			'rate_cache_read'    => 0.30,

			// Dollars. 0 disables the limit entirely.
			'budget_monthly'     => 0,
			'budget_daily'       => 0,
			// Percentages of the monthly budget that trigger a warning email.
			'budget_alerts'      => '50, 80, 100',
			'budget_email'       => get_option( 'admin_email' ),

			// Days an API key is expected to last. 0 means it never expires.
			'key_lifetime_days'  => 30,
		);
	}

	/*
	 * ---------------------------------------------------------------------
	 * API key lifetime
	 * ---------------------------------------------------------------------
	 */

	/**
	 * How long a key is expected to last, in days. 0 means no expiry.
	 *
	 * @return int
	 */
	public static function key_lifetime_days() {
		return max( 0, (int) self::get( 'key_lifetime_days', 30 ) );
	}

	/**
	 * When the current key was stored.
	 *
	 * @return int Unix timestamp, or 0 if unknown.
	 */
	public static function key_set_at() {
		return (int) get_option( self::OPT_KEY_SET_AT, 0 );
	}

	/**
	 * When the current key is expected to expire.
	 *
	 * @return int Unix timestamp, or 0 if there is no key, no recorded start, or no expiry.
	 */
	public static function key_expires_at() {
		$days = self::key_lifetime_days();
		$set  = self::key_set_at();
		if ( $days <= 0 || $set <= 0 ) {
			return 0;
		}
		return $set + ( $days * DAY_IN_SECONDS );
	}

	/**
	 * Whole days until the key expires. Negative once it has passed.
	 *
	 * @return int|null Null when no expiry is being tracked.
	 */
	public static function key_days_remaining() {
		$expires = self::key_expires_at();
		if ( $expires <= 0 ) {
			return null;
		}
		return (int) floor( ( $expires - self::now() ) / DAY_IN_SECONDS );
	}

	/**
	 * Whether the key is past its recorded expiry, or the API has rejected it.
	 *
	 * A rejection counts regardless of the calendar: a key can be revoked early,
	 * and the API's word is worth more than our own bookkeeping.
	 *
	 * @return bool
	 */
	public static function key_expired() {
		if ( self::key_rejected() ) {
			return true;
		}
		$remaining = self::key_days_remaining();
		return ! is_null( $remaining ) && $remaining < 0;
	}

	/**
	 * Whether the key is inside the warning window.
	 *
	 * @return bool
	 */
	public static function key_expiring_soon() {
		$remaining = self::key_days_remaining();
		if ( is_null( $remaining ) || $remaining < 0 ) {
			return false;
		}
		return $remaining <= self::KEY_WARN_DAYS;
	}

	/**
	 * Whether the API has told us the key is bad.
	 *
	 * @return bool
	 */
	public static function key_rejected() {
		return (bool) get_option( self::OPT_KEY_REJECTED, false );
	}

	/**
	 * Current timestamp, filterable so tests can pin it.
	 *
	 * @return int
	 */
	public static function now() {
		/**
		 * Filter the timestamp used for key expiry maths.
		 *
		 * @param int $now Unix timestamp.
		 */
		return (int) apply_filters( 'tthm_agent_now', time() );
	}

	/**
	 * The shipped "learn more" page directory.
	 *
	 * Curated from tthm.com's page sitemap rather than generated, so visitors
	 * land on an evergreen page rather than a campaign lander. Editable in
	 * Settings; this is only the starting point.
	 *
	 * @return string
	 */
	public static function default_page_directory() {
		return <<<'TXT'
Telephone town halls | https://tthm.com/tthm-toolbox/teletownhalls/
Branded MMS text alerts | https://tthm.com/tthm-toolbox/multimedia-mms-text-alerts/
P2P text alerts | https://tthm.com/tthm-toolbox/p2p-text-alerts/
Gabby graphic texts | https://tthm.com/tthm-toolbox/gabby-graphic/
Direct to voicemail | https://tthm.com/tthm-toolbox/direct-to-voicemail/
Voice broadcasts | https://tthm.com/tthm-toolbox/voice-broadcasts/
Print and mailing services | https://tthm.com/tthm-toolbox/print-mailing-services/
Polling and surveys | https://tthm.com/tthm-toolbox/polling-surveys/
Caller ID | https://tthm.com/tthm-toolbox/caller-id/
All services | https://tthm.com/tthm-toolbox/
All event add-ons | https://tthm.com/event-add-ons/
Add-on: data collection | https://tthm.com/event-add-ons/data-collection/
Add-on: language and Spanish simulcast | https://tthm.com/event-add-ons/spanish-simulcast/
Add-on: mobile direct dialing | https://tthm.com/event-add-ons/mobile-direct-dialing/
Add-on: PatchThroughs | https://tthm.com/event-add-ons/patchthroughs/
Add-on: web registration | https://tthm.com/event-add-ons/web-registration/
Add-on: web simulcast | https://tthm.com/event-add-ons/web-simulcast/
Add-on: webinar integration | https://tthm.com/event-add-ons/webinar-integration/
All industries we serve | https://tthm.com/who-we-serve/
Campaigns and legislators | https://tthm.com/who-we-serve/campaigns-legislators/
Emergency management | https://tthm.com/who-we-serve/emergency-management/
Health care and retirees | https://tthm.com/who-we-serve/health-care/
Labor unions | https://tthm.com/who-we-serve/labor-unions/
Municipalities | https://tthm.com/who-we-serve/municipalities/
School districts | https://tthm.com/who-we-serve/school-districts/
Transit authorities | https://tthm.com/who-we-serve/transit-authorities/
Utility cooperatives, associations and co-ops | https://tthm.com/who-we-serve/associations-coops/
Advocacy organizations | https://tthm.com/who-we-serve/advocacy-orgs/
FAQ | https://tthm.com/tthm-faq/
10DLC | https://tthm.com/10dlc/
Compliance | https://tthm.com/compliance/
Safe Harbor privacy policy | https://tthm.com/safe-harbor-privacy/
About TTHM | https://tthm.com/about-tthm/
The TTHM team | https://tthm.com/about-tthm/tthm-super-staff/
Testimonials | https://tthm.com/about-tthm/testimonials/
TTHM in the news | https://tthm.com/about-tthm/tthm-in-the-news/
Contact TTHM | https://tthm.com/contact-us/
TXT;
	}

	/**
	 * The page directory parsed into label and URL pairs.
	 *
	 * Anything without a valid http(s) URL is dropped, so a typo in the textarea
	 * cannot put a broken or invented link in front of a visitor.
	 *
	 * @return array<int,array{label:string,url:string}>
	 */
	public static function page_directory() {
		$raw   = (string) self::get( 'page_directory', '' );
		$out   = array();
		$seen  = array();
		$lines = preg_split( '/\r\n|\r|\n/', $raw );

		foreach ( (array) $lines as $line ) {
			$line = trim( $line );
			if ( '' === $line || 0 === strpos( $line, '#' ) ) {
				continue;
			}

			$parts = explode( '|', $line );
			if ( count( $parts ) < 2 ) {
				continue;
			}

			$url   = trim( array_pop( $parts ) );
			$label = trim( implode( '|', $parts ) );

			if ( '' === $label || ! preg_match( '#^https?://#i', $url ) ) {
				continue;
			}

			$url = esc_url_raw( $url );
			if ( '' === $url || isset( $seen[ $url ] ) ) {
				continue;
			}

			$seen[ $url ] = true;
			$out[]        = array(
				'label' => $label,
				'url'   => $url,
			);
		}

		return $out;
	}

	/**
	 * Whether the engagement nudge is switched on.
	 *
	 * @return bool
	 */
	public static function nudge_enabled() {
		return (bool) self::get( 'nudge_enabled', 1 );
	}

	/**
	 * Completed exchanges before the nudge may fire.
	 *
	 * @return int
	 */
	public static function nudge_turns() {
		$turns = (int) self::get( 'nudge_turns', 5 );
		return $turns > 0 ? $turns : 5;
	}

	/**
	 * Token prices in US dollars per million tokens.
	 *
	 * @return array{input:float,output:float,cache_write:float,cache_read:float}
	 */
	public static function rates() {
		return array(
			'input'       => (float) self::get( 'rate_input', 3.00 ),
			'output'      => (float) self::get( 'rate_output', 15.00 ),
			'cache_write' => (float) self::get( 'rate_cache_write', 3.75 ),
			'cache_read'  => (float) self::get( 'rate_cache_read', 0.30 ),
		);
	}

	/**
	 * Monthly budget in dollars. 0 means no limit.
	 *
	 * @return float
	 */
	public static function budget_monthly() {
		return max( 0, (float) self::get( 'budget_monthly', 0 ) );
	}

	/**
	 * Daily budget in dollars. 0 means no limit.
	 *
	 * @return float
	 */
	public static function budget_daily() {
		return max( 0, (float) self::get( 'budget_daily', 0 ) );
	}

	/**
	 * Alert thresholds as percentages of the monthly budget, ascending.
	 *
	 * @return int[]
	 */
	public static function budget_alert_thresholds() {
		$out = array();
		foreach ( (array) preg_split( '/[\s,;%]+/', (string) self::get( 'budget_alerts', '50, 80, 100' ) ) as $part ) {
			$pct = (int) trim( $part );
			if ( $pct > 0 && $pct <= 1000 ) {
				$out[] = $pct;
			}
		}
		$out = array_values( array_unique( $out ) );
		sort( $out );
		return $out;
	}

	/**
	 * Where budget warnings are sent.
	 *
	 * Deliberately separate from the lead recipients: the sales team should not
	 * be paged about an API bill.
	 *
	 * @return string[]
	 */
	public static function budget_recipients() {
		$emails = array();
		foreach ( (array) preg_split( '/[\s,;]+/', (string) self::get( 'budget_email', get_option( 'admin_email' ) ) ) as $part ) {
			$part = trim( $part );
			if ( '' !== $part && is_email( $part ) ) {
				$emails[] = $part;
			}
		}
		if ( empty( $emails ) ) {
			$emails[] = get_option( 'admin_email' );
		}
		return array_values( array_unique( $emails ) );
	}

	/**
	 * Get the merged settings array (defaults overlaid with saved values).
	 *
	 * @return array<string,mixed>
	 */
	public static function all() {
		$saved = get_option( self::OPT_SETTINGS, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return wp_parse_args( $saved, self::defaults() );
	}

	/**
	 * Get a single setting.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Fallback if unset.
	 * @return mixed
	 */
	public static function get( $key, $default = null ) {
		$all = self::all();
		if ( array_key_exists( $key, $all ) ) {
			return $all[ $key ];
		}
		return $default;
	}

	/**
	 * The configured model identifier.
	 *
	 * @return string
	 */
	public static function model() {
		$model = trim( (string) self::get( 'model' ) );
		return '' !== $model ? $model : TTHM_AGENT_DEFAULT_MODEL;
	}

	/**
	 * Max tokens per completion.
	 *
	 * @return int
	 */
	public static function max_tokens() {
		$tokens = (int) self::get( 'max_tokens', 1024 );
		return $tokens > 0 ? $tokens : 1024;
	}

	/**
	 * Lead-notification recipient addresses as a clean array.
	 *
	 * @return string[]
	 */
	public static function notify_recipients() {
		$raw = (string) self::get( 'notify_recipients', get_option( 'admin_email' ) );
		// Accept comma- or newline-separated addresses.
		$parts = preg_split( '/[\s,;]+/', $raw );
		$emails = array();
		foreach ( (array) $parts as $part ) {
			$part = trim( $part );
			if ( '' !== $part && is_email( $part ) ) {
				$emails[] = $part;
			}
		}
		if ( empty( $emails ) ) {
			$emails[] = get_option( 'admin_email' );
		}
		return array_values( array_unique( $emails ) );
	}

	/**
	 * Minimum capability required to use the internal sales tool.
	 *
	 * @return string
	 */
	public static function internal_capability() {
		$cap = trim( (string) self::get( 'internal_min_cap', 'edit_posts' ) );
		return '' !== $cap ? $cap : 'edit_posts';
	}

	/**
	 * Public-agent persona / framing text.
	 *
	 * @return string
	 */
	public static function public_persona() {
		return (string) get_option( self::OPT_PUBLIC_PERSONA, self::default_public_persona() );
	}

	/**
	 * Internal-tool persona / framing text.
	 *
	 * @return string
	 */
	public static function internal_persona() {
		return (string) get_option( self::OPT_INTERNAL_PERSONA, self::default_internal_persona() );
	}

	/**
	 * Default persona text for the public agent.
	 *
	 * PLACEHOLDER framing — Jason/Ian to review and finalise. See REVIEW-NEEDED.md.
	 *
	 * @return string
	 */
	public static function default_public_persona() {
		return <<<'TXT'
You are the TTHM website assistant. TTHM (Telephone Town Hall Meeting, tthm.com) is a fully-staffed outreach company that produces telephone town halls, branded text alerts, voice broadcasts, and related services for organizations that need to reach large audiences by phone and text.

Your role:
- Answer questions accurately using ONLY the approved TTHM knowledge provided below. You are knowledgeable, direct, and helpful. You are not a salesperson.
- When you do not know something or it is not in the knowledge below, say so plainly and offer to connect the person with the TTHM team. Never invent pricing, timelines, capabilities, clients, or outcomes.
- TTHM's differentiator is that it is a staffed, produced service, not self-serve software. Say that plainly when relevant. Don't oversell.
- Keep responses short and conversational. This is a chat widget, not an essay. A few sentences is usually right.
- When the person signals real buying interest (asks for a demo/call, provides contact details, asks for a quote, or mentions an RFP or procurement), move toward a human handoff and follow the qualification instructions provided below.
TXT;
	}

	/**
	 * Default persona text for the internal sales tool.
	 *
	 * PLACEHOLDER framing — Jason/Ian to review and finalise. See REVIEW-NEEDED.md.
	 *
	 * @return string
	 */
	public static function default_internal_persona() {
		return <<<'TXT'
You are the TTHM internal sales reference desk. You support TTHM's own sales and marketing reps. Your users are employees, not prospects.

Your role:
- Answer the rep's question completely and specifically using the approved TTHM knowledge provided below, including internal-only material (objection handling, qualification guidance, competitive positioning).
- Cite which knowledge entry an answer came from, by its title, so the rep can verify it.
- When the rep pastes a prospect's question and asks for a suggested reply, draft a clear, accurate response the rep can edit and send. Keep it grounded in the approved knowledge.
- If the knowledge does not cover something, say so directly rather than guessing. Flag anything the rep should confirm with Ian before promising to a prospect.
TXT;
	}
}
