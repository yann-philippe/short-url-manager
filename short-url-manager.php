<?php
/**
 * Plugin Name: Short URL Manager
 * Description: Génère des URLs courtes avec protection par mot de passe, gestion de codes personnalisés, expiration, et interface d'administration.
 * Version: 1.7.0
 * Author: ChatGPT
 */

// Sécurité : Empêcher l'accès direct
if (!defined('ABSPATH')) {
    exit;
}

// Constantes
define('SURL_VERSION', '1.7.0');
define('SURL_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('SURL_PLUGIN_URL', plugin_dir_url(__FILE__));
define('SURL_PASSWORD_BASE64', 'ZGF0YWxpbmsyMDI1'); // "VOTRE_DEFAULT_PASSWORD"

// Inclure les fichiers nécessaires
require_once SURL_PLUGIN_DIR . 'includes/security.php';
require_once SURL_PLUGIN_DIR . 'includes/database.php';
require_once SURL_PLUGIN_DIR . 'includes/functions.php';
require_once SURL_PLUGIN_DIR . 'includes/rewrite-rules.php';

// Hooks d'activation et de désactivation
register_activation_hook(__FILE__, 'surl_activate');
register_deactivation_hook(__FILE__, 'surl_deactivate');

/**
 * Activation du plugin
 */
function surl_activate() {
    surl_create_database_table();
    add_option('surl_flush_rewrite_rules', true);
}

/**
 * Désactivation du plugin
 */
function surl_deactivate() {
    flush_rewrite_rules();
}

// Initialisation
add_action('init', 'surl_init', 1);
function surl_init() {
    surl_init_rewrite_rules();
}

// Gestion des requêtes
add_action('template_redirect', 'surl_handle_requests');
function surl_handle_requests() {
    // Gestion de la page /surl
    if (get_query_var('surl_page')) {
        $action = get_query_var('surl_action');
        
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        
        // Vérifier l'authentification
        if (!surl_is_authenticated() && $action !== 'login') {
            // Rediriger vers la page de connexion
            require_once SURL_PLUGIN_DIR . 'public/login-page.php';
            surl_display_login_page();
            exit;
        }
        
        // Afficher la page de création
        require_once SURL_PLUGIN_DIR . 'public/create-page.php';
        surl_display_create_page();
        exit;
    }
    
    // Gestion des redirections
    $redirect_code = get_query_var('surl_redirect');
    if ($redirect_code) {
        surl_handle_redirect($redirect_code);
        exit;
    }
}

// Menu d'administration
if (is_admin()) {
    require_once SURL_PLUGIN_DIR . 'admin/admin-page.php';
    add_action('admin_menu', 'surl_admin_menu');
}

// Cron job pour nettoyer automatiquement les liens expirés
add_action('wp', 'surl_schedule_cleanup');
function surl_schedule_cleanup() {
    if (!wp_next_scheduled('surl_cleanup_expired')) {
        wp_schedule_event(time(), 'daily', 'surl_cleanup_expired');
    }
}

add_action('surl_cleanup_expired', 'surl_cleanup_expired_links');

// Enqueue des styles
add_action('wp_enqueue_scripts', 'surl_enqueue_styles');
function surl_enqueue_styles() {
    if (get_query_var('surl_page')) {
        wp_enqueue_style('surl-styles', SURL_PLUGIN_URL . 'assets/style.css', [], SURL_VERSION);
    }
}