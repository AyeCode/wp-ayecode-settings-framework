<?php
/**
 * Blueprint Export Tool
 *
 * Writes a blueprint from this site, the other direction to blueprint_apply. It is
 * how a demo site becomes a blueprint file. A dev tool: it is registered only where
 * the AYECODE_BLUEPRINT_EXPORT constant is true, so a customer's site never has it.
 *
 * The tool changes nothing and copies no files. With `media` set to `tokens` it
 * names the files the blueprint points at, and whoever called it copies them.
 *
 * @package AyeCode\SettingsFramework
 */

namespace AyeCode\SettingsFramework;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Blueprint_Export_Tool extends Abstract_Tool {

	protected $action = 'blueprint_export';
	protected $group  = 'blueprint';

	/**
	 * @inheritdoc
	 */
	public function describe(): array {
		return array_merge(
			parent::describe(),
			[
				'name'        => __( 'Export blueprint', 'ayecode-connect' ),
				'description' => __( 'Writes this site as a blueprint: title, pages, blog posts, menus and what each product adds. Changes nothing.', 'ayecode-connect' ),
			]
		);
	}

	/**
	 * @inheritdoc
	 */
	public function args_schema(): array {
		return [
			'include'  => [
				'type'        => 'string',
				'description' => __( 'Top-level keys to export, comma separated, for example site,pages,posts,menus,design,geodirectory. Empty exports everything.', 'ayecode-connect' ),
				'default'     => '',
			],
			'listings' => [
				'type'        => 'integer',
				'minimum'     => 0,
				'description' => __( 'The most sample items per type a product exports. 0 exports none.', 'ayecode-connect' ),
				'default'     => 200,
			],
			'posts'    => [
				'type'        => 'integer',
				'minimum'     => 0,
				'maximum'     => Blueprint_Exporter::MAX_POSTS,
				'description' => __( 'The most published blog posts to export, newest first. 0 exports none.', 'ayecode-connect' ),
				'default'     => Blueprint_Exporter::MAX_POSTS,
			],
			'reviews'  => [
				'type'        => 'boolean',
				'description' => __( 'False leaves reviews out of what a product exports, for a site whose reviews were written by real customers.', 'ayecode-connect' ),
				'default'     => true,
			],
			'media'    => [
				'type'        => 'string',
				'enum'        => [ 'urls', 'tokens' ],
				'description' => __( 'urls keeps every file address as it is. tokens writes a file in this site\'s uploads as file:./media/<name> and lists it under media.', 'ayecode-connect' ),
				'default'     => 'urls',
			],
		];
	}

	/**
	 * @inheritdoc
	 */
	public function run( Tool_Request $request ): Tool_Result {
		$exported = Blueprint_Exporter::export(
			$request->get_product(),
			[
				'include'  => (string) $request->get_arg( 'include', '' ),
				'listings' => (int) $request->get_arg( 'listings', 200 ),
				'posts'    => (int) $request->get_arg( 'posts', Blueprint_Exporter::MAX_POSTS ),
				'reviews'  => (bool) $request->get_arg( 'reviews', true ),
				'media'    => (string) $request->get_arg( 'media', 'urls' ),
			]
		);

		if ( is_wp_error( $exported ) ) {
			return $this->failed( $exported->get_error_message(), (string) $exported->get_error_code() );
		}

		return $this->done(
			__( 'Blueprint exported.', 'ayecode-connect' ),
			[
				'blueprint' => $exported['blueprint'],
				// An object in JSON even when empty, which a PHP array is not.
				'media'     => $exported['media'] ? $exported['media'] : new \stdClass(),
				'notes'     => $exported['notes'],
			]
		);
	}
}
