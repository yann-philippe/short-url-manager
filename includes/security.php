<?php
/**
 * Module de sécurité pour Short URL Manager
 * Gestion centralisée de la sécurité et des paramètres
 */

// Sécurité : Empêcher l'accès direct
if (!defined('ABSPATH')) {
    exit;
}

class SURL_Security {
    
    /**
     * Initialiser les fonctionnalités de sécurité
     */
    public static function init() {
        // Headers de sécurité
        add_action('send_headers', [__CLASS__, 'add_security_headers']);
        
        // Nettoyage automatique
        add_action('surl_cleanup_expired', [__CLASS__, 'cleanup_security_data']);
        
        // Page de paramètres
        add_action('admin_menu', [__CLASS__, 'add_settings_menu'], 20);
        
        // Hooks de sécurité
        add_filter('surl_before_create', [__CLASS__, 'validate_creation'], 10, 2);
        add_action('admin_init', [__CLASS__, 'register_settings']);
        
        // Vérification d'intégrité au démarrage
        add_action('admin_notices', [__CLASS__, 'check_security_status']);
    }
    
    /**
     * Ajouter des headers de sécurité
     */
    public static function add_security_headers() {
        if (get_query_var('surl_page') || get_query_var('surl_redirect')) {
            header('X-Content-Type-Options: nosniff');
            header('X-Frame-Options: SAMEORIGIN');
            header('X-XSS-Protection: 1; mode=block');
            header('Referrer-Policy: strict-origin-when-cross-origin');
            
            if (is_ssl()) {
                header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
            }
        }
    }
    
    /**
     * Ajouter le menu des paramètres
     */
    public static function add_settings_menu() {
        add_submenu_page(
            'surl-admin',
            'Paramètres de sécurité',
            'Sécurité',
            'manage_options',
            'surl-security',
            [__CLASS__, 'display_settings_page']
        );
    }
    
