<?php
/**
 * Core HMAC-SHA256 lead delivery, asynchronous queue, retry cron, and smart field extraction.
 *
 * @package SaleOto_Lead
 */

defined( 'ABSPATH' ) || exit;

final class SaleOto_Lead_Core {

	const OPT   = 'saleoto_lead_opt';
	const QUEUE = 'saleoto_lead_q';
	const LOG   = 'saleoto_lead_log';
	const CRON  = 'saleoto_lead_cron';
	const LOCK  = 'saleoto_lead_lock';
	const MAX_Q = 300;
	const MAX_L = 20;
	const TTL   = 259200; // 3 days.

	/**
	 * Whether shutdown flush has already been hooked in this request.
	 *
	 * @var bool
	 */
	private static $flush_hooked = false;

	/**
	 * Per-request deduplication map.
	 *
	 * @var array
	 */
	private static $req_dedupe = array();

	/**
	 * Register core hooks.
	 */
	public static function init() {
		add_action( self::CRON, array( __CLASS__, 'flush' ) );
		add_action( 'saleoto_lead_send', array( __CLASS__, 'send_custom' ), 10, 1 );
	}

	/**
	 * Clean scheduled events on plugin deactivation.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON );
	}

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'key'      => '',
			'enabled'  => array(),
			'map'      => array(),
			'auto_all' => array(
				'elementor' => '1',
			),
			'el_skip'  => 'tuyen dung, ung tuyen, noi bo, recruitment, internal',
			'last'     => array(),
			'send'     => array(),
		);
	}

	/**
	 * Read plugin option or a single key from it.
	 *
	 * @param string|null $key Optional option key.
	 * @return mixed
	 */
	public static function opt( $key = null ) {
		$saved = get_option( self::OPT, array() );
		$opt   = wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
		if ( ! is_array( $opt['enabled'] ) ) {
			$opt['enabled'] = array();
		}
		if ( ! is_array( $opt['map'] ) ) {
			$opt['map'] = array();
		}
		if ( ! is_array( $opt['auto_all'] ) ) {
			$opt['auto_all'] = array( 'elementor' => '1' );
		}
		return null === $key ? $opt : ( $opt[ $key ] ?? null );
	}

	/**
	 * Persist settings without autoloading.
	 *
	 * @param array $opt Settings array.
	 */
	public static function save_opt( $opt ) {
		update_option( self::OPT, $opt, false );
	}

	/**
	 * Parse key "xdhl_{id}_{secret}" into [id, secret] or null.
	 *
	 * @param string $key Lead key.
	 * @return array|null
	 */
	public static function parse_key( $key ) {
		return preg_match( '/^xdhl_([a-z0-9]{8,20})_([a-f0-9]{40})$/', trim( (string) $key ), $m )
			? array( $m[1], $m[2] )
			: null;
	}

	/**
	 * Check whether a valid lead key is configured.
	 *
	 * @return bool
	 */
	public static function ready() {
		return (bool) self::parse_key( (string) self::opt( 'key' ) );
	}

	/**
	 * Base REST URL for SaleOto Hub.
	 *
	 * @return string
	 */
	public static function hub() {
		return untrailingslashit( (string) apply_filters( 'saleoto_lead_hub_url', 'https://saleoto.com/wp-json/xdhub/v1' ) );
	}

	/**
	 * Current normalized site hostname without leading www.
	 *
	 * @return string
	 */
	public static function domain() {
		return preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
	}

	/**
	 * Mask a secret key for display in admin inputs.
	 *
	 * @param string $key Lead key.
	 * @return string
	 */
	public static function mask_key( $key ) {
		$key = (string) $key;
		return '' === $key ? '' : substr( $key, 0, 9 ) . '••••••••' . substr( $key, -4 );
	}

	/**
	 * Mask a phone number for delivery logs.
	 *
	 * @param string $phone Normalized phone number.
	 * @return string
	 */
	public static function mask_phone( $phone ) {
		$s = (string) $phone;
		return strlen( $s ) >= 7 ? substr( $s, 0, 3 ) . '***' . substr( $s, -4 ) : '***';
	}

