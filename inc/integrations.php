<?php
/**
 * Integrations for 10 popular WordPress form plugins:
 * Contact Form 7, WPForms, Fluent Forms, Elementor Pro Forms, Gravity Forms,
 * Forminator, Ninja Forms, JetFormBuilder, Formidable Forms, and MetForm.
 *
 * @package SaleOto_Lead
 */

defined( 'ABSPATH' ) || exit;

final class SaleOto_Lead_Integrations {

	/**
	 * Deduplicate Fluent Forms dual hooks within the same request.
	 *
	 * @var array
	 */
	private static $ff_done = array();

	/**
	 * Attach hooks for all supported form plugins.
	 */
	public static function init() {
		add_action( 'wpcf7_before_send_mail', array( __CLASS__, 'on_cf7' ), 20, 3 );
		add_action( 'wpforms_process_complete', array( __CLASS__, 'on_wpforms' ), 20, 4 );
		add_action( 'fluentform/submission_inserted', array( __CLASS__, 'on_fluentform' ), 20, 3 );
		add_action( 'fluentform_submission_inserted', array( __CLASS__, 'on_fluentform' ), 20, 3 );
		add_action( 'elementor_pro/forms/new_record', array( __CLASS__, 'on_elementor' ), 20, 2 );
		add_action( 'gform_after_submission', array( __CLASS__, 'on_gravity' ), 20, 2 );
		add_action( 'forminator_custom_form_submit_before_set_fields', array( __CLASS__, 'on_forminator' ), 20, 3 );
		add_action( 'ninja_forms_after_submission', array( __CLASS__, 'on_ninja' ), 20, 1 );
		add_action( 'jet-form-builder/form-handler/after-send', array( __CLASS__, 'on_jetfb' ), 20, 2 );
		add_action( 'frm_after_create_entry', array( __CLASS__, 'on_formidable' ), 20, 2 );
		add_action( 'metform_after_store_form_data', array( __CLASS__, 'on_metform' ), 20, 4 );
	}

	/**
	 * Supported form providers and whether each is currently active.
	 *
	 * @return array
	 */
	public static function providers() {
		return array(
			'cf7'          => array(
				'name'   => 'Contact Form 7',
				'active' => defined( 'WPCF7_VERSION' ) || class_exists( 'WPCF7_ContactForm' ),
				'mode'   => 'list',
			),
			'wpforms'      => array(
				'name'   => 'WPForms',
				'active' => defined( 'WPFORMS_VERSION' ) || function_exists( 'wpforms' ),
				'mode'   => 'list',
			),
			'fluentform'   => array(
				'name'   => 'Fluent Forms',
				'active' => defined( 'FLUENTFORM' ) || defined( 'FLUENTFORM_VERSION' ) || function_exists( 'wpFluentForm' ),
				'mode'   => 'list',
			),
			'elementor'    => array(
				'name'   => 'Elementor Pro Forms',
				'active' => defined( 'ELEMENTOR_PRO_VERSION' ) || class_exists( '\ElementorPro\Plugin' ),
				'mode'   => 'auto',
			),
			'gravityforms' => array(
				'name'   => 'Gravity Forms',
				'active' => class_exists( 'GFForms' ) || class_exists( 'GFAPI' ),
				'mode'   => 'list',
			),
			'forminator'   => array(
				'name'   => 'Forminator',
				'active' => defined( 'FORMINATOR_VERSION' ) || class_exists( 'Forminator_API' ),
				'mode'   => 'list',
			),
			'ninjaforms'   => array(
				'name'   => 'Ninja Forms',
				'active' => class_exists( 'Ninja_Forms' ) && function_exists( 'Ninja_Forms' ),
				'mode'   => 'list',
			),
			'jetfb'        => array(
				'name'   => 'JetFormBuilder',
				'active' => defined( 'JET_FORM_BUILDER_VERSION' ) || class_exists( 'Jet_Form_Builder\Plugin' ),
				'mode'   => 'list',
			),
			'formidable'   => array(
				'name'   => 'Formidable Forms',
				'active' => class_exists( 'FrmForm' ),
				'mode'   => 'list',
			),
			'metform'      => array(
				'name'   => 'MetForm',
				'active' => class_exists( '\MetForm\Plugin' ) || post_type_exists( 'metform-form' ),
				'mode'   => 'list',
			),
		);
	}