    /**
     * Afficher la page des paramètres de sécurité
     */
    public static function display_settings_page() {
        // Vérifier les permissions
        if (!current_user_can('manage_options')) {
            return;
        }
        
        // Traitement du changement de mot de passe
        if (isset($_POST['surl_update_password']) && wp_verify_nonce($_POST['surl_security_nonce'], 'surl_security_settings')) {
            self::handle_password_update();
        }
        
        // Obtenir les statistiques de sécurité
        $security_stats = self::get_security_stats();
        $integrity_check = self::verify_integrity();
        
        ?>
        <div class="wrap">
            <h1>🔒 Paramètres de sécurité - Short URL Manager</h1>
            
            <?php settings_errors('surl_security'); ?>
            
            <!-- Statistiques de sécurité -->
            <div class="card">
                <h2>📊 Statistiques de sécurité</h2>
                <table class="form-table">
                    <tr>
                        <th>Tentatives de connexion échouées (24h)</th>
                        <td><strong><?php echo esc_html($security_stats['failed_logins_today']); ?></strong></td>
                    </tr>
                    <tr>
                        <th>IPs actuellement bloquées</th>
                        <td><strong><?php echo esc_html($security_stats['blocked_ips']); ?></strong></td>
                    </tr>
                    <tr>
                        <th>Dernière vérification de sécurité</th>
                        <td><?php echo esc_html($security_stats['last_security_check']); ?></td>
                    </tr>
                </table>
            </div>
            
            <!-- Vérification d'intégrité -->
            <?php if (!empty($integrity_check)): ?>
            <div class="notice notice-warning">
                <p><strong>⚠️ Problèmes d'intégrité détectés :</strong></p>
                <ul>
                    <?php foreach ($integrity_check as $issue): ?>
                        <li><?php echo esc_html($issue); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <?php else: ?>
            <div class="notice notice-success">
                <p>✅ Tous les fichiers du plugin sont intègres.</p>
            </div>
            <?php endif; ?>
            
            <!-- Changement de mot de passe -->
            <div class="card">
                <h2>🔑 Changer le mot de passe d'accès</h2>
                <form method="post" action="">
                    <?php wp_nonce_field('surl_security_settings', 'surl_security_nonce'); ?>
                    
                    <table class="form-table">
                        <tr>
                            <th scope="row">
                                <label for="surl_current_password">Mot de passe actuel</label>
                            </th>
                            <td>
                                <input type="password" name="surl_current_password" id="surl_current_password" class="regular-text" required>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label for="surl_new_password">Nouveau mot de passe</label>
                            </th>
                            <td>
                                <input type="password" name="surl_new_password" id="surl_new_password" class="regular-text" required>
                                <p class="description">Minimum 8 caractères, incluant lettres, chiffres et caractères spéciaux recommandés.</p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label for="surl_confirm_password">Confirmer le nouveau mot de passe</label>
                            </th>
                            <td>
                                <input type="password" name="surl_confirm_password" id="surl_confirm_password" class="regular-text" required>
                            </td>
                        </tr>
                    </table>
                    
                    <p class="submit">
                        <input type="submit" name="surl_update_password" class="button button-primary" value="Mettre à jour le mot de passe">
                    </p>
                </form>
            </div>
            
            <!-- Paramètres de sécurité -->
            <div class="card">
                <h2>⚙️ Paramètres de sécurité</h2>
                <form method="post" action="options.php">
                    <?php 
                    settings_fields('surl_security_settings');
                    do_settings_sections('surl_security_settings');
                    ?>
                    
                    <table class="form-table">
                        <tr>
                            <th scope="row">Limite de création d'URLs</th>
                            <td>
                                <input type="number" name="surl_rate_limit" value="<?php echo esc_attr(get_option('surl_rate_limit', 20)); ?>" min="1" max="100" class="small-text">
                                <span class="description">URLs maximum par heure et par utilisateur</span>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">Tentatives de connexion maximum</th>
                            <td>
                                <input type="number" name="surl_max_login_attempts" value="<?php echo esc_attr(get_option('surl_max_login_attempts', 5)); ?>" min="1" max="10" class="small-text">
                                <span class="description">Avant blocage temporaire (15 minutes)</span>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">Durée de session</th>
                            <td>
                                <input type="number" name="surl_session_timeout" value="<?php echo esc_attr(get_option('surl_session_timeout', 30)); ?>" min="5" max="120" class="small-text">
                                <span class="description">Minutes d'inactivité avant déconnexion</span>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">Notifications de sécurité</th>
                            <td>
                                <label>
                                    <input type="checkbox" name="surl_security_notifications" value="1" <?php checked(get_option('surl_security_notifications', 1)); ?>>
                                    Recevoir des alertes par email pour les événements critiques
                                </label>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">Logging de sécurité</th>
                            <td>
                                <label>
                                    <input type="checkbox" name="surl_security_logging" value="1" <?php checked(get_option('surl_security_logging', 1)); ?>>
                                    Activer les logs de sécurité détaillés
                                </label>
                            </td>
                        </tr>
                    </table>
                    
                    <?php submit_button('Enregistrer les paramètres'); ?>
                </form>
            </div>
            
            <!-- Actions de maintenance -->
            <div class="card">
                <h2>🧹 Maintenance de sécurité</h2>
                <p>
                    <a href="<?php echo wp_nonce_url(admin_url('admin.php?page=surl-security&action=clear_logs'), 'surl_clear_logs'); ?>" class="button">
                        Effacer les logs de sécurité
                    </a>
                    <a href="<?php echo wp_nonce_url(admin_url('admin.php?page=surl-security&action=reset_blocked'), 'surl_reset_blocked'); ?>" class="button">
                        Débloquer toutes les IPs
                    </a>
                    <a href="<?php echo wp_nonce_url(admin_url('admin.php?page=surl-security&action=export_logs'), 'surl_export_logs'); ?>" class="button">
                        Exporter les logs
                    </a>
                </p>
            </div>
        </div>
        
        <style>
            .card {
                background: #fff;
                border: 1px solid #ccd0d4;
                border-radius: 4px;
                padding: 20px;
                margin: 20px 0;
                box-shadow: 0 1px 1px rgba(0,0,0,.04);
            }
            .card h2 {
                margin-top: 0;
                font-size: 18px;
                border-bottom: 1px solid #eee;
                padding-bottom: 10px;
            }
        </style>
        <?php
        
        // Traiter les actions de maintenance
        if (isset($_GET['action']) && isset($_GET['_wpnonce'])) {
            self::handle_maintenance_actions();
        }
    }
    