	/**
	 * Send an HMAC-SHA256 signed POST request to saleoto.com.
	 *
	 * @param string $path    API endpoint path ('/web-lead' or '/web-lead/kiem-tra').
	 * @param array  $payload Request payload.
	 * @return array{ok:bool,retry:bool,code:string,msg:string,data:array}
	 */
	public static function request( $path, $payload ) {
		$parsed = self::parse_key( (string) self::opt( 'key' ) );
		if ( ! $parsed ) {
			return array(
				'ok'    => false,
				'retry' => true,
				'code'  => 'no_key',
				'msg'   => __( 'Chưa cấu hình khóa nhận khách.', 'saleoto-lead-sync' ),
				'data'  => array(),
			);
		}

		$body = wp_json_encode(
			array_merge(
				$payload,
				array(
					'web' => self::domain(),
					'ver' => 'saleoto-lead ' . SALEOTO_LEAD_VERSION,
				)
			),
			JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
		);
		$ts  = (string) time();
		$res = wp_remote_post(
			self::hub() . $path,
			array(
				'timeout' => 10,
				'headers' => array(
					'Content-Type' => 'application/json; charset=utf-8',
					'X-XDHL-Id'    => $parsed[0],
					'X-XDHL-Ts'    => $ts,
					'X-XDHL-Sig'   => hash_hmac( 'sha256', $ts . "\n" . $body, $parsed[1] ),
					'X-XDH-Site'   => home_url(),
				),
				'body'    => $body,
			)
		);

		if ( is_wp_error( $res ) ) {
			return array(
				'ok'    => false,
				'retry' => true,
				'code'  => 'network',
				/* translators: %s: WP_Error message */
				'msg'   => sprintf( __( 'Không kết nối được tới saleoto.com: %s', 'saleoto-lead-sync' ), $res->get_error_message() ),
				'data'  => array(),
			);
		}

		$http = (int) wp_remote_retrieve_response_code( $res );
		$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		$data = is_array( $data ) ? $data : array();

		if ( $http >= 200 && $http < 300 ) {
			return array(
				'ok'    => true,
				'retry' => false,
				'code'  => 'ok',
				'msg'   => (string) ( $data['msg'] ?? __( 'Đã chuyển tới app', 'saleoto-lead-sync' ) ),
				'data'  => $data,
			);
		}

		$code = (string) ( $data['code'] ?? 'http_' . $http );
		/* translators: %d: HTTP status code */
		$msg  = (string) ( $data['message'] ?? sprintf( __( 'saleoto.com trả lỗi HTTP %d', 'saleoto-lead-sync' ), $http ) );

		return array(
			'ok'    => false,
			'retry' => 400 !== $http,
			'code'  => $code,
			'msg'   => $msg,
			'data'  => $data,
		);
	}

	/**
	 * Verify connection to saleoto.com without creating any test lead.
	 *
	 * @return array
	 */
	public static function check() {
		$res = self::request( '/web-lead/kiem-tra', array() );
		$opt = self::opt();
		$opt['last'] = array(
			'luc'     => time(),
			'ok'      => $res['ok'] && ! empty( $res['data']['ok'] ),
			'code'    => $res['ok'] ? (string) ( $res['data']['trang_thai'] ?? '' ) : $res['code'],
			'msg'     => $res['msg'],
			'sale'    => (string) ( $res['data']['sale'] ?? '' ),
			'checked' => 1,
		);
		self::save_opt( $opt );
		if ( $opt['last']['ok'] && self::queue_count() ) {
			self::flush( true );
		}
		return $opt['last'];
	}