	/**
	 * List forms for a provider.
	 *
	 * @param string $provider Provider slug.
	 * @return array
	 */
	public static function get_forms( $provider ) {
		switch ( $provider ) {
			case 'cf7':
				return self::list_cf7();
			case 'wpforms':
				return self::list_wpforms();
			case 'fluentform':
				return self::list_fluentform();
			case 'gravityforms':
				return self::list_gravity();
			case 'forminator':
				return self::list_forminator();
			case 'ninjaforms':
				return self::list_ninja();
			case 'jetfb':
				return self::list_jetfb();
			case 'formidable':
				return self::list_formidable();
			case 'metform':
				return self::list_metform();
			default:
				return array();
		}
	}

	/**
	 * Common dispatcher after provider-specific extraction.
	 *
	 * @param string     $provider Provider slug.
	 * @param string|int $fid      Form ID.
	 * @param string     $title    Form title.
	 * @param array      $data     Submitted values.
	 * @param array      $fields   Field schema.
	 * @param string     $ma_lead  Unique lead dedup ID.
	 * @param int        $post_id  Embedded post ID if available.
	 * @param string     $page_url Source URL if available.
	 */
	private static function dispatch( $provider, $fid, $title, $data, $fields, $ma_lead, $post_id = 0, $page_url = '' ) {
		if ( ! SaleOto_Lead_Core::ready() ) {
			return;
		}
		$map = SaleOto_Lead_Core::get_form_map( $provider, $fid );
		$ext = SaleOto_Lead_Core::extract_fields( $data, $fields, $map );
		if ( '' === $ext['sdt'] ) {
			return;
		}

		$page = (string) $page_url;
		$pid  = absint( $post_id );
		if ( '' === $page && $pid ) {
			$page = (string) get_permalink( $pid );
		}
		if ( '' === $page ) {
			$ref  = wp_get_referer();
			$page = is_string( $ref ) ? esc_url_raw( $ref ) : '';
		}
		if ( '' === $ext['xe'] ) {
			$ext['xe'] = SaleOto_Lead_Core::guess_car_from_page( $pid, $page );
		}

		SaleOto_Lead_Core::push(
			array(
				'nguon'   => 'form',
				'ma_lead' => $ma_lead,
				'form'    => mb_substr( (string) $title, 0, 120 ),
				'y_dinh'  => SaleOto_Lead_Core::detect_intent( $title . ' ' . $ext['ghi_chu'] ),
				'trang'   => $page,
			) + $ext
		);
	}

	/* ===================================================================== */
	/* ======================== 1. CONTACT FORM 7 ========================== */

	private static function list_cf7() {
		$posts = get_posts(
			array(
				'post_type'      => 'wpcf7_contact_form',
				'post_status'    => 'publish',
				'posts_per_page' => 100,
				'orderby'        => 'ID',
				'order'          => 'DESC',
			)
		);
		$out = array();
		foreach ( $posts as $post ) {
			$tpl = (string) get_post_meta( $post->ID, '_form', true );
			$out[ (string) $post->ID ] = array(
				'title'  => '' !== $post->post_title ? $post->post_title : 'Form #' . $post->ID,
				'fields' => self::parse_cf7_fields( $tpl ),
			);
		}
		return $out;
	}

	/**
	 * Parse CF7 form template tags into [name => [label, type]].
	 *
	 * @param string $tpl CF7 form template markup.
	 * @return array
	 */
	public static function parse_cf7_fields( $tpl ) {
		$out  = array();
		$skip = array( 'submit', 'response', 'recaptcha', 'turnstile', 'acceptance', 'quiz', 'file', 'captchac', 'captchar' );
		if ( ! preg_match_all( '/\[([a-zA-Z0-9_-]+)\*?\s+([a-zA-Z0-9_-]+)([^\]]*)\]/', (string) $tpl, $matches, PREG_SET_ORDER ) ) {
			return $out;
		}
		foreach ( $matches as $match ) {
			$type = strtolower( $match[1] );
			$name = $match[2];
			$attr = $match[3];
			if ( in_array( $type, $skip, true ) ) {
				continue;
			}
			$label = $name;
			if ( preg_match( '/placeholder\s+"([^"]+)"/i', $attr, $pm ) ) {
				$label = trim( $pm[1] );
			}
			$out[ $name ] = array( $label, $type );
		}
		return $out;
	}