    /**
     * Gérer la mise à jour du mot de passe
     */
    private static function handle_password_update() {
        $current_password = $_POST['surl_current_password'];
        $new_password = $_POST['surl_new_password'];
        $confirm_password = $_POST['surl_confirm_password'];
        
        // Vérifier le mot de passe actuel
        $current_hash = get_option('surl_password_hash');
        if (!wp_check_password($current_password, $current_hash)) {
            add_settings_error('surl_security', 'wrong_password', 'Mot de passe actuel incorrect.', 'error');
            return;
        }
        
        // Valider le nouveau mot de passe
        if (strlen($new_password) < 8) {
            add_settings_error('surl_security', 'weak_password', 'Le nouveau mot de passe doit contenir au moins 8 caractères.', 'error');
            return;
        }
        
        if ($new_password !== $confirm_password) {
            add_settings_error('surl_security', 'password_mismatch', 'Les mots de passe ne correspondent pas.', 'error');
            return;
        }
        
        // Mettre à jour le mot de passe
        update_option('surl_password_hash', wp_hash_password($new_password));
        
        // Logger le changement
        surl_log_security_event('password_changed', [
            'admin_user' => wp_get_current_user()->user_login
        ]);
        
        add_settings_error('surl_security', 'password_updated', 'Mot de passe mis à jour avec succès.', 'success');
    }
    
    /**
     * Enregistrer les paramètres
     */
    public static function register_settings() {
        register_setting('surl_security_settings', 'surl_rate_limit', [
            'type' => 'integer',
            'default' => 20,
            'sanitize_callback' => 'absint'
        ]);
        
        register_setting('surl_security_settings', 'surl_max_login_attempts', [
            'type' => 'integer',
            'default' => 5,
            'sanitize_callback' => 'absint'
        ]);
        
        register_setting('surl_security_settings', 'surl_session_timeout', [
            'type' => 'integer',
            'default' => 30,
            'sanitize_callback' => 'absint'
        ]);
        
        register_setting('surl_security_settings', 'surl_security_notifications', [
            'type' => 'boolean',
            'default' => true,
            'sanitize_callback' => 'rest_sanitize_boolean'
        ]);
        
        register_setting('surl_security_settings', 'surl_security_logging', [
            'type' => 'boolean',
            'default' => true,
            'sanitize_callback' => 'rest_sanitize_boolean'
        ]);
    }
    
    /**
     * Valider une création d'URL (filtre)
     */
    public static function validate_creation($url, $code) {
        // Vérifier les patterns malveillants
        $malicious_patterns = [
            '/(<script|<iframe|javascript:|onerror=|onload=)/i',
            '/\.\.(\/|\\\\)/',  // Directory traversal
            '/(union.*select|select.*from|insert.*into|delete.*from)/i', // SQL
            '/<\?php|<\?=/i', // PHP tags
            '/eval\s*\(/i', // Eval
        ];
        
        foreach ($malicious_patterns as $pattern) {
            if (preg_match($pattern, $url) || preg_match($pattern, $code)) {
                surl_log_security_event('malicious_pattern_blocked', [
                    'url' => $url,
                    'code' => $code,
                    'pattern' => $pattern
                ]);
                return false;
            }
        }
        
        return true;
    }
    
    /**
     * Vérifier le statut de sécurité
     */
    public static function check_security_status() {
        // Vérifier seulement sur les pages d'admin du plugin
        $screen = get_current_screen();
        if (!$screen || strpos($screen->id, 'surl') === false) {
            return;
        }
        
        // Vérifier si le mot de passe par défaut est toujours utilisé
        $current_hash = get_option('surl_password_hash');
        if (wp_check_password('VOTRE_DEFAULT_PASSWORD', $current_hash)) {
            ?>
            <div class="notice notice-warning is-dismissible">
                <p>
                    <strong>⚠️ Sécurité :</strong> 
                    Vous utilisez toujours le mot de passe par défaut. 
                    <a href="<?php echo admin_url('admin.php?page=surl-security'); ?>">Changez-le maintenant</a> pour sécuriser votre installation.
                </p>
            </div>
            <?php
        }
        
        // Mettre à jour la dernière vérification
        update_option('surl_last_security_check', current_time('mysql'));
    }
    