	/**
	 * Queue a lead for background delivery on shutdown.
	 *
	 * @param array $payload Lead payload.
	 * @return bool
	 */
	public static function push( $payload ) {
		if ( ! self::ready() ) {
			return false;
		}

		$phone = self::phone( $payload['sdt'] ?? '' );
		if ( '' === $phone ) {
			return false;
		}
		$payload['sdt'] = $phone;

		$lead_id = substr( preg_replace( '/[^A-Za-z0-9_.:-]/', '', (string) ( $payload['ma_lead'] ?? '' ) ), 0, 64 );
		if ( '' === $lead_id ) {
			$lead_id = 'sol-' . substr( md5( $phone . '|' . ( $payload['form'] ?? '' ) . '|' . floor( time() / 300 ) ), 0, 16 );
		}
		$payload['ma_lead'] = $lead_id;

		if ( isset( self::$req_dedupe[ $lead_id ] ) ) {
			return false;
		}
		self::$req_dedupe[ $lead_id ] = 1;

		$payload['nguon']   = ( $payload['nguon'] ?? '' ) === 'chatbot' ? 'chatbot' : 'form';
		$payload['ten']     = mb_substr( trim( wp_strip_all_tags( (string) ( $payload['ten'] ?? '' ) ) ), 0, 80 );
		$payload['xe']      = mb_substr( trim( wp_strip_all_tags( (string) ( $payload['xe'] ?? '' ) ) ), 0, 160 );
		$payload['y_dinh']  = mb_substr( trim( wp_strip_all_tags( (string) ( $payload['y_dinh'] ?? '' ) ) ), 0, 60 );
		$payload['form']    = mb_substr( trim( wp_strip_all_tags( (string) ( $payload['form'] ?? '' ) ) ), 0, 120 );
		$payload['trang']   = esc_url_raw( mb_substr( (string) ( $payload['trang'] ?? '' ), 0, 250 ) );
		$payload['ghi_chu'] = mb_substr( trim( wp_strip_all_tags( (string) ( $payload['ghi_chu'] ?? '' ) ) ), 0, 300 );

		$queue   = (array) get_option( self::QUEUE, array() );
		$queue[] = array(
			'p'    => $payload,
			't'    => time(),
			'n'    => 0,
			'next' => 0,
			'err'  => '',
		);
		if ( count( $queue ) > self::MAX_Q ) {
			$queue = array_slice( $queue, -self::MAX_Q );
		}
		update_option( self::QUEUE, array_values( $queue ), false );

		if ( ! self::$flush_hooked ) {
			self::$flush_hooked = true;
			add_action( 'shutdown', array( __CLASS__, 'flush_after_response' ), 99 );
		}
		return true;
	}

	/**
	 * Queue a lead submitted via custom developer code.
	 *
	 * @param array $data Custom lead fields.
	 * @return bool
	 */
	public static function send_custom( $data ) {
		if ( ! is_array( $data ) ) {
			return false;
		}
		$title = (string) ( $data['form'] ?? __( 'Form tùy chỉnh', 'saleoto-lead-sync' ) );
		$page  = (string) ( $data['trang'] ?? '' );
		if ( '' === $page ) {
			$ref  = wp_get_referer();
			$page = is_string( $ref ) ? esc_url_raw( $ref ) : '';
		}
		$car = (string) ( $data['xe'] ?? '' );
		if ( '' === $car && '' !== $page ) {
			$car = self::guess_car_from_page( 0, $page );
		}
		return self::push(
			array(
				'nguon'   => (string) ( $data['nguon'] ?? 'form' ),
				'ma_lead' => (string) ( $data['ma_lead'] ?? '' ),
				'sdt'     => (string) ( $data['sdt'] ?? ( $data['phone'] ?? '' ) ),
				'ten'     => (string) ( $data['ten'] ?? ( $data['name'] ?? '' ) ),
				'xe'      => $car,
				'y_dinh'  => (string) ( $data['y_dinh'] ?? self::detect_intent( $title . ' ' . ( $data['ghi_chu'] ?? '' ) ) ),
				'form'    => $title,
				'trang'   => $page,
				'ghi_chu' => (string) ( $data['ghi_chu'] ?? ( $data['note'] ?? '' ) ),
			)
		);
	}

