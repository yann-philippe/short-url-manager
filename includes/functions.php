<?php
/**
 * Fonctions utilitaires pour Short URL Manager
 * Version sécurisée avec protection contre les attaques
 */

// Sécurité : Empêcher l'accès direct
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Obtenir le hash du mot de passe depuis les options WordPress
 */
function surl_get_password_hash() {
    $hash = get_option('surl_password_hash');
    
    // Si pas de mot de passe défini, utiliser celui par défaut et le hasher
    if (!$hash) {
        // Mot de passe par défaut (à changer après installation)
        $default_password = 'VOTRE_DEFAULT_PASSWORD';
        $hash = wp_hash_password($default_password);
        update_option('surl_password_hash', $hash);
    }
    
    return $hash;
}

/**
 * Validation du mot de passe avec protection contre le brute force
 */
function surl_validate_password($password) {
    $user_ip = $_SERVER['REMOTE_ADDR'];
    
    // Vérifier si l'IP est bloquée pour brute force
    if (!surl_check_login_attempts($user_ip)) {
        return false;
    }
    
    // Vérifier le mot de passe
    $hash = surl_get_password_hash();
    $is_valid = wp_check_password($password, $hash);
    
    if (!$is_valid) {
        // Incrémenter les tentatives échouées
        surl_increment_login_attempts($user_ip);
        
        // Logger la tentative échouée
        surl_log_security_event('failed_login', [
            'ip' => $user_ip,
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown'
        ]);
    } else {
        // Réinitialiser les tentatives en cas de succès
        surl_reset_login_attempts($user_ip);
    }
    
    return $is_valid;
}

/**
 * Protection contre le brute force - Vérifier les tentatives
 */
function surl_check_login_attempts($ip) {
    $transient_key = 'surl_attempts_' . md5($ip);
    $attempts = get_transient($transient_key);
    
    if ($attempts === false) {
        $attempts = 0;
    }
    
    // Bloquer après 5 tentatives
    return $attempts < 5;
}

/**
 * Protection contre le brute force - Incrémenter les tentatives
 */
function surl_increment_login_attempts($ip) {
    $transient_key = 'surl_attempts_' . md5($ip);
    $attempts = get_transient($transient_key);
    
    if ($attempts === false) {
        $attempts = 0;
    }
    
    $attempts++;
    
    // Bloquer pendant 15 minutes
    set_transient($transient_key, $attempts, 15 * MINUTE_IN_SECONDS);
}

/**
 * Protection contre le brute force - Réinitialiser les tentatives
 */
function surl_reset_login_attempts($ip) {
    $transient_key = 'surl_attempts_' . md5($ip);
    delete_transient($transient_key);
}

/**
 * Démarrage sécurisé de session
 */
function surl_start_secure_session() {
    if (session_status() === PHP_SESSION_NONE) {
        // Configuration sécurisée de la session
        ini_set('session.cookie_httponly', 1);
        ini_set('session.use_only_cookies', 1);
        ini_set('session.cookie_secure', is_ssl() ? 1 : 0);
        ini_set('session.cookie_samesite', 'Lax');
        
        // Nom de session unique pour éviter les conflits
        session_name('surl_session_' . substr(md5(site_url()), 0, 8));
        
        session_start();
        
        // Régénérer l'ID de session périodiquement
        if (!isset($_SESSION['surl_session_created'])) {
            $_SESSION['surl_session_created'] = time();
        } elseif (time() - $_SESSION['surl_session_created'] > 3600) {
            // Régénérer après 1 heure
            session_regenerate_id(true);
            $_SESSION['surl_session_created'] = time();
        }
    }
}

/**
 * Vérification de l'authentification avec sécurité renforcée
 */
