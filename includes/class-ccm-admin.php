<?php
defined( 'ABSPATH' ) || exit;

class CCM_Admin {
    private $s;

    public function __construct( $settings ) {
        $this->s = $settings;
        add_action( 'admin_menu', array( $this, 'menu' ) );
        add_action( 'admin_post_ccm_save',    array( $this, 'save' ) );
        add_action( 'admin_post_ccm_scan',    array( $this, 'queue_scan' ) );
        add_action( 'admin_post_ccm_export',  array( $this, 'export_csv' ) );
        add_action( 'admin_post_ccm_regen_token', array( $this, 'regen_token' ) );
        add_action( 'admin_post_ccm_legal_save', array( $this, 'save_legal' ) );
        add_action( 'admin_post_ccm_purge_logs', array( $this, 'purge_logs' ) );
    }

    public function menu() {
        add_menu_page( 'Consent Suite', 'Consent Suite', 'manage_options', 'consent-suite', array( $this, 'settings_page' ), 'dashicons-privacy' );
        add_submenu_page( 'consent-suite', 'Cookie-uri', 'Cookie-uri', 'manage_options', 'ccm-cookies', array( $this, 'cookies_page' ) );
        add_submenu_page( 'consent-suite', 'Jurnal de consimțământ', 'Jurnal de consimțământ', 'manage_options', 'ccm-log', array( $this, 'log_page' ) );
        add_submenu_page( 'consent-suite', 'Pagini legale', 'Pagini legale', 'manage_options', 'ccm-legal', array( $this, 'legal_page' ) );
    }