	/**
	 * Flush queue after HTTP response is sent to visitor.
	 */
	public static function flush_after_response() {
		if ( function_exists( 'fastcgi_finish_request' ) ) {
			fastcgi_finish_request();
		} elseif ( function_exists( 'litespeed_finish_request' ) ) {
			litespeed_finish_request();
		}
		self::flush();
	}

	/**
	 * Deliver up to 20 due leads from the retry queue.
	 *
	 * @param bool $force Send immediately ignoring backoff timers.
	 */
	public static function flush( $force = false ) {
		if ( get_transient( self::LOCK ) ) {
			return;
		}
		set_transient( self::LOCK, 1, 60 );

		$queue = (array) get_option( self::QUEUE, array() );
		$keep  = array();
		$sent  = 0;
		$now   = time();
		$opt   = self::opt();

		foreach ( $queue as $item ) {
			if ( ! is_array( $item ) || empty( $item['p'] ) ) {
				continue;
			}
			if ( $now - (int) $item['t'] > self::TTL ) {
				continue;
			}
			if ( $sent >= 20 || ( ! $force && (int) $item['next'] > $now ) ) {
				$keep[] = $item;
				continue;
			}
			++$sent;
			$res = self::request( '/web-lead', $item['p'] );
			$opt['send'] = array(
				'luc'  => $now,
				'ok'   => $res['ok'],
				'code' => $res['code'],
				'msg'  => $res['msg'],
			);
			self::add_log(
				array(
					'luc'  => $now,
					'form' => (string) ( $item['p']['form'] ?? '' ),
					'sdt'  => self::mask_phone( (string) ( $item['p']['sdt'] ?? '' ) ),
					'ok'   => $res['ok'],
					'msg'  => $res['ok']
						? ( ! empty( $res['data']['trung'] ) ? __( 'Đã gửi trước đó (trùng lặp)', 'saleoto-lead-sync' ) : __( 'Đã chuyển tới app', 'saleoto-lead-sync' ) )
						: $res['msg'],
				)
			);
			if ( $res['ok'] || ! $res['retry'] ) {
				continue;
			}

			++$item['n'];
			$item['err']  = $res['msg'];
			$item['next'] = $now + min( 6 * HOUR_IN_SECONDS, 300 * ( 2 ** min( 6, $item['n'] - 1 ) ) );
			$keep[]       = $item;
		}

		update_option( self::QUEUE, $keep, false );
		self::save_opt( $opt );
		delete_transient( self::LOCK );

		wp_clear_scheduled_hook( self::CRON );
		if ( $keep ) {
			$next = min(
				array_map(
					function ( $entry ) {
						return (int) $entry['next'];
					},
					$keep
				)
			);
			wp_schedule_single_event( max( time() + 60, $next ), self::CRON );
		}
	}

	/**
	 * Number of queued leads awaiting retry.
	 *
	 * @return int
	 */
	public static function queue_count() {
		return count( (array) get_option( self::QUEUE, array() ) );
	}

	/**
	 * Append a masked entry to the recent delivery log.
	 *
	 * @param array $entry Log entry.
	 */
	private static function add_log( $entry ) {
		$log = (array) get_option( self::LOG, array() );
		array_unshift( $log, $entry );
		if ( count( $log ) > self::MAX_L ) {
			$log = array_slice( $log, 0, self::MAX_L );
		}
		update_option( self::LOG, $log, false );
	}

	/**
	 * Get recent masked delivery logs.
	 *
	 * @return array
	 */
	public static function get_logs() {
		$log = get_option( self::LOG, array() );
		return is_array( $log ) ? $log : array();
	}

	/**
	 * Normalize a Vietnamese 10-digit mobile number (03/05/07/08/09xxxxxxxx).
	 *
	 * @param string $raw Raw input.
	 * @return string Normalized phone or empty string.
	 */
	public static function phone( $raw ) {
		$p = preg_replace( '/[^\d+]/', '', (string) $raw );
		$p = preg_replace( '/^(\+?84)/', '0', $p );
		return preg_match( '/^0[35789]\d{8}$/', $p ) ? $p : '';
	}