function surl_is_authenticated() {
    surl_start_secure_session();
    
    // Vérifier l'authentification de base
    if (empty($_SESSION['surl_auth'])) {
        return false;
    }
    
    // Vérifier le timeout de session (30 minutes d'inactivité)
    if (isset($_SESSION['surl_last_activity']) && 
        (time() - $_SESSION['surl_last_activity'] > 1800)) {
        surl_logout();
        return false;
    }
    
    // Vérifier le user agent (protection contre le vol de session)
    if (isset($_SESSION['surl_user_agent']) && 
        $_SESSION['surl_user_agent'] !== $_SERVER['HTTP_USER_AGENT']) {
        surl_logout();
        surl_log_security_event('session_hijacking_attempt', [
            'ip' => $_SERVER['REMOTE_ADDR'],
            'stored_ua' => $_SESSION['surl_user_agent'],
            'current_ua' => $_SERVER['HTTP_USER_AGENT']
        ]);
        return false;
    }
    
    // Mettre à jour l'activité
    $_SESSION['surl_last_activity'] = time();
    
    return true;
}

/**
 * Connecter l'utilisateur de manière sécurisée
 */
function surl_login() {
    surl_start_secure_session();
    
    // Régénérer l'ID de session lors de la connexion (protection contre la fixation de session)
    session_regenerate_id(true);
    
    $_SESSION['surl_auth'] = true;
    $_SESSION['surl_last_activity'] = time();
    $_SESSION['surl_login_time'] = time();
    $_SESSION['surl_user_agent'] = $_SERVER['HTTP_USER_AGENT'];
    $_SESSION['surl_ip'] = $_SERVER['REMOTE_ADDR'];
    
    // Logger la connexion réussie
    surl_log_security_event('successful_login', [
        'ip' => $_SERVER['REMOTE_ADDR']
    ]);
}

/**
 * Déconnecter l'utilisateur
 */
function surl_logout() {
    surl_start_secure_session();
    
    // Détruire toutes les données de session
    $_SESSION = array();
    
    // Détruire le cookie de session
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]
        );
    }
    
    // Détruire la session
    session_destroy();
}

/**
 * Validation d'URL sécurisée
 */
function surl_validate_url($url) {
    if (empty($url)) {
        return false;
    }
    
    // Validation de format de base
    if (filter_var($url, FILTER_VALIDATE_URL) === false) {
        return false;
    }
    
    // Parser l'URL
    $parsed = parse_url($url);
    
    // Vérifier le protocole (seulement http/https)
    if (!isset($parsed['scheme']) || !in_array($parsed['scheme'], ['http', 'https'])) {
        return false;
    }
    
    // Bloquer les URLs locales et privées
    if (isset($parsed['host'])) {
        $host = $parsed['host'];
        
        // Bloquer localhost et IPs privées
        $blocked_hosts = [
            'localhost',
            '127.0.0.1',
            '0.0.0.0',
            '::1'
        ];
        
        if (in_array($host, $blocked_hosts)) {
            return false;
        }
        
        // Vérifier les plages d'IP privées
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            if (!filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return false;
            }
        }
    }
    
    // Limiter la longueur de l'URL
    if (strlen($url) > 2048) {
        return false;
    }
    
    // Vérifier les caractères dangereux
    $dangerous_patterns = [
        'javascript:',
        'data:',
        'vbscript:',
        'file://',
        'about:',
        'chrome:',
        'ms-its:'
    ];
    
    foreach ($dangerous_patterns as $pattern) {
        if (stripos($url, $pattern) !== false) {
            surl_log_security_event('malicious_url_attempt', [
                'url' => $url,
                'pattern' => $pattern,
                'ip' => $_SERVER['REMOTE_ADDR']
            ]);
            return false;
        }
    }
    
    return true;
}

/**
 * Validation du code personnalisé
 */