    public function settings_page() {
        if ( ! current_user_can( 'manage_options' ) ) return;
        $s = $this->s; ?>
        <div class="wrap"><h1>Consent Suite</h1>
        <?php if ( isset( $_GET['saved'] ) ) echo '<div class="notice notice-success"><p>Setările au fost salvate.</p></div>'; ?>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
            <?php wp_nonce_field( 'ccm_save' ); ?><input type="hidden" name="action" value="ccm_save">
            <table class="form-table">
                <tr><th>Activat</th><td><label><input type="checkbox" name="s[enabled]" value="1" <?php checked( $s['enabled'] ); ?>> Afișează bannerul de consimțământ</label></td></tr>
                <tr><th>Mod de conformitate</th><td><select name="s[compliance_mode]">
                    <?php foreach ( array( 'gdpr' => 'GDPR / ePrivacy', 'ccpa' => 'CCPA', 'both' => 'GDPR + CCPA' ) as $v => $l ) : ?>
                    <option value="<?php echo $v; ?>" <?php selected( $s['compliance_mode'], $v ); ?>><?php echo $l; ?></option>
                    <?php endforeach; ?></select></td></tr>
                <tr><th>Aspect / poziție</th><td>
                    <select name="s[layout]"><option value="box" <?php selected( $s['layout'], 'box' ); ?>>Caseta</option><option value="bar" <?php selected( $s['layout'], 'bar' ); ?>>Bară pe toată lățimea</option></select>
                    <select name="s[position]"><?php foreach ( array( 'bottom-left','bottom-center','bottom-right','top-left','top-right' ) as $p ) : ?>
                    <option value="<?php echo $p; ?>" <?php selected( $s['position'], $p ); ?>><?php echo $p; ?></option><?php endforeach; ?></select></td></tr>
                <tr><th>Culori</th><td><?php foreach ( array( 'bg' => 'Fundal', 'text' => 'Text', 'btn_bg' => 'Buton', 'btn_text' => 'Text buton' ) as $k => $l ) : ?>
                    <label><?php echo $l; ?> <input type="color" name="s[colors][<?php echo $k; ?>]" value="<?php echo esc_attr( $s['colors'][ $k ] ); ?>"></label> <?php endforeach; ?></td></tr>
                <tr><th>Texte banner</th><td>
                    <input class="regular-text" name="s[texts][title]"   value="<?php echo esc_attr( $s['texts']['title'] ); ?>"><br>
                    <textarea class="large-text" rows="3" name="s[texts][message]"><?php echo esc_textarea( $s['texts']['message'] ); ?></textarea><br>
                    <input class="regular-text" name="s[texts][accept]"  value="<?php echo esc_attr( $s['texts']['accept'] ); ?>">
                    <input class="regular-text" name="s[texts][reject]"  value="<?php echo esc_attr( $s['texts']['reject'] ); ?>">
                    <input class="regular-text" name="s[texts][prefs]"   value="<?php echo esc_attr( $s['texts']['prefs'] ); ?>">
                    <input class="regular-text" name="s[texts][revisit]" value="<?php echo esc_attr( $s['texts']['revisit'] ); ?>">
                    <p class="description">Butonul „Respinge toate” este afișat întotdeauna, atât în banner, cât și în fereastra de preferințe.</p></td></tr>
                <tr><th>Comportament</th><td>
                    <label><input type="checkbox" name="s[block_scripts]" value="1" <?php checked( $s['block_scripts'] ); ?>> Blochează scripturile înainte de consimțământ</label><br>
                    <label><input type="checkbox" name="s[block_iframes]" value="1" <?php checked( $s['block_iframes'] ); ?>> Blochează iframe-urile terțe</label><br>
                    <label><input type="checkbox" name="s[log_consents]"  value="1" <?php checked( $s['log_consents'] ); ?>> Înregistrează consimțămintele</label><br>
                    <label><input type="checkbox" name="s[gcm_enabled]"   value="1" <?php checked( $s['gcm_enabled'] ); ?>> Google Consent Mode v2</label><br>
                    <label><input type="checkbox" name="s[gpc_enabled]"   value="1" <?php checked( $s['gpc_enabled'] ); ?>> Respectă Global Privacy Control (GPC)</label></td></tr>
                <tr><th>Țintire geografică</th><td>
                    <label><input type="checkbox" name="s[geo_enabled]" value="1" <?php checked( $s['geo_enabled'] ); ?>> Afișează bannerul doar în aceste regiuni</label>
                    <input class="regular-text" name="s[geo_regions]" value="<?php echo esc_attr( implode( ',', (array) $s['geo_regions'] ) ); ?>"> <em>(ex. EU,GB,CA — „EU" acoperă toate țările UE)</em></td></tr>
                <tr><th>Reguli personalizate de blocare</th><td>
                    <textarea class="large-text code" rows="4" name="s[custom_rules_raw]" placeholder="cdn.example.com|analytics"><?php
                    echo esc_textarea( implode( "\n", array_map( function ( $r ) { return $r['match'] . '|' . $r['category']; }, (array) $s['custom_rules'] ) ) ); ?></textarea>
                    <p class="description">Câte una pe linie: <code>șablon|categorie</code>. Potrivește src-ul scriptului, corpul scriptului inline sau src-ul iframe-ului.</p></td></tr>
                <tr><th>Versiune consimțământ</th><td>
                    <input type="number" name="s[consent_version]" value="<?php echo (int) $s['consent_version']; ?>" min="1">
                    <p class="description">Mărește pentru a re-cere consimțământul tuturor vizitatorilor (ex. după modificarea politicii).</p></td></tr>
                <tr><th>Valabilitate consimțământ</th><td>
                    <input type="number" name="s[cookie_expiry_days]" value="<?php echo (int) $s['cookie_expiry_days']; ?>" min="30" max="3650" style="width:90px"> zile
                    <p class="description">Cât timp browserul păstrează alegerea vizitatorului înainte de a afișa din nou bannerul.</p></td></tr>
                <tr><th>Păstrare jurnal</th><td>
                    <input type="number" name="s[log_retention_days]" value="<?php echo (int) $s['log_retention_days']; ?>" min="7" max="3650" style="width:90px"> zile
                    <p class="description">Consimțămintele mai vechi sunt șterse automat zilnic. Poți șterge tot jurnalul oricând din <a href="<?php echo esc_url( admin_url( 'admin.php?page=ccm-log' ) ); ?>">Jurnal de consimțământ</a>.</p></td></tr>
                <tr><th>Token scanare</th><td>
                    <input class="large-text code" type="text" readonly value="<?php echo esc_attr( ccm_get_scan_token() ); ?>" onfocus="this.select()">
                    <p class="description">Lipește în <code>config.json</code> al scanerului headless pentru a trimite aici rezultatele scanării.</p>
                </td></tr>
            </table>
            <p><button class="button button-primary">Salvează setările</button></p>
        </form>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
            <?php wp_nonce_field( 'ccm_regen_token' ); ?><input type="hidden" name="action" value="ccm_regen_token">
            <p><button class="button">Regenerează token-ul de scanare</button></p>
        </form>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
            <?php wp_nonce_field( 'ccm_scan' ); ?><input type="hidden" name="action" value="ccm_scan">
            <p><button class="button">Scanează site-ul pentru cookie-uri</button></p>
        </form></div>
        <?php
    }

    public function save() {
        if ( ! current_user_can( 'manage_options' ) ) wp_die();
        check_admin_referer( 'ccm_save' );
        $in = wp_unslash( $_POST['s'] ?? array() );
        $d  = ccm_default_settings();
        $out = $this->s;

        $out['enabled']         = empty( $in['enabled'] ) ? 0 : 1;
        $out['compliance_mode'] = in_array( $in['compliance_mode'] ?? '', array( 'gdpr', 'ccpa', 'both' ), true ) ? $in['compliance_mode'] : 'gdpr';
        $out['layout']          = 'bar' === ( $in['layout'] ?? '' ) ? 'bar' : 'box';
        $out['position']        = sanitize_key( $in['position'] ?? 'bottom-left' );
        foreach ( array( 'bg', 'text', 'btn_bg', 'btn_text' ) as $k )
            $out['colors'][ $k ] = sanitize_hex_color( $in['colors'][ $k ] ?? '' ) ?: $d['colors'][ $k ];
        foreach ( $d['texts'] as $k => $v )
            $out['texts'][ $k ] = sanitize_text_field( $in['texts'][ $k ] ?? $v );
        foreach ( array( 'block_scripts', 'block_iframes', 'log_consents', 'gcm_enabled', 'gpc_enabled', 'geo_enabled' ) as $k )
            $out[ $k ] = empty( $in[ $k ] ) ? 0 : 1;
        $out['geo_regions']        = array_filter( array_map( 'strtoupper', array_map( 'trim', explode( ',', $in['geo_regions'] ?? '' ) ) ) );
        $out['consent_version']    = max( (int) $this->s['consent_version'], absint( $in['consent_version'] ?? 1 ) );
        $out['cookie_expiry_days'] = min( 3650, max( 30, absint( $in['cookie_expiry_days'] ?? 365 ) ) );
        $out['log_retention_days'] = min( 3650, max( 7, absint( $in['log_retention_days'] ?? 180 ) ) );

        $out['custom_rules'] = array();
        foreach ( preg_split( '/\r\n|\r|\n/', $in['custom_rules_raw'] ?? '' ) as $line ) {
            $p = array_map( 'trim', explode( '|', $line ) );
            if ( 2 === count( $p ) && '' !== $p[0] && in_array( $p[1], array( 'necessary', 'functional', 'analytics', 'advertisement' ), true ) )
                $out['custom_rules'][] = array( 'match' => $p[0], 'category' => $p[1] );
        }

        CCM_Plugin::instance()->update_settings( $out );
        CCM_Legal::cleanup_logs();
        wp_safe_redirect( add_query_arg( array( 'page' => 'consent-suite', 'saved' => 1 ), admin_url( 'admin.php' ) ) );
        exit;
    }

    public function cookies_page() {
        if ( ! current_user_can( 'manage_options' ) ) return;
        global $wpdb; $t = $wpdb->prefix . 'ccm_cookies';

        if ( isset( $_POST['ccm_nonce'] ) && check_admin_referer( 'ccm_cookies', 'ccm_nonce' ) ) {
            foreach ( (array) ( $_POST['cat'] ?? array() ) as $id => $cat ) {
                if ( in_array( $cat, array( 'necessary','functional','analytics','advertisement','unclassified' ), true ) )
                    $wpdb->update( $t, array( 'category' => $cat ), array( 'id' => absint( $id ) ) );
            }
            echo '<div class="notice notice-success"><p>Categoriile au fost actualizate.</p></div>';
        }
        $rows = $wpdb->get_results( "SELECT * FROM $t ORDER BY category, name LIMIT 500" ); ?>
        <div class="wrap"><h1>Cookie-uri</h1>
        <p>Scanerul rulează zilnic prin WP-Cron. Cookie-urile setate prin JS de terți pot necesita scanerul headless (vezi documentația). După scanare, regenerează <a href="<?php echo esc_url( admin_url( 'admin.php?page=ccm-legal' ) ); ?>">paginile legale</a> pentru a include cookie-urile noi.</p>
        <form method="post"><?php wp_nonce_field( 'ccm_cookies', 'ccm_nonce' ); ?>
        <table class="widefat striped"><thead><tr><th>Nume</th><th>Furnizor</th><th>Tip</th><th>Expirare</th><th>Categorie</th></tr></thead><tbody>
        <?php foreach ( $rows as $r ) : ?><tr>
            <td><strong><?php echo esc_html( $r->name ); ?></strong><br><small><?php echo esc_html( wp_trim_words( $r->pages, 8 ) ); ?></small></td>
            <td><?php echo esc_html( $r->provider ); ?></td>
            <td><?php echo esc_html( $r->ctype ); ?></td>
            <td><?php echo esc_html( $r->expiry ); ?></td>
            <td><select name="cat[<?php echo (int) $r->id; ?>]"><?php
                foreach ( array( 'necessary'=>'Necesare','functional'=>'Funcționale','analytics'=>'Analiză','advertisement'=>'Publicitate','unclassified'=>'Neclasificate' ) as $c => $cl )
                    printf( '<option value="%1$s" %2$s>%3$s</option>', $c, selected( $r->category, $c, false ), $cl ); ?></select></td>
        </tr><?php endforeach; ?></tbody></table>
        <p><button class="button button-primary">Salvează categoriile</button></p></form></div>
        <?php
    }

    public function log_page() {
        if ( ! current_user_can( 'manage_options' ) ) return;
        global $wpdb; $t = $wpdb->prefix . 'ccm_consent_logs';
        $paged = max( 1, absint( $_GET['paged'] ?? 1 ) );
        $per   = 50;
        $total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t" );
        $rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t ORDER BY id DESC LIMIT %d OFFSET %d", $per, ( $paged - 1 ) * $per ) );
        $export = wp_nonce_url( admin_url( 'admin-post.php?action=ccm_export' ), 'ccm_export' );
        $purge  = wp_nonce_url( admin_url( 'admin-post.php?action=ccm_purge_logs' ), 'ccm_purge_logs' ); ?>
        <div class="wrap"><h1>Jurnal de consimțământ
            <a href="<?php echo esc_url( $export ); ?>" class="button">Exportă CSV</a>
            <?php if ( $total ) : ?><a href="<?php echo esc_url( $purge ); ?>" class="button" onclick="return confirm('Ștergi definitiv tot jurnalul de consimțământ? Această acțiune nu poate fi anulată.');">Șterge jurnalul</a><?php endif; ?></h1>
        <?php if ( isset( $_GET['purged'] ) ) : ?><div class="notice notice-success"><p>Jurnalul a fost șters (<?php echo (int) $_GET['purged']; ?> înregistrări).</p></div><?php endif; ?>
        <p>Păstrare automată: <strong><?php echo (int) $this->s['log_retention_days']; ?> zile</strong>. Înregistrări: <?php echo (int) $total; ?>.</p>
        <table class="widefat striped"><thead><tr><th>Dată</th><th>Acțiune</th><th>Categorii (F/A/D)</th><th>Regiune</th><th>ID utilizator</th><th>Vers. consimțământ</th></tr></thead><tbody>
        <?php foreach ( $rows as $r ) : ?><tr>
            <td><?php echo esc_html( $r->created_at ); ?></td>
            <td><?php echo esc_html( array( 'accept_all'=>'Acceptă toate', 'reject_all'=>'Respinge toate', 'custom'=>'Personalizat', 'gpc'=>'GPC' )[ $r->action ] ?? $r->action ); ?></td>
            <td><?php echo (int) $r->functional . ' / ' . (int) $r->analytics . ' / ' . (int) $r->advertisement; ?></td>
            <td><?php echo esc_html( $r->region ); ?></td>
            <td><code><?php echo esc_html( substr( $r->uuid, 0, 8 ) ); ?></code></td>
            <td><?php echo (int) $r->consent_version; ?></td>
        </tr><?php endforeach; ?></tbody></table>
        <p><?php
        $pages = (int) ceil( $total / $per );
        for ( $i = 1; $i <= min( $pages, 20 ); $i++ )
            printf( ' <a class="%s" href="%s">%d</a>', $i === $paged ? 'button button-primary' : 'button',
                esc_url( add_query_arg( array( 'page' => 'ccm-log', 'paged' => $i ), admin_url( 'admin.php' ) ) ), $i ); ?></p>
        </div><?php
    }

    public function legal_page() {
        if ( ! current_user_can( 'manage_options' ) ) return;
        $c      = CCM_Legal::config();
        $has    = false;
        foreach ( CCM_Legal::TYPES as $type => $title ) {
            if ( CCM_Legal::page_id( $type ) ) $has = true;
        }
        $errors = get_transient( 'ccm_legal_errors_' . get_current_user_id() );
        if ( $errors ) delete_transient( 'ccm_legal_errors_' . get_current_user_id() );
        $detected = CCM_Legal::cookie_count();
        ?>
        <div class='wrap'>
        <h1>Pagini legale</h1>
        <p>Generează conținutul pentru Termeni și condiții, Politica de confidențialitate și Politica de cookie-uri, pe baza datelor site-ului și a cookie-urilor detectate. Paginile pot fi create ca ciorne, ca să le verifici înainte de publicare.</p>
        <div class='notice notice-warning'><p><strong>Verifică textele înainte de publicare.</strong> Modelele sunt generate automat și au caracter orientativ; ele nu constituie consultanță juridică. Adaptează-le la activitatea reală a site-ului.</p></div>
        <?php if ( isset( $_GET['saved'] ) ) : ?><div class='notice notice-success'><p>Datele au fost salvate.</p></div><?php endif; ?>
        <?php if ( isset( $_GET['created'] ) ) : ?><div class='notice notice-success'><p>Pagini generate: <strong><?php echo (int) $_GET['created']; ?></strong>. Le găsești mai jos.</p></div><?php endif; ?>
        <?php if ( $errors ) : ?><div class='notice notice-error'><p>Unele pagini nu au putut fi actualizate:</p><ul><li><?php echo implode( '</li><li>', array_map( 'esc_html', (array) $errors ) ); ?></li></ul></div><?php endif; ?>
        <p>Cookie-uri detectate: <strong><?php echo (int) $detected; ?></strong>. <a href='<?php echo esc_url( admin_url( 'admin.php?page=ccm-cookies' ) ); ?>'>Vezi lista de cookie-uri</a>.</p>

        <form method='post' action='<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>'>
            <?php wp_nonce_field( 'ccm_legal_save' ); ?>
            <input type='hidden' name='action' value='ccm_legal_save'>
            <table class='form-table'>
                <tr><th><label for='ccm-operator'>Operator</label></th><td>
                    <input id='ccm-operator' class='regular-text' type='text' name='operator' value='<?php echo esc_attr( $c['operator'] ); ?>' placeholder='<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>'>
                    <p class='description'>Numele persoanei sau al firmei care administrează site-ul. Dacă este gol, se folosește numele site-ului.</p></td></tr>
                <tr><th><label for='ccm-email'>E-mail contact</label></th><td>
                    <input id='ccm-email' class='regular-text' type='email' name='email' value='<?php echo esc_attr( $c['email'] ); ?>' placeholder='<?php echo esc_attr( get_option( 'admin_email' ) ); ?>'>
                    <p class='description'>Adresa la care vizitatorii pot cere informații sau își pot exercita drepturile.</p></td></tr>
                <tr><th><label for='ccm-address'>Adresă</label></th><td>
                    <textarea id='ccm-address' class='regular-text' rows='3' name='address'><?php echo esc_textarea( $c['address'] ); ?></textarea>
                    <p class='description'>Opțional. Apare în paginile generate acolo unde este relevant.</p></td></tr>
                <tr><th>Stare pagini</th><td>
                    <label><input type='radio' name='status' value='draft' <?php checked( $c['status'], 'draft' ); ?>> Ciornă (recomandat)</label><br>
                    <label><input type='radio' name='status' value='publish' <?php checked( $c['status'], 'publish' ); ?>> Publicate direct</label>
                    <p class='description'>Se aplică paginilor noi. O pagină deja publicată rămâne publicată dacă alegi Ciornă; o poți depublica din editor.</p></td></tr>
            </table>
            <p>
                <button class='button' name='ccm_action' value='save'>Salvează datele</button>
                <button class='button button-primary' name='ccm_action' value='create'><?php echo $has ? 'Salvează și actualizează paginile' : 'Salvează și creează paginile'; ?></button>
            </p>
        </form>

        <?php if ( $has ) : ?>
        <h2>Pagini create</h2><ul>
        <?php foreach ( CCM_Legal::TYPES as $type => $title ) : $id = CCM_Legal::page_id( $type ); if ( ! $id ) continue; $edit = get_edit_post_link( $id ); $status = get_post_status( $id ); ?>
            <li><strong><?php echo esc_html( $title ); ?></strong> — <?php echo 'publish' === $status ? 'publicată' : 'ciornă'; ?><?php if ( $edit ) : ?> · <a href='<?php echo esc_url( $edit ); ?>'>Editează</a><?php endif; ?><?php if ( 'publish' === $status ) : ?> · <a href='<?php echo esc_url( get_permalink( $id ) ); ?>'>Vezi</a><?php endif; ?></li>
        <?php endforeach; ?></ul>
        <?php endif; ?>

        <h2>Previzualizare</h2>
        <p>Previzualizarea folosește datele salvate. După o scanare nouă, apasă din nou butonul de actualizare pentru a include cookie-urile detectate.</p>
        <?php foreach ( CCM_Legal::TYPES as $type => $title ) : ?>
            <details class='ccm-legal-details' style='margin:0 0 16px'>
                <summary style='cursor:pointer;padding:10px 0'><strong><?php echo esc_html( $title ); ?></strong></summary>
                <div class='ccm-legal-preview' style='max-width:860px;background:#fff;border:1px solid #dcdcde;border-radius:4px;padding:20px 24px'>
                    <?php echo wp_kses_post( CCM_Legal::generate( $type ) ); ?>
                </div>
            </details>
        <?php endforeach; ?>
        </div>
        <?php
    }

    public function save_legal() {
        if ( ! current_user_can( 'manage_options' ) ) wp_die();
        check_admin_referer( 'ccm_legal_save' );
        $in = wp_unslash( $_POST );
        $config = array(
            'operator' => sanitize_text_field( $in['operator'] ?? '' ),
            'email'    => sanitize_email( $in['email'] ?? '' ),
            'address'  => sanitize_textarea_field( $in['address'] ?? '' ),
            'status'   => in_array( $in['status'] ?? '', array( 'draft', 'publish' ), true ) ? $in['status'] : 'draft',
        );
        update_option( 'ccm_legal', $config );
        $args = array( 'page' => 'ccm-legal', 'saved' => 1 );
        if ( isset( $in['ccm_action'] ) && 'create' === $in['ccm_action'] ) {
            $result = CCM_Legal::create_pages( $config['status'] );
            $args['created'] = count( $result['created'] );
            if ( ! empty( $result['errors'] ) ) {
                set_transient( 'ccm_legal_errors_' . get_current_user_id(), $result['errors'], 120 );
            }
        }
        wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
        exit;
    }

    public function queue_scan() {
        if ( ! current_user_can( 'manage_options' ) ) wp_die();
        check_admin_referer( 'ccm_scan' );
        CCM_Plugin::instance()->scanner->queue();
        wp_safe_redirect( add_query_arg( array( 'page' => 'ccm-cookies', 'scan' => 1 ), admin_url( 'admin.php' ) ) );
        exit;
    }

    public function regen_token() {
        if ( ! current_user_can( 'manage_options' ) ) wp_die();
        check_admin_referer( 'ccm_regen_token' );
        update_option( 'ccm_scan_token', wp_generate_password( 48, false ) );
        wp_safe_redirect( add_query_arg( array( 'page' => 'consent-suite', 'regenerated' => 1 ), admin_url( 'admin.php' ) ) );
        exit;
    }

    public function purge_logs() {
        if ( ! current_user_can( 'manage_options' ) ) wp_die();
        check_admin_referer( 'ccm_purge_logs' );
        $count = CCM_Legal::purge_logs();
        wp_safe_redirect( add_query_arg( array( 'page' => 'ccm-log', 'purged' => $count ), admin_url( 'admin.php' ) ) );
        exit;
    }

    public function export_csv() {
        if ( ! current_user_can( 'manage_options' ) ) wp_die();
        check_admin_referer( 'ccm_export' );
        global $wpdb;
        $rows = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}ccm_consent_logs ORDER BY id ASC", ARRAY_A );
        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename=consent-log-' . gmdate( 'Y-m-d' ) . '.csv' );
        $neutralize = function ( $v ) {
            $v = (string) $v;
            return preg_match( '/^[=+\-@\t\r]/', $v ) ? "'" . $v : $v;
        };
        $out = fopen( 'php://output', 'w' );
        if ( $rows ) fputcsv( $out, array_map( $neutralize, array_keys( $rows[0] ) ) );
        foreach ( $rows as $r ) fputcsv( $out, array_map( $neutralize, $r ) );
        fclose( $out ); exit;
    }
}