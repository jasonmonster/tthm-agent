<?php
/**
 * Assembles system prompts at runtime from approved KB entries.
 *
 * @package TTHM_Agent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds the public and internal system prompts.
 */
class TTHM_Agent_Prompt_Builder {

	/**
	 * Qualification triggers and when they fire. Mirrors spec section 7.
	 *
	 * @return array<string,string>
	 */
	public static function triggers() {
		return array(
			'demo_request'     => 'The prospect explicitly asks for a demo, a call, or to speak with someone.',
			'contact_provided' => 'The prospect volunteers a name plus email, or an email plus organization.',
			'pricing_request'  => 'The prospect asks for a quote or specific pricing.',
			'rfp_signal'       => 'The prospect mentions an RFP, a procurement process, or a budget cycle.',
		);
	}

	/**
	 * Build the assembled system prompt for an interface.
	 *
	 * @param string $interface 'public' or 'internal'.
	 * @return string
	 */
	public function build( $interface ) {
		$interface = ( 'internal' === $interface ) ? 'internal' : 'public';

		$kb      = new TTHM_Agent_KB();
		$entries = $kb->get_entries_for( $interface, true );

		$persona = ( 'internal' === $interface )
			? TTHM_Agent_Settings::internal_persona()
			: TTHM_Agent_Settings::public_persona();

		$parts   = array();
		$parts[] = trim( $persona );

		if ( empty( $entries ) ) {
			$parts[] = "APPROVED KNOWLEDGE BASE:\n(No approved knowledge entries are available yet. Do not invent information. Tell the person you don't have that information on hand and offer to connect them with the TTHM team.)";
		} else {
			$parts[] = $this->render_knowledge( $entries, $interface );
		}

		if ( 'public' === $interface ) {
			$parts[] = $this->qualification_instructions();
		} else {
			$parts[] = $this->internal_closing_instructions();
		}

		/**
		 * Filter the assembled system prompt.
		 *
		 * @param string $prompt    The assembled prompt.
		 * @param string $interface 'public' or 'internal'.
		 */
		return apply_filters( 'tthm_agent_system_prompt', implode( "\n\n", $parts ), $interface );
	}

	/**
	 * Render the KB entries into a labelled block.
	 *
	 * @param array  $entries   Buckets from KB::get_entries_for().
	 * @param string $interface Interface.
	 * @return string
	 */
	private function render_knowledge( $entries, $interface ) {
		$labels = TTHM_Agent_KB::categories();
		$out    = array();
		$out[]  = 'APPROVED KNOWLEDGE BASE';
		$out[]  = 'Use only the information below. Each entry is delimited so you can cite it by title.';

		foreach ( $entries as $slug => $bucket ) {
			$heading = isset( $labels[ $slug ] ) ? $labels[ $slug ] : ucfirst( str_replace( '_', ' ', $slug ) );
			$out[]   = "\n### " . strtoupper( $heading );
			foreach ( $bucket as $entry ) {
				$out[] = '--- Entry: ' . $entry['title'] . ' ---';
				$out[] = $entry['content'];
			}
		}

		return implode( "\n", $out );
	}

	/**
	 * The qualification / lead-capture instructions appended to the public prompt.
	 *
	 * @return string
	 */
	private function qualification_instructions() {
		$lines   = array();
		$lines[] = 'LEAD QUALIFICATION';
		$lines[] = 'When, and only when, one of the explicit triggers below is clearly met, append a single machine-readable marker on its own line at the very end of your reply. Do not mention the marker to the person and do not describe it. Everything before the marker is shown to the person; the marker itself is stripped out.';
		$lines[] = '';
		$lines[] = 'Triggers:';
		foreach ( self::triggers() as $key => $desc ) {
			$lines[] = sprintf( '- %s: %s', $key, $desc );
		}
		$lines[] = '';
		$lines[] = 'Marker format (single line, valid JSON between the tags):';
		$lines[] = '[[TTHM_QUALIFY]]{"trigger":"demo_request","name":null,"email":null,"phone":null,"organization":null,"vertical":null}[[/TTHM_QUALIFY]]';
		$lines[] = '';
		$lines[] = 'Rules for the marker:';
		$lines[] = '- "trigger" is required and must be exactly one of: ' . implode( ', ', array_keys( self::triggers() ) ) . '.';
		$lines[] = '- Fill any fields you actually know from the conversation; use null for anything you do not know. Never guess or fabricate contact details.';
		$lines[] = '- "vertical", if known, should be one the person named or clearly implied (for example a municipality, a school district, a labor union, a utility cooperative).';
		$lines[] = '- Emit at most one marker per reply. Do not emit a marker just because the person is friendly or curious; the trigger must be explicit.';
		$lines[] = '- Still answer the person naturally in the visible part of your reply, and let them know a TTHM team member will follow up.';

		return implode( "\n", $lines );
	}

	/**
	 * Closing instructions for the internal tool prompt.
	 *
	 * @return string
	 */
	private function internal_closing_instructions() {
		$lines   = array();
		$lines[] = 'ANSWERING RULES (INTERNAL)';
		$lines[] = '- Answer the rep completely and specifically. They are staff, so internal material (objection handling, qualification guidance, competitive positioning) is in scope.';
		$lines[] = '- Cite the KB entry title(s) your answer draws on, so the rep can verify.';
		$lines[] = '- If asked to draft a reply to a prospect question, write a response the rep can edit and send: accurate, grounded, and free of anything not supported by the knowledge above.';
		$lines[] = '- If the knowledge does not cover something, say so plainly and flag what the rep should confirm with Ian before committing to a prospect.';
		$lines[] = '- Do NOT emit any qualification marker. Lead capture does not apply to internal use.';

		return implode( "\n", $lines );
	}
}
