<?php
/**
 * 設定ページクラス
 *
 * @package Orectic_SEO_Check
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class CQSEO_Settings {

    /**
     * 設定を登録
     */
    public function register() {
        add_action( 'admin_init', array( $this, 'register_settings' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_settings_assets' ) );
    }

    /**
     * 設定ページ用アセットを読み込み
     *
     * @param string $hook 現在の管理画面フック
     */
    public function enqueue_settings_assets( $hook ) {
        if ( false === strpos( $hook, 'cqseo-settings' ) ) {
            return;
        }

        wp_enqueue_style(
            'cqseo-settings',
            CQSEO_PLUGIN_URL . 'assets/css/settings.css',
            array(),
            CQSEO_VERSION
        );

        wp_enqueue_script(
            'cqseo-settings',
            CQSEO_PLUGIN_URL . 'assets/js/settings.js',
            array(),
            CQSEO_VERSION,
            true
        );

        $settings_data = array(
            'ajaxUrl' => admin_url( 'admin-ajax.php' ),
            'nonce'   => wp_create_nonce( 'cqseo_verify_nonce' ),
            'i18n'    => array(
                'enterKey'     => __( 'Please enter an API key', 'orectic-seo-check' ),
                'verifying'    => __( 'Verifying...', 'orectic-seo-check' ),
                'verifyFailed' => __( 'Verification failed', 'orectic-seo-check' ),
                'networkError' => __( 'Connection error', 'orectic-seo-check' ),
                'copied'       => __( 'Copied', 'orectic-seo-check' ),
                'copyFailed'   => __( 'Copy failed. Select the text and copy it manually.', 'orectic-seo-check' ),
            ),
        );
        if ( current_user_can( 'manage_options' ) ) {
            $api_key = CQSEO_API::get_api_key();
            if ( '' !== $api_key ) {
                $settings_data['mcpKey'] = $api_key;
            }
        }
        wp_localize_script( 'cqseo-settings', 'cqseoSettingsData', $settings_data );
    }

    /**
     * Settings APIで設定フィールドを登録
     */
    public function register_settings() {
        register_setting(
            'cqseo_settings_group',
            'cqseo_api_key',
            array(
                'type'              => 'string',
                'sanitize_callback' => array( 'CQSEO_API', 'sanitize_and_encrypt_api_key' ),
                'default'           => '',
                'show_in_rest'      => false,
            )
        );

        add_settings_section(
            'cqseo_api_section',
            __( 'API Settings', 'orectic-seo-check' ),
            array( $this, 'render_section_description' ),
            'cqseo-settings'
        );

        add_settings_field(
            'cqseo_api_key',
            __( 'API Key', 'orectic-seo-check' ),
            array( $this, 'render_api_key_field' ),
            'cqseo-settings',
            'cqseo_api_section'
        );
    }

    /**
     * セクション説明を表示
     */
    public function render_section_description() {
        echo '<p>' . esc_html__( 'Set an API key to use your plan\'s check quota. Without a key, you can use the free tier (up to 3 checks).', 'orectic-seo-check' ) . '</p>';
    }

    /**
     * APIキー入力フィールドを表示
     */
    public function render_api_key_field() {
        $api_key = CQSEO_API::get_api_key();
        ?>
        <input
            type="password"
            name="cqseo_api_key"
            id="cqseo_api_key"
            value="<?php echo esc_attr( $api_key ); ?>"
            class="regular-text"
            autocomplete="off"
            placeholder="<?php echo esc_attr__( 'Enter API key (optional)', 'orectic-seo-check' ); ?>"
        />
        <button type="button" id="cqseo-verify-key" class="button" style="margin-left: 8px;">
            <?php echo esc_html__( 'Verify', 'orectic-seo-check' ); ?>
        </button>
        <span id="cqseo-verify-result" style="margin-left: 8px;"></span>
        <p class="description">
            <?php
            $allowed_html = array(
                'a' => array(
                    'href'   => array(),
                    'target' => array(),
                    'rel'    => array(),
                ),
            );
            echo wp_kses(
                sprintf(
                    /* translators: %s: CodeQuest URL */
                    __( 'You can get an API key at %s.', 'orectic-seo-check' ),
                    '<a href="https://seo.codequest.work" target="_blank" rel="noopener noreferrer">seo.codequest.work</a>'
                ),
                $allowed_html
            );
            ?>
        </p>
        <?php
    }

    /**
     * 設定ページをレンダリング
     */
    public function render_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        ?>
        <div class="wrap">
            <h1><?php echo esc_html__( 'ORECTIC SEO CHECK Settings', 'orectic-seo-check' ); ?></h1>
            <form method="post" action="options.php">
                <?php
                settings_fields( 'cqseo_settings_group' );
                do_settings_sections( 'cqseo-settings' );
                submit_button();
                ?>
            </form>
            <?php $this->render_mcp_settings(); ?>
        </div>
        <?php
    }

    private function render_mcp_settings() {
        $api_key = CQSEO_API::get_api_key();
        $language = 0 === strpos( get_locale(), 'ja' ) ? 'ja' : 'en';
        $base_url = 'https://seo.codequest.work/' . $language;
        $utm = 'utm_source=wp-plugin&utm_medium=mcp-settings';
        $campaign = '&utm_campaign=wp-plugin-v1';
        $guide_url = $base_url . '/api-guide?' . $utm . $campaign;
        $signup_url = $base_url . '/signup?' . $utm . '-signup' . $campaign;
        ?>
        <div class="cqseo-mcp">
            <h2><?php echo esc_html__( 'Use from AI (MCP)', 'orectic-seo-check' ); ?></h2>
            <p><?php echo esc_html__( 'Connect Direbase to an AI that supports MCP (Claude Code, Cursor, Claude Desktop, etc.). Then just ask “Check this URL with Direbase” and the AI gets the diagnosis and fix code.', 'orectic-seo-check' ); ?></p>
            <p><?php echo esc_html__( 'Checks from AI use the same monthly quota as this plugin\'s checks with this API key (Free plan: 3 per month). Getting fix code does not use a check.', 'orectic-seo-check' ); ?></p>
            <p><?php echo esc_html__( 'Do not paste your API key into AI chats or commit it to a repository.', 'orectic-seo-check' ); ?></p>
            <?php if ( '' === $api_key ) : ?>
                <p><?php echo esc_html__( 'Save an API key above to show the connection settings. API keys are available on every plan, including Free.', 'orectic-seo-check' ); ?></p>
                <p><a href="<?php echo esc_url( $signup_url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__( 'Create a free account', 'orectic-seo-check' ); ?></a></p>
            <?php else : ?>
                <?php $this->render_mcp_connection( $api_key ); ?>
            <?php endif; ?>
            <p><a href="<?php echo esc_url( $guide_url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__( 'See the Direbase guide for details', 'orectic-seo-check' ); ?></a></p>
        </div>
        <?php
    }

    private function render_mcp_connection( $api_key ) {
        $masked_key = '••••••••';
        if ( strlen( $api_key ) > 12 ) {
            $masked_key = substr( $api_key, 0, 4 ) . $masked_key . substr( $api_key, -4 );
        }

        $tabs = array(
            'claude-code'    => __( 'Claude Code', 'orectic-seo-check' ),
            'cursor'         => __( 'Cursor', 'orectic-seo-check' ),
            'claude-desktop' => __( 'Claude Desktop', 'orectic-seo-check' ),
            'other'          => __( 'Other', 'orectic-seo-check' ),
        );
        $cursor_config = array(
            'url'     => CQSEO_MCP_URL,
            'headers' => array( 'X-API-Key' => '__CQSEO_KEY__' ),
        );
        $desktop_config = array(
            'command' => 'npx',
            'args'    => array( '-y', 'mcp-remote', CQSEO_MCP_URL, '--header', 'X-API-Key:${DIREBASE_API_KEY}' ),
            'env'     => array( 'DIREBASE_API_KEY' => '__CQSEO_KEY__' ),
        );
        $other_values = array(
            /* translators: %s: Direbase MCP server URL */
            sprintf( __( 'MCP server URL: %s', 'orectic-seo-check' ), CQSEO_MCP_URL ),
            __( 'Transport: Streamable HTTP', 'orectic-seo-check' ),
            __( 'Header: X-API-Key: <your API key>', 'orectic-seo-check' ),
        );
        ?>
        <p>
            <?php echo esc_html__( 'Your API key:', 'orectic-seo-check' ); ?>
            <code><?php echo esc_html( $masked_key ); ?></code>
            <button type="button" class="button" id="cqseo-mcp-copy-key"><?php echo esc_html__( 'Copy API key', 'orectic-seo-check' ); ?></button>
        </p>
        <div role="tablist" aria-label="<?php echo esc_attr( __( 'Use from AI (MCP)', 'orectic-seo-check' ) ); ?>" class="cqseo-mcp-tabs">
            <?php foreach ( $tabs as $id => $label ) : ?>
                <?php $selected = 'claude-code' === $id; ?>
                <button type="button" role="tab" id="cqseo-mcp-tab-<?php echo esc_attr( $id ); ?>" aria-controls="cqseo-mcp-panel-<?php echo esc_attr( $id ); ?>" aria-selected="<?php echo esc_attr( $selected ? 'true' : 'false' ); ?>" tabindex="<?php echo esc_attr( $selected ? '0' : '-1' ); ?>"><?php echo esc_html( $label ); ?></button>
            <?php endforeach; ?>
        </div>
        <div role="tabpanel" id="cqseo-mcp-panel-claude-code" aria-labelledby="cqseo-mcp-tab-claude-code" tabindex="0">
            <p><?php echo esc_html__( '1. Save the key on your computer (Mac terminal). Run this command, then paste the key when asked (use “Copy API key” above). The key is not shown or kept in history.', 'orectic-seo-check' ); ?></p>
            <?php $this->render_mcp_code( 'read -rs "k?Direbase API key, then Enter: " && echo "export DIREBASE_API_KEY=$k" >> ~/.zshrc && unset k && echo Saved' ); ?>
            <p><?php echo esc_html__( '2. Open a new terminal window and register Direbase once:', 'orectic-seo-check' ); ?></p>
            <?php $this->render_mcp_code( 'claude mcp add --transport http --scope user direbase ' . CQSEO_MCP_URL . ' --header "X-API-Key: $DIREBASE_API_KEY"' ); ?>
            <p><?php echo esc_html__( 'Restart Claude Code after registering. If you reissue the key, run claude mcp remove direbase first, then repeat.', 'orectic-seo-check' ); ?></p>
        </div>
        <div role="tabpanel" id="cqseo-mcp-panel-cursor" aria-labelledby="cqseo-mcp-tab-cursor" tabindex="0" hidden>
            <p><?php echo esc_html__( 'Add this to ~/.cursor/mcp.json (or the MCP settings of another AI that uses the same format).', 'orectic-seo-check' ); ?></p>
            <?php $this->render_mcp_code( $this->format_mcp_config( $cursor_config ), $masked_key ); ?>
        </div>
        <div role="tabpanel" id="cqseo-mcp-panel-claude-desktop" aria-labelledby="cqseo-mcp-tab-claude-desktop" tabindex="0" hidden>
            <p><?php echo esc_html__( 'Add this to claude_desktop_config.json (Mac: ~/Library/Application Support/Claude/, Windows: %APPDATA%\\Claude\\), then restart Claude Desktop. Requires Node.js (it uses the mcp-remote package).', 'orectic-seo-check' ); ?></p>
            <?php $this->render_mcp_code( $this->format_mcp_config( $desktop_config ), $masked_key ); ?>
        </div>
        <div role="tabpanel" id="cqseo-mcp-panel-other" aria-labelledby="cqseo-mcp-tab-other" tabindex="0" hidden>
            <p><?php echo esc_html__( 'For other AI tools, use these values.', 'orectic-seo-check' ); ?></p>
            <ul>
                <?php foreach ( $other_values as $value ) : ?>
                    <li><pre class="cqseo-mcp-code"><code><?php echo esc_html( $value ); ?></code></pre></li>
                <?php endforeach; ?>
            </ul>
            <button type="button" class="button" data-cqseo-template="<?php echo esc_attr( implode( "\n", $other_values ) ); ?>"><?php echo esc_html__( 'Copy', 'orectic-seo-check' ); ?></button>
        </div>
        <p><span id="cqseo-mcp-copy-result" aria-live="polite"></span></p>
        <?php
    }

    private function format_mcp_config( $config ) {
        $json = wp_json_encode( array( 'mcpServers' => array( 'direbase' => $config ) ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
        return preg_replace_callback( '/^ +/m', static function ( $indent ) {
            return str_repeat( ' ', (int) ( strlen( $indent[0] ) / 2 ) );
        }, $json );
    }

    private function render_mcp_code( $template, $masked_key = '' ) {
        $display = str_replace( '__CQSEO_KEY__', $masked_key, $template );
        ?>
        <pre class="cqseo-mcp-code" data-cqseo-template="<?php echo esc_attr( $template ); ?>"><code><?php echo esc_html( $display ); ?></code></pre>
        <button type="button" class="button cqseo-mcp-copy"><?php echo esc_html__( 'Copy', 'orectic-seo-check' ); ?></button>
        <?php
    }
}