    /**
     * Obtenir les statistiques de sécurité
     */
    public static function get_security_stats() {
        global $wpdb;
        
        // Compter les tentatives échouées des dernières 24h
        $failed_logins = 0;
        $logs = get_option('surl_security_logs', []);
        $yesterday = strtotime('-24 hours');
        
        foreach ($logs as $log) {
            if ($log['type'] === 'failed_login' && strtotime($log['timestamp']) > $yesterday) {
                $failed_logins++;
            }
        }
        
        // Compter les IPs bloquées
        $blocked_ips = $wpdb->get_var(
            "SELECT COUNT(*) FROM {$wpdb->options} 
            WHERE option_name LIKE '_transient_surl_attempts_%' 
            AND option_value >= 5"
        );
        
        return [
            'failed_logins_today' => $failed_logins,
            'blocked_ips' => intval($blocked_ips),
            'last_security_check' => get_option('surl_last_security_check', 'Jamais')
        ];
    }
    
    /**
     * Vérifier l'intégrité du plugin
     */
    public static function verify_integrity() {
        $issues = [];
        
        // Vérifier les fichiers critiques
        $required_files = [
            'short-url-manager.php',
            'includes/functions.php',
            'includes/database.php',
            'includes/rewrite-rules.php',
            'includes/security.php',
            'public/login-page.php',
            'public/create-page.php',
            'public/error-pages.php',
            'admin/admin-page.php'
        ];
        
        foreach ($required_files as $file) {
            $filepath = SURL_PLUGIN_DIR . $file;
            if (!file_exists($filepath)) {
                $issues[] = "Fichier manquant : $file";
            } elseif (!is_readable($filepath)) {
                $issues[] = "Fichier non lisible : $file";
            }
        }
        
        // Vérifier la table de base de données
        global $wpdb;
        $table = surl_get_table_name();
        if ($wpdb->get_var("SHOW TABLES LIKE '$table'") !== $table) {
            $issues[] = "Table de base de données manquante : $table";
        }
        
        return $issues;
    }
    
    /**
     * Gérer les actions de maintenance
     */
    private static function handle_maintenance_actions() {
        $action = $_GET['action'];
        
        switch ($action) {
            case 'clear_logs':
                if (wp_verify_nonce($_GET['_wpnonce'], 'surl_clear_logs')) {
                    delete_option('surl_security_logs');
                    add_settings_error('surl_security', 'logs_cleared', 'Logs de sécurité effacés.', 'success');
                }
                break;
                
            case 'reset_blocked':
                if (wp_verify_nonce($_GET['_wpnonce'], 'surl_reset_blocked')) {
                    global $wpdb;
                    $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_surl_attempts_%'");
                    add_settings_error('surl_security', 'blocks_reset', 'Toutes les IPs ont été débloquées.', 'success');
                }
                break;
                
            case 'export_logs':
                if (wp_verify_nonce($_GET['_wpnonce'], 'surl_export_logs')) {
                    self::export_security_logs();
                }
                break;
        }
    }
    
    /**
     * Exporter les logs de sécurité
     */
    private static function export_security_logs() {
        $logs = get_option('surl_security_logs', []);
        
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="surl-security-logs-' . date('Y-m-d') . '.csv"');
        
        $output = fopen('php://output', 'w');
        
        // En-têtes
        fputcsv($output, ['Date', 'Type', 'IP', 'User Agent', 'Détails']);
        
        // Données
        foreach ($logs as $log) {
            fputcsv($output, [
                $log['timestamp'] ?? '',
                $log['type'] ?? '',
                $log['ip'] ?? '',
                $log['user_agent'] ?? '',
                json_encode($log['data'] ?? [])
            ]);
        }
        
        fclose($output);
        exit;
    }
    
    /**
     * Nettoyer les données de sécurité expirées
     */
    public static function cleanup_security_data() {
        // Nettoyer les logs de plus de 30 jours
        $logs = get_option('surl_security_logs', []);
        $thirty_days_ago = strtotime('-30 days');
        
        $logs = array_filter($logs, function($log) use ($thirty_days_ago) {
            return isset($log['timestamp']) && strtotime($log['timestamp']) > $thirty_days_ago;
        });
        
        update_option('surl_security_logs', $logs);
        
        // Nettoyer les transients expirés
        global $wpdb;
        $wpdb->query(
            "DELETE FROM {$wpdb->options} 
            WHERE option_name LIKE '_transient_timeout_surl_%' 
            AND option_value < " . time()
        );
    }
}

// Initialiser le module de sécurité
add_action('init', ['SURL_Security', 'init']);