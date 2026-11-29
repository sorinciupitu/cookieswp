<?php
defined( 'ABSPATH' ) || exit;

/**
 * Pagini legale generate din datele site-ului și cookie-urile detectate.
 * Curățarea jurnalului de consimțământ (automată și la cerere).
 */
class CCM_Legal {
    const TYPES = array(
        'terms'   => 'Termeni și condiții',
        'privacy' => 'Politica de confidențialitate',
        'cookies' => 'Politica de cookie-uri',
    );

    const SLUGS = array(
        'terms'   => 'termeni-si-conditii',
        'privacy' => 'politica-de-confidentialitate',
        'cookies' => 'politica-de-cookie-uri',
    );

    public static function init() {
        add_action( 'ccm_cleanup_event', array( __CLASS__, 'cleanup_logs' ) );
        if ( ! wp_next_scheduled( 'ccm_cleanup_event' ) ) {
            wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'ccm_cleanup_event' );
        }
    }

    public static function config() {
        $saved = get_option( 'ccm_legal', array() );
        if ( ! is_array( $saved ) ) $saved = array();
        return wp_parse_args( $saved, array(
            'operator' => '',
            'email'    => '',
            'address'  => '',
            'status'   => 'draft',
        ) );
    }

    private static function settings() {
        return wp_parse_args( get_option( 'ccm_settings', array() ), ccm_default_settings() );
    }

    public static function page_id( $type ) {
        $pages = get_option( 'ccm_legal_pages', array() );
        if ( ! is_array( $pages ) || empty( $pages[ $type ] ) ) return 0;
        $id   = absint( $pages[ $type ] );
        $post = $id ? get_post( $id ) : null;
        return ( $post && 'page' === $post->post_type ) ? $id : 0;
    }

    public static function cookie_count() {
        global $wpdb;
        return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}ccm_cookies WHERE status='active'" );
    }

    public static function page_url( $type ) {
        $id = self::page_id( $type );
        if ( $id ) return get_permalink( $id );
        return home_url( '/' . ( self::SLUGS[ $type ] ?? 'pagina' ) . '/' );
    }

    private static function context() {
        $s = self::settings();
        $c = self::config();
        $operator = trim( (string) $c['operator'] );
        if ( '' === $operator ) $operator = get_bloginfo( 'name' );
        $email = trim( (string) $c['email'] );
        if ( ! is_email( $email ) ) $email = get_option( 'admin_email' );
        return array(
            'operator' => $operator,
            'email'    => $email,
            'address'  => trim( (string) $c['address'] ),
            'site'     => get_bloginfo( 'name' ),
            'url'      => home_url( '/' ),
            'retention'=> max( 1, absint( $s['log_retention_days'] ?? 180 ) ),
            'expiry'   => max( 30, absint( $s['cookie_expiry_days'] ?? 365 ) ),
            'updated'  => date_i18n( 'j F Y' ),
            'terms'    => self::page_url( 'terms' ),
            'privacy'  => self::page_url( 'privacy' ),
            'cookies'  => self::page_url( 'cookies' ),
        );
    }

    public static function generate( $type ) {
        $c = self::context();
        if ( 'privacy' === $type ) return self::privacy_html( $c );
        if ( 'cookies' === $type ) return self::cookies_html( $c );
        return self::terms_html( $c );
    }

    public static function create_pages( $status = 'draft' ) {
        $status = in_array( $status, array( 'draft', 'publish' ), true ) ? $status : 'draft';
        $ids    = get_option( 'ccm_legal_pages', array() );
        if ( ! is_array( $ids ) ) $ids = array();
        $created = array();
        $errors  = array();

        // Prima trecere: creăm doar paginile lipsă, ca să avem permalink-uri reale.
        foreach ( self::TYPES as $type => $title ) {
            $existing = isset( $ids[ $type ] ) ? absint( $ids[ $type ] ) : 0;
            $post     = $existing ? get_post( $existing ) : null;
            if ( $post && 'page' === $post->post_type && 'trash' !== $post->post_status ) {
                $created[ $type ] = (int) $existing;
                continue;
            }
            $args = array(
                'post_title'   => $title,
                'post_type'    => 'page',
                'post_status'  => $status,
                'post_content' => '',
                'post_name'    => self::SLUGS[ $type ],
            );
            $id = wp_insert_post( wp_slash( $args ), true );
            if ( is_wp_error( $id ) || ! $id ) {
                $errors[] = $title . ': ' . ( is_wp_error( $id ) ? $id->get_error_message() : 'nu a putut fi creată' );
                continue;
            }
            $ids[ $type ]     = (int) $id;
            $created[ $type ] = (int) $id;
        }
        update_option( 'ccm_legal_pages', $ids );

        // A doua trecere: conținutul folosește acum linkurile dintre pagini.
        foreach ( $created as $type => $id ) {
            $args = array(
                'ID'           => $id,
                'post_content' => self::generate( $type ),
            );
            // Nu depublicăm automat o pagină existentă când se alege Ciornă.
            if ( 'publish' === $status ) $args['post_status'] = 'publish';
            $result = wp_update_post( wp_slash( $args ), true );
            if ( is_wp_error( $result ) ) {
                $errors[] = self::TYPES[ $type ] . ': ' . $result->get_error_message();
            }
        }

        return array( 'ids' => $ids, 'created' => $created, 'errors' => $errors );
    }

    /** Șterge jurnalele mai vechi decât limita configurată. */
    public static function cleanup_logs( $days = null ) {
        global $wpdb;
        if ( null === $days ) {
            $s    = self::settings();
            $days = absint( $s['log_retention_days'] ?? 180 );
        }
        $days = max( 1, (int) $days );
        $cutoff = gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - $days * DAY_IN_SECONDS );
        return (int) $wpdb->query( $wpdb->prepare(
            "DELETE FROM {$wpdb->prefix}ccm_consent_logs WHERE created_at < %s",
            $cutoff
        ) );
    }

    /** Șterge tot jurnalul, la cererea administratorului. */
    public static function purge_logs() {
        global $wpdb;
        return (int) $wpdb->query( "DELETE FROM {$wpdb->prefix}ccm_consent_logs" );
    }

    private static function cookies() {
        global $wpdb;
        $rows = $wpdb->get_results( "SELECT name, provider, category, ctype, expiry, description FROM {$wpdb->prefix}ccm_cookies WHERE status='active' ORDER BY name ASC", ARRAY_A );
        return is_array( $rows ) ? $rows : array();
    }

    private static function cookie_table( $rows ) {
        if ( ! $rows ) {
            return '<p>Nu au fost detectate cookie-uri active. Rulează o scanare din panoul Consent Suite, apoi regenerează această pagină.</p>';
        }
        $s      = self::settings();
        $labels = array(
            'necessary'     => $s['categories']['necessary']['label'] ?? 'Strict necesare',
            'functional'    => $s['categories']['functional']['label'] ?? 'Funcționale',
            'analytics'     => $s['categories']['analytics']['label'] ?? 'Analiză',
            'advertisement' => $s['categories']['advertisement']['label'] ?? 'Publicitate',
            'unclassified'  => 'Neclasificate',
        );
        $groups = array_fill_keys( array_keys( $labels ), array() );
        foreach ( $rows as $r ) {
            $key = isset( $groups[ $r['category'] ] ) ? $r['category'] : 'unclassified';
            $groups[ $key ][] = $r;
        }
        $out = '';
        foreach ( $labels as $key => $label ) {
            if ( empty( $groups[ $key ] ) ) continue;
            $out .= '<h3>' . esc_html( $label ) . '</h3>';
            $out .= '<table class="ccm-cookie-table"><thead><tr><th>Cookie</th><th>Furnizor</th><th>Durată</th><th>Descriere</th></tr></thead><tbody>';
            foreach ( $groups[ $key ] as $r ) {
                $out .= '<tr><td><code>' . esc_html( $r['name'] ) . '</code></td><td>' . esc_html( $r['provider'] ?: '—' ) . '</td><td>' . esc_html( $r['expiry'] ?: 'sesiune' ) . '</td><td>' . esc_html( $r['description'] ?: '—' ) . '</td></tr>';
            }
            $out .= '</tbody></table>';
        }
        return $out;
    }

    private static function terms_html( $c ) {
        $who = '<strong>' . esc_html( $c['operator'] ) . '</strong>';
        $mail = '<a href="mailto:' . esc_attr( $c['email'] ) . '">' . esc_html( $c['email'] ) . '</a>';
        $out  = '<h2>1. Acceptarea termenilor</h2>';
        $out .= '<p>Prin accesarea și utilizarea site-ului <a href="' . esc_url( $c['url'] ) . '">' . esc_html( $c['site'] ) . '</a> acceptați acești termeni. Dacă nu sunteți de acord cu ei, vă rugăm să nu utilizați site-ul.</p>';
        $out .= '<p>Site-ul este operat de ' . $who . ( $c['address'] ? ', cu sediul în ' . esc_html( $c['address'] ) : '' ) . '.</p>';
        $out .= '<h2>2. Utilizarea site-ului</h2><ul>';
        $out .= '<li>să nu utilizați site-ul într-un mod care încalcă legea sau drepturile altor persoane;</li>';
        $out .= '<li>să nu încercați să obțineți acces neautorizat la site, la conturi sau la datele altor utilizatori;</li>';
        $out .= '<li>să nu distribuiți conținut malițios, înșelător sau care afectează funcționarea site-ului.</li></ul>';
        $out .= '<h2>3. Conținut și proprietate intelectuală</h2>';
        $out .= '<p>Textele, imaginile, mărcile și celelalte materiale de pe site aparțin operatorului sau sunt utilizate cu permisiune. Nu puteți copia, modifica sau redistribui aceste materiale fără acordul scris al titularului, cu excepția utilizărilor permise de lege.</p>';
        $out .= '<h2>4. Conținut trimis de utilizatori</h2>';
        $out .= '<p>Dacă trimiteți comentarii, mesaje sau alte materiale, rămâneți responsabil pentru conținutul lor și confirmați că aveți dreptul să îl publicați. Ne rezervăm dreptul de a elimina conținutul ilegal, ofensator sau care încalcă acești termeni.</p>';
        $out .= '<h2>5. Informații și servicii</h2>';
        $out .= '<p>Informațiile de pe site au caracter general și pot fi modificate fără notificare. Ele nu înlocuiesc consultanța profesională adaptată situației dumneavoastră. Pentru serviciile sau produsele disponibile se aplică condițiile afișate în pagina dedicată, care completează acești termeni.</p>';
        $out .= '<h2>6. Limitarea răspunderii</h2>';
        $out .= '<p>Depunem eforturi rezonabile pentru ca site-ul să fie disponibil și corect, dar nu garantăm funcționarea neîntreruptă sau lipsa erorilor. În limitele permise de lege, nu răspundem pentru daune indirecte rezultate din utilizarea site-ului. Nicio clauză din acești termeni nu limitează drepturile legale ale consumatorilor.</p>';
        $out .= '<h2>7. Linkuri către alte site-uri</h2>';
        $out .= '<p>Site-ul poate conține linkuri către site-uri operate de terți. Nu controlăm conținutul și politicile acestora și nu răspundem pentru ele.</p>';
        $out .= '<h2>8. Prelucrarea datelor personale</h2>';
        $out .= '<p>Modul în care prelucrăm datele personale este descris în <a href="' . esc_url( $c['privacy'] ) . '">Politica de confidențialitate</a>. Utilizarea cookie-urilor este explicată în <a href="' . esc_url( $c['cookies'] ) . '">Politica de cookie-uri</a>.</p>';
        $out .= '<h2>9. Modificări</h2>';
        $out .= '<p>Putem actualiza acești termeni pentru a reflecta schimbări legislative sau ale site-ului. Versiunea aplicabilă este cea publicată pe această pagină, cu data actualizării afișată mai jos.</p>';
        $out .= '<h2>10. Lege aplicabilă și contact</h2>';
        $out .= '<p>Acești termeni sunt guvernați de legea română. Pentru întrebări ne puteți scrie la ' . $mail . '.</p>';
        $out .= '<p><em>Ultima actualizare: ' . esc_html( $c['updated'] ) . '.</em></p>';
        return $out;
    }

    private static function privacy_html( $c ) {
        $out  = '<h2>1. Cine este operatorul</h2>';
        $out .= '<p>Operatorul datelor personale este <strong>' . esc_html( $c['operator'] ) . '</strong>, care administrează site-ul <a href="' . esc_url( $c['url'] ) . '">' . esc_html( $c['site'] ) . '</a>.' . ( $c['address'] ? ' Sediul: ' . esc_html( $c['address'] ) . '.' : '' ) . '</p>';
        $out .= '<p>Pentru orice întrebare despre datele personale ne puteți scrie la <a href="mailto:' . esc_attr( $c['email'] ) . '">' . esc_html( $c['email'] ) . '</a>.</p>';
        $out .= '<h2>2. Ce date prelucrăm</h2><ul>';
        $out .= '<li>date pe care ni le furnizați direct: nume, adresă de e-mail, număr de telefon, mesajul trimis prin formular sau prin e-mail;</li>';
        $out .= '<li>date de cont și de comandă, dacă site-ul oferă aceste funcții;</li>';
        $out .= '<li>date tehnice: adresă IP, tip de browser și dispozitiv, pagini vizitate, data și ora accesării;</li>';
        $out .= '<li>date colectate prin cookie-uri și tehnologii similare, în funcție de opțiunile pe care le alegeți.</li></ul>';
        $out .= '<h2>3. Scopuri și temeiuri legale</h2><ul>';
        $out .= '<li>funcționarea și securitatea site-ului — interes legitim;</li>';
        $out .= '<li>răspunsul la solicitările trimise prin formular sau e-mail — interes legitim sau consimțământ, după caz;</li>';
        $out .= '<li>crearea și administrarea contului, prestarea serviciilor și executarea comenzilor — executarea contractului;</li>';
        $out .= '<li>analiza traficului și marketing — consimțământul dumneavoastră;</li>';
        $out .= '<li>respectarea obligațiilor legale — obligație legală.</li></ul>';
        $out .= '<h2>4. Cookie-uri</h2>';
        $out .= '<p>Folosim cookie-uri strict necesare pentru funcționarea site-ului și, numai cu acordul dumneavoastră, cookie-uri de analiză și marketing. Detalii despre fiecare cookie, furnizor și durată găsiți în <a href="' . esc_url( $c['cookies'] ) . '">Politica de cookie-uri</a>.</p>';
        $out .= '<h2>5. Destinatari</h2>';
        $out .= '<p>Datele pot fi accesate de furnizori care ne ajută să operăm site-ul, cum ar fi găzduirea, mentenanța, serviciul de e-mail, analiza traficului, procesarea plăților sau livrarea, atunci când aceste servicii sunt folosite. Ei acționează pe baza unor contracte și au obligația de a proteja datele. Nu vindem datele personale.</p>';
        $out .= '<h2>6. Transferuri în afara SEE</h2>';
        $out .= '<p>Unii furnizori pot prelucra date în afara Spațiului Economic European. În acest caz folosim garanțiile prevăzute de legislație, cum ar fi clauzele contractuale standard sau deciziile de adecvare.</p>';
        $out .= '<h2>7. Cât timp păstrăm datele</h2>';
        $out .= '<p>Datele de contact și corespondența sunt păstrate atât timp cât este necesar pentru a răspunde și pentru a respecta obligațiile legale. Jurnalul de consimțământ este păstrat maximum <strong>' . (int) $c['retention'] . ' zile</strong>, apoi este șters automat.</p>';
        $out .= '<p>Cookie-urile au duratele din tabelul din Politica de cookie-uri. Consimțământul este valabil <strong>' . (int) $c['expiry'] . ' zile</strong>, după care bannerul poate fi afișat din nou.</p>';
        $out .= '<h2>8. Drepturile dumneavoastră</h2><ul>';
        $out .= '<li>dreptul de acces la datele personale;</li>';
        $out .= '<li>dreptul de rectificare a datelor incorecte;</li>';
        $out .= '<li>dreptul de ștergere („dreptul de a fi uitat”);</li>';
        $out .= '<li>dreptul de restricționare a prelucrării;</li>';
        $out .= '<li>dreptul la portabilitatea datelor;</li>';
        $out .= '<li>dreptul de opoziție;</li>';
        $out .= '<li>dreptul de a retrage consimțământul oricând, fără a afecta legalitatea prelucrării anterioare.</li></ul>';
        $out .= '<p>Ne puteți contacta la adresa de e-mail de mai sus. Vă răspundem în termenul prevăzut de lege, de regulă în cel mult o lună.</p>';
        $out .= '<h2>9. Autoritatea de supraveghere</h2>';
        $out .= '<p>Aveți dreptul de a depune o plângere la Autoritatea Națională de Supraveghere a Prelucrării Datelor cu Caracter Personal (ANSPDCP), Bd. G-ral. Gheorghe Magheru nr. 28-30, Sector 1, București, <a href="https://www.dataprotection.ro/" rel="noopener">www.dataprotection.ro</a>.</p>';
        $out .= '<h2>10. Securitate</h2>';
        $out .= '<p>Folosim măsuri tehnice și organizatorice rezonabile pentru a proteja datele împotriva accesului neautorizat, pierderii sau modificării. Niciun sistem nu este însă complet sigur.</p>';
        $out .= '<h2>11. Modificări</h2>';
        $out .= '<p>Putem actualiza această politică atunci când se schimbă modul în care prelucrăm datele sau cerințele legale. Data ultimei actualizări este afișată mai jos.</p>';
        $out .= '<h2>12. Contact</h2>';
        $out .= '<p>Pentru exercitarea drepturilor sau pentru întrebări: <a href="mailto:' . esc_attr( $c['email'] ) . '">' . esc_html( $c['email'] ) . '</a>.</p>';
        $out .= '<p><em>Ultima actualizare: ' . esc_html( $c['updated'] ) . '.</em></p>';
        return $out;
    }

    private static function cookies_html( $c ) {
        $rows = self::cookies();
        $out  = '<h2>1. Ce sunt cookie-urile</h2>';
        $out .= '<p>Cookie-urile sunt fișiere mici salvate în browser sau pe dispozitiv atunci când vizitați un site. Ele permit site-ului să rețină alegerile, să funcționeze corect și, cu acordul dumneavoastră, să măsoare traficul sau să ofere conținut și reclame relevante.</p>';
        $out .= '<h2>2. Categoriile de cookie-uri pe care le folosim</h2><ul>';
        $out .= '<li><strong>Strict necesare</strong> — sunt necesare pentru funcționarea site-ului și pentru salvarea alegerii privind consimțământul. Nu pot fi dezactivate din banner.</li>';
        $out .= '<li><strong>Funcționale</strong> — rețin preferințe și activează funcții suplimentare (de exemplu, conținut încorporat).</li>';
        $out .= '<li><strong>Analiză</strong> — ne ajută să înțelegem cum este folosit site-ul, pentru a-l îmbunătăți.</li>';
        $out .= '<li><strong>Publicitate</strong> — sunt folosite pentru a măsura reclamele și a afișa mesaje relevante.</li></ul>';
        $out .= '<h2>3. Cookie-urile detectate pe acest site</h2>';
        $out .= '<p>Lista de mai jos a fost generată pe baza scanării site-ului la data de ' . esc_html( $c['updated'] ) . '. Ea poate fi actualizată după fiecare scanare.</p>';
        $out .= self::cookie_table( $rows );
        $out .= '<h2>4. Cookie-uri strict necesare</h2>';
        $out .= '<p>Cookie-ul <code>ccm_consent</code> reține alegerea dumneavoastră și este păstrat maximum ' . (int) $c['expiry'] . ' zile. Fără el, site-ul nu ar putea să țină minte ce ați acceptat. Cookie-urile de sesiune ale WordPress sunt folosite pentru funcționarea site-ului și pentru administrare.</p>';
        $out .= '<h2>5. Consimțământ și retragere</h2>';
        $out .= '<p>La prima vizită puteți accepta toate cookie-urile, le puteți respinge pe cele neesențiale sau puteți alege fiecare categorie. Alegerea poate fi schimbată oricând din butonul „Setări cookie” sau din linkul de setări disponibil pe site.</p>';
        $out .= '<h2>6. Controlul din browser</h2>';
        $out .= '<p>Puteți șterge sau bloca cookie-urile din setările browserului. Dacă blocați cookie-urile strict necesare, unele funcții ale site-ului pot să nu mai funcționeze. Instrucțiunile diferă în funcție de browser și de dispozitiv.</p>';
        $out .= '<h2>7. Durata și actualizări</h2>';
        $out .= '<p>Consimțământul este valabil maximum ' . (int) $c['expiry'] . ' zile. Dacă modificăm categoriile sau politica, putem cere din nou acordul. Această pagină poate fi regenerată după o scanare pentru a reflecta cookie-urile noi.</p>';
        $out .= '<h2>8. Contact</h2>';
        $out .= '<p>Pentru întrebări despre cookie-uri: <a href="mailto:' . esc_attr( $c['email'] ) . '">' . esc_html( $c['email'] ) . '</a>.</p>';
        $out .= '<p><em>Ultima actualizare: ' . esc_html( $c['updated'] ) . '.</em></p>';
        return $out;
    }
}