function surl_validate_custom_code($code) {
    if (empty($code)) {
        return true;
    }
    
    // Validation du format (alphanumérique, 1-12 caractères)
    if (!preg_match('/^[A-Za-z0-9]{1,12}$/', $code)) {
        return false;
    }
    
    // Vérifier que le code n'est pas réservé
    $reserved_codes = [
        'surl', 'admin', 'wp-admin', 'wp-login', 'wp-content',
        'wp-includes', 'wp-json', 'feed', 'rss', 'login',
        'register', 'api', 'ajax', 'search', 'sitemap'
    ];
    
    if (in_array(strtolower($code), $reserved_codes)) {
        return false;
    }
    
    // Vérifier les conflits avec WordPress
    if (function_exists('surl_check_url_conflicts') && surl_check_url_conflicts($code)) {
        return false;
    }
    
    // Vérification de l'unicité
    return !surl_code_exists($code);
}

/**
 * Génération d'un code aléatoire sécurisé
 */
function surl_generate_random_code($length = 6) {
    // Caractères sans ambiguïté (pas de 0/O, 1/I/l)
    $characters = '23456789abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ';
    $code = '';
    
    for ($i = 0; $i < $length; $i++) {
        $code .= $characters[wp_rand(0, strlen($characters) - 1)];
    }
    
    return $code;
}

/**
 * Génération d'un code unique
 */
function surl_generate_unique_code($length = 6) {
    $attempts = 0;
    $max_attempts = 10;
    
    do {
        $code = surl_generate_random_code($length);
        $attempts++;
        
        // Si on a trop d'échecs, augmenter la longueur
        if ($attempts >= $max_attempts && $length < 12) {
            $length++;
            $attempts = 0;
        }
    } while (surl_code_exists($code) && $attempts < $max_attempts);
    
    return $code;
}

/**
 * Génération d'un QR code
 */
function surl_generate_qr_code($url, $size = 200) {
    // Valider la taille
    $size = min(max(intval($size), 100), 500);
    
    // Utilisation de l'API gratuite QR Server
    $qr_url = 'https://api.qrserver.com/v1/create-qr-code/?' . http_build_query([
        'size' => $size . 'x' . $size,
        'data' => $url,
        'format' => 'png',
        'bgcolor' => 'FFFFFF',
        'color' => '000000',
        'qzone' => '1',
        'margin' => '10'
    ]);
    
    return esc_url($qr_url);
}

/**
 * Calcul de la date d'expiration par défaut (6 mois)
 */
function surl_get_default_expiration() {
    return date('Y-m-d', strtotime('+6 months'));
}

/**
 * Formater une date pour l'affichage
 */
function surl_format_date($date, $format = 'd/m/Y') {
    if (empty($date)) {
        return '';
    }
    
    $timestamp = strtotime($date);
    if ($timestamp === false) {
        return '';
    }
    
    return date($format, $timestamp);
}

/**
 * Vérifier si une URL a expiré
 */
function surl_is_expired($expires) {
    if (empty($expires)) {
        return false;
    }
    
    return strtotime($expires) < time();
}

/**
 * Vérifier si une URL expire bientôt (dans les 7 prochains jours)
 */
function surl_expires_soon($expires) {
    if (empty($expires)) {
        return false;
    }
    
    $expires_timestamp = strtotime($expires);
    return $expires_timestamp > time() && $expires_timestamp < strtotime('+7 days');
}

/**
 * Obtenir le statut d'une URL
 */
function surl_get_url_status($expires) {
    if (empty($expires)) {
        return 'permanent';
    }
    
    if (surl_is_expired($expires)) {
        return 'expired';
    }
    
    if (surl_expires_soon($expires)) {
        return 'expiring_soon';
    }
    
    return 'active';
}

/**
 * Obtenir la couleur du statut
 */
function surl_get_status_color($status) {
    $colors = [
        'permanent' => '#17a2b8',
        'expired' => '#dc3545',
        'expiring_soon' => '#856404',
        'active' => '#28a745'
    ];
    
    return isset($colors[$status]) ? $colors[$status] : '#6c757d';
}

/**
 * Obtenir le label du statut
 */
function surl_get_status_label($status) {
    $labels = [
        'permanent' => '✨ Permanent',
        'expired' => '❌ Expiré',
        'expiring_soon' => '⚠️ Expire bientôt',
        'active' => '✅ Actif'
    ];
    
    return isset($labels[$status]) ? $labels[$status] : 'Inconnu';
}