	/**
	 * Flatten nested array/string field values into plain text.
	 *
	 * @param mixed $val Field value.
	 * @return string
	 */
	public static function flat( $val ) {
		if ( is_array( $val ) ) {
			$val = implode( ' ', array_filter( array_map( array( __CLASS__, 'flat' ), $val ), 'strlen' ) );
		}
		return trim( wp_strip_all_tags( (string) $val ) );
	}

	/**
	 * Convert Vietnamese/accented text to lowercase ASCII for pattern matching.
	 *
	 * @param string $text Input text.
	 * @return string
	 */
	public static function plain( $text ) {
		return strtolower( remove_accents( (string) $text ) );
	}

	/**
	 * Extract phone, customer name, vehicle model, and notes from form submission data.
	 *
	 * @param array $data   Submission data [key => value].
	 * @param array $fields Field metadata [key => [label, type]].
	 * @param array $map    Optional manual mapping [phone, name, car].
	 * @return array{sdt:string,ten:string,xe:string,ghi_chu:string}
	 */
	public static function extract_fields( $data, $fields = array(), $map = array() ) {
		$used = array();
		$pick = function ( $want, $test ) use ( $data, $fields, &$used ) {
			if ( '' !== $want && isset( $data[ $want ] ) ) {
				$used[ $want ] = 1;
				return $want;
			}
			foreach ( $data as $k => $v ) {
				if ( isset( $used[ $k ] ) || 0 === strpos( (string) $k, '_' ) ) {
					continue;
				}
				$lab = $fields[ $k ][0] ?? $k;
				$el  = strtolower( (string) ( $fields[ $k ][1] ?? '' ) );
				if ( $test( (string) $k, self::plain( $k . ' ' . $lab ), $el, $v ) ) {
					$used[ $k ] = 1;
					return $k;
				}
			}
			return '';
		};

		$ph = $pick(
			(string) ( $map['phone'] ?? '' ),
			function ( $k, $s, $el, $v ) {
				$is_ph_type = in_array( $el, array( 'phone', 'tel', 'phone-1', 'mf-telephone' ), true );
				$is_ph_name = (bool) preg_match( '/phone|sdt|so_?dt|so_?dien|dien_?thoai|so dien|dien thoai|mobile|zalo|\btel\b|hotline/', $s );
				return ( $is_ph_type || $is_ph_name ) && '' !== self::phone( self::flat( $v ) );
			}
		);
		if ( '' === $ph ) {
			$ph = $pick(
				'',
				function ( $k, $s, $el, $v ) {
					if ( in_array( $el, array( 'email', 'url', 'hidden', 'input_hidden' ), true ) ) {
						return false;
					}
					return '' !== self::phone( self::flat( $v ) );
				}
			);
		}

		$nm = $pick(
			(string) ( $map['name'] ?? '' ),
			function ( $k, $s, $el ) {
				if ( in_array( $el, array( 'input_name', 'name', 'name-1' ), true ) ) {
					return true;
				}
				return (bool) preg_match( '/(^|[\s_-])(names?|ho_?ten|ho ten|ho va ten|ten|ten ban|full_?name|your_?name|khach|quy danh|xung ho)([\s_-]|$)/', $s )
					&& ! preg_match( '/xe|dong|email|mail|dai ly|showroom|tinh|thanh pho/', $s );
			}
		);

		$cr = $pick(
			(string) ( $map['car'] ?? '' ),
			function ( $k, $s ) {
				return (bool) preg_match( '/(^|[\s_-])(xe|dong_?xe|dong xe|mau_?xe|mau xe|loai xe|model|car|vehicle|phien_?ban|phien ban|san_?pham|san pham|chon xe|quan tam)([\s_-]|$)/', $s );
			}
		);

		$name = '';
		if ( '' !== $nm ) {
			$v    = $data[ $nm ];
			$name = is_array( $v )
				? ( self::flat( array( $v['first_name'] ?? ( $v['first'] ?? '' ), $v['middle_name'] ?? ( $v['middle'] ?? '' ), $v['last_name'] ?? ( $v['last'] ?? '' ) ) ) ?: self::flat( $v ) )
				: self::flat( $v );
		}

		$skip_els = array( 'recaptcha', 'hcaptcha', 'turnstile', 'captcha', 'gdpr_agreement', 'gdpr', 'terms_and_condition', 'acceptance', 'input_hidden', 'hidden', 'submit', 'html', 'section', 'pagebreak', 'divider' );
		$note     = array();
		foreach ( $data as $k => $v ) {
			if ( isset( $used[ $k ] ) || 0 === strpos( (string) $k, '_' ) ) {
				continue;
			}
			$el = strtolower( (string) ( $fields[ $k ][1] ?? '' ) );
			if ( in_array( $el, $skip_els, true ) ) {
				continue;
			}
			$val = self::flat( $v );
			if ( '' === $val ) {
				continue;
			}
			$label  = (string) ( $fields[ $k ][0] ?? $k );
			$note[] = $label . ': ' . $val;
		}

		return array(
			'sdt'     => '' !== $ph ? self::phone( self::flat( $data[ $ph ] ) ) : '',
			'ten'     => mb_substr( $name, 0, 80 ),
			'xe'      => '' !== $cr ? mb_substr( self::flat( $data[ $cr ] ), 0, 160 ) : '',
			'ghi_chu' => mb_substr( implode( '; ', $note ), 0, 300 ),
		);
	}