	public static function on_cf7( $contact_form, &$abort, $submission ) {
		if ( ! empty( $abort ) || ! SaleOto_Lead_Core::ready() || ! is_object( $contact_form ) ) {
			return;
		}
		$fid = (int) $contact_form->id();
		if ( ! $fid || ! SaleOto_Lead_Core::is_form_enabled( 'cf7', $fid ) ) {
			return;
		}

		if ( ! is_object( $submission ) && class_exists( 'WPCF7_Submission' ) ) {
			$submission = WPCF7_Submission::get_instance();
		}
		if ( ! is_object( $submission ) ) {
			return;
		}

		$posted = (array) $submission->get_posted_data();
		$tpl    = (string) get_post_meta( $fid, '_form', true );
		$fields = self::parse_cf7_fields( $tpl );
		$url    = (string) $submission->get_meta( 'url' );
		$pid    = absint( $submission->get_meta( 'container_post_id' ) );
		$title  = (string) $contact_form->title();

		$ext = SaleOto_Lead_Core::extract_fields( $posted, $fields, SaleOto_Lead_Core::get_form_map( 'cf7', $fid ) );
		$ma  = 'cf7-' . $fid . '-' . substr( md5( $ext['sdt'] . '|' . floor( time() / 300 ) ), 0, 12 );
		self::dispatch( 'cf7', $fid, $title, $posted, $fields, $ma, $pid, $url );
	}

	/* ===================================================================== */
	/* =========================== 2. WPFORMS ============================== */

	private static function list_wpforms() {
		$posts = get_posts(
			array(
				'post_type'      => 'wpforms',
				'post_status'    => 'publish',
				'posts_per_page' => 100,
				'orderby'        => 'ID',
				'order'          => 'DESC',
			)
		);
		$out = array();
		foreach ( $posts as $post ) {
			$cfg    = json_decode( (string) $post->post_content, true );
			$fields = array();
			foreach ( (array) ( $cfg['fields'] ?? array() ) as $fid => $fld ) {
				if ( ! is_array( $fld ) ) {
					continue;
				}
				$type  = (string) ( $fld['type'] ?? '' );
				$label = trim( wp_strip_all_tags( (string) ( $fld['label'] ?? '' ) ) );
				$fields[ (string) $fid ] = array( '' !== $label ? $label : 'Field #' . $fid, $type );
			}
			$out[ (string) $post->ID ] = array(
				'title'  => '' !== $post->post_title ? $post->post_title : 'WPForm #' . $post->ID,
				'fields' => $fields,
			);
		}
		return $out;
	}

	public static function on_wpforms( $fields, $entry, $form_data, $entry_id ) {
		if ( ! SaleOto_Lead_Core::ready() ) {
			return;
		}
		$fid = absint( $form_data['id'] ?? 0 );
		if ( ! $fid || ! SaleOto_Lead_Core::is_form_enabled( 'wpforms', $fid ) ) {
			return;
		}

		$data   = array();
		$schema = array();
		foreach ( (array) $fields as $k => $fld ) {
			if ( ! is_array( $fld ) ) {
				continue;
			}
			$key            = (string) ( $fld['id'] ?? $k );
			$data[ $key ]   = $fld['value'] ?? '';
			$schema[ $key ] = array( (string) ( $fld['name'] ?? $key ), (string) ( $fld['type'] ?? '' ) );
		}
		$title = (string) ( $form_data['settings']['form_title'] ?? ( 'WPForm #' . $fid ) );
		$pid   = absint( is_array( $entry ) ? ( $entry['post_id'] ?? 0 ) : 0 );
		$eid   = absint( $entry_id );
		$ext   = SaleOto_Lead_Core::extract_fields( $data, $schema, SaleOto_Lead_Core::get_form_map( 'wpforms', $fid ) );
		$ma    = $eid ? ( 'wpf-' . $fid . '-' . $eid ) : ( 'wpf-' . $fid . '-' . substr( md5( $ext['sdt'] . '|' . floor( time() / 300 ) ), 0, 12 ) );
		self::dispatch( 'wpforms', $fid, $title, $data, $schema, $ma, $pid, '' );
	}

