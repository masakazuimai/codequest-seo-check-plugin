<?php
/**
 * API通信クラス
 *
 * @package Orectic_SEO_Check
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class CQSEO_API {

    /**
     * 暗号化済み値を識別するプレフィックス
     */
    const ENCRYPTED_PREFIX = 'ocs1:';

    /**
     * 保存済みAPIキーを取得（暗号化されていれば復号、平文ならそのまま返却）
     *
     * @return string APIキー（未設定時は空文字）
     */
    public static function get_api_key() {
        $stored = (string) get_option( 'cqseo_api_key', '' );
        if ( '' === $stored ) {
            return '';
        }
        if ( 0 === strpos( $stored, self::ENCRYPTED_PREFIX ) ) {
            return self::decrypt( substr( $stored, strlen( self::ENCRYPTED_PREFIX ) ) );
        }
        return $stored;
    }

    /**
     * APIキー保存時のサニタイズ＋暗号化コールバック
     *
     * @param string $value 入力されたAPIキー
     * @return string 暗号化済み文字列（または空文字）
     */
    public static function sanitize_and_encrypt_api_key( $value ) {
        $value = sanitize_text_field( $value );
        if ( '' === $value ) {
            return '';
        }
        $encrypted = self::encrypt( $value );
        return '' !== $encrypted ? self::ENCRYPTED_PREFIX . $encrypted : '';
    }

    /**
     * 暗号化キーを生成（AUTH_KEY/SECURE_AUTH_KEY 由来）
     *
     * @return string 32バイト鍵
     */
    private static function get_encryption_key() {
        $secret = ( defined( 'AUTH_KEY' ) ? AUTH_KEY : '' ) . ( defined( 'SECURE_AUTH_KEY' ) ? SECURE_AUTH_KEY : '' );
        return hash( 'sha256', $secret, true );
    }

    /**
     * 文字列を暗号化（AES-256-CBC）
     *
     * @param string $plain 平文
     * @return string base64エンコード済み暗号文（失敗時は空文字）
     */
    private static function encrypt( $plain ) {
        if ( ! function_exists( 'openssl_encrypt' ) ) {
            return '';
        }
        $iv         = openssl_random_pseudo_bytes( 16 );
        $ciphertext = openssl_encrypt( $plain, 'AES-256-CBC', self::get_encryption_key(), OPENSSL_RAW_DATA, $iv );
        if ( false === $ciphertext ) {
            return '';
        }
        return base64_encode( $iv . $ciphertext );
    }

    /**
     * 文字列を復号
     *
     * @param string $encoded base64エンコード済み暗号文
     * @return string 平文（失敗時は空文字）
     */
    private static function decrypt( $encoded ) {
        if ( ! function_exists( 'openssl_decrypt' ) ) {
            return '';
        }
        $raw = base64_decode( $encoded, true );
        if ( false === $raw || strlen( $raw ) < 17 ) {
            return '';
        }
        $iv         = substr( $raw, 0, 16 );
        $ciphertext = substr( $raw, 16 );
        $plain      = openssl_decrypt( $ciphertext, 'AES-256-CBC', self::get_encryption_key(), OPENSSL_RAW_DATA, $iv );
        return false !== $plain ? $plain : '';
    }

    /**
     * ユーザープロフィール（プラン情報）を取得
     *
     * @param string $api_key 検証対象のAPIキー。未指定時は保存済みのキーを使用。
     * @param int    $timeout リクエストタイムアウト秒数
     * @return array|WP_Error プロフィールデータまたはエラー
     */
    public function get_user_profile( $api_key = '', $timeout = 5 ) {
        $api_key = '' !== $api_key ? $api_key : self::get_api_key();

        if ( empty( $api_key ) ) {
            return new WP_Error( 'cqseo_no_api_key', __( 'No API key has been set.', 'orectic-seo-check' ) );
        }

        $response = wp_remote_get(
            CQSEO_API_BASE . '/user/profile',
            array(
                'headers' => array( 'X-API-Key' => $api_key ),
                'timeout' => $timeout,
            )
        );

        if ( is_wp_error( $response ) ) {
            return new WP_Error( 'cqseo_api_error', __( 'API connection error', 'orectic-seo-check' ) );
        }

        $code = wp_remote_retrieve_response_code( $response );
        if ( 200 !== $code ) {
            return new WP_Error( 'cqseo_api_error', __( 'The API key is invalid', 'orectic-seo-check' ) );
        }

        $body = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( ! is_array( $body ) ) {
            return new WP_Error( 'cqseo_api_error', __( 'Failed to parse API response.', 'orectic-seo-check' ) );
        }

        return $body;
    }

    /**
     * SEO診断APIにリクエストを送信
     *
     * @param string $url 診断対象URL
     * @return array|WP_Error 診断結果またはエラー
     */
    public function check( $url ) {
        $api_key = self::get_api_key();
        $locale  = $this->get_locale();

        $headers = array(
            'Content-Type'    => 'application/json',
            'Accept-Language' => $locale,
        );

        if ( ! empty( $api_key ) ) {
            $headers['X-API-Key'] = $api_key;
        }

        $response = wp_remote_post(
            CQSEO_API_BASE . '/check',
            array(
                'headers' => $headers,
                'body'    => wp_json_encode( array( 'url' => $url, 'locale' => $locale ) ),
                'timeout' => 60,
            )
        );

        if ( is_wp_error( $response ) ) {
            return new WP_Error(
                'cqseo_api_error',
                __( 'An API connection error occurred. Please try again later.', 'orectic-seo-check' )
            );
        }

        $code = wp_remote_retrieve_response_code( $response );
        $body = wp_remote_retrieve_body( $response );
        $data = json_decode( $body, true );

        if ( 200 !== $code ) {
            $api_msg = isset( $data['error'] ) ? $data['error'] : ( isset( $data['message'] ) ? $data['message'] : '' );
            $message = ! empty( $api_msg ) ? sanitize_text_field( $api_msg ) : __( 'An unknown error occurred.', 'orectic-seo-check' );
            if ( 429 === $code ) {
                $upgrade_url = isset( $data['upgradeUrl'] ) && is_string( $data['upgradeUrl'] ) ? esc_url_raw( $data['upgradeUrl'] ) : '';
                $parts       = wp_parse_url( $upgrade_url );
                if ( ! isset( $parts['scheme'], $parts['host'] ) || 'https' !== strtolower( $parts['scheme'] ) || 'seo.codequest.work' !== strtolower( $parts['host'] ) ) {
                    $upgrade_url = 'https://seo.codequest.work/' . $locale . '/pricing';
                }

                return new WP_Error( 'cqseo_api_error', $message, array( 'status' => 429, 'upgrade_url' => $upgrade_url ) );
            }
            return new WP_Error( 'cqseo_api_error', $message );
        }

        if ( null === $data ) {
            return new WP_Error( 'cqseo_api_error', __( 'Failed to parse API response.', 'orectic-seo-check' ) );
        }

        return $this->sanitize_response( $data );
    }

    /**
     * APIレスポンスをサニタイズ
     *
     * @param array $data APIレスポンスデータ
     * @return array サニタイズ済みデータ
     */
    private function sanitize_response( $data ) {
        $sanitized = array(
            'url'        => isset( $data['url'] ) ? esc_url_raw( $data['url'] ) : '',
            'score'      => isset( $data['score'] ) ? absint( $data['score'] ) : 0,
            'maxScore'   => isset( $data['maxScore'] ) ? absint( $data['maxScore'] ) : 100,
            'categories' => array(),
            'layers'     => array(),
            'checks'     => array(),
        );

        $valid_categories = array( 'structured_data', 'basic_seo', 'content', 'technical' );
        $valid_layers     = array( 'ranking', 'serp', 'technical' );

        if ( isset( $data['categories'] ) && is_array( $data['categories'] ) ) {
            foreach ( $valid_categories as $cat_key ) {
                if ( isset( $data['categories'][ $cat_key ] ) ) {
                    $sanitized['categories'][ $cat_key ] = array(
                        'score' => absint( $data['categories'][ $cat_key ]['score'] ),
                        'max'   => absint( $data['categories'][ $cat_key ]['max'] ),
                    );
                }
            }
        }

        if ( isset( $data['layers'] ) && is_array( $data['layers'] ) ) {
            foreach ( $valid_layers as $layer_key ) {
                if ( isset( $data['layers'][ $layer_key ] ) ) {
                    $sanitized['layers'][ $layer_key ] = array(
                        'score' => absint( $data['layers'][ $layer_key ]['score'] ),
                        'max'   => absint( $data['layers'][ $layer_key ]['max'] ),
                    );
                }
            }
        }

        if ( isset( $data['checks'] ) && is_array( $data['checks'] ) ) {
            foreach ( $data['checks'] as $check ) {
                $sanitized['checks'][] = array(
                    'id'         => isset( $check['id'] ) ? sanitize_text_field( $check['id'] ) : '',
                    'name'       => isset( $check['name'] ) ? sanitize_text_field( $check['name'] ) : '',
                    'category'   => isset( $check['category'] ) && in_array( $check['category'], $valid_categories, true )
                        ? $check['category']
                        : '',
                    'layer'      => isset( $check['layer'] ) && in_array( $check['layer'], $valid_layers, true )
                        ? $check['layer']
                        : 'technical',
                    'status'     => isset( $check['status'] ) && in_array( $check['status'], array( 'good', 'warning', 'error' ), true )
                        ? $check['status']
                        : 'error',
                    'score'      => isset( $check['score'] ) ? intval( $check['score'] ) : 0,
                    'max_score'  => isset( $check['max_score'] ) ? absint( $check['max_score'] ) : 0,
                    'value'      => isset( $check['value'] ) ? sanitize_text_field( $check['value'] ) : '',
                    'message'    => isset( $check['message'] ) ? sanitize_text_field( $check['message'] ) : '',
                    'suggestion' => isset( $check['suggestion'] ) ? sanitize_text_field( $check['suggestion'] ) : null,
                );
            }
        }

        if ( isset( $data['spamWarnings'] ) && is_array( $data['spamWarnings'] ) ) {
            $sanitized['spamWarnings'] = array();
            foreach ( $data['spamWarnings'] as $warning ) {
                $sanitized['spamWarnings'][] = array(
                    'type'    => isset( $warning['type'] ) ? sanitize_text_field( $warning['type'] ) : '',
                    'message' => isset( $warning['message'] ) ? sanitize_text_field( $warning['message'] ) : '',
                );
            }
        }

        if ( isset( $data['anonymousUsed'] ) ) {
            $sanitized['anonymousUsed'] = absint( $data['anonymousUsed'] );
        }

        return $sanitized;
    }

    /**
     * WordPress言語設定からAPIロケールを取得
     *
     * @return string 'ja' or 'en'
     */
    private function get_locale() {
        $wp_locale = get_locale();
        return ( 0 === strpos( $wp_locale, 'ja' ) ) ? 'ja' : 'en';
    }
}