	/**
	 * Detect lead intent label for SaleOto app.
	 *
	 * @param string $text Form title and notes.
	 * @return string
	 */
	public static function detect_intent( $text ) {
		$s = self::plain( $text );
		if ( preg_match( '/tra gop|vay|ngan hang|installment|finance|loan/', $s ) ) {
			return 'Trả góp';
		}
		if ( preg_match( '/lai thu|thu xe|test drive/', $s ) ) {
			return 'Lái thử';
		}
		if ( preg_match( '/dat coc|giu xe|booking|deposit/', $s ) ) {
			return 'Đặt cọc';
		}
		if ( preg_match( '/bao gia|lan banh|gia xe|khuyen mai|uu dai|quote|price/', $s ) ) {
			return 'Báo giá';
		}
		return 'Đăng ký tư vấn';
	}

	/**
	 * Infer vehicle name from the current post/product when a form has no car field.
	 *
	 * @param int    $post_id  Post ID if available.
	 * @param string $page_url Page URL if available.
	 * @return string
	 */
	public static function guess_car_from_page( $post_id = 0, $page_url = '' ) {
		$pid = absint( $post_id );
		if ( ! $pid && '' !== $page_url ) {
			$pid = url_to_postid( $page_url );
		}
		if ( ! $pid ) {
			return '';
		}
		$pt = get_post_type( $pid );
		if ( in_array( $pt, array( 'xe', 'product', 'car', 'vehicle', 'listing', 'san-pham', 'san_pham' ), true ) ) {
			return mb_substr( trim( wp_strip_all_tags( get_the_title( $pid ) ) ), 0, 160 );
		}
		return '';
	}

	/**
	 * Check whether a specific form is enabled for sync.
	 *
	 * @param string     $provider Provider slug.
	 * @param string|int $form_id  Form ID.
	 * @return bool
	 */
	public static function is_form_enabled( $provider, $form_id ) {
		$enabled = self::opt( 'enabled' );
		$ids     = array_map( 'strval', (array) ( $enabled[ $provider ] ?? array() ) );
		return in_array( (string) $form_id, $ids, true );
	}

	/**
	 * Get optional manual field mapping for a specific form.
	 *
	 * @param string     $provider Provider slug.
	 * @param string|int $form_id  Form ID.
	 * @return array
	 */
	public static function get_form_map( $provider, $form_id ) {
		$map = self::opt( 'map' );
		return (array) ( $map[ $provider ][ (string) $form_id ] ?? array() );
	}
}