/**
 * Gérer la redirection
 */
function surl_handle_redirect($code) {
    // Sécuriser le code
    $code = surl_sanitize_code($code);
    
    if (empty($code)) {
        require_once SURL_PLUGIN_DIR . 'public/error-pages.php';
        surl_display_404_page();
        exit;
    }
    
    $url_data = surl_get_url_by_code($code);
    
    if (!$url_data) {
        // Page 404
        require_once SURL_PLUGIN_DIR . 'public/error-pages.php';
        surl_display_404_page();
        exit;
    }
    
    // Vérifier si le lien a expiré
    if (surl_is_expired($url_data->expires)) {
        require_once SURL_PLUGIN_DIR . 'public/error-pages.php';
        surl_display_expired_page();
        exit;
    }
    
    // Incrémenter le compteur de clics
    surl_increment_clicks($code);
    
    // Ajouter des headers de sécurité
    header('X-Robots-Tag: noindex, nofollow');
    header('Referrer-Policy: no-referrer');
    
    // Rediriger
    wp_redirect($url_data->url, 302);
    exit;
}

/**
 * Sécuriser les entrées
 */
function surl_sanitize_code($code) {
    return preg_replace('/[^A-Za-z0-9]/', '', substr($code, 0, 12));
}

/**
 * Obtenir l'URL courte complète
 */
function surl_get_short_url($code) {
    return home_url('/' . $code);
}

/**
 * Vérifier les permissions admin
 */
function surl_check_admin_permissions() {
    if (!current_user_can('manage_options')) {
        wp_die(__('Vous n\'avez pas les permissions suffisantes pour accéder à cette page.'));
    }
}

/**
 * Limitation de débit pour la création d'URLs
 */
function surl_check_rate_limit($identifier) {
    $transient_key = 'surl_rate_' . md5($identifier);
    $count = get_transient($transient_key);
    
    if ($count === false) {
        $count = 0;
    }
    
    // Limite : 20 URLs par heure
    $limit = apply_filters('surl_rate_limit', 20);
    
    return $count < $limit;
}

/**
 * Incrémenter le compteur de limitation
 */
function surl_increment_rate_limit($identifier) {
    $transient_key = 'surl_rate_' . md5($identifier);
    $count = get_transient($transient_key);
    
    if ($count === false) {
        $count = 0;
    }
    
    $count++;
    
    // Expiration après 1 heure
    set_transient($transient_key, $count, HOUR_IN_SECONDS);
}

/**
 * Logger les événements de sécurité
 */
function surl_log_security_event($type, $data = []) {
    if (!apply_filters('surl_enable_security_logging', true)) {
        return;
    }
    
    $log_entry = [
        'timestamp' => current_time('mysql'),
        'type' => $type,
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'Unknown',
        'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown',
        'data' => $data
    ];
    
    // Utiliser les logs WordPress
    error_log('SURL Security: ' . json_encode($log_entry));
    
    // Pour les événements critiques, notifier l'admin
    $critical_events = ['session_hijacking_attempt', 'malicious_url_attempt', 'multiple_failed_logins'];
    if (in_array($type, $critical_events)) {
        surl_notify_admin_security_event($type, $log_entry);
    }
}

/**
 * Notifier l'admin des événements de sécurité critiques
 */
function surl_notify_admin_security_event($type, $data) {
    if (!apply_filters('surl_enable_security_notifications', true)) {
        return;
    }
    
    $admin_email = get_option('admin_email');
    $site_name = get_bloginfo('name');
    
    $subject = sprintf('[%s] Short URL Manager - Alerte de sécurité', $site_name);
    
    $message = "Un événement de sécurité critique a été détecté.\n\n";
    $message .= "Type: $type\n";
    $message .= "Date: " . $data['timestamp'] . "\n";
    $message .= "IP: " . $data['ip'] . "\n";
    $message .= "Details: " . print_r($data['data'], true);
    
    wp_mail($admin_email, $subject, $message);
}