	/* ===================================================================== */
	/* ========================= 3. FLUENT FORMS =========================== */

	private static function list_fluentform() {
		global $wpdb;
		$table = $wpdb->prefix . 'fluentform_forms';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, title, form_fields FROM %i ORDER BY id DESC LIMIT 100', $table ) );
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$out[ (string) $row->id ] = array(
				'title'  => (string) $row->title,
				'fields' => self::parse_ff_fields( $row->form_fields ),
			);
		}
		return $out;
	}

	private static function parse_ff_fields( $json ) {
		$decoded = is_string( $json ) ? json_decode( $json, true ) : (array) $json;
		$out     = array();
		$walk    = function ( $fields ) use ( &$walk, &$out ) {
			foreach ( (array) $fields as $fld ) {
				if ( ! is_array( $fld ) ) {
					continue;
				}
				if ( ! empty( $fld['columns'] ) ) {
					foreach ( (array) $fld['columns'] as $col ) {
						$walk( $col['fields'] ?? array() );
					}
					continue;
				}
				$name = (string) ( $fld['attributes']['name'] ?? '' );
				if ( '' === $name ) {
					continue;
				}
				$label        = trim( wp_strip_all_tags( (string) ( $fld['settings']['label'] ?? ( $fld['settings']['admin_field_label'] ?? '' ) ) ) );
				$out[ $name ] = array( '' !== $label ? $label : $name, (string) ( $fld['element'] ?? '' ) );
			}
		};
		$walk( $decoded['fields'] ?? array() );
		return $out;
	}

	public static function on_fluentform( $entry_id, $form_data, $form ) {
		$eid = (int) $entry_id;
		if ( isset( self::$ff_done[ $eid ] ) || ! SaleOto_Lead_Core::ready() ) {
			return;
		}
		self::$ff_done[ $eid ] = 1;

		$fid = (int) ( is_object( $form ) ? ( $form->id ?? 0 ) : ( $form['id'] ?? 0 ) );
		if ( ! $fid || ! SaleOto_Lead_Core::is_form_enabled( 'fluentform', $fid ) ) {
			return;
		}

		$title  = (string) ( is_object( $form ) ? ( $form->title ?? '' ) : ( $form['title'] ?? '' ) );
		$fields = self::parse_ff_fields( is_object( $form ) ? ( $form->form_fields ?? '' ) : ( $form['form_fields'] ?? '' ) );
		$pid    = absint( $form_data['__fluent_form_embded_post_id'] ?? 0 );
		self::dispatch( 'fluentform', $fid, $title, (array) $form_data, $fields, 'ff-' . $fid . '-' . $eid, $pid, '' );
	}

	/* ===================================================================== */
	/* ====================== 4. ELEMENTOR PRO FORMS ======================= */

	public static function on_elementor( $record ) {
		if ( ! SaleOto_Lead_Core::ready() || ! is_object( $record ) ) {
			return;
		}
		$opt = SaleOto_Lead_Core::opt();
		if ( ( $opt['auto_all']['elementor'] ?? '0' ) !== '1' ) {
			return;
		}

		$title = trim( (string) $record->get_form_settings( 'form_name' ) );
		if ( '' === $title ) {
			$title = 'Elementor Form';
		}

		$skip_raw = trim( (string) ( $opt['el_skip'] ?? '' ) );
		if ( '' !== $skip_raw ) {
			$plain_title = SaleOto_Lead_Core::plain( $title );
			foreach ( explode( ',', $skip_raw ) as $kw ) {
				$kw = SaleOto_Lead_Core::plain( trim( $kw ) );
				if ( '' !== $kw && false !== strpos( $plain_title, $kw ) ) {
					return;
				}
			}
		}

		$raw_fields = (array) $record->get( 'fields' );
		$data       = array();
		$schema     = array();
		foreach ( $raw_fields as $id => $fld ) {
			if ( ! is_array( $fld ) ) {
				continue;
			}
			$key            = (string) ( $fld['id'] ?? $id );
			$data[ $key ]   = $fld['value'] ?? ( $fld['raw_value'] ?? '' );
			$schema[ $key ] = array( (string) ( $fld['title'] ?: $key ), (string) ( $fld['type'] ?? '' ) );
		}

		$fid = sanitize_key( (string) $record->get_form_settings( 'id' ) ) ?: 'el';
		$pid = absint( $record->get_form_settings( 'form_post_id' ) );
		$ext = SaleOto_Lead_Core::extract_fields( $data, $schema );
		$ma  = 'elm-' . $fid . '-' . substr( md5( $ext['sdt'] . '|' . floor( time() / 300 ) ), 0, 12 );
		self::dispatch( 'elementor', $fid, $title, $data, $schema, $ma, $pid, '' );
	}

	/* ===================================================================== */
	/* ========================= 5. GRAVITY FORMS ========================== */

	private static function list_gravity() {
		if ( ! class_exists( 'GFAPI' ) ) {
			return array();
		}
		$forms = GFAPI::get_forms();
		if ( ! is_array( $forms ) ) {
			return array();
		}
		$out = array();
		foreach ( $forms as $form ) {
			$fields = array();
			foreach ( (array) ( $form['fields'] ?? array() ) as $fld ) {
				$id    = (string) ( is_object( $fld ) ? $fld->id : ( $fld['id'] ?? '' ) );
				$label = (string) ( is_object( $fld ) ? $fld->label : ( $fld['label'] ?? '' ) );
				$type  = (string) ( is_object( $fld ) ? $fld->type : ( $fld['type'] ?? '' ) );
				if ( '' !== $id ) {
					$fields[ $id ] = array( '' !== $label ? $label : 'Field #' . $id, $type );
				}
			}
			$out[ (string) $form['id'] ] = array(
				'title'  => (string) ( $form['title'] ?? 'Gravity #' . $form['id'] ),
				'fields' => $fields,
			);
		}
		return $out;
	}

	public static function on_gravity( $entry, $form ) {
		if ( ! SaleOto_Lead_Core::ready() ) {
			return;
		}
		$fid = absint( $form['id'] ?? 0 );
		if ( ! $fid || ! SaleOto_Lead_Core::is_form_enabled( 'gravityforms', $fid ) ) {
			return;
		}

		$data   = array();
		$schema = array();
		foreach ( (array) ( $form['fields'] ?? array() ) as $fld ) {
			$id    = (string) ( is_object( $fld ) ? $fld->id : ( $fld['id'] ?? '' ) );
			$label = (string) ( is_object( $fld ) ? $fld->label : ( $fld['label'] ?? '' ) );
			$type  = (string) ( is_object( $fld ) ? $fld->type : ( $fld['type'] ?? '' ) );
			$inps  = is_object( $fld ) ? ( $fld->inputs ?? null ) : ( $fld['inputs'] ?? null );
			if ( is_array( $inps ) && $inps ) {
				$parts = array();
				foreach ( $inps as $inp ) {
					$sub = (string) ( $inp['id'] ?? '' );
					if ( '' !== $sub && isset( $entry[ $sub ] ) && '' !== trim( (string) $entry[ $sub ] ) ) {
						$parts[] = trim( (string) $entry[ $sub ] );
					}
				}
				$val = implode( ' ', $parts );
			} else {
				$val = (string) ( $entry[ $id ] ?? '' );
			}
			$data[ $id ]   = $val;
			$schema[ $id ] = array( '' !== $label ? $label : 'Field #' . $id, $type );
		}
		$eid = absint( $entry['id'] ?? 0 );
		$url = (string) ( $entry['source_url'] ?? '' );
		self::dispatch( 'gravityforms', $fid, (string) ( $form['title'] ?? 'Gravity Form' ), $data, $schema, 'gf-' . $fid . '-' . $eid, 0, $url );
	}

	/* ===================================================================== */
	/* =========================== 6. FORMINATOR =========================== */

	private static function list_forminator() {
		if ( ! class_exists( 'Forminator_API' ) ) {
			return array();
		}
		$forms = Forminator_API::get_forms( null, 1, 100 );
		if ( ! is_array( $forms ) ) {
			return array();
		}
		$out = array();
		foreach ( $forms as $form ) {
			$fid = (string) ( $form->id ?? '' );
			if ( '' === $fid ) {
				continue;
			}
			$fields = array();
			if ( method_exists( $form, 'get_fields' ) ) {
				foreach ( (array) $form->get_fields() as $fld ) {
					$slug  = (string) ( $fld->slug ?? '' );
					$label = trim( wp_strip_all_tags( (string) ( $fld->raw['field_label'] ?? $slug ) ) );
					$type  = (string) ( $fld->raw['type'] ?? '' );
					if ( '' !== $slug ) {
						$fields[ $slug ] = array( '' !== $label ? $label : $slug, $type );
					}
				}
			}
			$out[ $fid ] = array(
				'title'  => (string) ( $form->settings['formName'] ?? ( $form->name ?? 'Forminator #' . $fid ) ),
				'fields' => $fields,
			);
		}
		return $out;
	}

	public static function on_forminator( $entry, $form_id, $field_data_array ) {
		if ( ! SaleOto_Lead_Core::ready() ) {
			return;
		}
		$fid = absint( $form_id );
		if ( ! $fid || ! SaleOto_Lead_Core::is_form_enabled( 'forminator', $fid ) ) {
			return;
		}

		$forms  = self::list_forminator();
		$schema = $forms[ (string) $fid ]['fields'] ?? array();
		$title  = $forms[ (string) $fid ]['title'] ?? ( 'Forminator #' . $fid );
		$data   = array();
		foreach ( (array) $field_data_array as $item ) {
			if ( ! is_array( $item ) || empty( $item['name'] ) ) {
				continue;
			}
			$data[ (string) $item['name'] ] = $item['value'] ?? '';
		}
		$eid = is_object( $entry ) ? absint( $entry->entry_id ?? 0 ) : 0;
		$ext = SaleOto_Lead_Core::extract_fields( $data, $schema, SaleOto_Lead_Core::get_form_map( 'forminator', $fid ) );
		$ma  = $eid ? ( 'fmn-' . $fid . '-' . $eid ) : ( 'fmn-' . $fid . '-' . substr( md5( $ext['sdt'] . '|' . floor( time() / 300 ) ), 0, 12 ) );
		$url = (string) ( $data['_wp_http_referer'] ?? '' );
		self::dispatch( 'forminator', $fid, $title, $data, $schema, $ma, 0, $url );
	}

	/* ===================================================================== */
	/* ========================== 7. NINJA FORMS =========================== */

	private static function list_ninja() {
		if ( ! function_exists( 'Ninja_Forms' ) ) {
			return array();
		}
		$forms = Ninja_Forms()->form()->get_forms();
		if ( ! is_array( $forms ) ) {
			return array();
		}
		$out = array();
		foreach ( $forms as $form ) {
			$fid    = (string) $form->get_id();
			$fields = array();
			foreach ( (array) Ninja_Forms()->form( $fid )->get_fields() as $fld ) {
				$key   = (string) $fld->get_setting( 'key' );
				$label = (string) $fld->get_setting( 'label' );
				$type  = (string) $fld->get_setting( 'type' );
				if ( '' !== $key && 'submit' !== $type ) {
					$fields[ $key ] = array( '' !== $label ? $label : $key, $type );
				}
			}
			$out[ $fid ] = array(
				'title'  => (string) $form->get_setting( 'title' ) ?: 'Ninja Form #' . $fid,
				'fields' => $fields,
			);
		}
		return $out;
	}

	public static function on_ninja( $form_data ) {
		if ( ! SaleOto_Lead_Core::ready() || ! is_array( $form_data ) ) {
			return;
		}
		$fid = absint( $form_data['form_id'] ?? 0 );
		if ( ! $fid || ! SaleOto_Lead_Core::is_form_enabled( 'ninjaforms', $fid ) ) {
			return;
		}

		$data   = array();
		$schema = array();
		foreach ( (array) ( $form_data['fields'] ?? array() ) as $fld ) {
			if ( ! is_array( $fld ) ) {
				continue;
			}
			$key = (string) ( $fld['key'] ?? ( $fld['id'] ?? '' ) );
			if ( '' === $key || ( $fld['type'] ?? '' ) === 'submit' ) {
				continue;
			}
			$data[ $key ]   = $fld['value'] ?? '';
			$schema[ $key ] = array( (string) ( $fld['label'] ?? $key ), (string) ( $fld['type'] ?? '' ) );
		}
		$title  = (string) ( $form_data['settings']['title'] ?? 'Ninja Form #' . $fid );
		$sub_id = absint( $form_data['actions']['save']['sub_id'] ?? 0 );
		$ext    = SaleOto_Lead_Core::extract_fields( $data, $schema, SaleOto_Lead_Core::get_form_map( 'ninjaforms', $fid ) );
		$ma     = $sub_id ? ( 'nf-' . $fid . '-' . $sub_id ) : ( 'nf-' . $fid . '-' . substr( md5( $ext['sdt'] . '|' . floor( time() / 300 ) ), 0, 12 ) );
		self::dispatch( 'ninjaforms', $fid, $title, $data, $schema, $ma, 0, '' );
	}

	/* ===================================================================== */
	/* ======================== 8. JETFORMBUILDER ========================== */

	private static function list_jetfb() {
		$posts = get_posts(
			array(
				'post_type'      => 'jet-form-builder',
				'post_status'    => 'publish',
				'posts_per_page' => 100,
				'orderby'        => 'ID',
				'order'          => 'DESC',
			)
		);
		$out = array();
		foreach ( $posts as $post ) {
			$fields = array();
			if ( function_exists( 'parse_blocks' ) ) {
				$walk = function ( $blocks ) use ( &$walk, &$fields ) {
					foreach ( (array) $blocks as $block ) {
						$name = (string) ( $block['attrs']['name'] ?? '' );
						if ( '' !== $name ) {
							$label           = trim( wp_strip_all_tags( (string) ( $block['attrs']['label'] ?? $name ) ) );
							$type            = str_replace( 'jet-forms/', '', (string) ( $block['blockName'] ?? '' ) );
							$fields[ $name ] = array( '' !== $label ? $label : $name, $type );
						}
						if ( ! empty( $block['innerBlocks'] ) ) {
							$walk( $block['innerBlocks'] );
						}
					}
				};
				$walk( parse_blocks( (string) $post->post_content ) );
			}
			$out[ (string) $post->ID ] = array(
				'title'  => '' !== $post->post_title ? $post->post_title : 'JetForm #' . $post->ID,
				'fields' => $fields,
			);
		}
		return $out;
	}

	public static function on_jetfb( $handler, $is_success ) {
		if ( ! $is_success || ! SaleOto_Lead_Core::ready() || ! is_object( $handler ) ) {
			return;
		}
		$fid = absint( $handler->form_id ?? 0 );
		if ( ! $fid || ! SaleOto_Lead_Core::is_form_enabled( 'jetfb', $fid ) ) {
			return;
		}

		$data = array();
		if ( function_exists( 'jet_fb_context' ) && is_object( jet_fb_context() ) && method_exists( jet_fb_context(), 'resolve_request' ) ) {
			$data = (array) jet_fb_context()->resolve_request();
		} elseif ( isset( $handler->request_handler ) && is_object( $handler->request_handler ) && isset( $handler->request_handler->_fields ) ) {
			$data = (array) $handler->request_handler->_fields;
		}
		if ( ! $data ) {
			return;
		}

		$forms  = self::list_jetfb();
		$schema = $forms[ (string) $fid ]['fields'] ?? array();
		$title  = $forms[ (string) $fid ]['title'] ?? get_the_title( $fid );
		$ext    = SaleOto_Lead_Core::extract_fields( $data, $schema, SaleOto_Lead_Core::get_form_map( 'jetfb', $fid ) );
		$ma     = 'jfb-' . $fid . '-' . substr( md5( $ext['sdt'] . '|' . floor( time() / 300 ) ), 0, 12 );
		$pid    = absint( $data['__post_id'] ?? 0 );
		$url    = (string) ( $data['__refer'] ?? '' );
		self::dispatch( 'jetfb', $fid, $title, $data, $schema, $ma, $pid, $url );
	}

	/* ===================================================================== */
	/* ======================== 9. FORMIDABLE FORMS ======================== */

	private static function list_formidable() {
		if ( ! class_exists( 'FrmForm' ) || ! class_exists( 'FrmField' ) ) {
			return array();
		}
		$forms = FrmForm::getAll(
			array(
				'is_template' => 0,
				'status'      => 'published',
			),
			'id DESC',
			100
		);
		if ( ! is_array( $forms ) ) {
			return array();
		}
		$out = array();
		foreach ( $forms as $form ) {
			$fields = array();
			foreach ( (array) FrmField::get_all_for_form( $form->id ) as $fld ) {
				$fields[ (string) $fld->id ] = array( (string) ( $fld->name ?: $fld->field_key ), (string) $fld->type );
			}
			$out[ (string) $form->id ] = array(
				'title'  => (string) ( $form->name ?: 'Formidable #' . $form->id ),
				'fields' => $fields,
			);
		}
		return $out;
	}

	public static function on_formidable( $entry_id, $form_id ) {
		if ( ! SaleOto_Lead_Core::ready() ) {
			return;
		}
		$fid = absint( $form_id );
		if ( ! $fid || ! SaleOto_Lead_Core::is_form_enabled( 'formidable', $fid ) || ! class_exists( 'FrmEntry' ) ) {
			return;
		}

		$entry = FrmEntry::getOne( $entry_id, true );
		if ( ! $entry || empty( $entry->metas ) ) {
			return;
		}

		$forms  = self::list_formidable();
		$schema = $forms[ (string) $fid ]['fields'] ?? array();
		$title  = $forms[ (string) $fid ]['title'] ?? ( 'Formidable #' . $fid );
		$data   = array();
		foreach ( (array) $entry->metas as $k => $v ) {
			$data[ (string) $k ] = $v;
		}
		self::dispatch( 'formidable', $fid, $title, $data, $schema, 'frm-' . $fid . '-' . absint( $entry_id ), 0, '' );
	}

	/* ===================================================================== */
	/* =========================== 10. METFORM ============================= */

	private static function list_metform() {
		$posts = get_posts(
			array(
				'post_type'      => 'metform-form',
				'post_status'    => 'publish',
				'posts_per_page' => 100,
				'orderby'        => 'ID',
				'order'          => 'DESC',
			)
		);
		$out = array();
		foreach ( $posts as $post ) {
			$out[ (string) $post->ID ] = array(
				'title'  => '' !== $post->post_title ? $post->post_title : 'MetForm #' . $post->ID,
				'fields' => array(),
			);
		}
		return $out;
	}

	public static function on_metform( $form_id, $form_data, $form_settings ) {
		if ( ! SaleOto_Lead_Core::ready() ) {
			return;
		}
		$fid = absint( $form_id );
		if ( ! $fid || ! SaleOto_Lead_Core::is_form_enabled( 'metform', $fid ) ) {
			return;
		}

		$data  = is_array( $form_data ) ? $form_data : array();
		$title = (string) ( $form_settings['form_title'] ?? get_the_title( $fid ) );
		$ext   = SaleOto_Lead_Core::extract_fields( $data, array(), SaleOto_Lead_Core::get_form_map( 'metform', $fid ) );
		$ma    = 'mf-' . $fid . '-' . substr( md5( $ext['sdt'] . '|' . floor( time() / 300 ) ), 0, 12 );
		self::dispatch( 'metform', $fid, $title, $data, array(), $ma, 0, '' );
	}
}
