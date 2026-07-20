<?php
/**
 * One-time placeholder knowledge base seeder.
 *
 * Per the build brief, this seeds the full category structure from spec
 * section 6 with PLACEHOLDER copy so the plumbing can be exercised end to end.
 * Every entry is created UNAPPROVED and clearly flagged. Nothing here is real
 * approved TTHM marketing copy — Ian/Allison must review, correct, and approve
 * each entry before the agent may quote it. See REVIEW-NEEDED.md.
 *
 * @package TTHM_Agent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Seeds placeholder KB entries exactly once.
 */
class TTHM_Agent_KB_Seeder {

	const FLAG = '[PLACEHOLDER — NEEDS REAL, APPROVED CONTENT]';

	/**
	 * Seed placeholder content if it hasn't been seeded before.
	 *
	 * @return int Number of entries created.
	 */
	public static function maybe_seed() {
		if ( get_option( TTHM_Agent_Settings::OPT_SEEDED ) ) {
			return 0;
		}
		$created = self::seed();
		update_option( TTHM_Agent_Settings::OPT_SEEDED, 1, false );
		return $created;
	}

	/**
	 * Insert all placeholder entries.
	 *
	 * @return int Number created.
	 */
	public static function seed() {
		$created = 0;
		foreach ( self::entries() as $entry ) {
			$post_id = wp_insert_post(
				array(
					'post_type'    => TTHM_Agent_KB::POST_TYPE,
					'post_status'  => 'publish',
					'post_title'   => $entry['title'],
					'post_content' => $entry['content'],
				),
				true
			);
			if ( is_wp_error( $post_id ) || ! $post_id ) {
				continue;
			}

			// Category.
			wp_set_object_terms( $post_id, $entry['category'], TTHM_Agent_KB::TAXONOMY, false );

			// Meta: unapproved by design.
			update_post_meta( $post_id, TTHM_Agent_KB::META_ORDER, (int) $entry['order'] );
			update_post_meta( $post_id, TTHM_Agent_KB::META_SCOPE, $entry['scope'] );
			update_post_meta( $post_id, TTHM_Agent_KB::META_APPROVED, 0 );

			$created++;
		}
		return $created;
	}

	/**
	 * Build a placeholder body with the review flag and an optional note.
	 *
	 * @param string $note Guidance for whoever writes the real copy.
	 * @return string
	 */
	private static function body( $note ) {
		return self::FLAG . "\n\n" . $note . "\n\n"
			. 'Replace this text with real, approved TTHM content sourced from tthm.com and signed off by Ian/Allison. Until this entry is approved, it is excluded from the agent\'s prompts.';
	}

