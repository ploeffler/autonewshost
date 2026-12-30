<?php
/**
 * Suggested privacy and legal texts for operators.
 *
 * @package Autonewshost
 */

namespace Autonewshost\Privacy;

defined( 'ABSPATH' ) || exit;

/**
 * Adds the plugin's section to the privacy policy guide of WordPress
 * (Settings, Privacy, Policy Guide). Nothing is published by itself.
 *
 * Paragraphs with the class `privacy-policy-tutorial` are hints for the operator and
 * are left out when the suggested text is copied. Values in square brackets are for
 * the operator to fill in.
 */
final class Module {

	/**
	 * Hooks the guide.
	 */
	public static function register(): void {
		add_action( 'admin_init', array( self::class, 'add_policy_content' ) );
	}

	/**
	 * Hands the text to WordPress.
	 */
	public static function add_policy_content(): void {
		if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
			wp_add_privacy_policy_content( 'Autonewshost', wp_kses_post( self::content() ) );
		}
	}

	/**
	 * Hints and suggested text as HTML.
	 */
	public static function content(): string {
		return self::hints() . self::suggested();
	}

	/**
	 * Hints that are not part of the suggested text.
	 */
	private static function hints(): string {
		$hints = array(
			__( 'These are technical notes and a draft, not legal advice. Have your privacy policy and legal notice checked. Keep only what applies to your setup and fill in everything in square brackets.', 'autonewshost' ),
			__( 'Legal notice: publish who runs the site (name, address, e-mail), who is responsible for the content and where corrections can be reported. Which details are required depends on your country and on whether you act commercially, for example under section 5 ECG and sections 24 and 25 MedienG in Austria, or section 5 DDG and section 18 MStV in Germany.', 'autonewshost' ),
			__( 'AI labelling: the plugin labels every episode and post as AI-generated and this cannot be switched off. Do not remove or hide the label with your theme or by editing files. Transparency duties of your own, for example under Article 50 of the EU AI Act, stay with you.', 'autonewshost' ),
			__( 'Recipients: for every service you switch on, check its terms, whether you need a data processing agreement (usually where it works on your behalf, such as AI, search, picture, OpenHands or avatar services) or whether it is a controller of its own (usually social networks and messengers), and whether data leaves the EU or EEA.', 'autonewshost' ),
			__( 'Data of your users: the WordPress tools for exporting and erasing personal data include the invitations to a newsroom, but no other data of the plugin.', 'autonewshost' ),
		);
		$html  = '';
		foreach ( $hints as $hint ) {
			$html .= '<p class="privacy-policy-tutorial">' . esc_html( $hint ) . '</p>';
		}
		$html .= '<p class="privacy-policy-tutorial"><a href="https://github.com/ploeffler/autonewshost/blob/main/docs/datenschutz.md">' . esc_html__( 'Which data goes where (German)', 'autonewshost' ) . '</a> | <a href="https://github.com/ploeffler/autonewshost/blob/main/NUTZUNGSRICHTLINIE.md">' . esc_html__( 'Notes on responsible use (German, not a licence condition)', 'autonewshost' ) . '</a></p>';
		return $html;
	}

	/**
	 * The text an operator may copy into the privacy policy.
	 */
	private static function suggested(): string {
		$sections = array(
			__( 'Automatically created news', 'autonewshost' ) => array(
				__( 'This website publishes news shows, short videos and posts that are created automatically with AI. Voices and presenter figures are synthetic and do not show real people. Controller: [name, address, e-mail of the operator]. Corrections and requests: [contact].', 'autonewshost' ),
				__( 'The news can contain names and statements about people, taken from the published sources that are listed with each story. Legal basis: [legal basis, for example legitimate interest or the journalistic exemption].', 'autonewshost' ),
			),
			__( 'Visitors', 'autonewshost' )           => array(
				__( 'The player, the media files and the feeds are served by this website. The news plugin sets no cookies for visitors, counts no visits and loads nothing from other servers for them. A link to a source opens that website only when you click it.', 'autonewshost' ),
			),
			__( 'Services used to create the news', 'autonewshost' ) => array(
				__( 'We collect news from public feeds and websites and store titles, texts and links of the reports. Reports that do not become a post are deleted after [number] days.', 'autonewshost' ),
				__( '[If used] Search terms taken from the reports are sent to [search service and country], and picture descriptions made from them to [picture service and country].', 'autonewshost' ),
				__( 'To check reports and to write scripts, texts of news stories are sent to [AI service and country]. To create audio and video, scripts, names of the virtual presenters, their pictures and source lists are sent to [OpenHands service or own server]. [If used: the script or a sound file made from it, the presenter picture and a description of the movements are sent to the avatar service (name, country), for example fal.ai, and the provider of the video model used there (name, country).]', 'autonewshost' ),
			),
			__( 'Distribution', 'autonewshost' )       => array(
				__( '[If used] Telegram (Telegram Messenger): approved episodes are sent to our channel with title, headlines, source names, link and media file. Privacy policy: https://telegram.org/privacy', 'autonewshost' ),
				__( '[If used] Mastodon: posts with title, headlines and link are published on the server [server]. Its privacy policy applies, and other servers of the network receive copies of public posts.', 'autonewshost' ),
				__( '[If used] Bluesky: posts with title, headlines and link and short videos are published through the server [server] and Bluesky Social, PBC. Posts are public and copied across the network. https://bsky.social/about/support/privacy-policy', 'autonewshost' ),
				__( '[If used] YouTube (Google): videos of episodes are uploaded to our channel through YouTube API Services. The YouTube Terms of Service (https://www.youtube.com/t/terms) and the Google Privacy Policy (https://policies.google.com/privacy) apply.', 'autonewshost' ),
				__( 'When you use one of these services to read our posts, that service processes your data under its own rules.', 'autonewshost' ),
			),
			__( 'Editorial accounts', 'autonewshost' ) => array(
				__( 'For people who work in the editorial system we store which newsrooms they belong to and which of their actions approved, changed or released an episode or post (user ID and time). Log entries are kept for [number] days; approvals stored with an episode are kept as long as the episode.', 'autonewshost' ),
				__( '[If used] When we invite somebody to a newsroom, we store the e-mail address, the role, the message and who sent the invitation, and send a mail to this address. The entry is deleted 30 days after the invitation was accepted, withdrawn or has expired.', 'autonewshost' ),
			),
		);
		$html     = '';
		foreach ( $sections as $heading => $paragraphs ) {
			$html .= '<h3>' . esc_html( $heading ) . '</h3>';
			foreach ( $paragraphs as $paragraph ) {
				$html .= '<p>' . esc_html( $paragraph ) . '</p>';
			}
		}
		return $html;
	}
}
