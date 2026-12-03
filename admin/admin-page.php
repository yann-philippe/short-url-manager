<?php
/**
 * Page d'administration pour Short URL Manager
 */

// Sécurité : Empêcher l'accès direct
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Ajouter le menu dans l'administration
 */
function surl_admin_menu() {
    add_menu_page(
        'Short URL Manager',
        'Short URLs',
        'manage_options',
        'surl-admin',
        'surl_admin_page',
        'dashicons-admin-links',
        30
    );
    
    // Sous-menu pour les statistiques (future amélioration)
    add_submenu_page(
        'surl-admin',
        'Statistiques',
        'Statistiques',
        'manage_options',
        'surl-stats',
        'surl_admin_stats_page'
    );
}

/**
 * Page principale d'administration
 */
function surl_admin_page() {
    // Vérifier les permissions
    surl_check_admin_permissions();
    
    $message = '';
    $error = '';
    
    // Traitement des actions
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['surl_admin_nonce']) && wp_verify_nonce($_POST['surl_admin_nonce'], 'surl_admin_action')) {
        
        // Prolongation d'un lien
        if (isset($_POST['surl_extend']) && intval($_POST['surl_extend']) > 0) {
            $result = surl_extend_url(intval($_POST['surl_extend']));
            if ($result) {
                $message = '✅ Lien prolongé de 3 mois supplémentaires.';
            } else {
                $error = 'Erreur lors de la prolongation du lien.';
            }
        }
        
        // Modification de l'URL de destination
        if (isset($_POST['surl_edit_id']) && intval($_POST['surl_edit_id']) > 0) {
            $new_url = esc_url_raw(trim(wp_unslash($_POST['surl_edit_url'] ?? '')));
            if (!surl_validate_url($new_url)) {
                $error = 'URL de destination invalide.';
            } elseif (surl_update_destination(intval($_POST['surl_edit_id']), $new_url)) {
                $message = '✅ URL de destination modifiée.';
            } else {
                $error = 'Erreur lors de la modification du lien.';
            }
        }
        
        // Suppression en lot
        if (isset($_POST['bulk_action']) && $_POST['bulk_action'] === 'delete' && isset($_POST['surl_select']) && is_array($_POST['surl_select'])) {
            $count = surl_delete_urls_bulk($_POST['surl_select']);
            if ($count > 0) {
                $message = sprintf('%d URL(s) supprimée(s) avec succès.', $count);
            }
        }
        
        // Suppression totale
        if (isset($_POST['delete_all']) && $_POST['delete_all'] === '1') {
            surl_delete_all_urls();
            $message = 'Toutes les URLs ont été supprimées.';
        }
        
        // Suppression individuelle
        if (isset($_POST['surl_delete']) && intval($_POST['surl_delete']) > 0) {
            surl_delete_url(intval($_POST['surl_delete']));
            $message = 'URL supprimée avec succès.';
        }
    }
    
    // Suppression automatique des liens expirés
    $expired_count = surl_cleanup_expired_links();
    if ($expired_count > 0 && empty($message)) {
        $message = sprintf('%d lien(s) expiré(s) supprimé(s) automatiquement.', $expired_count);
    }
    
    // Récupération des données
    $items = surl_get_all_urls();
    $stats = surl_get_statistics();
    
    // Filtrage et tri (pour amélioration future)
    $filter = isset($_GET['filter']) ? sanitize_text_field($_GET['filter']) : 'all';
    $search = isset($_GET['s']) ? sanitize_text_field($_GET['s']) : '';
    
    ?>
    <div class="wrap">
        <h1 class="wp-heading-inline">
            🔗 Gestion des URLs courtes
        </h1>
        <a href="<?php echo home_url('/surl'); ?>" class="page-title-action" target="_blank">
            <span class="dashicons dashicons-plus-alt"></span> Créer une URL
        </a>
        <a href="<?php echo admin_url('admin.php?page=surl-stats'); ?>" class="page-title-action">
            <span class="dashicons dashicons-chart-bar"></span> Statistiques
        </a>
        <hr class="wp-header-end">
        
        <?php if ($message): ?>
            <div class="notice notice-success is-dismissible">
                <p><?php echo esc_html($message); ?></p>
            </div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="notice notice-error is-dismissible">
                <p><?php echo esc_html($error); ?></p>
            </div>
        <?php endif; ?>
        
        <!-- Cartes de statistiques -->
        <div class="surl-admin-stats">
            <div class="surl-stat-card">
                <span class="surl-stat-icon">📊</span>
                <div class="surl-stat-content">
                    <div class="surl-stat-value"><?php echo number_format($stats->total_urls); ?></div>
                    <div class="surl-stat-label">URLs totales</div>
                </div>
            </div>
            
            <div class="surl-stat-card">
                <span class="surl-stat-icon">👆</span>
                <div class="surl-stat-content">
                    <div class="surl-stat-value"><?php echo number_format($stats->total_clicks ?: 0); ?></div>
                    <div class="surl-stat-label">Clics totaux</div>
                </div>
            </div>
            
            <div class="surl-stat-card">
                <span class="surl-stat-icon">✨</span>
                <div class="surl-stat-content">
                    <div class="surl-stat-value"><?php echo number_format($stats->permanent_urls); ?></div>
                    <div class="surl-stat-label">Liens permanents</div>
                </div>
            </div>
            
            <div class="surl-stat-card">
                <span class="surl-stat-icon">⚠️</span>
                <div class="surl-stat-content">
                    <div class="surl-stat-value"><?php echo number_format($stats->expiring_soon); ?></div>
                    <div class="surl-stat-label">Expirent bientôt</div>
                </div>
            </div>
        </div>
        
        <!-- Barre d'outils -->
        <div class="tablenav top">
            <div class="alignleft actions bulkactions">
                <select name="bulk_action" id="bulk-action-selector-top">
                    <option value="">Actions groupées</option>
                    <option value="delete">Supprimer</option>
                </select>
                <input type="submit" id="doaction" class="button action" value="Appliquer">
            </div>
            
            <div class="alignleft actions">
                <select name="filter" id="filter-selector" onchange="window.location.href='<?php echo admin_url('admin.php?page=surl-admin'); ?>&filter='+this.value">
                    <option value="all" <?php selected($filter, 'all'); ?>>Tous les liens</option>
                    <option value="active" <?php selected($filter, 'active'); ?>>Actifs</option>
                    <option value="permanent" <?php selected($filter, 'permanent'); ?>>Permanents</option>
                    <option value="expiring" <?php selected($filter, 'expiring'); ?>>Expirent bientôt</option>
                    <option value="expired" <?php selected($filter, 'expired'); ?>>Expirés</option>
                </select>
            </div>
            
            <div class="tablenav-pages">
                <span class="displaying-num"><?php echo count($items); ?> éléments</span>
            </div>
            
            <br class="clear">
        </div>
        
        <form id="surl-admin-form" method="post">
            <?php wp_nonce_field('surl_admin_action', 'surl_admin_nonce'); ?>
            
            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <td class="manage-column column-cb check-column">
                            <input type="checkbox" id="cb-select-all-1">
                        </td>
                        <th scope="col" class="manage-column column-code">Code</th>
                        <th scope="col" class="manage-column column-url">URL de destination</th>
                        <th scope="col" class="manage-column column-clicks">Clics</th>
                        <th scope="col" class="manage-column column-created">Créé le</th>
                        <th scope="col" class="manage-column column-expires">Expire le</th>
                        <th scope="col" class="manage-column column-actions">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($items): ?>
                        <?php foreach ($items as $item): ?>
                            <?php 
                            $status = surl_get_url_status($item->expires);
                            $status_color = surl_get_status_color($status);
                            $status_label = surl_get_status_label($status);
                            $row_class = '';
                            
                            if ($status === 'expired') {
                                $row_class = 'surl-row-expired';
                            } elseif ($status === 'expiring_soon') {
                                $row_class = 'surl-row-expiring';
                            }
                            ?>
                            <tr class="<?php echo esc_attr($row_class); ?>">
                                <th scope="row" class="check-column">
                                    <input type="checkbox" name="surl_select[]" value="<?php echo esc_attr($item->id); ?>">
                                </th>
                                <td class="column-code">
                                    <strong>
                                        <a href="<?php echo surl_get_short_url($item->code); ?>" target="_blank" class="row-title">
                                            <?php echo esc_html($item->code); ?>
                                        </a>
                                    </strong>
                                    <div class="row-actions">
                                        <span class="view">
                                            <a href="<?php echo surl_get_short_url($item->code); ?>" target="_blank">Voir</a>
                                        </span> |
                                        <span class="copy">
                                            <a href="#" class="surl-copy-link" data-url="<?php echo esc_attr(surl_get_short_url($item->code)); ?>">Copier</a>
                                        </span> |
                                        <span class="qr">
                                            <a href="<?php echo esc_url(surl_generate_qr_code(surl_get_short_url($item->code))); ?>" target="_blank">QR Code</a>
                                        </span>
                                    </div>
                                    <div class="surl-status-badge" style="color: <?php echo esc_attr($status_color); ?>; margin-top: 5px; font-size: 12px;">
                                        <?php echo esc_html($status_label); ?>
                                    </div>
                                </td>
                                <td class="column-url">
                                    <a href="<?php echo esc_url($item->url); ?>" target="_blank" title="<?php echo esc_attr($item->url); ?>" class="surl-external-link">
                                        <?php echo esc_html(strlen($item->url) > 60 ? substr($item->url, 0, 60) . '...' : $item->url); ?>
                                        <span class="dashicons dashicons-external"></span>
                                    </a>
                                </td>
                                <td class="column-clicks">
                                    <strong><?php echo number_format($item->clicks); ?></strong>
                                </td>
                                <td class="column-created">
                                    <?php echo esc_html(mysql2date('j M Y', $item->created)); ?><br>
                                    <small><?php echo esc_html(mysql2date('H:i', $item->created)); ?></small>
                                </td>
                                <td class="column-expires">
                                    <?php if (!empty($item->expires)): ?>
                                        <span style="color: <?php echo esc_attr($status_color); ?>;">
                                            <?php echo esc_html(mysql2date('j M Y', $item->expires)); ?>
                                        </span>
                                    <?php else: ?>
                                        <span style="color: #17a2b8; font-weight: 500;">
                                            ✨ Jamais
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td class="column-actions">
                                    <?php if ($status === 'expired' || $status === 'expiring_soon'): ?>
                                        <button type="button" class="button button-small surl-extend" data-id="<?php echo esc_attr($item->id); ?>">
                                            ⏰ Prolonger
                                        </button>
                                    <?php endif; ?>
                                    <button type="button" class="button button-small surl-edit" data-id="<?php echo esc_attr($item->id); ?>" data-url="<?php echo esc_attr($item->url); ?>">
                                        ✏️ Modifier
                                    </button>
                                    <button type="button" class="button button-small button-link-delete surl-delete" data-id="<?php echo esc_attr($item->id); ?>">
                                        🗑️ Supprimer
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="7" class="surl-empty-state">
                                <div class="surl-empty-icon">📝</div>
                                <h3>Aucune URL courte créée</h3>
                                <p>Commencez par créer votre première URL courte.</p>
                                <a href="<?php echo home_url('/surl'); ?>" class="button button-primary" target="_blank">
                                    Créer une URL courte
                                </a>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </form>
        
        <!-- Actions groupées en bas -->
        <div class="surl-bulk-actions">
            <button type="button" id="delete-all" class="button button-secondary">
                ⚠️ Tout supprimer
            </button>
            <button type="button" id="clean-expired" class="button">
                🧹 Nettoyer les expirés
            </button>
            <button type="button" id="export-csv" class="button">
                📥 Exporter en CSV
            </button>
        </div>
        
        <!-- Légende -->
        <div class="surl-legend">
            <h3>📋 Légende des statuts :</h3>
            <div class="surl-legend-items">
                <span class="surl-legend-item">
                    <span class="surl-legend-color" style="background: #28a745;"></span>
                    <strong>Actif</strong> : Le lien fonctionne normalement
                </span>
                <span class="surl-legend-item">
                    <span class="surl-legend-color" style="background: #856404;"></span>
                    <strong>Expire bientôt</strong> : Expire dans moins de 7 jours
                </span>
                <span class="surl-legend-item">
                    <span class="surl-legend-color" style="background: #dc3545;"></span>
                    <strong>Expiré</strong> : Ne fonctionne plus
                </span>
                <span class="surl-legend-item">
                    <span class="surl-legend-color" style="background: #17a2b8;"></span>
                    <strong>Permanent</strong> : N'expire jamais
                </span>
            </div>
        </div>
    </div>
    
    <style>
        /* Styles spécifiques à l'administration */
        .surl-admin-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin: 20px 0;
        }
        
        .surl-stat-card {
            background: #fff;
            border: 1px solid #ccd0d4;
            border-radius: 4px;
            padding: 20px;
            display: flex;
            align-items: center;
            gap: 15px;
            transition: all 0.3s ease;
        }
        
        .surl-stat-card:hover {
            border-color: #667eea;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
        }
        
        .surl-stat-icon {
            font-size: 36px;
        }
        
        .surl-stat-value {
            font-size: 32px;
            font-weight: 600;
            color: #23282d;
            line-height: 1;
        }
        
        .surl-stat-label {
            font-size: 14px;
            color: #666;
            margin-top: 5px;
        }
        
        .surl-row-expired {
            background-color: #ffeaea !important;
        }
        
        .surl-row-expiring {
            background-color: #fff3cd !important;
        }
        
        .surl-external-link {
            text-decoration: none;
            color: #0073aa;
        }
        
        .surl-external-link:hover {
            color: #0096dd;
        }
        
        .surl-external-link .dashicons {
            font-size: 14px;
            width: 14px;
            height: 14px;
            vertical-align: middle;
            margin-left: 3px;
        }
        
        .surl-empty-state {
            text-align: center;
            padding: 60px 20px !important;
        }
        
        .surl-empty-icon {
            font-size: 64px;
            margin-bottom: 20px;
            opacity: 0.5;
        }
        
        .surl-empty-state h3 {
            font-size: 20px;
            margin: 0 0 10px 0;
        }
        
        .surl-empty-state p {
            color: #666;
            margin-bottom: 20px;
        }
        
        .surl-bulk-actions {
            margin-top: 20px;
            padding: 15px;
            background: #f1f1f1;
            border-radius: 4px;
            display: flex;
            gap: 10px;
        }
        
        .surl-legend {
            margin-top: 30px;
            padding: 20px;
            background: #f9f9f9;
            border-left: 4px solid #0073aa;
            border-radius: 4px;
        }
        
        .surl-legend h3 {
            margin-top: 0;
            font-size: 16px;
        }
        
        .surl-legend-items {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-top: 15px;
        }
        
        .surl-legend-item {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .surl-legend-color {
            width: 16px;
            height: 16px;
            border-radius: 50%;
            display: inline-block;
        }
        
        .column-code { width: 15%; }
        .column-url { width: 35%; }
        .column-clicks { width: 10%; }
        .column-created { width: 15%; }
        .column-expires { width: 15%; }
        .column-actions { width: 15%; }
    </style>
    
    <script>
    jQuery(document).ready(function($) {
        const form = $('#surl-admin-form');
        
        // Sélection/désélection de tous
        $('#cb-select-all-1').on('change', function() {
            $('input[name="surl_select[]"]').prop('checked', this.checked);
        });
        
        // Actions groupées
        $('#doaction').on('click', function(e) {
            e.preventDefault();
            const action = $('#bulk-action-selector-top').val();
            
            if (action === 'delete') {
                const selected = $('input[name="surl_select[]"]:checked');
                if (selected.length === 0) {
                    alert('Veuillez sélectionner au moins un élément.');
                    return;
                }
                
                if (confirm('Êtes-vous sûr de vouloir supprimer les ' + selected.length + ' élément(s) sélectionné(s) ?')) {
                    form.submit();
                }
            }
        });
        
        // Prolongation
        $('.surl-extend').on('click', function() {
            if (confirm('Prolonger ce lien de 3 mois supplémentaires ?')) {
                $('<input>').attr({
                    type: 'hidden',
                    name: 'surl_extend',
                    value: $(this).data('id')
                }).appendTo(form);
                form.submit();
            }
        });
        
        // Modification de la destination
        $('.surl-edit').on('click', function() {
            const current = $(this).data('url');
            const next = prompt('Nouvelle URL de destination :', current);
            if (next === null || next.trim() === '' || next.trim() === current) {
                return;
            }
            $('<input>').attr({type: 'hidden', name: 'surl_edit_id', value: $(this).data('id')}).appendTo(form);
            $('<input>').attr({type: 'hidden', name: 'surl_edit_url', value: next.trim()}).appendTo(form);
            form.submit();
        });
        
        // Suppression individuelle
        $('.surl-delete').on('click', function() {
            if (confirm('Supprimer définitivement cette URL ?')) {
                $('<input>').attr({
                    type: 'hidden',
                    name: 'surl_delete',
                    value: $(this).data('id')
                }).appendTo(form);
                form.submit();
            }
        });
        
        // Tout supprimer
        $('#delete-all').on('click', function() {
            if (confirm('⚠️ ATTENTION : Cette action supprimera TOUTES les URLs. Êtes-vous sûr ?')) {
                if (confirm('⚠️ Dernière confirmation : supprimer toutes les URLs ?')) {
                    $('<input>').attr({
                        type: 'hidden',
                        name: 'delete_all',
                        value: '1'
                    }).appendTo(form);
                    form.submit();
                }
            }
        });
        
        // Nettoyer les expirés
        $('#clean-expired').on('click', function() {
            if (confirm('Supprimer tous les liens expirés ?')) {
                window.location.reload();
            }
        });
        
        // Copier le lien
        $('.surl-copy-link').on('click', function(e) {
            e.preventDefault();
            const url = $(this).data('url');
            const temp = $('<input>');
            $('body').append(temp);
            temp.val(url).select();
            document.execCommand('copy');
            temp.remove();
            
            // Feedback
            const original = $(this).text();
            $(this).text('✓ Copié !');
            setTimeout(() => {
                $(this).text(original);
            }, 2000);
        });
        
        // Export CSV (à implémenter)
        $('#export-csv').on('click', function() {
            alert('Fonctionnalité d\'export CSV à venir dans une prochaine version.');
        });
    });
    </script>
    <?php
}

/**
 * Page des statistiques (placeholder pour future amélioration)
 */
function surl_admin_stats_page() {
    surl_check_admin_permissions();
    ?>
    <div class="wrap">
        <h1>📊 Statistiques des URLs courtes</h1>
        <div class="notice notice-info">
            <p>Les statistiques détaillées seront disponibles dans une prochaine version.</p>
        </div>
    </div>
    <?php
}