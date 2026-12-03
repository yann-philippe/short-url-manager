<?php
/**
 * Gestion des règles de réécriture pour Short URL Manager
 */

// Sécurité : Empêcher l'accès direct
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Initialisation des règles de réécriture
 */
function surl_init_rewrite_rules() {
    // Ajouter les règles de réécriture
    add_rewrite_rule('^surl/?$', 'index.php?surl_page=1', 'top');
    add_rewrite_rule('^surl/([^/]+)/?$', 'index.php?surl_page=1&surl_action=$matches[1]', 'top');
    add_rewrite_rule('^([A-Za-z0-9]{1,12})/?$', 'index.php?surl_redirect=$matches[1]', 'top');
    
    // Flush si nécessaire
    if (get_option('surl_flush_rewrite_rules')) {
        flush_rewrite_rules();
        delete_option('surl_flush_rewrite_rules');
    }
}

/**
 * Ajout des variables de requête
 */
add_filter('query_vars', 'surl_add_query_vars');
function surl_add_query_vars($vars) {
    $vars[] = 'surl_page';
    $vars[] = 'surl_action';
    $vars[] = 'surl_redirect';
    return $vars;
}

/**
 * Forcer le flush des règles de réécriture
 */
function surl_force_flush_rewrite_rules() {
    add_option('surl_flush_rewrite_rules', true);
    flush_rewrite_rules();
}

/**
 * Vérifier si une URL entre en conflit avec les règles WordPress
 */
function surl_check_url_conflicts($code) {
    // Liste des slugs WordPress réservés
    $reserved_slugs = [
        // Pages système WordPress
        'wp-admin', 'wp-login', 'wp-content', 'wp-includes',
        'wp-json', 'xmlrpc', 'feed', 'rss', 'rdf', 'atom',
        
        // Actions WordPress courantes
        'admin', 'login', 'register', 'logout', 'activate',
        'signup', 'install', 'setup', 'upgrade',
        
        // Archives et taxonomies
        'category', 'tag', 'author', 'date', 'year', 'month',
        'day', 'hour', 'minute', 'second', 'week',
        
        // Types de contenu
        'page', 'post', 'attachment', 'revision', 'nav_menu_item',
        'custom_css', 'customize_changeset', 'oembed_cache',
        
        // Autres
        'search', 'comments', 'trackback', 'embed', 'robots',
        'favicon', 'sitemap', 'manifest'
    ];
    
    // Vérifier si le code est dans la liste des réservés
    if (in_array(strtolower($code), $reserved_slugs)) {
        return true;
    }
    
    // Vérifier si c'est un slug de page existante
    $page = get_page_by_path($code);
    if ($page) {
        return true;
    }
    
    // Vérifier si c'est un slug de post existant
    $post = get_page_by_path($code, OBJECT, 'post');
    if ($post) {
        return true;
    }
    
    // Vérifier si c'est une catégorie existante
    $category = get_category_by_slug($code);
    if ($category) {
        return true;
    }
    
    // Vérifier si c'est un tag existant
    $tag = get_term_by('slug', $code, 'post_tag');
    if ($tag) {
        return true;
    }
    
    return false;
}

/**
 * Obtenir toutes les règles de réécriture du plugin
 */
function surl_get_rewrite_rules() {
    global $wp_rewrite;
    
    $rules = [];
    
    if (isset($wp_rewrite->rules)) {
        foreach ($wp_rewrite->rules as $pattern => $rewrite) {
            if (strpos($rewrite, 'surl_') !== false) {
                $rules[$pattern] = $rewrite;
            }
        }
    }
    
    return $rules;
}

/**
 * Debug des règles de réécriture (pour le développement)
 */
function surl_debug_rewrite_rules() {
    if (!WP_DEBUG || !current_user_can('manage_options')) {
        return;
    }
    
    $rules = surl_get_rewrite_rules();
    
    echo '<div style="background: #f1f1f1; padding: 20px; margin: 20px 0;">';
    echo '<h3>Short URL Manager - Règles de réécriture</h3>';
    echo '<pre>';
    print_r($rules);
    echo '</pre>';
    echo '</div>';
}

/**
 * Ajouter un endpoint personnalisé pour l'API (future amélioration)
 */
function surl_add_api_endpoints() {
    // Endpoint pour obtenir les stats d'une URL
    add_rewrite_endpoint('surl-stats', EP_ROOT);
    
    // Endpoint pour l'API JSON (future amélioration)
    add_rewrite_endpoint('surl-api', EP_ROOT);
}

/**
 * Gérer les redirections 301 pour les anciennes URLs
 */
function surl_handle_legacy_redirects() {
    // Si vous avez des anciennes URLs à rediriger
    // Ajoutez la logique ici
}

/**
 * Nettoyer les règles de réécriture lors de la désinstallation
 */
function surl_clean_rewrite_rules() {
    // Supprimer les règles personnalisées
    flush_rewrite_rules();
}