	/**
	 * The full placeholder entry set.
	 *
	 * @return array<int,array{title:string,category:string,scope:string,order:int,content:string}>
	 */
	public static function entries() {
		$e = array();
		$o = 0;

		/* ---- company (scope: both) ---- */
		$e[] = array(
			'title'    => 'What TTHM Is',
			'category' => 'company',
			'scope'    => 'both',
			'order'    => $o++,
			'content'  => self::body( 'From the spec: TTHM (Telephone Town Hall Meeting), operating since 2010, is a distributed US-based team that produces large-scale phone and text outreach. Confirm founding year, team description, and positioning against the live site.' ),
		);
		$e[] = array(
			'title'    => 'TTHM\'s Fully-Staffed Model',
			'category' => 'company',
			'scope'    => 'both',
			'order'    => $o++,
			'content'  => self::body( 'From the spec: every event is produced by TTHM\'s own team, not self-serve software. This staffed, produced model is the core differentiator. Expand with the real explanation of what "fully staffed" means for a client.' ),
		);
		$e[] = array(
			'title'    => 'Headquarters & Contact',
			'category' => 'company',
			'scope'    => 'both',
			'order'    => $o++,
			'content'  => self::body( 'From the spec: HQ at 958 Coneflower Drive, Golden, CO 80401. Phone 303.813.0800. Verify address, phone, and any additional contact channels before approval.' ),
		);

		/* ---- service (scope: both) ---- */
		$services = array(
			'Teletownhalls'                 => 'The core live telephone town hall service. Describe how an event works, what the host experience is, live Q&A, moderation, and typical use cases.',
			'Branded MMS Text Alerts (P2P)' => 'Peer-to-peer branded MMS text alerts. Describe capabilities, branding, compliance, and how they complement town halls.',
			'Gabby Graphic Texts'           => 'Gabby graphic text product. Describe what it is, the graphic/rich messaging capability, and use cases.',
			'Direct to Voicemail'           => 'Ringless direct-to-voicemail delivery. Describe how it works and when it is used.',
			'Voice Broadcasts'              => 'Voice broadcast service. THIN ON THE PUBLIC SITE — needs real copy from Ian before the agent can speak to it credibly (spec section 6).',
			'Public Relations Tools'        => 'Public relations tools. THIN ON THE PUBLIC SITE — needs real copy from Ian (spec section 6).',
			'Print & Mailing Services'      => 'Print and mailing services. THIN ON THE PUBLIC SITE — needs real copy from Ian (spec section 6).',
			'Event Add-Ons'                 => 'Add-ons: Data Collection, Language Simulcasting, Mobile Direct Dialing, PatchThroughs, Web Registration, Web Simulcast, Webinar Integration. Write one clear description per add-on.',
		);
		foreach ( $services as $title => $note ) {
			$e[] = array(
				'title'    => $title,
				'category' => 'service',
				'scope'    => 'both',
				'order'    => $o++,
				'content'  => self::body( $note ),
			);
		}

		/* ---- vertical (scope: both) ---- */
		$verticals = array(
			'Campaigns & Legislators'  => 'How TTHM serves political campaigns and legislators.',
			'Emergency Management'     => 'How TTHM serves emergency management agencies.',
			'Health Care & Retirees'   => 'How TTHM serves health care organizations and retiree groups.',
			'Labor Unions'             => 'How TTHM serves labor unions. Named outcome to include once approved: AFSCME DC 37.',
			'Municipalities'           => 'How TTHM serves municipalities. Named outcome to include once approved: Rochester, NY.',
			'School Districts'         => 'How TTHM serves school districts.',
			'Transit Authorities'      => 'How TTHM serves transit authorities.',
			'Utility Cooperatives'     => 'How TTHM serves utility cooperatives. Named outcome to include once approved: PRECorp.',
			'Advocacy Organizations'   => 'How TTHM serves advocacy organizations. Named outcome to include once approved: Every Texan.',
		);
		foreach ( $verticals as $title => $note ) {
			$e[] = array(
				'title'    => $title,
				'category' => 'vertical',
				'scope'    => 'both',
				'order'    => $o++,
				'content'  => self::body( $note ),
			);
		}

		/* ---- faq (scope: both) ---- */
		$faqs = array(
			'Event Size Range'          => 'From the spec: events run 1,000–350,000 dials; TTHM recommends under 75,000 for manageable live Q&A. Confirm exact numbers.',
			'Pricing Model'             => 'From the spec: pricing is per successful connection, not a flat rate per dial. Do NOT quote specific dollar figures — defer specifics to a human.',
			'10DLC Compliance'          => 'Explain 10DLC compliance and carrier trust as it applies to TTHM texting.',
			'Safe Harbor & Do-Not-Contact' => 'Explain the Safe Harbor privacy policy and Do Not Contact handling.',
			'Language Support'          => 'From the spec: Spanish is standard; Korean and Vietnamese are available. Confirm the full supported-language list.',
			'Zoom / Web Integration'    => 'Explain Zoom and web integration options.',
			'Post-Event Deliverables'   => 'From the spec: recording, participation stats, questions, opt-ins, and voicemails. Confirm the full deliverable list.',
		);
		foreach ( $faqs as $title => $note ) {
			$e[] = array(
				'title'    => $title,
				'category' => 'faq',
				'scope'    => 'both',
				'order'    => $o++,
				'content'  => self::body( $note ),
			);
		}

		/* ---- boundary (scope: both) ---- */
		$e[] = array(
			'title'    => 'What the Agent Must Never Claim',
			'category' => 'boundary',
			'scope'    => 'both',
			'order'    => $o++,
			'content'  => self::body( 'Explicit list of what TTHM does NOT do and what the agent must never state: no specific pricing or dollar figures, no contract terms, no guaranteed outcomes, no capabilities or clients not present in approved entries. Anything outside the approved corpus → defer to a human. Finalise this list with Ian.' ),
		);

		/* ---- objection (scope: internal) ---- */
		$objections = array(
			'Competitive Positioning'      => 'Internal-only. How TTHM positions against competitors. Write with the sales team; do not source from the public site.',
			'Price Objection Responses'    => 'Internal-only. How reps handle price objections without quoting figures the agent shouldn\'t.',
			'"We Can Do This Ourselves"'   => 'Internal-only. How reps respond to prospects who think they can self-serve, reinforcing the staffed/produced value.',
		);
		foreach ( $objections as $title => $note ) {
			$e[] = array(
				'title'    => $title,
				'category' => 'objection',
				'scope'    => 'internal',
				'order'    => $o++,
				'content'  => self::body( $note ),
			);
		}

		/* ---- qualification (scope: internal) ---- */
		$e[] = array(
			'title'    => 'Qualification Triggers & Good-Fit Profile',
			'category' => 'qualification',
			'scope'    => 'internal',
			'order'    => $o++,
			'content'  => self::body( 'Internal-only. Define each explicit trigger (demo_request, contact_provided, pricing_request, rfp_signal), what a good-fit prospect looks like, and what to escalate immediately. These triggers must be signed off by Ian and the sales owner before go-live (spec section 7 / open item 1).' ),
		);

		return $e;
	}
}
