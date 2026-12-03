<?php
/**
 * Gestion de la base de données pour Short URL Manager
 */

// Sécurité : Empêcher l'accès direct
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Retourne le nom de la table
 */
function surl_get_table_name() {
    global $wpdb;
    return $wpdb->prefix . 'surl_map';
}

/**
 * Création de la table dans la base de données
 */
function surl_create_database_table() {
    global $wpdb;
    
    $table = surl_get_table_name();
    $charset_collate = $wpdb->get_charset_collate();
    
    $sql = "CREATE TABLE $table (
        id MEDIUMINT(9) NOT NULL AUTO_INCREMENT,
        code VARCHAR(12) NOT NULL,
        url TEXT NOT NULL,
        clicks INT(10) DEFAULT 0,
        created DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        expires DATETIME NULL,
        UNIQUE KEY code (code),
        PRIMARY KEY (id)
    ) $charset_collate;";
    
    require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
    dbDelta($sql);
}

/**
 * Créer une nouvelle URL courte
 */
function surl_create_short_url($code, $url, $expires = null) {
    global $wpdb;
    $table = surl_get_table_name();
    
    return $wpdb->insert($table, [
        'code' => $code,
        'url' => $url,
        'clicks' => 0,
        'expires' => $expires
    ]);
}

/**
 * Récupérer une URL par son code
 */
function surl_get_url_by_code($code) {
    global $wpdb;
    $table = surl_get_table_name();
    
    return $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM $table WHERE code = %s",
        $code
    ));
}

/**
 * Récupérer toutes les URLs
 */
function surl_get_all_urls($order_by = 'created', $order = 'DESC') {
    global $wpdb;
    $table = surl_get_table_name();
    
    $allowed_columns = ['id', 'code', 'url', 'clicks', 'created', 'expires'];
    $allowed_orders = ['ASC', 'DESC'];
    
    if (!in_array($order_by, $allowed_columns)) {
        $order_by = 'created';
    }
    
    if (!in_array($order, $allowed_orders)) {
        $order = 'DESC';
    }
    
    return $wpdb->get_results("SELECT * FROM $table ORDER BY $order_by $order");
}

/**
 * Incrémenter le compteur de clics
 */
function surl_increment_clicks($code) {
    global $wpdb;
    $table = surl_get_table_name();
    
    return $wpdb->query($wpdb->prepare(
        "UPDATE $table SET clicks = clicks + 1 WHERE code = %s",
        $code
    ));
}

/**
 * Vérifier si un code existe déjà
 */
function surl_code_exists($code) {
    global $wpdb;
    $table = surl_get_table_name();
    
    $count = $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM $table WHERE code = %s",
        $code
    ));
    
    return intval($count) > 0;
}

/**
 * Modifier l'URL de destination d'un lien (le code court reste identique)
 */
function surl_update_destination($id, $url) {
    global $wpdb;
    $table = surl_get_table_name();
    
    $result = $wpdb->update(
        $table,
        ['url' => $url],
        ['id' => intval($id)],
        ['%s'],
        ['%d']
    );
    
    // update() renvoie 0 si rien n'a changé, false en cas d'erreur
    return $result !== false;
}

/**
 * Supprimer une URL par son ID
 */
function surl_delete_url($id) {
    global $wpdb;
    $table = surl_get_table_name();
    
    return $wpdb->delete($table, ['id' => intval($id)]);
}

/**
 * Supprimer plusieurs URLs par leurs IDs
 */
function surl_delete_urls_bulk($ids) {
    global $wpdb;
    $table = surl_get_table_name();
    
    if (empty($ids) || !is_array($ids)) {
        return false;
    }
    
    $ids = array_map('intval', $ids);
    $ids = array_filter($ids, function($id) { return $id > 0; });
    
    if (empty($ids)) {
        return false;
    }
    
    $placeholders = implode(',', array_fill(0, count($ids), '%d'));
    
    return $wpdb->query($wpdb->prepare(
        "DELETE FROM $table WHERE id IN ($placeholders)",
        ...$ids
    ));
}

/**
 * Supprimer toutes les URLs
 */
function surl_delete_all_urls() {
    global $wpdb;
    $table = surl_get_table_name();
    
    return $wpdb->query("TRUNCATE TABLE $table");
}

/**
 * Prolonger un lien de 3 mois
 */
function surl_extend_url($id) {
    global $wpdb;
    $table = surl_get_table_name();
    
    $new_expiration = date('Y-m-d H:i:s', strtotime('+3 months'));
    
    return $wpdb->update(
        $table,
        ['expires' => $new_expiration],
        ['id' => intval($id)]
    );
}

/**
 * Nettoyer les liens expirés
 */
function surl_cleanup_expired_links() {
    global $wpdb;
    $table = surl_get_table_name();
    
    return $wpdb->query("DELETE FROM $table WHERE expires IS NOT NULL AND expires < NOW()");
}

/**
 * Obtenir les statistiques
 */
function surl_get_statistics() {
    global $wpdb;
    $table = surl_get_table_name();
    
    $stats = new stdClass();
    
    // Total des URLs
    $stats->total_urls = $wpdb->get_var("SELECT COUNT(*) FROM $table");
    
    // Total des clics
    $stats->total_clicks = $wpdb->get_var("SELECT SUM(clicks) FROM $table");
    
    // URLs permanentes
    $stats->permanent_urls = $wpdb->get_var("SELECT COUNT(*) FROM $table WHERE expires IS NULL");
    
    // URLs expirées
    $stats->expired_urls = $wpdb->get_var("SELECT COUNT(*) FROM $table WHERE expires IS NOT NULL AND expires < NOW()");
    
    // URLs qui expirent bientôt (dans les 7 prochains jours)
    $stats->expiring_soon = $wpdb->get_var("SELECT COUNT(*) FROM $table WHERE expires IS NOT NULL AND expires > NOW() AND expires < DATE_ADD(NOW(), INTERVAL 7 DAY)");
    
    return $stats;
}

/**
 * Récupérer une URL existante par son URL de destination
 */
function surl_get_existing_url($url) {
    global $wpdb;
    $table = surl_get_table_name();
    
    return $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM $table WHERE url = %s ORDER BY created DESC LIMIT 1",
        $url
    ));
}

/**
 * Récupérer toutes les URLs courtes pour une URL donnée
 */
function surl_get_all_urls_for_destination($url) {
    global $wpdb;
    $table = surl_get_table_name();
    
    return $wpdb->get_results($wpdb->prepare(
        "SELECT * FROM $table WHERE url = %s ORDER BY created DESC",
        $url
    ));
}

/**
 * Vérifier si une URL a déjà été raccourcie (non expirée)
 */
function surl_check_existing_active_url($url) {
    global $wpdb;
    $table = surl_get_table_name();
    
    // Chercher une URL active (non expirée ou permanente)
    return $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM $table 
        WHERE url = %s 
        AND (expires IS NULL OR expires > NOW()) 
        ORDER BY expires IS NULL DESC, created DESC 
        LIMIT 1",
        $url
    ));
}