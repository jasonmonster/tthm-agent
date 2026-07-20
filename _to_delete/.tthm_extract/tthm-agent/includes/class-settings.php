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
		);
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
